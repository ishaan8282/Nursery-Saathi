<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Returns\IssueReturnRefundRequest;
use App\Http\Requests\Returns\ReceiveReturnRequest;
use App\Http\Resources\ReturnRequestResource;
use App\Models\BookingLine;
use App\Models\NurseryItem;
use App\Models\ReturnRequest;
use App\Models\ReturnRequestItem;
use App\Services\RazorpayGatewayService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ReturnRequestController extends Controller
{
    public function __construct(public RazorpayGatewayService $razorpayGateway) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $status = $request->string('status')->trim()->toString();

        $returns = ReturnRequest::query()
            ->with([
                'booking' => fn ($query) => $query
                    ->withSum('payments', 'amount')
                    ->withSum('refunds', 'amount'),
                'customer:id,name,phone',
                'items.bookingLine',
            ])
            ->when(in_array($status, ['requested', 'approved', 'rejected', 'received', 'refunded'], true), fn ($query) => $query->where('status', $status))
            ->orderByDesc('id')
            ->paginate(15);

        return ReturnRequestResource::collection($returns);
    }

    public function review(Request $request, ReturnRequest $returnRequest): ReturnRequestResource
    {
        $data = $request->validate([
            'action' => ['required', 'in:approve,reject'],
            'manager_notes' => ['nullable', 'string', 'max:2000'],
        ]);

        if ($data['action'] === 'approve') {
            if ($returnRequest->status !== 'requested') {
                throw ValidationException::withMessages([
                    'action' => 'Sirf requested status wali return hi approve ho sakti hai.',
                ]);
            }

            $returnRequest->update([
                'status' => 'approved',
                'manager_notes' => $data['manager_notes'] ?? $returnRequest->manager_notes,
                'processed_by_user_id' => $request->user()->id,
                'approved_at' => now(),
            ]);
        } else {
            if (! in_array($returnRequest->status, ['requested', 'approved'], true)) {
                throw ValidationException::withMessages([
                    'action' => 'Yeh return request ab reject nahi ho sakti.',
                ]);
            }

            $returnRequest->update([
                'status' => 'rejected',
                'manager_notes' => $data['manager_notes'] ?? $returnRequest->manager_notes,
                'processed_by_user_id' => $request->user()->id,
            ]);
        }

        return new ReturnRequestResource($this->loadDetail($returnRequest));
    }

    public function receive(ReceiveReturnRequest $request, ReturnRequest $returnRequest): ReturnRequestResource
    {
        $data = $request->validated();

        DB::transaction(function () use ($request, $returnRequest, $data): void {
            $lockedReturn = ReturnRequest::query()->whereKey($returnRequest->id)->lockForUpdate()->firstOrFail();

            if (! in_array($lockedReturn->status, ['requested', 'approved'], true)) {
                throw ValidationException::withMessages([
                    'status' => 'Sirf requested ya approved return ko receive kiya ja sakta hai.',
                ]);
            }

            $returnItems = $lockedReturn->items()->with('bookingLine')->get()->keyBy('id');

            foreach ($data['items'] as $index => $entry) {
                $itemId = (int) $entry['return_request_item_id'];
                $restocked = (int) $entry['restocked_qty'];
                $damaged = (int) $entry['damaged_qty'];

                /** @var ReturnRequestItem|null $returnItem */
                $returnItem = $returnItems->get($itemId);

                if (! $returnItem instanceof ReturnRequestItem) {
                    throw ValidationException::withMessages([
                        "items.{$index}.return_request_item_id" => 'Return item nahi mila.',
                    ]);
                }

                if ($restocked + $damaged !== $returnItem->quantity) {
                    throw ValidationException::withMessages([
                        "items.{$index}.restocked_qty" => "Restocked + Damaged quantity {$returnItem->quantity} ke barabar honi chahiye.",
                    ]);
                }

                $returnItem->update([
                    'restocked_qty' => $restocked,
                    'damaged_qty' => $damaged,
                ]);

                if ($restocked > 0 && $returnItem->bookingLine instanceof BookingLine) {
                    $nurseryItem = NurseryItem::query()
                        ->whereKey($returnItem->bookingLine->nursery_item_id)
                        ->lockForUpdate()
                        ->first();

                    if ($nurseryItem instanceof NurseryItem) {
                        $nurseryItem->stock += $restocked;
                        $nurseryItem->save();
                    }
                }
            }

            $lockedReturn->update([
                'status' => 'received',
                'received_at' => now(),
                'processed_by_user_id' => $request->user()->id,
                'manager_notes' => $data['manager_notes'] ?? $lockedReturn->manager_notes,
            ]);
        });

        return new ReturnRequestResource($this->loadDetail($returnRequest));
    }

    public function refund(IssueReturnRefundRequest $request, ReturnRequest $returnRequest): ReturnRequestResource
    {
        $data = $request->validated();

        if (! in_array($returnRequest->status, ['approved', 'received'], true)) {
            throw ValidationException::withMessages([
                'status' => 'Refund karne se pehle return ko approve ya receive karein.',
            ]);
        }

        $booking = $returnRequest->booking()->firstOrFail();

        $this->razorpayGateway->issueRefund(
            $booking,
            (float) $data['amount'],
            $data['method'],
            $request->user()->id,
            $data['reference'] ?? null,
            $data['notes'] ?? "Return {$returnRequest->return_number} refund",
        );

        $returnRequest->update([
            'refunded_amount' => number_format((float) $returnRequest->refunded_amount + (float) $data['amount'], 2, '.', ''),
            'status' => 'refunded',
            'refunded_at' => now(),
            'processed_by_user_id' => $request->user()->id,
        ]);

        return new ReturnRequestResource($this->loadDetail($returnRequest));
    }

    private function loadDetail(ReturnRequest $returnRequest): ReturnRequest
    {
        return $returnRequest->fresh()->load([
            'booking' => fn ($query) => $query
                ->withSum('payments', 'amount')
                ->withSum('refunds', 'amount'),
            'customer:id,name,phone',
            'items.bookingLine',
        ]);
    }
}
