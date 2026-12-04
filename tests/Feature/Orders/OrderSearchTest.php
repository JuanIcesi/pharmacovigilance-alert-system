<?php

namespace Tests\Feature\Orders;

use App\Models\Customer;
use App\Models\Medication;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class OrderSearchTest extends TestCase
{
    use RefreshDatabase;

    private const AFFECTED_LOT = '951357';

    public function test_search_returns_only_orders_and_medications_containing_requested_lot(): void
    {
        $this->authenticate();
        $primaryCustomer = $this->createCustomer([
            'name' => 'Primary Customer',
            'email' => 'primary@example.test',
            'phone' => '+1-555-0101',
        ]);
        $customerWithoutPhone = $this->createCustomer([
            'name' => 'Customer Without Phone',
            'email' => 'nullable@example.test',
            'phone' => null,
        ]);
        $affectedMedication = $this->createMedication('Affected Medicine', self::AFFECTED_LOT);
        $secondAffectedMedication = $this->createMedication('Second Affected Medicine', self::AFFECTED_LOT);
        $unaffectedMedication = $this->createMedication('Unaffected Medicine', 'OTHER-LOT');

        $latestOrder = $this->createOrder($primaryCustomer, '2026-06-10', [
            [$affectedMedication, 2],
            [$unaffectedMedication, 8],
        ]);
        $multiMatchOrder = $this->createOrder($primaryCustomer, '2026-06-09', [
            [$affectedMedication, 3],
            [$secondAffectedMedication, 4],
            [$unaffectedMedication, 5],
        ]);
        $nullablePhoneOrder = $this->createOrder($customerWithoutPhone, '2026-06-08', [
            [$secondAffectedMedication, 6],
        ]);
        $this->createOrder($customerWithoutPhone, '2026-06-07', [
            [$unaffectedMedication, 9],
        ]);

        $response = $this->search([
            'lot' => self::AFFECTED_LOT,
            'start_date' => '2026-06-01',
            'end_date' => '2026-06-30',
        ]);
        $data = $response->json('data');

        $response->assertOk()->assertJsonCount(3, 'data');
        $this->assertSame(
            [$latestOrder->id, $multiMatchOrder->id, $nullablePhoneOrder->id],
            array_column($data, 'id'),
        );
        $this->assertSame([
            'id' => $latestOrder->id,
            'purchase_date' => '2026-06-10',
            'customer' => [
                'id' => $primaryCustomer->id,
                'name' => 'Primary Customer',
                'email' => 'primary@example.test',
                'phone' => '+1-555-0101',
            ],
            'affected_medications' => [[
                'id' => $affectedMedication->id,
                'name' => 'Affected Medicine',
                'lot_number' => self::AFFECTED_LOT,
                'quantity' => 2,
            ]],
        ], $data[0]);
        $this->assertSame([
            [
                'id' => $affectedMedication->id,
                'name' => 'Affected Medicine',
                'lot_number' => self::AFFECTED_LOT,
                'quantity' => 3,
            ],
            [
                'id' => $secondAffectedMedication->id,
                'name' => 'Second Affected Medicine',
                'lot_number' => self::AFFECTED_LOT,
                'quantity' => 4,
            ],
        ], $data[1]['affected_medications']);
        $this->assertSame([
            'id' => $customerWithoutPhone->id,
            'name' => 'Customer Without Phone',
            'email' => 'nullable@example.test',
            'phone' => null,
        ], $data[2]['customer']);
    }

    public function test_default_date_range_includes_last_thirty_calendar_days(): void
    {
        $this->travelTo('2026-06-15 12:00:00');
        $this->authenticate();
        $customer = $this->createCustomer();
        $medication = $this->createMedication('Affected Medicine', self::AFFECTED_LOT);
        $today = $this->createOrder($customer, '2026-06-15', [[$medication, 1]]);
        $fiveDaysAgo = $this->createOrder($customer, '2026-06-10', [[$medication, 1]]);
        $fifteenDaysAgo = $this->createOrder($customer, '2026-05-31', [[$medication, 1]]);
        $twentyNineDaysAgo = $this->createOrder($customer, '2026-05-17', [[$medication, 1]]);
        $this->createOrder($customer, '2026-05-16', [[$medication, 1]]);
        $this->createOrder($customer, '2026-05-01', [[$medication, 1]]);
        $this->createOrder($customer, '2026-06-16', [[$medication, 1]]);

        $response = $this->search(['lot' => self::AFFECTED_LOT]);

        $response
            ->assertOk()
            ->assertJsonPath('filters.start_date', '2026-05-17')
            ->assertJsonPath('filters.end_date', '2026-06-15');
        $this->assertSame(
            [$today->id, $fiveDaysAgo->id, $fifteenDaysAgo->id, $twentyNineDaysAgo->id],
            array_column($response->json('data'), 'id'),
        );
    }

    public function test_custom_date_range_includes_both_boundaries_and_old_orders(): void
    {
        $this->authenticate();
        $customer = $this->createCustomer();
        $medication = $this->createMedication('Affected Medicine', self::AFFECTED_LOT);
        $this->createOrder($customer, '2025-01-09', [[$medication, 1]]);
        $startBoundary = $this->createOrder($customer, '2025-01-10', [[$medication, 1]]);
        $middle = $this->createOrder($customer, '2025-01-15', [[$medication, 1]]);
        $endBoundary = $this->createOrder($customer, '2025-01-20', [[$medication, 1]]);
        $this->createOrder($customer, '2025-01-21', [[$medication, 1]]);

        $response = $this->search([
            'lot' => self::AFFECTED_LOT,
            'start_date' => '2025-01-10',
            'end_date' => '2025-01-20',
        ]);

        $response->assertOk();
        $this->assertSame(
            [$endBoundary->id, $middle->id, $startBoundary->id],
            array_column($response->json('data'), 'id'),
        );
    }

    public function test_custom_date_range_accepts_the_same_start_and_end_date(): void
    {
        $this->authenticate();
        $customer = $this->createCustomer();
        $medication = $this->createMedication('Affected Medicine', self::AFFECTED_LOT);
        $matchingOrder = $this->createOrder($customer, '2025-02-12', [[$medication, 1]]);
        $this->createOrder($customer, '2025-02-11', [[$medication, 1]]);

        $response = $this->search([
            'lot' => self::AFFECTED_LOT,
            'start_date' => '2025-02-12',
            'end_date' => '2025-02-12',
        ]);

        $response->assertOk()->assertJsonCount(1, 'data');
        $this->assertSame([$matchingOrder->id], array_column($response->json('data'), 'id'));
    }

    public function test_search_returns_empty_paginated_results_for_unknown_lot(): void
    {
        $this->authenticate();

        $response = $this->search([
            'lot' => 'UNKNOWN-LOT',
            'start_date' => '2026-01-01',
            'end_date' => '2026-01-31',
        ]);

        $response
            ->assertOk()
            ->assertJsonCount(0, 'data')
            ->assertJsonPath('meta.total', 0)
            ->assertJsonPath('meta.current_page', 1)
            ->assertJsonPath('meta.from', null)
            ->assertJsonPath('meta.to', null)
            ->assertJsonPath('filters.lot', 'UNKNOWN-LOT')
            ->assertJsonPath('filters.start_date', '2026-01-01')
            ->assertJsonPath('filters.end_date', '2026-01-31');
    }

    /**
     * @param  array<string, mixed>  $query
     */
    #[DataProvider('invalidSearchQueries')]
    public function test_search_returns_422_for_invalid_filters(array $query, string $invalidField): void
    {
        $this->authenticate();

        $response = $this->search($query);

        $response
            ->assertUnprocessable()
            ->assertJsonValidationErrors([$invalidField]);
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function invalidSearchQueries(): array
    {
        $valid = [
            'lot' => self::AFFECTED_LOT,
            'start_date' => '2026-06-01',
            'end_date' => '2026-06-30',
        ];

        return [
            'lot is absent' => [['start_date' => '2026-06-01', 'end_date' => '2026-06-30'], 'lot'],
            'lot is empty' => [array_replace($valid, ['lot' => '']), 'lot'],
            'lot is an array' => [array_replace($valid, ['lot' => [self::AFFECTED_LOT]]), 'lot'],
            'lot exceeds 50 characters' => [array_replace($valid, ['lot' => str_repeat('L', 51)]), 'lot'],
            'start date without end date' => [['lot' => self::AFFECTED_LOT, 'start_date' => '2026-06-01'], 'end_date'],
            'end date without start date' => [['lot' => self::AFFECTED_LOT, 'end_date' => '2026-06-30'], 'start_date'],
            'start date has invalid format' => [array_replace($valid, ['start_date' => '01-06-2026']), 'start_date'],
            'end date has invalid format' => [array_replace($valid, ['end_date' => '30-06-2026']), 'end_date'],
            'date does not exist' => [array_replace($valid, ['start_date' => '2026-02-30']), 'start_date'],
            'end date precedes start date' => [array_replace($valid, ['end_date' => '2026-05-31']), 'end_date'],
            'page is below one' => [array_replace($valid, ['page' => 0]), 'page'],
            'page is not an integer' => [array_replace($valid, ['page' => 'first']), 'page'],
            'per page is below one' => [array_replace($valid, ['per_page' => 0]), 'per_page'],
            'per page exceeds one hundred' => [array_replace($valid, ['per_page' => 101]), 'per_page'],
            'per page is not an integer' => [array_replace($valid, ['per_page' => 'many']), 'per_page'],
        ];
    }

    public function test_pagination_reports_metadata_preserves_filters_and_avoids_duplicates(): void
    {
        $this->authenticate();
        $customer = $this->createCustomer();
        $medication = $this->createMedication('Affected Medicine', self::AFFECTED_LOT);

        for ($index = 1; $index <= 12; $index++) {
            $this->createOrder($customer, '2026-06-01', [[$medication, $index]]);
        }

        $filters = [
            'lot' => self::AFFECTED_LOT,
            'start_date' => '2026-06-01',
            'end_date' => '2026-06-30',
        ];
        $defaultPage = $this->search($filters);
        $firstPage = $this->search(array_merge($filters, ['per_page' => 5, 'page' => 1]));
        $secondPage = $this->search(array_merge($filters, ['per_page' => 5, 'page' => 2]));
        $beyondLastPage = $this->search(array_merge($filters, ['per_page' => 5, 'page' => 4]));

        $defaultPage
            ->assertOk()
            ->assertJsonCount(10, 'data')
            ->assertJsonPath('meta.per_page', 10)
            ->assertJsonPath('meta.total', 12)
            ->assertJsonPath('meta.current_page', 1)
            ->assertJsonPath('meta.last_page', 2)
            ->assertJsonPath('meta.from', 1)
            ->assertJsonPath('meta.to', 10);
        $firstPage
            ->assertJsonCount(5, 'data')
            ->assertJsonPath('meta.total', 12)
            ->assertJsonPath('meta.current_page', 1)
            ->assertJsonPath('meta.last_page', 3)
            ->assertJsonPath('meta.from', 1)
            ->assertJsonPath('meta.to', 5)
            ->assertJsonPath('links.prev', null);
        $secondPage
            ->assertJsonCount(5, 'data')
            ->assertJsonPath('meta.current_page', 2)
            ->assertJsonPath('meta.from', 6)
            ->assertJsonPath('meta.to', 10);
        $this->assertNotEmpty($firstPage->json('links.next'));
        $this->assertNotEmpty($secondPage->json('links.prev'));
        $this->assertNotEmpty($secondPage->json('links.next'));
        $this->assertSame([], array_values(array_intersect(
            array_column($firstPage->json('data'), 'id'),
            array_column($secondPage->json('data'), 'id'),
        )));

        parse_str((string) parse_url($firstPage->json('links.next'), PHP_URL_QUERY), $nextQuery);
        $this->assertSame(self::AFFECTED_LOT, $nextQuery['lot']);
        $this->assertSame('2026-06-01', $nextQuery['start_date']);
        $this->assertSame('2026-06-30', $nextQuery['end_date']);
        $this->assertSame('5', $nextQuery['per_page']);
        $this->assertSame('2', $nextQuery['page']);

        $beyondLastPage
            ->assertOk()
            ->assertJsonCount(0, 'data')
            ->assertJsonPath('meta.current_page', 4)
            ->assertJsonPath('meta.last_page', 3)
            ->assertJsonPath('meta.from', null)
            ->assertJsonPath('meta.to', null)
            ->assertJsonPath('links.next', null);
    }

    public function test_orders_are_sorted_by_purchase_date_and_id_descending(): void
    {
        $this->authenticate();
        $customer = $this->createCustomer();
        $medication = $this->createMedication('Affected Medicine', self::AFFECTED_LOT);
        $older = $this->createOrder($customer, '2026-06-01', [[$medication, 1]]);
        $sameDateLowerId = $this->createOrder($customer, '2026-06-10', [[$medication, 1]]);
        $sameDateHigherId = $this->createOrder($customer, '2026-06-10', [[$medication, 1]]);

        $response = $this->search([
            'lot' => self::AFFECTED_LOT,
            'start_date' => '2026-06-01',
            'end_date' => '2026-06-30',
        ]);

        $response->assertOk();
        $this->assertSame(
            [$sameDateHigherId->id, $sameDateLowerId->id, $older->id],
            array_column($response->json('data'), 'id'),
        );
    }

    public function test_order_and_medication_search_endpoints_return_equivalent_results(): void
    {
        $this->authenticate();
        $customer = $this->createCustomer();
        $medication = $this->createMedication('Affected Medicine', self::AFFECTED_LOT);
        $this->createOrder($customer, '2026-06-10', [[$medication, 2]]);
        $filters = [
            'lot' => self::AFFECTED_LOT,
            'start_date' => '2026-06-01',
            'end_date' => '2026-06-30',
        ];

        $ordersResponse = $this->search($filters, '/api/orders');
        $medicationsResponse = $this->search($filters, '/api/medications/search');

        $ordersResponse->assertOk();
        $medicationsResponse->assertOk();
        $this->assertSame($ordersResponse->json('data'), $medicationsResponse->json('data'));
        $this->assertSame($ordersResponse->json('filters'), $medicationsResponse->json('filters'));
        $this->assertSame($ordersResponse->json('meta.total'), $medicationsResponse->json('meta.total'));
    }

    private function authenticate(): void
    {
        $this->actingAs(User::factory()->create(), 'web');
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function createCustomer(array $attributes = []): Customer
    {
        return Customer::query()->create(array_merge([
            'name' => 'Test Customer',
            'email' => fake()->unique()->safeEmail(),
            'phone' => '+1-555-0199',
        ], $attributes));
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

    /**
     * @param  array<string, mixed>  $query
     */
    private function search(array $query, string $endpoint = '/api/orders'): TestResponse
    {
        return $this
            ->withHeader('Origin', 'http://localhost:8000')
            ->getJson($endpoint.'?'.http_build_query($query));
    }
}
