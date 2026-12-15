<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Items\ListNurseryItemsRequest;
use App\Http\Requests\Items\StoreNurseryItemRequest;
use App\Http\Requests\Items\UpdateNurseryItemImageRequest;
use App\Http\Requests\Items\UpdateNurseryItemRequest;
use App\Http\Resources\NurseryItemResource;
use App\Models\NurseryItem;
use App\Models\NurseryVariety;
use App\Models\Scopes\NurseryScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class NurseryItemController extends Controller
{
    public function index(ListNurseryItemsRequest $request): AnonymousResourceCollection
    {
        $filters = $request->validated();
        $query = NurseryItem::query()
            ->with(['variety:id,fruit_type,name,is_active'])
            ->orderBy('type')
            ->orderBy('variety_id')
            ->orderBy('age_from')
            ->orderBy('id');

        foreach (['type', 'is_active'] as $filter) {
            if (array_key_exists($filter, $filters)) {
                $query->where($filter, $filters[$filter]);
            }
        }

        if (! empty($filters['fruit_type'])) {
            $query->whereHas('variety', fn (Builder $varieties) => $varieties->where('fruit_type', $filters['fruit_type']));
        }

        if (! empty($filters['search'])) {
            $search = $filters['search'];
            $query->whereHas('variety', fn (Builder $varieties) => $varieties->where('name', 'like', '%'.$search.'%'));
        }

        return NurseryItemResource::collection($query->paginate($filters['per_page'] ?? 20));
    }

    public function store(StoreNurseryItemRequest $request): JsonResponse
    {
        $data = $request->validated();
        $nurseryId = $request->user()->nursery_id;
        $imagePath = null;

        if ($request->hasFile('image')) {
            $imagePath = $request->file('image')->storePublicly('nursery-items/'.$nurseryId, 'public');

            if ($imagePath === false) {
                throw new RuntimeException('Nursery item image could not be saved.');
            }
        }

        try {
            [$item, $oldImagePath, $created] = DB::transaction(function () use ($data, $nurseryId, $imagePath): array {
                $attributes = [
                    'nursery_id' => $nurseryId,
                    'variety_id' => $data['variety_id'],
                    'type' => $data['type'],
                    'age_from' => $data['age_from'] ?? null,
                    'age_to' => $data['age_to'] ?? null,
                    'price' => $data['price'],
                    'stock' => $data['stock'],
                    'pieces_per_bundle' => $data['pieces_per_bundle'] ?? null,
                    'available_months' => $data['available_months'] ?? null,
                    'image_path' => $imagePath,
                    'is_active' => true,
                ];
                $variantKey = NurseryItem::variantKeyFor($data['type'], $data['age_from'] ?? null, $data['age_to'] ?? null);

                NurseryVariety::firstOrCreate(
                    ['nursery_id' => $nurseryId, 'variety_id' => $data['variety_id']],
                    ['is_active' => true],
                );
                $existingItem = NurseryItem::withoutGlobalScope(NurseryScope::class)
                    ->withTrashed()
                    ->where('nursery_id', $nurseryId)
                    ->where('variety_id', $data['variety_id'])
                    ->where('variant_key', $variantKey)
                    ->first();

                if ($existingItem?->trashed()) {
                    $oldImagePath = $existingItem->image_path;

                    if ($imagePath === null) {
                        unset($attributes['image_path']);
                    }

                    $existingItem->restore();
                    $existingItem->update($attributes);

                    return [$existingItem, $oldImagePath, false];
                }

                return [NurseryItem::create($attributes), null, true];
            });
        } catch (Throwable $exception) {
            if ($imagePath !== null) {
                Storage::disk('public')->delete($imagePath);
            }

            throw $exception;
        }

        if ($oldImagePath !== null && $oldImagePath !== $imagePath) {
            Storage::disk('public')->delete($oldImagePath);
        }

        return (new NurseryItemResource($item->load('variety')))->response()->setStatusCode($created ? 201 : 200);
    }

    public function updateImage(UpdateNurseryItemImageRequest $request, NurseryItem $item): NurseryItemResource
    {
        $data = $request->validated();
        $newImagePath = null;

        if ($request->hasFile('image')) {
            $newImagePath = $request->file('image')->storePublicly('nursery-items/'.$request->user()->nursery_id, 'public');

            if ($newImagePath === false) {
                throw new RuntimeException('Nursery item image could not be saved.');
            }
        }

        try {
            [$item, $oldImagePath] = DB::transaction(function () use ($item, $data, $newImagePath): array {
                $lockedItem = NurseryItem::query()->whereKey($item->id)->lockForUpdate()->firstOrFail();
                $oldImagePath = $lockedItem->image_path;
                $lockedItem->image_path = ($data['remove_image'] ?? false) ? null : $newImagePath;
                $lockedItem->save();

                return [$lockedItem, $oldImagePath];
            });
        } catch (Throwable $exception) {
            if ($newImagePath !== null) {
                Storage::disk('public')->delete($newImagePath);
            }

            throw $exception;
        }

        if ($oldImagePath !== null && $oldImagePath !== $newImagePath) {
            Storage::disk('public')->delete($oldImagePath);
        }

        return new NurseryItemResource($item->load('variety'));
    }

    public function update(UpdateNurseryItemRequest $request, NurseryItem $item): NurseryItemResource
    {
        $item = DB::transaction(function () use ($request, $item): NurseryItem {
            $lockedItem = NurseryItem::query()->whereKey($item->id)->lockForUpdate()->firstOrFail();
            $data = $request->validated();

            if (isset($data['stock']) && $data['stock'] < $lockedItem->reserved_stock) {
                throw ValidationException::withMessages(['stock' => 'Stock reserved bookings se kam nahi ho sakta.']);
            }

            $lockedItem->update($data);

            return $lockedItem;
        });

        return new NurseryItemResource($item->load('variety'));
    }

    public function destroy(NurseryItem $item): Response
    {
        DB::transaction(function () use ($item): void {
            $lockedItem = NurseryItem::query()->whereKey($item->id)->lockForUpdate()->firstOrFail();

            if ($lockedItem->reserved_stock > 0) {
                throw ValidationException::withMessages(['item' => 'Confirmed booking mein reserved item delete nahi ho sakta.']);
            }

            $lockedItem->delete();
        });

        return response()->noContent();
    }
}
