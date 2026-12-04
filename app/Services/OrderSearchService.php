<?php

namespace App\Services;

use App\Models\Order;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;

class OrderSearchService
{
    /**
     * @param  array{lot: string, start_date: string, end_date: string, page?: int, per_page?: int}  $filters
     */
    public function query(array $filters): Builder
    {
        $lot = $filters['lot'];

        return Order::query()
            ->whereBetween('purchase_date', [
                $filters['start_date'],
                $filters['end_date'],
            ])
            ->whereHas(
                'items.medication',
                function (Builder $query) use ($lot): void {
                    $query->where('lot_number', $lot);
                }
            )
            ->with([
                'customer',

                'items' => function (HasMany $query) use ($lot): void {
                    $query->whereHas(
                        'medication',
                        function (Builder $query) use ($lot): void {
                            $query->where('lot_number', $lot);
                        }
                    )->with('medication');
                },
            ])
            ->orderByDesc('purchase_date')
            ->orderByDesc('id');
    }

    /**
     * @param  array{lot: string, start_date: string, end_date: string, page?: int, per_page?: int}  $filters
     */
    public function search(
        array $filters
    ): LengthAwarePaginator {
        return $this->query($filters)
            ->paginate($filters['per_page'] ?? 10)
            ->withQueryString();
    }
}
