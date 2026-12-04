<?php

namespace App\Services;

use App\Mail\BulkMedicationSafetyAlert;
use App\Models\Alert;
use App\Models\Customer;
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
        $orders = $this->loadOrders($orderIds, $lot);
        $this->validateOrders($orders, $orderIds);

        $customerGroups = $orders->groupBy('customer_id');
        $results = [];

        foreach ($customerGroups as $customerOrders) {
            $results[] = $this->processCustomerOrders(
                $customerOrders,
                $lot,
                $userId,
            );
        }

        return $this->buildSummary(
            $orderIds,
            $customerGroups->count(),
            $results,
        );
    }

    /**
     * @param  array<int, int>  $orderIds
     * @return Collection<int, Order>
     */
    private function loadOrders(array $orderIds, string $lot): Collection
    {
        return Order::query()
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
    }

    /**
     * @param  Collection<int, Order>  $customerOrders
     * @return array{
     *     customer_id: int,
     *     customer_name: string,
     *     recipient_email: string,
     *     order_ids: array<int, int>,
     *     skipped_orders: array<int, array{order_id: int, status: string}>,
     *     status: string
     * }
     */
    private function processCustomerOrders(
        Collection $customerOrders,
        string $lot,
        int $userId,
    ): array {
        /** @var Order $firstOrder */
        $firstOrder = $customerOrders->first();
        $customer = $firstOrder->customer;
        $customerOrderIds = $this->orderIds($customerOrders);

        if (! filter_var($customer->email, FILTER_VALIDATE_EMAIL)) {
            return $this->buildCustomerResult(
                $customer,
                $customerOrderIds,
                [],
                'invalid_recipient',
            );
        }

        try {
            $reservation = $this->reserveAlerts(
                $customerOrders,
                $customerOrderIds,
                $customer,
                $lot,
                $userId,
            );
        } catch (UniqueConstraintViolationException $exception) {
            return $this->buildCustomerResult(
                $customer,
                $customerOrderIds,
                [],
                'conflict',
            );
        }

        if ($reservation['order_ids'] === []) {
            return $this->buildCustomerResult(
                $customer,
                [],
                $reservation['skipped_orders'],
                'skipped',
            );
        }

        $status = $this->sendReservedAlerts(
            $customer,
            $lot,
            $reservation,
        );

        return $this->buildCustomerResult(
            $customer,
            $reservation['order_ids'],
            $reservation['skipped_orders'],
            $status,
        );
    }

    /**
     * @param  Collection<int, Order>  $orders
     * @return array<int, int>
     */
    private function orderIds(Collection $orders): array
    {
        return $orders
            ->pluck('id')
            ->map(static fn (mixed $orderId): int => (int) $orderId)
            ->values()
            ->all();
    }

    /**
     * The reservation transaction is committed before this method returns, so
     * the caller can interact with the mail transport outside the transaction.
     *
     * @param  Collection<int, Order>  $customerOrders
     * @param  array<int, int>  $customerOrderIds
     * @return array{
     *     alert_ids: array<int, int>,
     *     order_ids: array<int, int>,
     *     orders: array<int, array{id: int, purchase_date: string, medications: array<int, array{name: string, lot_number: string, quantity: int}>}>,
     *     skipped_orders: array<int, array{order_id: int, status: string}>
     * }
     */
    private function reserveAlerts(
        Collection $customerOrders,
        array $customerOrderIds,
        Customer $customer,
        string $lot,
        int $userId,
    ): array {
        return DB::transaction(
            fn (): array => $this->createReservation(
                $customerOrders,
                $customerOrderIds,
                $customer,
                $lot,
                $userId,
            )
        );
    }

    /**
     * @param  Collection<int, Order>  $customerOrders
     * @param  array<int, int>  $customerOrderIds
     * @return array{
     *     alert_ids: array<int, int>,
     *     order_ids: array<int, int>,
     *     orders: array<int, array{id: int, purchase_date: string, medications: array<int, array{name: string, lot_number: string, quantity: int}>}>,
     *     skipped_orders: array<int, array{order_id: int, status: string}>
     * }
     */
    private function createReservation(
        Collection $customerOrders,
        array $customerOrderIds,
        Customer $customer,
        string $lot,
        int $userId,
    ): array {
        $existingAlerts = Alert::query()
            ->whereIn('order_id', $customerOrderIds)
            ->where('lot_number', $lot)
            ->lockForUpdate()
            ->get(['order_id', 'status']);

        $existingAlertsByOrder = $existingAlerts->keyBy('order_id');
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
            'order_ids' => $this->orderIds($eligibleOrders),
            'orders' => $eligibleOrders
                ->map(
                    fn (Order $order): array => $this->buildMailOrder($order)
                )
                ->values()
                ->all(),
            'skipped_orders' => $skippedOrders,
        ];
    }

    /**
     * @param  array{
     *     alert_ids: array<int, int>,
     *     order_ids: array<int, int>,
     *     orders: array<int, array{id: int, purchase_date: string, medications: array<int, array{name: string, lot_number: string, quantity: int}>}>,
     *     skipped_orders: array<int, array{order_id: int, status: string}>
     * }  $reservation
     */
    private function sendReservedAlerts(
        Customer $customer,
        string $lot,
        array $reservation,
    ): string {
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

            return 'sent';
        } catch (Throwable $exception) {
            report($exception);
            $this->markAlertsUnconfirmed($reservation['alert_ids']);

            return 'unconfirmed';
        }
    }

    /**
     * @param  array<int, int>  $alertIds
     */
    private function markAlertsUnconfirmed(array $alertIds): void
    {
        try {
            Alert::query()
                ->whereKey($alertIds)
                ->update([
                    'status' => Alert::STATUS_UNCONFIRMED,
                    'sent_at' => null,
                ]);
        } catch (Throwable $auditException) {
            report($auditException);
        }
    }

    /**
     * @param  array<int, int>  $orderIds
     * @param  array<int, array{
     *     customer_id: int,
     *     customer_name: string,
     *     recipient_email: string,
     *     order_ids: array<int, int>,
     *     skipped_orders: array<int, array{order_id: int, status: string}>,
     *     status: string
     * }>  $results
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
    private function buildSummary(
        array $orderIds,
        int $affectedCustomers,
        array $results,
    ): array {
        $sentResults = collect($results)->where('status', 'sent');

        return [
            'requested_orders' => count($orderIds),
            'affected_customers' => $affectedCustomers,
            'emails_sent' => $sentResults->count(),
            'orders_sent' => $sentResults->sum(
                static fn (array $result): int => count($result['order_ids'])
            ),
            'results' => $results,
        ];
    }

    /**
     * @param  array<int, int>  $orderIds
     * @param  array<int, array{order_id: int, status: string}>  $skippedOrders
     * @return array{
     *     customer_id: int,
     *     customer_name: string,
     *     recipient_email: string,
     *     order_ids: array<int, int>,
     *     skipped_orders: array<int, array{order_id: int, status: string}>,
     *     status: string
     * }
     */
    private function buildCustomerResult(
        Customer $customer,
        array $orderIds,
        array $skippedOrders,
        string $status,
    ): array {
        return [
            'customer_id' => $customer->id,
            'customer_name' => $customer->name,
            'recipient_email' => $customer->email,
            'order_ids' => $orderIds,
            'skipped_orders' => $skippedOrders,
            'status' => $status,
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
