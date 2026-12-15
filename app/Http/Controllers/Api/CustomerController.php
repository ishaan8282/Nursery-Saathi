<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Customers\ListCustomersRequest;
use App\Http\Requests\Customers\StoreCustomerRequest;
use App\Http\Resources\CustomerResource;
use App\Models\Customer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class CustomerController extends Controller
{
    public function index(ListCustomersRequest $request): AnonymousResourceCollection
    {
        $filters = $request->validated();
        $query = Customer::query()->withCount('bookings')->orderBy('name')->orderBy('id');

        if (! empty($filters['search'])) {
            $search = trim($filters['search']);

            if ($search !== '') {
                $query->where(fn (Builder $customers): Builder => $customers
                    ->whereRaw('LOWER(name) LIKE LOWER(?)', ['%'.$search.'%'])
                    ->orWhere('phone', 'like', '%'.$search.'%'));
            }
        }

        return CustomerResource::collection($query->paginate($filters['per_page'] ?? 20));
    }

    public function store(StoreCustomerRequest $request): JsonResponse
    {
        $customer = Customer::create([
            ...$request->validated(),
            'nursery_id' => $request->user()->nursery_id,
        ]);

        return (new CustomerResource($customer))->response()->setStatusCode(201);
    }

    public function show(Customer $customer): CustomerResource
    {
        $customer->loadCount('bookings')->load(['bookings' => fn (HasMany $bookings): HasMany => $bookings
            ->withSum('payments', 'amount')
            ->with('lines')
            ->latest('booking_date')
            ->limit(20)]);

        return new CustomerResource($customer);
    }
}
