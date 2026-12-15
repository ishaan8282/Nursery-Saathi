<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('nursery_varieties', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('nursery_id')->constrained()->cascadeOnDelete();
            $table->foreignId('variety_id')->constrained()->cascadeOnDelete();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['nursery_id', 'variety_id']);
            $table->index(['nursery_id', 'is_active']);
        });

        DB::table('nursery_items')
            ->select('nursery_id', 'variety_id')
            ->selectRaw('COUNT(CASE WHEN is_active THEN 1 END) > 0 as is_active')
            ->whereNull('deleted_at')
            ->groupBy('nursery_id', 'variety_id')
            ->orderBy('nursery_id')
            ->orderBy('variety_id')
            ->chunk(500, function ($nurseryVarieties): void {
                $timestamp = now();
                $rows = $nurseryVarieties->map(fn (object $nurseryVariety): array => [
                    'nursery_id' => $nurseryVariety->nursery_id,
                    'variety_id' => $nurseryVariety->variety_id,
                    'is_active' => (bool) $nurseryVariety->is_active,
                    'created_at' => $timestamp,
                    'updated_at' => $timestamp,
                ])->all();

                DB::table('nursery_varieties')->insertOrIgnore($rows);
            });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('nursery_varieties');
    }
};
