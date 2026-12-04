<?php

namespace App\Services;

use App\Mail\MedicationSafetyAlert;
use App\Models\Alert;
use App\Models\Order;
use App\Models\OrderItem;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Throwable;

class AlertService
{
    /**
     * Send a medication safety notification for a specific order and lot.
     *
     * Reserve an audit record before attempting email delivery to prevent
     * duplicate notifications across individual and bulk alert operations.
     */
    public function send(
        int $orderId,
        string $lot,
        int $userId
    ): Alert {
        $order = Order::query()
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
            ->findOrFail($orderId);

        if ($order->items->isEmpty()) {
            throw ValidationException::withMessages([
                'lot' => [
                    'The selected order does not contain '
                    .'medications from this lot.',
                ],
            ]);
        }

        $customer = $order->customer;

        if (! filter_var(
            $customer->email,
            FILTER_VALIDATE_EMAIL
        )) {
            throw ValidationException::withMessages([
                'order_id' => [
                    'The customer does not have a valid email address.',
                ],
            ]);
        }

        /** @var list<array{name: string, lot_number: string, quantity: int}> $medications */
        $medications = $order->items
            ->map(static function (OrderItem $item): array {
                return [
                    'name' => $item->medication->name,
                    'lot_number' => $item->medication->lot_number,
                    'quantity' => $item->quantity,
                ];
            })
            ->values()
            ->all();

        // Reserve the alert before sending the email.
        // The database unique constraint prevents duplicate order-lot alerts.
        try {
            $alert = Alert::create([
                'user_id' => $userId,
                'customer_id' => $customer->id,
                'order_id' => $order->id,
                'lot_number' => $lot,
                'recipient_email' => $customer->email,
                'status' => Alert::STATUS_PENDING,
            ]);
        } catch (UniqueConstraintViolationException $exception) {
            throw new HttpException(
                409,
                'An alert already exists for this order and lot.'
            );
        }

        try {
            $sentMessage = Mail::to($customer->email)->send(
                new MedicationSafetyAlert(
                    customerName: $customer->name,
                    orderId: $order->id,
                    lotNumber: $lot,
                    medications: $medications,
                )
            );

            if ($sentMessage === null) {
                throw new RuntimeException(
                    'The mail transport did not confirm the send.'
                );
            }
        } catch (Throwable $exception) {
            report($exception);
            // Delivery may have occurred even when confirmation is unavailable.
            // Preserve the audit record and require manual review instead of retrying.
            $alert->update([
                'status' => Alert::STATUS_UNCONFIRMED,
            ]);

            throw new HttpException(
                503,
                'The email delivery could not be confirmed. '
                .'Manual review is required.'
            );
        }
        // A confirmed transport response does not guarantee inbox delivery.
        $alert->update([
            'status' => Alert::STATUS_SENT,
            'sent_at' => now(),
        ]);

        return $alert;
    }
}
