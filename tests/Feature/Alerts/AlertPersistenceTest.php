<?php

namespace Tests\Feature\Alerts;

use App\Models\Alert;
use App\Models\Customer;
use App\Models\Order;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AlertPersistenceTest extends TestCase
{
    use RefreshDatabase;

    private const LOT = 'LOT-PERSISTENCE-001';

    public function test_database_rejects_duplicate_order_and_lot_combination(): void
    {
        [$user, $customer, $order] = $this->createAuditOwners();
        $original = $this->createAlert($user, $customer, $order, self::LOT);

        try {
            $this->createAlert($user, $customer, $order, self::LOT);
            $this->fail('MySQL accepted a duplicate order and lot combination.');
        } catch (UniqueConstraintViolationException) {
            $this->assertDatabaseCount('alerts', 1);
            $this->assertDatabaseHas('alerts', ['id' => $original->id]);
        }
    }

    public function test_database_allows_same_order_with_different_lots(): void
    {
        [$user, $customer, $order] = $this->createAuditOwners();

        $first = $this->createAlert($user, $customer, $order, self::LOT);
        $second = $this->createAlert($user, $customer, $order, 'LOT-PERSISTENCE-002');

        $this->assertModelExists($first);
        $this->assertModelExists($second);
        $this->assertDatabaseCount('alerts', 2);
    }

    public function test_database_allows_different_orders_with_same_lot(): void
    {
        [$user, $customer, $firstOrder] = $this->createAuditOwners();
        $secondOrder = $this->createOrder($customer, '2026-12-02');

        $first = $this->createAlert($user, $customer, $firstOrder, self::LOT);
        $second = $this->createAlert($user, $customer, $secondOrder, self::LOT);

        $this->assertModelExists($first);
        $this->assertModelExists($second);
        $this->assertDatabaseCount('alerts', 2);
    }

    public function test_transaction_rolls_back_all_new_alerts_when_unique_constraint_collides(): void
    {
        [$user, $customer, $firstOrder] = $this->createAuditOwners();
        $secondOrder = $this->createOrder($customer, '2026-12-02');
        $existing = $this->createAlert($user, $customer, $secondOrder, self::LOT);

        try {
            DB::transaction(function () use ($user, $customer, $firstOrder, $secondOrder): void {
                $this->createAlert($user, $customer, $firstOrder, self::LOT);
                $this->createAlert($user, $customer, $secondOrder, self::LOT);
            });
            $this->fail('The transaction did not propagate the unique constraint collision.');
        } catch (UniqueConstraintViolationException) {
            $this->assertDatabaseMissing('alerts', [
                'order_id' => $firstOrder->id,
                'lot_number' => self::LOT,
            ]);
            $this->assertDatabaseHas('alerts', ['id' => $existing->id]);
            $this->assertDatabaseCount('alerts', 1);
        }
    }

    /**
     * @return array{User, Customer, Order}
     */
    private function createAuditOwners(): array
    {
        $user = User::factory()->create();
        $customer = Customer::query()->create([
            'name' => 'Persistence Customer',
            'email' => 'persistence-customer@example.test',
            'phone' => '+1-555-0102',
        ]);

        return [$user, $customer, $this->createOrder($customer, '2026-12-01')];
    }

    private function createOrder(Customer $customer, string $purchaseDate): Order
    {
        return Order::query()->create([
            'customer_id' => $customer->id,
            'purchase_date' => $purchaseDate,
        ]);
    }

    private function createAlert(
        User $user,
        Customer $customer,
        Order $order,
        string $lot,
    ): Alert {
        return Alert::query()->create([
            'user_id' => $user->id,
            'customer_id' => $customer->id,
            'order_id' => $order->id,
            'lot_number' => $lot,
            'recipient_email' => $customer->email,
            'status' => Alert::STATUS_PENDING,
            'sent_at' => null,
        ]);
    }
}
