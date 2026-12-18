<?php

namespace App\Console\Commands;

use App\Models\Booking;
use App\Models\BookingLine;
use App\Models\NurseryItem;
use App\Models\Scopes\NurseryScope;
use App\Services\CheckoutDiscountService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ExpireUnpaidOrders extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'orders:expire-unpaid';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Cancel expired unpaid online orders and release reserved stock';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $expiredCount = 0;

        $expiredIds = Booking::withoutGlobalScope(NurseryScope::class)
            ->where('status', 'pending_payment')
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', now())
            ->orderBy('id')
            ->pluck('id');

        foreach ($expiredIds as $bookingId) {
            $cancelled = DB::transaction(function () use ($bookingId): bool {
                $booking = Booking::withoutGlobalScope(NurseryScope::class)
                    ->whereKey($bookingId)
                    ->lockForUpdate()
                    ->first();

                if (! $booking instanceof Booking || $booking->status !== 'pending_payment') {
                    return false;
                }

                if ($booking->expires_at === null || $booking->expires_at->isFuture()) {
                    return false;
                }

                $lines = BookingLine::withoutGlobalScope(NurseryScope::class)
                    ->where('booking_id', $booking->id)
                    ->orderBy('nursery_item_id')
                    ->get();

                foreach ($lines as $line) {
                    $item = NurseryItem::withoutGlobalScope(NurseryScope::class)
                        ->whereKey($line->nursery_item_id)
                        ->lockForUpdate()
                        ->first();

                    if ($item instanceof NurseryItem) {
                        $item->reserved_stock = max(0, $item->reserved_stock - $line->quantity);
                        $item->save();
                    }
                }

                app(CheckoutDiscountService::class)->releaseBookingCoupon($booking);

                $booking->update([
                    'status' => 'cancelled',
                    'payment_status' => 'failed',
                ]);

                return true;
            });

            if ($cancelled) {
                $expiredCount++;
            }
        }

        $this->info("Expired {$expiredCount} unpaid order(s).");

        return self::SUCCESS;
    }
}
