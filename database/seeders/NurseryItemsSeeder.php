<?php

namespace Database\Seeders;

use App\Models\Nursery;
use App\Models\NurseryItem;
use App\Models\Variety;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class NurseryItemsSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        if (! app()->environment('local') || ! config('app.demo_seed_enabled')) {
            return;
        }

        $priceBases = [
            'apple' => ['young_plant' => 120, 'mature_plant' => 220, 'budwood' => 18],
            'persimmon' => ['young_plant' => 260, 'mature_plant' => 380, 'budwood' => 24],
            'plum' => ['young_plant' => 180, 'mature_plant' => 270, 'budwood' => 16],
            'apricot' => ['young_plant' => 210, 'mature_plant' => 330, 'budwood' => 20],
            'pear' => ['young_plant' => 180, 'mature_plant' => 280, 'budwood' => 15],
            'cherry' => ['young_plant' => 250, 'mature_plant' => 400, 'budwood' => 25],
        ];
        $availableMonths = [
            'apple' => [1, 2, 3, 4],
            'persimmon' => [2, 3, 4],
            'plum' => [1, 2, 3],
            'apricot' => [1, 2, 3],
            'pear' => [1, 2, 3],
            'cherry' => [12, 1, 2],
        ];
        $varieties = Variety::query()->orderBy('id')->get();
        $nurseries = Nursery::query()
            ->where(fn (Builder $query): Builder => $query->where('slug', 'like', 'demo-%')->orWhere('slug', 'pal-brothers-nursery'))
            ->orderBy('id')
            ->get();
        $timestamp = now();
        $rows = [];
        $nurseryVarietyRows = [];

        foreach ($nurseries as $nurseryIndex => $nursery) {
            foreach ($varieties as $variety) {
                $nurseryVarietyRows[$nursery->id.'-'.$variety->id] = [
                    'nursery_id' => $nursery->id,
                    'variety_id' => $variety->id,
                    'is_active' => true,
                    'created_at' => $timestamp,
                    'updated_at' => $timestamp,
                ];
                $fruitType = $variety->fruit_type;
                $prices = $priceBases[$fruitType] ?? $priceBases['apple'];
                $varietyPrice = ($variety->id % 5) * 4;
                $variants = [
                    [
                        'type' => 'plant',
                        'age_from' => 1,
                        'age_to' => 1,
                        'price' => $prices['young_plant'] + $varietyPrice,
                        'stock' => 25 + (($nurseryIndex * 11 + $variety->id * 7) % 46),
                        'pieces_per_bundle' => null,
                        'available_months' => null,
                    ],
                    [
                        'type' => 'plant',
                        'age_from' => 2,
                        'age_to' => 3,
                        'price' => $prices['mature_plant'] + $varietyPrice,
                        'stock' => 15 + (($nurseryIndex * 7 + $variety->id * 5) % 31),
                        'pieces_per_bundle' => null,
                        'available_months' => null,
                    ],
                    [
                        'type' => 'budwood',
                        'age_from' => null,
                        'age_to' => null,
                        'price' => $prices['budwood'] + ($varietyPrice / 10),
                        'stock' => 80 + (($nurseryIndex * 13 + $variety->id * 9) % 121),
                        'pieces_per_bundle' => 10,
                        'available_months' => $availableMonths[$fruitType] ?? [1, 2, 3],
                    ],
                ];

                foreach ($variants as $variant) {
                    $rows[] = [
                        'nursery_id' => $nursery->id,
                        'variety_id' => $variety->id,
                        'type' => $variant['type'],
                        'age_from' => $variant['age_from'],
                        'age_to' => $variant['age_to'],
                        'variant_key' => NurseryItem::variantKeyFor($variant['type'], $variant['age_from'], $variant['age_to']),
                        'price' => number_format(($variant['price'] + ($nurseryIndex * 5)), 2, '.', ''),
                        'stock' => $variant['stock'],
                        'pieces_per_bundle' => $variant['pieces_per_bundle'],
                        'available_months' => $variant['available_months'] === null ? null : json_encode($variant['available_months']),
                        'is_active' => true,
                        'created_at' => $timestamp,
                        'updated_at' => $timestamp,
                        'deleted_at' => null,
                    ];
                }
            }
        }

        foreach (array_chunk($rows, 500) as $batch) {
            DB::table('nursery_items')->upsert(
                $batch,
                ['nursery_id', 'variety_id', 'variant_key'],
                [
                    'type',
                    'age_from',
                    'age_to',
                    'price',
                    'stock',
                    'pieces_per_bundle',
                    'available_months',
                    'is_active',
                    'updated_at',
                    'deleted_at',
                ],
            );
        }

        foreach (array_chunk(array_values($nurseryVarietyRows), 500) as $batch) {
            DB::table('nursery_varieties')->insertOrIgnore($batch);
        }

        $this->command?->info('Seeded '.count($rows).' stock variants across '.$nurseries->count().' nurseries.');
    }
}
