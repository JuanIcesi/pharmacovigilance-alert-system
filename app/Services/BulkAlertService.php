<?php

namespace App\Services;

use App\Mail\BulkMedicationSafetyAlert;
use App\Models\Alert;
use App\Models\Order;
use App\Models\OrderItem;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class BulkAlertService
{
    /**
     * @param  array<int, int>  $orderIds
     * @return array{
     *     requested_orders: int,
     *     affected_customers: int,
     *     emails_sent: int,
     *     orders_sent: int,
     *     results: array<int, array{
     *         customer_id: int,
     *         customer_name: string,
     *         recipient_email: string,
     *         order_ids: array<int, int>,
     *         skipped_orders: array<int, array{order_id: int, status: string}>,
     *         status: string
     *     }>
     * }
     */
    public function send(
        array $orderIds,
        string $lot,
        int $userId
    ): array {
        $orders = Order::query()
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
            ->whereIn('id', $orderIds)
            ->orderBy('id')
            ->get();

        $this->validateOrders($orders, $orderIds);

        $groups = $orders->groupBy('customer_id');
        $results = [];

        foreach ($groups as $customerOrders) {
            $customer = $customerOrders->first()->customer;
            $customerOrderIds = $customerOrders
                ->pluck('id')
                ->map(static fn (mixed $orderId): int => (int) $orderId)
                ->values()
                ->all();

            if (! filter_var(
                $customer->email,
                FILTER_VALIDATE_EMAIL
            )) {
                $results[] = [
                    'customer_id' => $customer->id,
                    'customer_name' => $customer->name,
                    'recipient_email' => $customer->email,
                    'order_ids' => $customerOrderIds,
                    'skipped_orders' => [],
                    'status' => 'invalid_recipient',
                ];

                continue;
            }

            try {
                $reservation = DB::transaction(
                    function () use (
                        $customerOrders,
                        $customerOrderIds,
                        $customer,
                        $lot,
                        $userId
                    ): array {
                        $existingAlerts = Alert::query()
                            ->whereIn('order_id', $customerOrderIds)
                            ->where('lot_number', $lot)
                            ->lockForUpdate()
                            ->get(['order_id', 'status']);

                        $existingAlertsByOrder = $existingAlerts
                            ->keyBy('order_id');

                        $skippedOrders = $existingAlerts
                            ->sortBy('order_id')
                            ->map(static function (Alert $alert): array {
                                return [
                                    'order_id' => $alert->order_id,
                                    'status' => $alert->status,
                                ];
                            })
                            ->values()
                            ->all();

                        $eligibleOrders = $customerOrders
                            ->reject(
                                static fn (Order $order): bool => $existingAlertsByOrder->has($order->id)
                            )
                            ->values();

                        $reservedAlertIds = [];

                        foreach ($eligibleOrders as $order) {
                            $alert = Alert::create([
                                'user_id' => $userId,
                                'customer_id' => $customer->id,
                                'order_id' => $order->id,
                                'lot_number' => $lot,
                                'recipient_email' => $customer->email,
                                'status' => Alert::STATUS_PENDING,
                                'sent_at' => null,
                            ]);

                            $reservedAlertIds[] = $alert->id;
                        }

                        return [
                            'alert_ids' => $reservedAlertIds,
                            'order_ids' => $eligibleOrders
                                ->pluck('id')
                                ->map(
                                    static fn (mixed $orderId): int => (int) $orderId
                                )
                                ->values()
                                ->all(),
                            'orders' => $eligibleOrders
                                ->map(
                                    fn (Order $order): array => $this->buildMailOrder($order)
                                )
                                ->values()
                                ->all(),
                            'skipped_orders' => $skippedOrders,
                        ];
                    }
                );
            } catch (UniqueConstraintViolationException $exception) {
                $results[] = [
                    'customer_id' => $customer->id,
                    'customer_name' => $customer->name,
                    'recipient_email' => $customer->email,
                    'order_ids' => $customerOrderIds,
                    'skipped_orders' => [],
                    'status' => 'conflict',
                ];

                continue;
            }

            if ($reservation['order_ids'] === []) {
                $results[] = [
                    'customer_id' => $customer->id,
                    'customer_name' => $customer->name,
                    'recipient_email' => $customer->email,
                    'order_ids' => [],
                    'skipped_orders' => $reservation['skipped_orders'],
                    'status' => 'skipped',
                ];

                continue;
            }

            try {
                $sentMessage = Mail::to($customer->email)->send(
                    new BulkMedicationSafetyAlert(
                        customerName: $customer->name,
                        lotNumber: $lot,
                        orders: $reservation['orders'],
                    )
                );

                if ($sentMessage === null) {
                    throw new RuntimeException(
                        'The mail transport did not confirm the send.'
                    );
                }

                Alert::query()
                    ->whereKey($reservation['alert_ids'])
                    ->update([
                        'status' => Alert::STATUS_SENT,
                        'sent_at' => now(),
                    ]);

                $status = 'sent';
            } catch (Throwable $exception) {
                report($exception);

                try {
                    Alert::query()
                        ->whereKey($reservation['alert_ids'])
                        ->update([
                            'status' => Alert::STATUS_UNCONFIRMED,
                            'sent_at' => null,
                        ]);
                } catch (Throwable $auditException) {
                    report($auditException);
                }

                $status = 'unconfirmed';
            }

            $results[] = [
                'customer_id' => $customer->id,
                'customer_name' => $customer->name,
                'recipient_email' => $customer->email,
                'order_ids' => $reservation['order_ids'],
                'skipped_orders' => $reservation['skipped_orders'],
                'status' => $status,
            ];
        }

        $sentResults = collect($results)
            ->where('status', 'sent');

        return [
            'requested_orders' => count($orderIds),
            'affected_customers' => $groups->count(),
            'emails_sent' => $sentResults->count(),
            'orders_sent' => $sentResults->sum(
                static fn (array $result): int => count($result['order_ids'])
            ),
            'results' => $results,
        ];
    }

    /**
     * @param  Collection<int, Order>  $orders
     * @param  array<int, int>  $orderIds
     */
    private function validateOrders(
        Collection $orders,
        array $orderIds
    ): void {
        if ($orders->count() !== count($orderIds)) {
            $missingOrderIds = array_values(array_diff(
                $orderIds,
                $orders->modelKeys()
            ));

            throw ValidationException::withMessages([
                'order_ids' => [
                    'The following orders do not exist: '
                    .implode(', ', $missingOrderIds).'.',
                ],
            ]);
        }

        $ordersWithoutLot = $orders
            ->filter(
                static fn (Order $order): bool => $order->items->isEmpty()
            )
            ->modelKeys();

        if ($ordersWithoutLot !== []) {
            throw ValidationException::withMessages([
                'lot' => [
                    'The following orders do not contain medications '
                    .'from this lot: '
                    .implode(', ', $ordersWithoutLot).'.',
                ],
            ]);
        }
    }

    /**
     * @return array{id: int, purchase_date: string, medications: array<int, array{name: string, lot_number: string, quantity: int}>}
     */
    private function buildMailOrder(Order $order): array
    {
        return [
            'id' => $order->id,
            'purchase_date' => $order->purchase_date->format('Y-m-d'),
            'medications' => $order->items
                ->map(static function (OrderItem $item): array {
                    return [
                        'name' => $item->medication->name,
                        'lot_number' => $item->medication->lot_number,
                        'quantity' => $item->quantity,
                    ];
                })
                ->values()
                ->all(),
        ];
    }
}
