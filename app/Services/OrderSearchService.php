<?php

namespace App\Services;

use App\Models\Order;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;

class OrderSearchService
{
    /**
     * Build the shared query for medication lot searches and CSV exports.
     *
     * Use relationship filtering to return each matching order only once.
     * Eager load the customer and affected items to avoid unnecessary queries
     * and exclude medications that do not belong to the requested lot.
     *
     * Apply deterministic ordering to keep paginated results consistent.
     *
     * @param  array{lot: string, start_date: string, end_date: string, page?: int, per_page?: int}  $filters
     * @return Builder<Order>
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
     * Return paginated search results while preserving the applied filters
     * in the generated pagination links.
     *
     * @param  array{lot: string, start_date: string, end_date: string, page?: int, per_page?: int}  $filters
     * @return LengthAwarePaginator<int, Order>
     */
    public function search(
        array $filters
    ): LengthAwarePaginator {
        return $this->query($filters)
            ->paginate($filters['per_page'] ?? 10)
            ->withQueryString();
    }
}
