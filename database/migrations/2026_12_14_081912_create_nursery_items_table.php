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
        Schema::create('nursery_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('nursery_id')->constrained()->restrictOnDelete();
            $table->foreignId('variety_id')->constrained()->restrictOnDelete();
            $table->string('type', 20);
            $table->unsignedSmallInteger('age_from')->nullable();
            $table->unsignedSmallInteger('age_to')->nullable();
            $table->string('variant_key', 30);
            $table->decimal('price', 10, 2);
            $table->unsignedInteger('stock')->default(0);
            $table->unsignedSmallInteger('pieces_per_bundle')->nullable();
            $table->json('available_months')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['nursery_id', 'variety_id', 'variant_key']);
            $table->index(['nursery_id', 'is_active']);
            $table->index(['nursery_id', 'type', 'is_active']);
            $table->index(['variety_id', 'type']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('nursery_items');
    }
};
