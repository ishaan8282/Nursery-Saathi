<?php

namespace Tests\Feature\Api;

use App\Models\Nursery;
use App\Models\NurseryItem;
use App\Models\User;
use App\Services\NurseryItemImageStorage;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class NurseryItemImageTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_deleting_an_item_removes_its_stored_image_and_clears_image_fields(): void
    {
        Storage::fake('public');

        $nursery = Nursery::factory()->create();
        $manager = User::factory()->create(['nursery_id' => $nursery->id]);
        $imagePath = "nursery-items/{$nursery->id}/photo.jpg";
        Storage::disk('public')->put($imagePath, 'photo-bytes');
        $item = NurseryItem::factory()->create([
            'nursery_id' => $nursery->id,
            'image_path' => $imagePath,
        ]);

        $this->actingAs($manager, 'web')
            ->deleteJson("/api/items/{$item->id}")
            ->assertNoContent();

        Storage::disk('public')->assertMissing($imagePath);

        $deletedItem = NurseryItem::withTrashed()->findOrFail($item->id);
        $this->assertNotNull($deletedItem->deleted_at);
        $this->assertNull($deletedItem->image_path);
        $this->assertNull($deletedItem->image_public_id);
        $this->assertNull($deletedItem->image_url);
    }

    public function test_item_with_reserved_stock_cannot_be_deleted_and_its_image_is_kept(): void
    {
        Storage::fake('public');

        $nursery = Nursery::factory()->create();
        $manager = User::factory()->create(['nursery_id' => $nursery->id]);
        $imagePath = "nursery-items/{$nursery->id}/photo.jpg";
        Storage::disk('public')->put($imagePath, 'photo-bytes');
        $item = NurseryItem::factory()->create([
            'nursery_id' => $nursery->id,
            'reserved_stock' => 2,
            'image_path' => $imagePath,
        ]);

        $this->actingAs($manager, 'web')
            ->deleteJson("/api/items/{$item->id}")
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['item']);

        Storage::disk('public')->assertExists($imagePath);
        $this->assertModelExists(NurseryItem::findOrFail($item->id));
        $this->assertSame($imagePath, NurseryItem::findOrFail($item->id)->image_path);
    }

    public function test_cloudinary_upload_applies_the_resize_transformation_and_signs_it(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'api.cloudinary.com/*' => Http::response([
                'public_id' => 'nursery-items/1/test-id',
                'secure_url' => 'https://res.cloudinary.com/test-cloud/image/upload/nursery-items/1/test-id.jpg',
            ]),
        ]);
        $this->app->instance('env', 'production');
        config()->set('services.cloudinary.cloud_name', 'test-cloud');
        config()->set('services.cloudinary.api_key', 'test-key');
        config()->set('services.cloudinary.api_secret', 'test-secret');

        $result = app(NurseryItemImageStorage::class)->upload(UploadedFile::fake()->image('photo.jpg', 1200, 900), 1);

        $this->assertSame('nursery-items/1/test-id', $result['image_public_id']);
        $this->assertSame('https://res.cloudinary.com/test-cloud/image/upload/nursery-items/1/test-id.jpg', $result['image_url']);
        Http::assertSentCount(1);
        Http::assertSent(function (Request $request): bool {
            $fields = collect($request->data())
                ->filter(fn (mixed $part): bool => is_array($part) && isset($part['name'], $part['contents']))
                ->mapWithKeys(fn (array $part): array => [$part['name'] => $part['contents']]);

            $signedParameters = $fields->except(['api_key', 'file', 'signature'])
                ->sortKeys()
                ->map(fn (mixed $value, string $key): string => "{$key}=".(string) $value)
                ->implode('&');

            return $fields->get('transformation') === 'w_800,q_auto,f_auto'
                && $fields->get('folder') === 'nursery-items/1'
                && $fields->get('signature') === sha1($signedParameters.'test-secret');
        });
    }
}
