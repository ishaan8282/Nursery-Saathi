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
            $table->string('gateway_order_id', 120)->nullable()->after('payment_status');
            $table->index(['nursery_id', 'gateway_order_id']);
            $table->index(['status', 'expires_at']);
        });

        Schema::table('booking_payments', function (Blueprint $table): void {
            $table->string('type', 20)->default('payment')->after('received_by_user_id');
            $table->string('status', 20)->default('captured')->after('type');
            $table->string('gateway', 30)->nullable()->after('method');
            $table->string('gateway_order_id', 120)->nullable()->after('gateway');
            $table->string('gateway_payment_id', 120)->nullable()->unique()->after('gateway_order_id');
            $table->string('gateway_refund_id', 120)->nullable()->unique()->after('gateway_payment_id');
            $table->json('gateway_payload')->nullable()->after('notes');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('booking_payments', function (Blueprint $table): void {
            $table->dropUnique(['gateway_payment_id']);
            $table->dropUnique(['gateway_refund_id']);
            $table->dropColumn([
                'type',
                'status',
                'gateway',
                'gateway_order_id',
                'gateway_payment_id',
                'gateway_refund_id',
                'gateway_payload',
            ]);
        });

        Schema::table('bookings', function (Blueprint $table): void {
            $table->dropIndex(['nursery_id', 'gateway_order_id']);
            $table->dropIndex(['status', 'expires_at']);
            $table->dropColumn('gateway_order_id');
        });
    }
};
