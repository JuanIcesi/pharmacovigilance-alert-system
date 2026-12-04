<?php

namespace Tests\Feature\Orders;

use App\Models\Customer;
use App\Models\Medication;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class OrderDetailsTest extends TestCase
{
    use RefreshDatabase;

    public function test_existing_order_returns_complete_customer_and_item_details(): void
    {
        $this->authenticate();
        $customer = $this->createCustomer('Detail Customer', 'detail@example.test', '+1-555-0111');
        $firstMedication = $this->createMedication('First Medicine', '951357');
        $secondMedication = $this->createMedication('Second Medicine', 'OTHER-LOT');
        $order = $this->createOrder($customer, '2026-06-10', [
            [$firstMedication, 2],
            [$secondMedication, 5],
        ]);
        $items = $order->items()->orderBy('id')->get();

        $response = $this->getOrder($order->id);
        $responseItems = collect($response->json('data.items'))->sortBy('id')->values()->all();

        $response
            ->assertOk()
            ->assertJsonPath('data.id', $order->id)
            ->assertJsonPath('data.purchase_date', '2026-06-10')
            ->assertJsonPath('data.customer', [
                'id' => $customer->id,
                'name' => 'Detail Customer',
                'email' => 'detail@example.test',
                'phone' => '+1-555-0111',
            ])
            ->assertJsonCount(2, 'data.items');
        $this->assertSame([
            [
                'id' => $items[0]->id,
                'quantity' => 2,
                'medication' => [
                    'id' => $firstMedication->id,
                    'name' => 'First Medicine',
                    'lot_number' => '951357',
                ],
            ],
            [
                'id' => $items[1]->id,
                'quantity' => 5,
                'medication' => [
                    'id' => $secondMedication->id,
                    'name' => 'Second Medicine',
                    'lot_number' => 'OTHER-LOT',
                ],
            ],
        ], $responseItems);
    }

    public function test_order_details_include_medications_from_affected_and_other_lots(): void
    {
        $this->authenticate();
        $customer = $this->createCustomer();
        $affected = $this->createMedication('Affected Medicine', '951357');
        $unaffected = $this->createMedication('Unaffected Medicine', 'OTHER-LOT');
        $order = $this->createOrder($customer, '2026-06-10', [
            [$affected, 1],
            [$unaffected, 7],
        ]);

        $response = $this->getOrder($order->id);

        $response->assertOk()->assertJsonCount(2, 'data.items');
        $this->assertSame(
            [$affected->id, $unaffected->id],
            collect($response->json('data.items'))
                ->pluck('medication.id')
                ->sort()
                ->values()
                ->all(),
        );
    }

    public function test_order_details_do_not_include_other_orders_or_customers(): void
    {
        $this->authenticate();
        $requestedCustomer = $this->createCustomer('Requested Customer', 'requested@example.test');
        $otherCustomer = $this->createCustomer('Other Customer', 'other@example.test');
        $requestedMedication = $this->createMedication('Requested Medicine', '951357');
        $otherMedication = $this->createMedication('Other Medicine', 'OTHER-LOT');
        $requestedOrder = $this->createOrder($requestedCustomer, '2026-06-10', [[$requestedMedication, 2]]);
        $otherOrder = $this->createOrder($otherCustomer, '2026-06-11', [[$otherMedication, 9]]);
        $requestedItem = $requestedOrder->items()->sole();
        $otherItem = $otherOrder->items()->sole();

        $response = $this->getOrder($requestedOrder->id);
        $responseItems = collect($response->json('data.items'));
        $responseItemIds = $responseItems->pluck('id')->all();
        $responseMedicationIds = $responseItems->pluck('medication.id')->all();

        $response
            ->assertOk()
            ->assertJsonPath('data.id', $requestedOrder->id)
            ->assertJsonPath('data.customer.id', $requestedCustomer->id)
            ->assertJsonCount(1, 'data.items');
        $this->assertSame([$requestedItem->id], $responseItemIds);
        $this->assertSame([$requestedMedication->id], $responseMedicationIds);
        $this->assertNotContains($otherItem->id, $responseItemIds);
        $this->assertNotContains($otherMedication->id, $responseMedicationIds);
    }

    public function test_order_details_allow_matching_identifiers_from_different_tables(): void
    {
        $this->authenticate();
        $requestedCustomer = $this->createCustomer('Collision Customer', 'collision@example.test');
        $otherCustomer = $this->createCustomer('Unrelated Customer', 'unrelated@example.test');
        $requestedMedication = $this->createMedication('Collision Medicine', '951357');
        $otherMedication = $this->createMedication('Unrelated Medicine', 'OTHER-LOT');
        $requestedOrder = $this->createOrder($requestedCustomer, '2026-06-10', [[$requestedMedication, 2]]);
        $collidingItem = $requestedOrder->items()->sole();
        $otherOrder = Order::query()->create([
            'customer_id' => $otherCustomer->id,
            'purchase_date' => '2026-06-11',
        ]);

        while ($otherOrder->id < $collidingItem->id) {
            $otherOrder = Order::query()->create([
                'customer_id' => $otherCustomer->id,
                'purchase_date' => '2026-06-11',
            ]);
        }

        while ($collidingItem->id < $otherOrder->id) {
            $collidingItem = OrderItem::query()->create([
                'order_id' => $requestedOrder->id,
                'medication_id' => $requestedMedication->id,
                'quantity' => 1,
            ]);
        }

        $otherItem = OrderItem::query()->create([
            'order_id' => $otherOrder->id,
            'medication_id' => $otherMedication->id,
            'quantity' => 9,
        ]);
        $expectedItemIds = $requestedOrder->items()->orderBy('id')->pluck('id')->all();

        $this->assertSame($otherOrder->id, $collidingItem->id);

        $response = $this->getOrder($requestedOrder->id);
        $responseItems = collect($response->json('data.items'));
        $responseItemIds = $responseItems->pluck('id')->sort()->values()->all();
        $responseMedicationIds = $responseItems->pluck('medication.id')->unique()->values()->all();

        $response
            ->assertOk()
            ->assertJsonPath('data.id', $requestedOrder->id)
            ->assertJsonPath('data.customer.id', $requestedCustomer->id)
            ->assertJsonCount(count($expectedItemIds), 'data.items');
        $this->assertSame($expectedItemIds, $responseItemIds);
        $this->assertSame([$requestedMedication->id], $responseMedicationIds);
        $this->assertNotContains($otherItem->id, $responseItemIds);
        $this->assertNotContains($otherMedication->id, $responseMedicationIds);
    }

    public function test_missing_order_returns_404_json_without_private_data(): void
    {
        $this->authenticate();

        $response = $this->getOrder(999999);

        $response
            ->assertNotFound()
            ->assertHeader('Content-Type', 'application/json')
            ->assertJsonStructure(['message'])
            ->assertJsonMissingPaths(['data', 'customer', 'items', 'email', 'phone']);
    }

    public function test_non_numeric_order_identifier_respects_route_constraint(): void
    {
        $this->authenticate();

        $response = $this->getOrder('not-a-number');

        $response
            ->assertNotFound()
            ->assertHeader('Content-Type', 'application/json')
            ->assertJsonStructure(['message'])
            ->assertJsonMissingPaths(['data', 'customer', 'items']);
    }

    private function authenticate(): void
    {
        $this->actingAs(User::factory()->create(), 'web');
    }

    private function createCustomer(
        string $name = 'Test Customer',
        string $email = 'customer@example.test',
        ?string $phone = '+1-555-0199',
    ): Customer {
        return Customer::query()->create([
            'name' => $name,
            'email' => $email,
            'phone' => $phone,
        ]);
    }

    private function createMedication(string $name, string $lot): Medication
    {
        return Medication::query()->create([
            'name' => $name,
            'lot_number' => $lot,
        ]);
    }

    /**
     * @param  array<int, array{Medication, int}>  $items
     */
    private function createOrder(Customer $customer, string $purchaseDate, array $items): Order
    {
        $order = Order::query()->create([
            'customer_id' => $customer->id,
            'purchase_date' => $purchaseDate,
        ]);

        foreach ($items as [$medication, $quantity]) {
            OrderItem::query()->create([
                'order_id' => $order->id,
                'medication_id' => $medication->id,
                'quantity' => $quantity,
            ]);
        }

        return $order;
    }

    private function getOrder(int|string $orderId): TestResponse
    {
        return $this
            ->withHeader('Origin', 'http://localhost:8000')
            ->getJson("/api/orders/{$orderId}");
    }
}
