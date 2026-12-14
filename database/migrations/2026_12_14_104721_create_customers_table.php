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
        Schema::create('customers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('nursery_id')->constrained()->cascadeOnDelete();
            $table->string('name', 255);
            $table->string('phone', 30);
            $table->string('village_city', 150)->nullable();
            $table->text('address')->nullable();
            $table->text('notes')->nullable();
            $table->text('aadhaar')->nullable();
            $table->char('aadhaar_hash', 64)->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['nursery_id', 'phone']);
            $table->unique(['nursery_id', 'aadhaar_hash']);
            $table->index(['nursery_id', 'name']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('customers');
    }
};
