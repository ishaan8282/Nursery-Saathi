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
        Schema::create('booking_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('nursery_id')->constrained()->cascadeOnDelete();
            $table->foreignId('booking_id')->constrained()->cascadeOnDelete();
            $table->foreignId('nursery_item_id')->constrained()->restrictOnDelete();
            $table->string('item_description', 255);
            $table->unsignedInteger('quantity');
            $table->decimal('rate', 10, 2);
            $table->decimal('line_total', 12, 2);
            $table->timestamps();
            $table->unique(['booking_id', 'nursery_item_id']);
            $table->index(['nursery_id', 'nursery_item_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('booking_lines');
    }
};
