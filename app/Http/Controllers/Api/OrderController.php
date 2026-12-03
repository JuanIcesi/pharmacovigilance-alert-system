<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\MedicationSearchRequest;
use App\Http\Resources\OrderDetailResource;
use App\Http\Resources\OrderSearchResource;
use App\Models\Order;
use App\Services\OrderSearchService;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class OrderController extends Controller
{
    public function __construct(
        private readonly OrderSearchService $orderSearchService
    ) {}

    public function index(
        MedicationSearchRequest $request
    ): AnonymousResourceCollection {
        $filters = $request->validated();

        $orders = $this->orderSearchService->search(
            $filters
        );

        return OrderSearchResource::collection($orders)
            ->additional([
                'filters' => [
                    'lot' => $filters['lot'],
                    'start_date' => $filters['start_date'],
                    'end_date' => $filters['end_date'],
                ],
            ]);
    }

    public function show(Order $order): OrderDetailResource
    {
        $order->load([
            'customer',
            'items.medication',
        ]);

        return new OrderDetailResource($order);
    }
}