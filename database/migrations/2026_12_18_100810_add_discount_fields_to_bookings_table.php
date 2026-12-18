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
            $table->decimal('subtotal', 12, 2)->default(0.00)->after('delivery_fee');
            $table->decimal('discount_amount', 12, 2)->default(0.00)->after('subtotal');
            $table->string('discount_type', 30)->nullable()->after('discount_amount');
            $table->foreignId('coupon_id')->nullable()->after('discount_type')->constrained()->nullOnDelete();
            $table->string('coupon_code', 40)->nullable()->after('coupon_id');
            $table->string('guest_email', 255)->nullable()->after('shipping_address');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('coupon_id');
            $table->dropColumn([
                'subtotal',
                'discount_amount',
                'discount_type',
                'coupon_code',
                'guest_email',
            ]);
        });
    }
};
