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
            $table->boolean('welcome_discount_enabled')->default(false)->after('razorpay_webhook_secret');
            $table->decimal('welcome_discount_percent', 5, 2)->default(10.00)->after('welcome_discount_enabled');
            $table->decimal('welcome_discount_max_amount', 10, 2)->nullable()->default(200.00)->after('welcome_discount_percent');
            $table->decimal('welcome_discount_min_order', 10, 2)->default(0.00)->after('welcome_discount_max_amount');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('nurseries', function (Blueprint $table): void {
            $table->dropColumn([
                'welcome_discount_enabled',
                'welcome_discount_percent',
                'welcome_discount_max_amount',
                'welcome_discount_min_order',
            ]);
        });
    }
};
