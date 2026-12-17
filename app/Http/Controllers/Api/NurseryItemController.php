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
use App\Services\NurseryItemImageStorage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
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
            $query->whereHas('variety', fn (Builder $varieties) => $varieties->whereRaw('LOWER(name) LIKE LOWER(?)', ['%'.$search.'%']));
        }

        return NurseryItemResource::collection($query->paginate($filters['per_page'] ?? 20));
    }

    public function store(StoreNurseryItemRequest $request, NurseryItemImageStorage $imageStorage): JsonResponse
    {
        $data = $request->validated();
        $nurseryId = $request->user()->nursery_id;
        $uploadedImage = $request->hasFile('image')
            ? $imageStorage->upload($request->file('image'), $nurseryId)
            : null;
        $oldImagePath = null;
        $oldImagePublicId = null;

        try {
            [$item, $oldImagePath, $oldImagePublicId, $created] = DB::transaction(function () use ($data, $nurseryId, $uploadedImage, &$oldImagePath, &$oldImagePublicId): array {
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
                    'image_path' => $uploadedImage['image_path'] ?? null,
                    'image_public_id' => $uploadedImage['image_public_id'] ?? null,
                    'image_url' => $uploadedImage['image_url'] ?? null,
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
                    $oldImagePublicId = $existingItem->image_public_id;

                    if ($uploadedImage === null) {
                        unset($attributes['image_path']);
                        unset($attributes['image_public_id']);
                        unset($attributes['image_url']);
                    }

                    $existingItem->restore();
                    $existingItem->update($attributes);

                    return [$existingItem, $oldImagePath, $oldImagePublicId, false];
                }

                return [NurseryItem::create($attributes), null, null, true];
            });
        } catch (Throwable $exception) {
            if ($uploadedImage !== null) {
                $imageStorage->delete($uploadedImage['image_public_id'], $uploadedImage['image_path']);
            }

            throw $exception;
        }

        if ($oldImagePath !== null || $oldImagePublicId !== null) {
            $imageStorage->delete($oldImagePublicId, $oldImagePath);
        }

        return (new NurseryItemResource($item->load('variety')))->response()->setStatusCode($created ? 201 : 200);
    }

    public function updateImage(UpdateNurseryItemImageRequest $request, NurseryItem $item, NurseryItemImageStorage $imageStorage): NurseryItemResource
    {
        $data = $request->validated();
        $uploadedImage = $request->hasFile('image')
            ? $imageStorage->upload($request->file('image'), (int) $request->user()->nursery_id)
            : null;
        $oldImagePath = null;
        $oldImagePublicId = null;

        try {
            [$item, $oldImagePath, $oldImagePublicId] = DB::transaction(function () use ($item, $data, $uploadedImage, &$oldImagePath, &$oldImagePublicId): array {
                $lockedItem = NurseryItem::query()->whereKey($item->id)->lockForUpdate()->firstOrFail();
                $oldImagePath = $lockedItem->image_path;
                $oldImagePublicId = $lockedItem->image_public_id;

                if ($data['remove_image'] ?? false) {
                    $lockedItem->image_path = null;
                    $lockedItem->image_public_id = null;
                    $lockedItem->image_url = null;
                } else {
                    $lockedItem->image_path = $uploadedImage['image_path'];
                    $lockedItem->image_public_id = $uploadedImage['image_public_id'];
                    $lockedItem->image_url = $uploadedImage['image_url'];
                }
                $lockedItem->save();

                return [$lockedItem, $oldImagePath, $oldImagePublicId];
            });
        } catch (Throwable $exception) {
            if ($uploadedImage !== null) {
                $imageStorage->delete($uploadedImage['image_public_id'], $uploadedImage['image_path']);
            }

            throw $exception;
        }

        $imageStorage->delete($oldImagePublicId, $oldImagePath);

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

    public function destroy(NurseryItem $item, NurseryItemImageStorage $imageStorage): Response
    {
        [$oldImagePath, $oldImagePublicId] = DB::transaction(function () use ($item): array {
            $lockedItem = NurseryItem::query()->whereKey($item->id)->lockForUpdate()->firstOrFail();

            if ($lockedItem->reserved_stock > 0) {
                throw ValidationException::withMessages(['item' => 'Confirmed booking mein reserved item delete nahi ho sakta.']);
            }

            $oldImagePath = $lockedItem->image_path;
            $oldImagePublicId = $lockedItem->image_public_id;

            $lockedItem->update([
                'image_path' => null,
                'image_public_id' => null,
                'image_url' => null,
            ]);
            $lockedItem->delete();

            return [$oldImagePath, $oldImagePublicId];
        });

        $imageStorage->delete($oldImagePublicId, $oldImagePath);

        return response()->noContent();
    }
}
