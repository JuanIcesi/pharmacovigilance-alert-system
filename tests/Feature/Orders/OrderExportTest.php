<?php

namespace Tests\Feature\Orders;

use App\Models\Alert;
use App\Models\Customer;
use App\Models\Medication;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class OrderExportTest extends TestCase
{
    use RefreshDatabase;

    private const LOT = '951357';

    private const HEADERS = [
        'Order ID',
        'Customer ID',
        'Customer Name',
        'Email',
        'Phone',
        'Purchase Date',
        'Medication ID',
        'Medication Name',
        'Lot Number',
        'Quantity',
        'Alert Status',
        'Alert Sent At',
    ];

    public function test_authenticated_user_can_download_valid_csv_with_expected_headers_and_row(): void
    {
        $this->travelTo('2026-06-15 12:00:00');
        $user = User::factory()->create();
        $customer = $this->createCustomer([
            'name' => 'Export Customer',
            'email' => 'export-customer@example.test',
            'phone' => '+1-555-0100',
        ]);
        $medication = $this->createMedication('Affected Medicine', self::LOT);
        $order = $this->createOrder($customer, '2026-06-10', [[$medication, 3]]);
        $this->createAlert(
            $user,
            $customer,
            $order,
            self::LOT,
            Alert::STATUS_SENT,
            '2026-06-11 09:30:00',
        );

        $response = $this->export($user, $this->dateFilters());

        $response
            ->assertOk()
            ->assertDownload('affected-orders-951357-20260615.csv')
            ->assertHeader('Content-Type', 'text/csv; charset=UTF-8')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $cacheDirectives = array_map(
            static fn (string $directive): string => strtolower(trim($directive)),
            explode(',', (string) $response->headers->get('Cache-Control')),
        );
        $this->assertContains('no-store', $cacheDirectives);
        $this->assertContains('private', $cacheDirectives);

        $csv = $this->parseCsv($response);
        $this->assertCount(1, $csv['rows']);
        $this->assertSame([
            (string) $order->id,
            (string) $customer->id,
            'Export Customer',
            'export-customer@example.test',
            "'+1-555-0100",
            '2026-06-10',
            (string) $medication->id,
            'Affected Medicine',
            self::LOT,
            '3',
            Alert::STATUS_SENT,
            '2026-06-11T09:30:00.000000Z',
        ], $csv['rows'][0]);
        $this->assertStringEndsWith("\r\n", $csv['content']);
        $firstLineFeed = strpos($csv['content'], "\n");
        $this->assertNotFalse($firstLineFeed);
        $this->assertSame("\r", $csv['content'][$firstLineFeed - 1]);
    }

    public function test_export_includes_only_items_from_requested_lot(): void
    {
        $user = User::factory()->create();
        $customer = $this->createCustomer();
        $firstAffected = $this->createMedication('First Affected', self::LOT);
        $secondAffected = $this->createMedication('Second Affected', self::LOT);
        $unaffected = $this->createMedication('Unaffected Medicine', 'OTHER-LOT');
        $onlyAffected = $this->createOrder($customer, '2026-06-10', [[$firstAffected, 2]]);
        $mixed = $this->createOrder($customer, '2026-06-09', [
            [$firstAffected, 3],
            [$secondAffected, 4],
            [$unaffected, 9],
        ]);
        $this->createOrder($customer, '2026-06-08', [[$unaffected, 7]]);

        $csv = $this->parseCsv($this->export($user, $this->dateFilters()));

        $this->assertCount(3, $csv['rows']);
        $this->assertSame(
            [$onlyAffected->id, $mixed->id, $mixed->id],
            array_map(static fn (array $row): int => (int) $row[0], $csv['rows']),
        );
        $this->assertSame(
            [$firstAffected->id, $firstAffected->id, $secondAffected->id],
            array_map(static fn (array $row): int => (int) $row[6], $csv['rows']),
        );
        $this->assertSame(['2', '3', '4'], array_column($csv['rows'], 9));
        $this->assertNotContains('Unaffected Medicine', array_column($csv['rows'], 7));
        $this->assertNotContains('OTHER-LOT', array_column($csv['rows'], 8));
    }

    public function test_default_date_range_matches_search_and_uses_thirty_calendar_days(): void
    {
        $this->travelTo('2026-06-15 12:00:00');
        $user = User::factory()->create();
        $customer = $this->createCustomer();
        $medication = $this->createMedication('Affected Medicine', self::LOT);
        $today = $this->createOrder($customer, '2026-06-15', [[$medication, 1]]);
        $twentyNineDaysAgo = $this->createOrder($customer, '2026-05-17', [[$medication, 2]]);
        $this->createOrder($customer, '2026-05-16', [[$medication, 3]]);
        $this->createOrder($customer, '2026-06-16', [[$medication, 4]]);

        $csv = $this->parseCsv($this->export($user, ['lot' => self::LOT]));
        $search = $this->search($user, ['lot' => self::LOT]);

        $search
            ->assertOk()
            ->assertJsonPath('filters.start_date', '2026-05-17')
            ->assertJsonPath('filters.end_date', '2026-06-15');
        $exportedOrderIds = array_map(static fn (array $row): int => (int) $row[0], $csv['rows']);
        $searchedOrderIds = array_column($search->json('data'), 'id');
        $this->assertSame([$today->id, $twentyNineDaysAgo->id], $exportedOrderIds);
        $this->assertSame($searchedOrderIds, $exportedOrderIds);
    }

    public function test_custom_date_range_includes_boundaries_and_old_orders_and_matches_search(): void
    {
        $user = User::factory()->create();
        $customer = $this->createCustomer();
        $medication = $this->createMedication('Affected Medicine', self::LOT);
        $this->createOrder($customer, '2024-12-31', [[$medication, 1]]);
        $start = $this->createOrder($customer, '2025-01-01', [[$medication, 2]]);
        $middle = $this->createOrder($customer, '2025-01-15', [[$medication, 3]]);
        $end = $this->createOrder($customer, '2025-01-31', [[$medication, 4]]);
        $this->createOrder($customer, '2025-02-01', [[$medication, 5]]);
        $filters = [
            'lot' => self::LOT,
            'start_date' => '2025-01-01',
            'end_date' => '2025-01-31',
        ];

        $csv = $this->parseCsv($this->export($user, $filters));
        $search = $this->search($user, $filters)->assertOk();

        $expected = [$end->id, $middle->id, $start->id];
        $this->assertSame(
            $expected,
            array_map(static fn (array $row): int => (int) $row[0], $csv['rows']),
        );
        $this->assertSame($expected, array_column($search->json('data'), 'id'));
    }

    public function test_export_supports_single_day_date_range(): void
    {
        $user = User::factory()->create();
        $customer = $this->createCustomer();
        $medication = $this->createMedication('Affected Medicine', self::LOT);
        $matching = $this->createOrder($customer, '2026-03-12', [[$medication, 2]]);
        $this->createOrder($customer, '2026-03-11', [[$medication, 1]]);

        $csv = $this->parseCsv($this->export($user, [
            'lot' => self::LOT,
            'start_date' => '2026-03-12',
            'end_date' => '2026-03-12',
        ]));

        $this->assertCount(1, $csv['rows']);
        $this->assertSame((string) $matching->id, $csv['rows'][0][0]);
    }

    public function test_export_ignores_pagination_and_additional_order_selection_parameters(): void
    {
        $user = User::factory()->create();
        $customer = $this->createCustomer();
        $medication = $this->createMedication('Affected Medicine', self::LOT);
        $orders = [];

        for ($index = 1; $index <= 12; $index++) {
            $orders[] = $this->createOrder($customer, '2026-06-10', [[$medication, $index]]);
        }

        $filters = array_merge($this->dateFilters(), [
            'page' => 2,
            'per_page' => 5,
            'order_ids' => [$orders[0]->id],
        ]);

        $csv = $this->parseCsv($this->export($user, $filters));
        $search = $this->search($user, $filters)->assertOk();

        $this->assertCount(12, $csv['rows']);
        $this->assertCount(5, $search->json('data'));
        $this->assertSame(
            array_reverse(array_map(static fn (Order $order): int => $order->id, $orders)),
            array_map(static fn (array $row): int => (int) $row[0], $csv['rows']),
        );
    }

    public function test_export_includes_all_orders_across_chunk_boundaries_without_duplicates(): void
    {
        $user = User::factory()->create();
        $customer = $this->createCustomer();
        $primaryMedication = $this->createMedication('Primary Affected', self::LOT);
        $secondaryMedication = $this->createMedication('Secondary Affected', self::LOT);
        $timestamp = '2026-06-15 12:00:00';
        $orderRows = [];

        for ($index = 1; $index <= 251; $index++) {
            $orderRows[] = [
                'customer_id' => $customer->id,
                'purchase_date' => $index <= 126 ? '2026-06-10' : '2026-06-09',
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ];
        }

        DB::table('orders')->insert($orderRows);
        $orders = Order::query()->where('customer_id', $customer->id)->orderBy('id')->get();
        $itemRows = $orders->map(static fn (Order $order): array => [
            'order_id' => $order->id,
            'medication_id' => $primaryMedication->id,
            'quantity' => $order->id,
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ])->all();

        foreach (array_chunk($itemRows, 100) as $itemChunk) {
            DB::table('order_items')->insert($itemChunk);
        }

        $orderWithTwoItems = $orders[125];
        OrderItem::query()->create([
            'order_id' => $orderWithTwoItems->id,
            'medication_id' => $secondaryMedication->id,
            'quantity' => 999,
        ]);
        $expectedOrders = $orders->map(static fn (Order $order): array => [
            'id' => $order->id,
            'purchase_date' => $order->purchase_date->format('Y-m-d'),
        ])->all();
        usort($expectedOrders, static function (array $left, array $right): int {
            return $right['purchase_date'] <=> $left['purchase_date']
                ?: $right['id'] <=> $left['id'];
        });
        $firstOrder = Order::query()->findOrFail($expectedOrders[0]['id']);
        $firstChunkLastOrder = Order::query()->findOrFail($expectedOrders[249]['id']);
        $secondChunkOrder = Order::query()->findOrFail($expectedOrders[250]['id']);
        $this->createAlert($user, $customer, $firstOrder, self::LOT, Alert::STATUS_SENT, '2026-06-11 10:00:00');
        $this->createAlert($user, $customer, $firstChunkLastOrder, self::LOT, Alert::STATUS_PENDING);
        $this->createAlert($user, $customer, $secondChunkOrder, self::LOT, Alert::STATUS_UNCONFIRMED);

        $csv = $this->parseCsv($this->export($user, $this->dateFilters()));

        $expectedRowOrderIds = [];
        foreach ($expectedOrders as $expectedOrder) {
            $expectedRowOrderIds[] = $expectedOrder['id'];
            if ($expectedOrder['id'] === $orderWithTwoItems->id) {
                $expectedRowOrderIds[] = $expectedOrder['id'];
            }
        }

        $actualRowOrderIds = array_map(static fn (array $row): int => (int) $row[0], $csv['rows']);
        $this->assertCount(252, $csv['rows']);
        $this->assertSame($expectedRowOrderIds, $actualRowOrderIds);
        $this->assertCount(251, array_unique($actualRowOrderIds));
        $rowPairs = array_map(static fn (array $row): string => $row[0].':'.$row[6], $csv['rows']);
        $this->assertCount(252, array_unique($rowPairs));
        $twoItemRows = array_values(array_filter(
            $csv['rows'],
            static fn (array $row): bool => (int) $row[0] === $orderWithTwoItems->id,
        ));
        $this->assertSame(
            [(string) $primaryMedication->id, (string) $secondaryMedication->id],
            array_column($twoItemRows, 6),
        );
        $rowsByOrder = collect($csv['rows'])->groupBy(0);
        $this->assertSame(Alert::STATUS_SENT, $rowsByOrder[(string) $firstOrder->id][0][10]);
        $this->assertNotSame('', $rowsByOrder[(string) $firstOrder->id][0][11]);
        $this->assertSame(Alert::STATUS_PENDING, $rowsByOrder[(string) $firstChunkLastOrder->id][0][10]);
        $this->assertSame('', $rowsByOrder[(string) $firstChunkLastOrder->id][0][11]);
        $this->assertSame(Alert::STATUS_UNCONFIRMED, $rowsByOrder[(string) $secondChunkOrder->id][0][10]);
        $this->assertSame('', $rowsByOrder[(string) $secondChunkOrder->id][0][11]);
    }

    public function test_export_uses_alert_status_for_exact_order_and_lot(): void
    {
        $user = User::factory()->create();
        $customer = $this->createCustomer();
        $firstMedication = $this->createMedication('First Affected', self::LOT);
        $secondMedication = $this->createMedication('Second Affected', self::LOT);
        $notAlerted = $this->createOrder($customer, '2026-06-10', [[$firstMedication, 1]]);
        $pending = $this->createOrder($customer, '2026-06-09', [[$firstMedication, 2]]);
        $sent = $this->createOrder($customer, '2026-06-08', [
            [$firstMedication, 3],
            [$secondMedication, 4],
        ]);
        $unconfirmed = $this->createOrder($customer, '2026-06-07', [[$firstMedication, 5]]);
        $this->createAlert($user, $customer, $notAlerted, 'OTHER-LOT', Alert::STATUS_SENT, '2026-06-11 08:00:00');
        $this->createAlert($user, $customer, $pending, self::LOT, Alert::STATUS_PENDING);
        $this->createAlert($user, $customer, $sent, self::LOT, Alert::STATUS_SENT, '2026-06-11 09:00:00');
        $this->createAlert($user, $customer, $unconfirmed, self::LOT, Alert::STATUS_UNCONFIRMED);

        $csv = $this->parseCsv($this->export($user, $this->dateFilters()));
        $rowsByOrder = collect($csv['rows'])->groupBy(0);

        $this->assertSame('not_alerted', $rowsByOrder[(string) $notAlerted->id][0][10]);
        $this->assertSame('', $rowsByOrder[(string) $notAlerted->id][0][11]);
        $this->assertSame(Alert::STATUS_PENDING, $rowsByOrder[(string) $pending->id][0][10]);
        $this->assertSame('', $rowsByOrder[(string) $pending->id][0][11]);
        $this->assertCount(2, $rowsByOrder[(string) $sent->id]);
        foreach ($rowsByOrder[(string) $sent->id] as $row) {
            $this->assertSame(Alert::STATUS_SENT, $row[10]);
            $this->assertSame('2026-06-11T09:00:00.000000Z', $row[11]);
        }
        $this->assertSame(Alert::STATUS_UNCONFIRMED, $rowsByOrder[(string) $unconfirmed->id][0][10]);
        $this->assertSame('', $rowsByOrder[(string) $unconfirmed->id][0][11]);
    }

    public function test_export_returns_bom_and_headers_when_no_orders_match(): void
    {
        $user = User::factory()->create();

        $response = $this->export($user, [
            'lot' => 'UNKNOWN-LOT',
            'start_date' => '2026-06-01',
            'end_date' => '2026-06-30',
        ]);
        $csv = $this->parseCsv($response);

        $response->assertOk()->assertDownload();
        $this->assertSame([], $csv['rows']);
    }

    /**
     * @param  array<string, mixed>  $query
     */
    #[DataProvider('invalidExportQueries')]
    public function test_export_returns_422_json_for_invalid_filters(
        array $query,
        string $invalidField,
    ): void {
        $user = User::factory()->create();

        $response = $this->export($user, $query);

        $response
            ->assertUnprocessable()
            ->assertHeader('Content-Type', 'application/json')
            ->assertHeaderMissing('Content-Disposition')
            ->assertJsonValidationErrors([$invalidField]);
        $this->assertFalse(str_starts_with((string) $response->getContent(), "\xEF\xBB\xBF"));
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function invalidExportQueries(): array
    {
        $valid = [
            'lot' => self::LOT,
            'start_date' => '2026-06-01',
            'end_date' => '2026-06-30',
        ];

        return [
            'lot is absent' => [['start_date' => '2026-06-01', 'end_date' => '2026-06-30'], 'lot'],
            'lot is empty' => [array_replace($valid, ['lot' => '']), 'lot'],
            'lot is an array' => [array_replace($valid, ['lot' => [self::LOT]]), 'lot'],
            'lot exceeds maximum' => [array_replace($valid, ['lot' => str_repeat('L', 51)]), 'lot'],
            'start date lacks end date' => [['lot' => self::LOT, 'start_date' => '2026-06-01'], 'end_date'],
            'end date lacks start date' => [['lot' => self::LOT, 'end_date' => '2026-06-30'], 'start_date'],
            'start date format is invalid' => [array_replace($valid, ['start_date' => '01-06-2026']), 'start_date'],
            'end date format is invalid' => [array_replace($valid, ['end_date' => '30-06-2026']), 'end_date'],
            'date does not exist' => [array_replace($valid, ['start_date' => '2026-02-30']), 'start_date'],
            'end date precedes start' => [array_replace($valid, ['end_date' => '2026-05-31']), 'end_date'],
            'page is below one' => [array_replace($valid, ['page' => 0]), 'page'],
            'page is not an integer' => [array_replace($valid, ['page' => 'second']), 'page'],
            'per page is below one' => [array_replace($valid, ['per_page' => 0]), 'per_page'],
            'per page exceeds maximum' => [array_replace($valid, ['per_page' => 101]), 'per_page'],
            'per page is not an integer' => [array_replace($valid, ['per_page' => 'many']), 'per_page'],
        ];
    }

    public function test_export_preserves_special_characters_nulls_and_csv_structure(): void
    {
        $user = User::factory()->create();
        $specialCustomer = $this->createCustomer([
            'name' => "García, \"Ana\"\n東京",
            'email' => 'ana+csv@example.test',
            'phone' => '+34 600,123 456',
        ]);
        $nullPhoneCustomer = $this->createCustomer([
            'name' => 'No Phone Customer',
            'email' => 'no-phone@example.test',
            'phone' => null,
        ]);
        $medication = $this->createMedication("Café \"Plus\", 💊\nExtended", self::LOT);
        $specialOrder = $this->createOrder($specialCustomer, '2026-06-10', [[$medication, 2]]);
        $nullPhoneOrder = $this->createOrder($nullPhoneCustomer, '2026-06-09', [[$medication, 3]]);

        $csv = $this->parseCsv($this->export($user, $this->dateFilters()));

        $this->assertTrue(mb_check_encoding($csv['content'], 'UTF-8'));
        $this->assertStringContainsString('""Ana""', $csv['content']);
        $this->assertStringContainsString('""Plus""', $csv['content']);
        $this->assertSame([
            (string) $specialOrder->id,
            (string) $specialCustomer->id,
            "García, \"Ana\"\n東京",
            'ana+csv@example.test',
            "'+34 600,123 456",
            '2026-06-10',
            (string) $medication->id,
            "Café \"Plus\", 💊\nExtended",
            self::LOT,
            '2',
            'not_alerted',
            '',
        ], $csv['rows'][0]);
        $this->assertSame((string) $nullPhoneOrder->id, $csv['rows'][1][0]);
        $this->assertSame('', $csv['rows'][1][4]);
    }

    public function test_export_neutralizes_supported_spreadsheet_formula_prefixes_without_mutating_database(): void
    {
        $user = User::factory()->create();
        $medication = $this->createMedication('=1+1', self::LOT);
        $dangerousValues = [
            '=1+1',
            '+1+1',
            '-1+1',
            '@SUM(1)',
            "\t=1+1",
            "\r=1+1",
            "\n=1+1",
            '  =1+1',
            "\u{00A0}=1+1",
            "\u{200B}=1+1",
            "\u{2060}=1+1",
            "\u{FEFF}=1+1",
            "\u{FF0B}1+1",
            "\u{FF0D}1+1",
            "\u{FF1D}1+1",
            "\u{FF20}SUM(1)",
            "\u{2212}1+1",
            "\u{FE63}1+1",
        ];
        $storedNamesByEmail = [];

        foreach ($dangerousValues as $index => $dangerousValue) {
            $email = "formula-{$index}@example.test";
            $customer = $this->createCustomer(['name' => $dangerousValue, 'email' => $email]);
            $this->createOrder($customer, '2026-06-10', [[$medication, 1]]);
            $storedNamesByEmail[$email] = $dangerousValue;
        }

        $normalCustomer = $this->createCustomer([
            'name' => 'Normal + legitimate value',
            'email' => 'normal-value@example.test',
        ]);
        $this->createOrder($normalCustomer, '2026-06-10', [[$medication, 1]]);

        $csv = $this->parseCsv($this->export($user, $this->dateFilters()));
        $rowsByEmail = collect($csv['rows'])->keyBy(3);

        foreach ($storedNamesByEmail as $email => $storedName) {
            $this->assertSame("'".$storedName, $rowsByEmail[$email][2]);
            $this->assertSame("'=1+1", $rowsByEmail[$email][7]);
            $this->assertSame(12, count($rowsByEmail[$email]));
            $this->assertDatabaseHas('customers', ['email' => $email, 'name' => $storedName]);
        }

        $this->assertSame('Normal + legitimate value', $rowsByEmail['normal-value@example.test'][2]);
        $this->assertSame('=1+1', $medication->fresh()->name);
    }

    public function test_download_filename_cannot_contain_paths_controls_or_injected_headers(): void
    {
        $this->travelTo('2026-06-15 12:00:00');
        $user = User::factory()->create();
        $lot = "../../\\danger\r\nX-Injected: yes";

        $response = $this->export($user, [
            'lot' => $lot,
            'start_date' => '2026-06-01',
            'end_date' => '2026-06-30',
        ]);

        $response->assertOk()->assertDownload()->assertHeaderMissing('X-Injected');
        $filename = $this->downloadFilename($response);
        $this->assertStringEndsWith('.csv', $filename);
        $this->assertStringNotContainsString('..', $filename);
        $this->assertStringNotContainsString('/', $filename);
        $this->assertStringNotContainsString('\\', $filename);
        $this->assertDoesNotMatchRegularExpression('/[\x00-\x1F\x7F]/', $filename);
        $this->assertStringNotContainsString('X-Injected:', $filename);
    }

    public function test_download_filename_uses_fallback_when_sanitized_lot_is_empty(): void
    {
        $this->travelTo('2026-06-15 12:00:00');
        $user = User::factory()->create();

        $response = $this->export($user, [
            'lot' => '💊',
            'start_date' => '2026-06-01',
            'end_date' => '2026-06-30',
        ]);

        $response
            ->assertOk()
            ->assertDownload('affected-orders-lot-20260615.csv');
    }

    public function test_unauthenticated_export_returns_401_json_without_download_or_private_data(): void
    {
        $response = $this
            ->withHeader('Origin', 'http://localhost:8000')
            ->getJson('/api/orders/export?'.http_build_query($this->dateFilters()));

        $response
            ->assertUnauthorized()
            ->assertHeader('Content-Type', 'application/json')
            ->assertHeaderMissing('Content-Disposition')
            ->assertExactJson(['message' => 'Unauthenticated.'])
            ->assertJsonMissingPaths(['data', 'customer', 'email', 'phone']);
    }

    public function test_export_is_read_only_and_does_not_send_mail(): void
    {
        $user = User::factory()->create();
        $customer = $this->createCustomer();
        $medication = $this->createMedication('Affected Medicine', self::LOT);
        $order = $this->createOrder($customer, '2026-06-10', [[$medication, 2]]);
        $item = $order->items()->sole();
        $alert = $this->createAlert($user, $customer, $order, self::LOT, Alert::STATUS_PENDING);
        $transport = Mail::mailer()->getSymfonyTransport();
        $this->assertInstanceOf(ArrayTransport::class, $transport);
        $transport->flush();
        $snapshots = [
            'customer' => $customer->fresh()->getRawOriginal(),
            'medication' => $medication->fresh()->getRawOriginal(),
            'order' => $order->fresh()->getRawOriginal(),
            'item' => $item->fresh()->getRawOriginal(),
            'alert' => $alert->fresh()->getRawOriginal(),
        ];

        $this->parseCsv($this->export($user, $this->dateFilters()));

        $this->assertSame($snapshots['customer'], $customer->fresh()->getRawOriginal());
        $this->assertSame($snapshots['medication'], $medication->fresh()->getRawOriginal());
        $this->assertSame($snapshots['order'], $order->fresh()->getRawOriginal());
        $this->assertSame($snapshots['item'], $item->fresh()->getRawOriginal());
        $this->assertSame($snapshots['alert'], $alert->fresh()->getRawOriginal());
        $this->assertDatabaseCount('alerts', 1);
        $this->assertCount(0, $transport->messages());
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function createCustomer(array $attributes = []): Customer
    {
        return Customer::query()->create(array_merge([
            'name' => 'Export Customer',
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
    private function createOrder(
        Customer $customer,
        string $purchaseDate,
        array $items,
    ): Order {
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

    private function createAlert(
        User $user,
        Customer $customer,
        Order $order,
        string $lot,
        string $status,
        ?string $sentAt = null,
    ): Alert {
        return Alert::query()->create([
            'user_id' => $user->id,
            'customer_id' => $customer->id,
            'order_id' => $order->id,
            'lot_number' => $lot,
            'recipient_email' => $customer->email,
            'status' => $status,
            'sent_at' => $sentAt,
        ]);
    }

    /**
     * @return array{lot: string, start_date: string, end_date: string}
     */
    private function dateFilters(): array
    {
        return [
            'lot' => self::LOT,
            'start_date' => '2026-06-01',
            'end_date' => '2026-06-30',
        ];
    }

    /**
     * @param  array<string, mixed>  $query
     */
    private function export(User $user, array $query): TestResponse
    {
        return $this
            ->actingAs($user, 'web')
            ->withHeader('Origin', 'http://localhost:8000')
            ->get('/api/orders/export?'.http_build_query($query));
    }

    /**
     * @param  array<string, mixed>  $query
     */
    private function search(User $user, array $query): TestResponse
    {
        return $this
            ->actingAs($user, 'web')
            ->withHeader('Origin', 'http://localhost:8000')
            ->getJson('/api/orders?'.http_build_query($query));
    }

    /**
     * @return array{content: string, headers: array<int, string>, rows: array<int, array<int, string>>}
     */
    private function parseCsv(TestResponse $response): array
    {
        $content = $response->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $content);
        $this->assertTrue(mb_check_encoding($content, 'UTF-8'));
        $stream = fopen('php://memory', 'r+');

        if ($stream === false) {
            $this->fail('Unable to open the in-memory CSV stream.');
        }

        fwrite($stream, $content);
        rewind($stream);
        $this->assertSame("\xEF\xBB\xBF", fread($stream, 3));
        $records = [];

        while (($record = fgetcsv($stream, null, ',', '"', '')) !== false) {
            $records[] = $record;
        }

        fclose($stream);
        $this->assertNotEmpty($records);
        $headers = array_shift($records);
        $this->assertSame(self::HEADERS, $headers);

        foreach ($records as $record) {
            $this->assertCount(12, $record);
        }

        return [
            'content' => $content,
            'headers' => $headers,
            'rows' => $records,
        ];
    }

    private function downloadFilename(TestResponse $response): string
    {
        $contentDisposition = (string) $response->headers->get('Content-Disposition');
        $matched = preg_match('/filename="?([^";]+)"?/', $contentDisposition, $matches);
        $this->assertSame(1, $matched);

        return $matches[1];
    }
}
