<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table): void {
            $table->string('order_number', 40)->nullable()->after('id');
            $table->string('source', 20)->default('manual')->after('status');
            $table->string('fulfillment_type', 20)->nullable()->after('source');
            $table->decimal('delivery_fee', 10, 2)->default(0)->after('fulfillment_type');
            $table->text('shipping_address')->nullable()->after('delivery_fee');
            $table->string('payment_method', 20)->nullable()->after('shipping_address');
            $table->string('payment_status', 30)->default('unpaid')->after('payment_method');
            $table->timestamp('expires_at')->nullable()->after('payment_status');

            $table->unique(['nursery_id', 'order_number']);
            $table->index(['nursery_id', 'source', 'booking_date']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table): void {
            $table->dropUnique(['nursery_id', 'order_number']);
            $table->dropIndex(['nursery_id', 'source', 'booking_date']);
            $table->dropColumn([
                'order_number',
                'source',
                'fulfillment_type',
                'delivery_fee',
                'shipping_address',
                'payment_method',
                'payment_status',
                'expires_at',
            ]);
        });
    }
};
