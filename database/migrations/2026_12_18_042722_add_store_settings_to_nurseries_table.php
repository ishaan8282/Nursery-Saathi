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
        Schema::table('nurseries', function (Blueprint $table): void {
            $table->boolean('online_orders_enabled')->default(true)->after('is_active');
            $table->boolean('cod_enabled')->default(true)->after('online_orders_enabled');
            $table->boolean('pickup_enabled')->default(true)->after('cod_enabled');
            $table->boolean('delivery_enabled')->default(true)->after('pickup_enabled');
            $table->decimal('delivery_fee', 10, 2)->default(0)->after('delivery_enabled');
            $table->boolean('razorpay_enabled')->default(false)->after('delivery_fee');
            $table->string('razorpay_key_id', 120)->nullable()->after('razorpay_enabled');
            $table->text('razorpay_key_secret')->nullable()->after('razorpay_key_id');
            $table->text('razorpay_webhook_secret')->nullable()->after('razorpay_key_secret');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('nurseries', function (Blueprint $table): void {
            $table->dropColumn([
                'online_orders_enabled',
                'cod_enabled',
                'pickup_enabled',
                'delivery_enabled',
                'delivery_fee',
                'razorpay_enabled',
                'razorpay_key_id',
                'razorpay_key_secret',
                'razorpay_webhook_secret',
            ]);
        });
    }
};
