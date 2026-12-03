<?php

namespace App\Services;

use App\Models\Order;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class OrderSearchService
{
    public function search(
        array $filters
    ): LengthAwarePaginator {
        $lot = $filters['lot'];

        return Order::query()
            ->whereBetween('purchase_date', [
                $filters['start_date'],
                $filters['end_date'],
            ])
            ->whereHas(
                'items.medication',
                function ($query) use ($lot) {
                    $query->where('lot_number', $lot);
                }
            )
            ->with([
                'customer',

                'items' => function ($query) use ($lot) {
                    $query->whereHas(
                        'medication',
                        function ($query) use ($lot) {
                            $query->where('lot_number', $lot);
                        }
                    )->with('medication');
                },
            ])
            ->orderByDesc('purchase_date')
            ->orderByDesc('id')
            ->paginate($filters['per_page'] ?? 10)
            ->withQueryString();
    }
}