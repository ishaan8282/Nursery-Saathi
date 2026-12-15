<?php

namespace App\Http\Requests\Items;

use App\Models\NurseryItem;
use App\Models\Scopes\NurseryScope;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreNurseryItemRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'variety_id' => [
                'required',
                'integer',
                Rule::exists('varieties', 'id')->where(fn (QueryBuilder $query): QueryBuilder => $query->where('is_active', true)->whereNull('deleted_at')),
            ],
            'type' => ['required', Rule::in(['plant', 'budwood'])],
            'age_from' => ['required_if:type,plant', 'nullable', 'integer', 'min:1', 'max:120', 'prohibited_if:type,budwood'],
            'age_to' => ['nullable', 'integer', 'min:1', 'max:120', 'prohibited_if:type,budwood'],
            'price' => ['required', 'numeric', 'min:0.01', 'max:99999999.99'],
            'stock' => ['required', 'integer', 'min:0', 'max:1000000000'],
            'pieces_per_bundle' => ['nullable', 'integer', 'min:1', 'max:10000', 'prohibited_if:type,plant'],
            'available_months' => ['nullable', 'array', 'max:12', 'prohibited_if:type,plant'],
            'available_months.*' => ['integer', 'between:1,12', 'distinct'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048', 'dimensions:max_width=2400,max_height=2400'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->hasAny(['variety_id', 'type', 'age_from', 'age_to', 'price', 'stock', 'pieces_per_bundle', 'available_months'])) {
                return;
            }

            $nurseryId = (int) $this->user()?->nursery_id;
            $varietyId = $this->integer('variety_id');
            $type = $this->string('type')->toString();
            $ageFrom = $type === 'plant' ? $this->integer('age_from') : null;
            $ageTo = $type === 'plant' ? ($this->filled('age_to') ? $this->integer('age_to') : $ageFrom) : null;

            if ($type === 'plant' && $ageTo < $ageFrom) {
                $validator->errors()->add('age_to', 'Last plant age must be same or higher than the first age.');

                return;
            }

            $variantKey = NurseryItem::variantKeyFor($type, $ageFrom, $ageTo);
            $items = NurseryItem::withoutGlobalScope(NurseryScope::class)
                ->withTrashed()
                ->where('nursery_id', $nurseryId)
                ->where('variety_id', $varietyId);

            $existingItem = (clone $items)->where('variant_key', $variantKey)->first();

            if ($existingItem && ! $existingItem->trashed()) {
                $validator->errors()->add('variety_id', 'This plant age or budwood item already exists. Edit the existing item instead.');

                return;
            }

            if ($type === 'plant' && NurseryItem::withoutGlobalScope(NurseryScope::class)
                ->where('nursery_id', $nurseryId)
                ->where('variety_id', $varietyId)
                ->where('type', 'plant')
                ->where('is_active', true)
                ->where('age_from', '<=', $ageTo)
                ->where('age_to', '>=', $ageFrom)
                ->exists()) {
                $validator->errors()->add('age_from', 'This age overlaps an existing active age range for this variety.');
            }
        }];
    }
}
