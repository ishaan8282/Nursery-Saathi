<?php

namespace Tests\Feature\Api;

use App\Models\Nursery;
use App\Models\NurseryItem;
use App\Models\NurseryVariety;
use App\Models\Scopes\NurseryScope;
use App\Models\Variety;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class PublicMarketplaceTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_marketplace_lists_active_items_sorted_by_lowest_price_with_seller_comparison(): void
    {
        $variety = Variety::factory()->create(['fruit_type' => 'apple', 'name' => 'Super Chief', 'is_active' => true]);

        $shimla = Nursery::factory()->create(['name' => 'Shimla Nursery', 'is_active' => true]);
        $manali = Nursery::factory()->create(['name' => 'Manali Nursery', 'is_active' => true]);
        $paused = Nursery::factory()->create(['name' => 'Paused Nursery', 'is_active' => false]);

        foreach ([$shimla, $manali, $paused] as $nursery) {
            NurseryVariety::withoutGlobalScope(NurseryScope::class)->create([
                'nursery_id' => $nursery->id,
                'variety_id' => $variety->id,
                'is_active' => true,
            ]);
        }

        NurseryItem::factory()->create([
            'nursery_id' => $shimla->id,
            'variety_id' => $variety->id,
            'type' => 'plant',
            'price' => 140,
            'stock' => 20,
            'is_active' => true,
        ]);
        NurseryItem::factory()->create([
            'nursery_id' => $manali->id,
            'variety_id' => $variety->id,
            'type' => 'plant',
            'price' => 115,
            'stock' => 15,
            'is_active' => true,
        ]);
        NurseryItem::factory()->create([
            'nursery_id' => $paused->id,
            'variety_id' => $variety->id,
            'type' => 'plant',
            'price' => 90,
            'stock' => 10,
            'is_active' => true,
        ]);

        $this->getJson('/api/public/marketplace?sort=price_asc')
            ->assertOk()
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('data.items.0.nursery.name', 'Manali Nursery')
            ->assertJsonPath('data.items.0.price', '115.00')
            ->assertJsonPath('data.items.0.comparison.sellers_count', 2)
            ->assertJsonPath('data.items.0.comparison.min_price', '115.00')
            ->assertJsonPath('data.items.1.nursery.name', 'Shimla Nursery');

        $this->getJson("/api/public/varieties/{$variety->id}/offers?type=plant")
            ->assertOk()
            ->assertJsonCount(2, 'data.offers')
            ->assertJsonPath('data.offers.0.nursery.name', 'Manali Nursery')
            ->assertJsonPath('data.offers.1.nursery.name', 'Shimla Nursery');
    }
}
