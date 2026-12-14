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
        Schema::create('bookings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('nursery_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->date('booking_date');
            $table->text('requirement_notes')->nullable();
            $table->date('expected_delivery_date')->nullable();
            $table->dateTime('delivered_at')->nullable();
            $table->string('status', 20)->default('new');
            $table->decimal('total', 12, 2)->default(0);
            $table->timestamps();
            $table->softDeletes();
            $table->index(['nursery_id', 'status', 'booking_date']);
            $table->index(['nursery_id', 'delivered_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('bookings');
    }
};
