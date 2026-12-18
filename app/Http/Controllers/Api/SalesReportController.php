<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Reports\SalesReportRequest;
use App\Http\Resources\BookingResource;
use App\Http\Resources\NurseryItemResource;
use App\Models\Booking;
use App\Models\BookingLine;
use App\Models\BookingPayment;
use App\Models\NurseryItem;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SalesReportController extends Controller
{
    public function index(SalesReportRequest $request): JsonResponse
    {
        [$from, $to] = $this->dateRange($request);
        $bookingDateRange = [$from->toDateString(), $to->toDateString()];
        $deliveredRange = [$from->startOfDay(), $to->endOfDay()];
        $perPage = $request->validated('per_page', 20);

        $bookings = Booking::query()
            ->whereBetween('delivered_at', $deliveredRange)
            ->where('status', 'delivered')
            ->with(['customer:id,name,phone', 'lines:id,booking_id,item_description,quantity,rate,line_total'])
            ->withSum('payments', 'amount')
            ->orderByDesc('delivered_at')
            ->orderByDesc('id')
            ->paginate($perPage);

        $pendingBookings = Booking::query()
            ->whereBetween('booking_date', $bookingDateRange)
            ->whereIn('status', ['new', 'confirmed', 'delivered']);
        $pendingDues = max(0, (float) $pendingBookings->sum('total') - (float) BookingPayment::query()
            ->where('type', 'payment')
            ->whereHas('booking', fn (Builder $query): Builder => $query
                ->whereBetween('booking_date', $bookingDateRange)
                ->whereIn('status', ['new', 'confirmed', 'delivered']))
            ->sum('amount'));

        $topProducts = BookingLine::query()
            ->whereHas('booking', fn (Builder $query): Builder => $query
                ->where('status', 'delivered')
                ->whereBetween('delivered_at', $deliveredRange))
            ->select('item_description')
            ->selectRaw('SUM(quantity) as quantity_sold, SUM(line_total) as sales_total')
            ->groupBy('item_description')
            ->orderByDesc('quantity_sold')
            ->limit(10)
            ->get();

        $monthlyBookings = Booking::query()
            ->whereBetween('booking_date', $bookingDateRange)
            ->selectRaw('EXTRACT(YEAR FROM booking_date) as booking_year, EXTRACT(MONTH FROM booking_date) as booking_month, COUNT(*) as bookings_count')
            ->groupByRaw('EXTRACT(YEAR FROM booking_date), EXTRACT(MONTH FROM booking_date)')
            ->orderBy('booking_year')
            ->orderBy('booking_month')
            ->get()
            ->map(fn (object $monthlyBooking): array => [
                'month' => sprintf('%04d-%02d', (int) $monthlyBooking->booking_year, (int) $monthlyBooking->booking_month),
                'bookings_count' => (int) $monthlyBooking->bookings_count,
            ]);

        $lowStockItems = NurseryItem::query()
            ->with('variety:id,fruit_type,name,is_active')
            ->where('is_active', true)
            ->whereRaw('stock - reserved_stock <= ?', [5])
            ->orderByRaw('stock - reserved_stock asc')
            ->limit(50)
            ->get();

        return response()->json([
            'data' => [
                'summary' => [
                    'bookings_count' => Booking::query()->whereBetween('booking_date', $bookingDateRange)->count(),
                    'sales_revenue' => number_format((float) Booking::query()
                        ->where('status', 'delivered')
                        ->whereBetween('delivered_at', $deliveredRange)
                        ->sum('total'), 2, '.', ''),
                    'payments_received' => number_format(max(0, (float) BookingPayment::query()
                        ->where('type', 'payment')
                        ->whereBetween('paid_at', $bookingDateRange)
                        ->sum('amount') - (float) BookingPayment::query()
                        ->where('type', 'refund')
                        ->whereBetween('paid_at', $bookingDateRange)
                        ->sum('amount')), 2, '.', ''),
                    'pending_dues' => number_format($pendingDues, 2, '.', ''),
                ],
                'monthly_bookings' => $monthlyBookings,
                'top_products' => $topProducts,
                'low_stock' => NurseryItemResource::collection($lowStockItems)->resolve($request),
                'sales' => BookingResource::collection($bookings->items())->resolve($request),
            ],
            'links' => [
                'next' => $bookings->nextPageUrl(),
                'prev' => $bookings->previousPageUrl(),
            ],
            'meta' => [
                'current_page' => $bookings->currentPage(),
                'last_page' => $bookings->lastPage(),
                'per_page' => $bookings->perPage(),
                'total' => $bookings->total(),
            ],
        ]);
    }

    public function export(SalesReportRequest $request): StreamedResponse
    {
        [$from, $to] = $this->dateRange($request);
        $range = [$from->startOfDay(), $to->endOfDay()];
        $filename = 'sales-report-'.$from->toDateString().'-'.$to->toDateString().'.csv';

        return response()->streamDownload(function () use ($range): void {
            $stream = fopen('php://output', 'w');
            fwrite($stream, "\xEF\xBB\xBF");
            fputcsv($stream, ['Delivered on', 'Booking ID', 'Customer', 'Phone', 'Product', 'Quantity', 'Rate', 'Line total', 'Booking total', 'Paid', 'Due']);

            Booking::query()
                ->where('status', 'delivered')
                ->whereBetween('delivered_at', $range)
                ->with(['customer:id,name,phone', 'lines:id,booking_id,item_description,quantity,rate,line_total'])
                ->withSum('payments', 'amount')
                ->orderBy('id')
                ->lazyById(100)
                ->each(function (Booking $booking) use ($stream): void {
                    $paid = (float) ($booking->payments_sum_amount ?? 0);
                    $due = max(0, (float) $booking->total - $paid);

                    foreach ($booking->lines as $index => $line) {
                        fputcsv($stream, [
                            $booking->delivered_at?->toDateString(),
                            $booking->id,
                            $this->safeCsvCell($booking->customer?->name),
                            $this->safeCsvCell($booking->customer?->phone),
                            $this->safeCsvCell($line->item_description),
                            $line->quantity,
                            $line->rate,
                            $line->line_total,
                            $index === 0 ? $booking->total : '',
                            $index === 0 ? number_format($paid, 2, '.', '') : '',
                            $index === 0 ? number_format($due, 2, '.', '') : '',
                        ]);
                    }
                });

            fclose($stream);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** @return array{CarbonImmutable, CarbonImmutable} */
    private function dateRange(SalesReportRequest $request): array
    {
        $from = CarbonImmutable::parse($request->validated('from') ?? now()->startOfMonth()->toDateString());
        $to = CarbonImmutable::parse($request->validated('to') ?? now()->toDateString());

        return [$from, $to];
    }

    private function safeCsvCell(?string $value): string
    {
        if ($value !== null && preg_match('/^[\t\r=+@\-]/', $value) === 1) {
            return "'".$value;
        }

        return $value ?? '';
    }
}
