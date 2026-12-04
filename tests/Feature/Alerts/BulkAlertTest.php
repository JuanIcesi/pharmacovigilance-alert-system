<?php

namespace Tests\Feature\Alerts;

use App\Models\Alert;
use App\Models\Customer;
use App\Models\Medication;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\SentMessage as SymfonySentMessage;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\RawMessage;
use Tests\TestCase;

class BulkAlertTest extends TestCase
{
    use RefreshDatabase;

    private const LOT = 'LOT-BULK-001';

    public function test_bulk_alert_groups_orders_by_customer(): void
    {
        $user = User::factory()->create();
        $customer = $this->createCustomer('Grouped Customer', 'grouped@example.test');
        $medication = $this->createMedication('Affected Medicine', self::LOT);
        $firstOrder = $this->createOrder($customer, [[$medication, 2]], '2026-12-01');
        $secondOrder = $this->createOrder($customer, [[$medication, 4]], '2026-12-02');
        $transport = $this->arrayTransport();

        $response = $this->sendBulk($user, [$firstOrder->id, $secondOrder->id]);

        $response
            ->assertOk()
            ->assertJsonPath('message', 'Bulk safety alert processing completed.')
            ->assertJsonPath('data.requested_orders', 2)
            ->assertJsonPath('data.affected_customers', 1)
            ->assertJsonPath('data.emails_sent', 1)
            ->assertJsonPath('data.orders_sent', 2)
            ->assertJsonCount(1, 'data.results')
            ->assertJsonPath('data.results.0.customer_id', $customer->id)
            ->assertJsonPath('data.results.0.customer_name', 'Grouped Customer')
            ->assertJsonPath('data.results.0.recipient_email', 'grouped@example.test')
            ->assertJsonPath('data.results.0.order_ids', [$firstOrder->id, $secondOrder->id])
            ->assertJsonPath('data.results.0.skipped_orders', [])
            ->assertJsonPath('data.results.0.status', 'sent');
        $this->assertDatabaseCount('alerts', 2);
        $this->assertSame(2, Alert::query()->where('status', Alert::STATUS_SENT)->count());
        $this->assertSame([$user->id], Alert::query()->distinct()->pluck('user_id')->all());
        $email = $this->onlyEmail($transport);
        $html = (string) $email->getHtmlBody();
        $this->assertSame('grouped@example.test', $email->getTo()[0]->getAddress());
        $this->assertSame('Important Medication Safety Alert - Lot '.self::LOT, $email->getSubject());
        $this->assertStringContainsString('Order #'.$firstOrder->id, $html);
        $this->assertStringContainsString('Order #'.$secondOrder->id, $html);
        $this->assertMatchesRegularExpression('/>\s*2\s*</', $html);
        $this->assertMatchesRegularExpression('/>\s*4\s*</', $html);
    }

    public function test_bulk_alert_sends_one_isolated_message_per_customer(): void
    {
        $user = User::factory()->create();
        $medication = $this->createMedication('Affected Medicine', self::LOT);
        $firstCustomer = $this->createCustomer('First Buyer', 'first@example.test');
        $secondCustomer = $this->createCustomer('Second Buyer', 'second@example.test');
        $thirdCustomer = $this->createCustomer('Third Buyer', 'third@example.test');
        $firstOrder = $this->createOrder($firstCustomer, [[$medication, 1]]);
        $secondOrder = $this->createOrder($firstCustomer, [[$medication, 2]]);
        $thirdOrder = $this->createOrder($secondCustomer, [[$medication, 3]]);
        $fourthOrder = $this->createOrder($thirdCustomer, [[$medication, 4]]);
        $transport = $this->arrayTransport();

        $response = $this->sendBulk($user, [
            $firstOrder->id,
            $secondOrder->id,
            $thirdOrder->id,
            $fourthOrder->id,
        ]);

        $response
            ->assertOk()
            ->assertJsonPath('data.requested_orders', 4)
            ->assertJsonPath('data.affected_customers', 3)
            ->assertJsonPath('data.emails_sent', 3)
            ->assertJsonPath('data.orders_sent', 4)
            ->assertJsonCount(3, 'data.results');
        $this->assertDatabaseCount('alerts', 4);
        $this->assertCount(3, $transport->messages());
        $emails = $this->emailsByRecipient($transport);
        $firstHtml = (string) $emails['first@example.test']->getHtmlBody();
        $secondHtml = (string) $emails['second@example.test']->getHtmlBody();
        $thirdHtml = (string) $emails['third@example.test']->getHtmlBody();
        $this->assertStringContainsString('Order #'.$firstOrder->id, $firstHtml);
        $this->assertStringContainsString('Order #'.$secondOrder->id, $firstHtml);
        $this->assertStringNotContainsString('Second Buyer', $firstHtml);
        $this->assertStringNotContainsString('Order #'.$thirdOrder->id, $firstHtml);
        $this->assertStringContainsString('Order #'.$thirdOrder->id, $secondHtml);
        $this->assertStringNotContainsString('Order #'.$firstOrder->id, $secondHtml);
        $this->assertStringContainsString('Order #'.$fourthOrder->id, $thirdHtml);
        $this->assertStringNotContainsString('Order #'.$thirdOrder->id, $thirdHtml);
    }

    public function test_bulk_alert_email_contains_only_medications_from_requested_lot(): void
    {
        $user = User::factory()->create();
        $customer = $this->createCustomer();
        $firstAffected = $this->createMedication('First Affected', self::LOT);
        $secondAffected = $this->createMedication('Second Affected', self::LOT);
        $unaffected = $this->createMedication('Unrelated Medicine', 'OTHER-LOT');
        $order = $this->createOrder($customer, [
            [$firstAffected, 2],
            [$secondAffected, 6],
            [$unaffected, 10],
        ]);
        $transport = $this->arrayTransport();

        $this->sendBulk($user, [$order->id])->assertOk();

        $html = (string) $this->onlyEmail($transport)->getHtmlBody();
        $this->assertStringContainsString('Order #'.$order->id, $html);
        $this->assertStringContainsString('First Affected', $html);
        $this->assertStringContainsString('Second Affected', $html);
        $this->assertMatchesRegularExpression('/>\s*2\s*</', $html);
        $this->assertMatchesRegularExpression('/>\s*6\s*</', $html);
        $this->assertStringNotContainsString('Unrelated Medicine', $html);
        $this->assertDoesNotMatchRegularExpression('/>\s*10\s*</', $html);
    }

    public function test_duplicate_bulk_request_skips_existing_orders_without_new_email(): void
    {
        $user = User::factory()->create();
        $customer = $this->createCustomer();
        $medication = $this->createMedication('Affected Medicine', self::LOT);
        $firstOrder = $this->createOrder($customer, [[$medication, 1]]);
        $secondOrder = $this->createOrder($customer, [[$medication, 2]]);
        $transport = $this->arrayTransport();

        $this->sendBulk($user, [$firstOrder->id, $secondOrder->id])->assertOk();
        $secondResponse = $this->sendBulk($user, [$firstOrder->id, $secondOrder->id]);

        $secondResponse
            ->assertOk()
            ->assertJsonPath('data.emails_sent', 0)
            ->assertJsonPath('data.orders_sent', 0)
            ->assertJsonPath('data.results.0.order_ids', [])
            ->assertJsonPath('data.results.0.status', 'skipped')
            ->assertJsonPath('data.results.0.skipped_orders', [
                ['order_id' => $firstOrder->id, 'status' => Alert::STATUS_SENT],
                ['order_id' => $secondOrder->id, 'status' => Alert::STATUS_SENT],
            ]);
        $this->assertDatabaseCount('alerts', 2);
        $this->assertCount(1, $transport->messages());
    }

    public function test_bulk_alert_sends_only_new_orders_and_reports_historical_orders(): void
    {
        $user = User::factory()->create();
        $customer = $this->createCustomer();
        $medication = $this->createMedication('Affected Medicine', self::LOT);
        $historicalOrder = $this->createOrder($customer, [[$medication, 1]]);
        $newOrder = $this->createOrder($customer, [[$medication, 3]]);
        $this->createAlert($user, $customer, $historicalOrder, Alert::STATUS_SENT);
        $transport = $this->arrayTransport();

        $response = $this->sendBulk($user, [$historicalOrder->id, $newOrder->id]);

        $response
            ->assertOk()
            ->assertJsonPath('data.emails_sent', 1)
            ->assertJsonPath('data.orders_sent', 1)
            ->assertJsonPath('data.results.0.order_ids', [$newOrder->id])
            ->assertJsonPath('data.results.0.skipped_orders', [
                ['order_id' => $historicalOrder->id, 'status' => Alert::STATUS_SENT],
            ]);
        $this->assertDatabaseCount('alerts', 2);
        $html = (string) $this->onlyEmail($transport)->getHtmlBody();
        $this->assertStringContainsString('Order #'.$newOrder->id, $html);
        $this->assertStringNotContainsString('Order #'.$historicalOrder->id, $html);
    }

    #[DataProvider('historicalStatuses')]
    public function test_bulk_alert_skips_each_historical_status_without_modification(string $status): void
    {
        $user = User::factory()->create();
        $customer = $this->createCustomer();
        $medication = $this->createMedication('Affected Medicine', self::LOT);
        $order = $this->createOrder($customer, [[$medication, 1]]);
        $existing = $this->createAlert($user, $customer, $order, $status);
        $transport = $this->arrayTransport();

        $response = $this->sendBulk($user, [$order->id]);

        $response
            ->assertOk()
            ->assertJsonPath('data.emails_sent', 0)
            ->assertJsonPath('data.orders_sent', 0)
            ->assertJsonPath('data.results.0.status', 'skipped')
            ->assertJsonPath('data.results.0.skipped_orders.0.status', $status);
        $this->assertCount(0, $transport->messages());
        $this->assertSame($status, $existing->fresh()->status);
        $this->assertDatabaseCount('alerts', 1);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function historicalStatuses(): array
    {
        return [
            'pending' => [Alert::STATUS_PENDING],
            'sent' => [Alert::STATUS_SENT],
            'unconfirmed' => [Alert::STATUS_UNCONFIRMED],
        ];
    }

    public function test_individually_alerted_order_is_skipped_by_bulk_alert(): void
    {
        $user = User::factory()->create();
        $customer = $this->createCustomer();
        $medication = $this->createMedication('Affected Medicine', self::LOT);
        $order = $this->createOrder($customer, [[$medication, 1]]);
        $transport = $this->arrayTransport();

        $this->sendIndividual($user, $order)->assertCreated();
        $response = $this->sendBulk($user, [$order->id]);

        $response
            ->assertOk()
            ->assertJsonPath('data.emails_sent', 0)
            ->assertJsonPath('data.results.0.status', 'skipped');
        $this->assertDatabaseCount('alerts', 1);
        $this->assertCount(1, $transport->messages());
    }

    public function test_bulk_alerted_order_returns_409_from_individual_alert(): void
    {
        $user = User::factory()->create();
        $customer = $this->createCustomer();
        $medication = $this->createMedication('Affected Medicine', self::LOT);
        $order = $this->createOrder($customer, [[$medication, 1]]);
        $transport = $this->arrayTransport();

        $this->sendBulk($user, [$order->id])->assertOk();
        $response = $this->sendIndividual($user, $order);

        $response->assertConflict();
        $this->assertDatabaseCount('alerts', 1);
        $this->assertCount(1, $transport->messages());
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    #[DataProvider('invalidBulkPayloads')]
    public function test_bulk_alert_returns_422_for_invalid_payload(
        array $payload,
        string $invalidField,
    ): void {
        $user = User::factory()->create();
        $customer = $this->createCustomer();
        $medication = $this->createMedication('Affected Medicine', self::LOT);
        $order = $this->createOrder($customer, [[$medication, 1]]);
        $transport = $this->arrayTransport();
        $resolvedPayload = $this->resolveOrderPlaceholder($payload, $order->id);

        $response = $this->sendBulkPayload($user, $resolvedPayload);

        $response
            ->assertUnprocessable()
            ->assertJsonValidationErrors([$invalidField]);
        $this->assertDatabaseCount('alerts', 0);
        $this->assertCount(0, $transport->messages());
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function invalidBulkPayloads(): array
    {
        return [
            'order IDs are absent' => [['lot' => self::LOT], 'order_ids'],
            'order IDs are empty' => [['order_ids' => [], 'lot' => self::LOT], 'order_ids'],
            'order IDs are not an array' => [['order_ids' => '1', 'lot' => self::LOT], 'order_ids'],
            'order IDs are associative' => [['order_ids' => ['first' => '@order'], 'lot' => self::LOT], 'order_ids'],
            'order IDs are duplicated' => [['order_ids' => ['@order', '@order'], 'lot' => self::LOT], 'order_ids.0'],
            'order ID is invalid' => [['order_ids' => [0], 'lot' => self::LOT], 'order_ids.0'],
            'order does not exist' => [['order_ids' => [999999], 'lot' => self::LOT], 'order_ids.0'],
            'more than fifty orders' => [['order_ids' => range(1000, 1050), 'lot' => self::LOT], 'order_ids'],
            'lot is absent' => [['order_ids' => ['@order']], 'lot'],
            'lot has invalid type' => [['order_ids' => ['@order'], 'lot' => [self::LOT]], 'lot'],
            'lot exceeds maximum length' => [['order_ids' => ['@order'], 'lot' => str_repeat('L', 51)], 'lot'],
        ];
    }

    public function test_bulk_alert_accepts_exactly_fifty_orders(): void
    {
        $user = User::factory()->create();
        $customer = $this->createCustomer();
        $medication = $this->createMedication('Affected Medicine', self::LOT);
        $orderIds = [];

        for ($index = 1; $index <= 50; $index++) {
            $orderIds[] = $this->createOrder($customer, [[$medication, $index]])->id;
        }

        $transport = $this->arrayTransport();

        $response = $this->sendBulk($user, $orderIds);

        $response
            ->assertOk()
            ->assertJsonPath('data.requested_orders', 50)
            ->assertJsonPath('data.emails_sent', 1)
            ->assertJsonPath('data.orders_sent', 50);
        $this->assertDatabaseCount('alerts', 50);
        $this->assertCount(1, $transport->messages());
    }

    public function test_bulk_alert_validates_every_order_before_sending_any_email(): void
    {
        $user = User::factory()->create();
        $customer = $this->createCustomer();
        $affected = $this->createMedication('Affected Medicine', self::LOT);
        $unaffected = $this->createMedication('Unaffected Medicine', 'OTHER-LOT');
        $validOrder = $this->createOrder($customer, [[$affected, 1]]);
        $invalidOrder = $this->createOrder($customer, [[$unaffected, 2]]);
        $transport = $this->arrayTransport();

        $response = $this->sendBulk($user, [$validOrder->id, $invalidOrder->id]);

        $response
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['lot']);
        $this->assertDatabaseCount('alerts', 0);
        $this->assertCount(0, $transport->messages());
    }

    public function test_bulk_alert_reports_invalid_recipient_and_processes_valid_customers(): void
    {
        $user = User::factory()->create();
        $medication = $this->createMedication('Affected Medicine', self::LOT);
        $invalidCustomer = $this->createCustomer('Invalid Buyer', 'invalid-email');
        $validCustomer = $this->createCustomer('Valid Buyer', 'valid-buyer@example.test');
        $invalidOrder = $this->createOrder($invalidCustomer, [[$medication, 1]]);
        $validOrder = $this->createOrder($validCustomer, [[$medication, 2]]);
        $transport = $this->arrayTransport();

        $response = $this->sendBulk($user, [$invalidOrder->id, $validOrder->id]);

        $response
            ->assertOk()
            ->assertJsonPath('data.affected_customers', 2)
            ->assertJsonPath('data.emails_sent', 1)
            ->assertJsonPath('data.orders_sent', 1)
            ->assertJsonPath('data.results.0.status', 'invalid_recipient')
            ->assertJsonPath('data.results.1.status', 'sent');
        $this->assertDatabaseCount('alerts', 1);
        $this->assertDatabaseMissing('alerts', ['order_id' => $invalidOrder->id]);
        $this->assertDatabaseHas('alerts', [
            'order_id' => $validOrder->id,
            'status' => Alert::STATUS_SENT,
        ]);
        $email = $this->onlyEmail($transport);
        $this->assertSame('valid-buyer@example.test', $email->getTo()[0]->getAddress());
    }

    public function test_bulk_alert_continues_after_individual_customer_transport_failure(): void
    {
        $user = User::factory()->create();
        $medication = $this->createMedication('Affected Medicine', self::LOT);
        $successfulCustomer = $this->createCustomer('Successful Buyer', 'success@example.test');
        $failedCustomer = $this->createCustomer('Failed Buyer', 'failed@example.test');
        $successfulOrder = $this->createOrder($successfulCustomer, [[$medication, 1]]);
        $failedOrder = $this->createOrder($failedCustomer, [[$medication, 2]]);
        $successfulMessages = [];
        $transport = Mockery::mock(TransportInterface::class);
        $transport->shouldReceive('send')->twice()->andReturnUsing(
            function (RawMessage $message, ?Envelope $envelope = null) use (&$successfulMessages): SymfonySentMessage {
                $resolvedEnvelope = $envelope ?? Envelope::create($message);
                $recipient = $resolvedEnvelope->getRecipients()[0]->getAddress();

                if ($recipient === 'failed@example.test') {
                    throw new RuntimeException('Selected recipient transport failure.');
                }

                $sentMessage = new SymfonySentMessage($message, $resolvedEnvelope);
                $successfulMessages[] = $sentMessage;

                return $sentMessage;
            },
        );
        Mail::mailer()->setSymfonyTransport($transport);

        $response = $this->sendBulk($user, [$successfulOrder->id, $failedOrder->id]);

        $response
            ->assertOk()
            ->assertJsonPath('data.emails_sent', 1)
            ->assertJsonPath('data.orders_sent', 1)
            ->assertJsonPath('data.results.0.status', 'sent')
            ->assertJsonPath('data.results.1.status', 'unconfirmed');
        $this->assertCount(1, $successfulMessages);
        $this->assertDatabaseHas('alerts', [
            'order_id' => $successfulOrder->id,
            'status' => Alert::STATUS_SENT,
        ]);
        $this->assertNotNull(Alert::query()->where('order_id', $successfulOrder->id)->value('sent_at'));
        $this->assertDatabaseHas('alerts', [
            'order_id' => $failedOrder->id,
            'status' => Alert::STATUS_UNCONFIRMED,
            'sent_at' => null,
        ]);
    }

    public function test_bulk_alert_marks_null_transport_result_as_unconfirmed(): void
    {
        $user = User::factory()->create();
        $customer = $this->createCustomer();
        $medication = $this->createMedication('Affected Medicine', self::LOT);
        $order = $this->createOrder($customer, [[$medication, 1]]);
        $transport = Mockery::mock(TransportInterface::class);
        $transport->shouldReceive('send')->once()->andReturnNull();
        Mail::mailer()->setSymfonyTransport($transport);

        $response = $this->sendBulk($user, [$order->id]);

        $response
            ->assertOk()
            ->assertJsonPath('data.emails_sent', 0)
            ->assertJsonPath('data.orders_sent', 0)
            ->assertJsonPath('data.results.0.status', 'unconfirmed');
        $this->assertDatabaseHas('alerts', [
            'order_id' => $order->id,
            'status' => Alert::STATUS_UNCONFIRMED,
            'sent_at' => null,
        ]);
    }

    private function createCustomer(
        string $name = 'Bulk Customer',
        string $email = 'bulk-customer@example.test',
    ): Customer {
        return Customer::query()->create([
            'name' => $name,
            'email' => $email,
            'phone' => '+1-555-0103',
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
    private function createOrder(
        Customer $customer,
        array $items,
        string $purchaseDate = '2026-12-01',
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
        string $status,
    ): Alert {
        return Alert::query()->create([
            'user_id' => $user->id,
            'customer_id' => $customer->id,
            'order_id' => $order->id,
            'lot_number' => self::LOT,
            'recipient_email' => $customer->email,
            'status' => $status,
            'sent_at' => $status === Alert::STATUS_SENT ? '2026-12-01 09:00:00' : null,
        ]);
    }

    private function arrayTransport(): ArrayTransport
    {
        $transport = Mail::mailer()->getSymfonyTransport();
        $this->assertInstanceOf(ArrayTransport::class, $transport);
        $transport->flush();

        return $transport;
    }

    private function onlyEmail(ArrayTransport $transport): Email
    {
        $this->assertCount(1, $transport->messages());
        $message = $transport->messages()->sole()->getOriginalMessage();
        $this->assertInstanceOf(Email::class, $message);

        return $message;
    }

    /**
     * @return array<string, Email>
     */
    private function emailsByRecipient(ArrayTransport $transport): array
    {
        $emails = [];

        foreach ($transport->messages() as $sentMessage) {
            $email = $sentMessage->getOriginalMessage();
            $this->assertInstanceOf(Email::class, $email);
            $emails[$email->getTo()[0]->getAddress()] = $email;
        }

        return $emails;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function resolveOrderPlaceholder(array $payload, int $orderId): array
    {
        if (isset($payload['order_ids']) && is_array($payload['order_ids'])) {
            $payload['order_ids'] = array_map(
                static fn (mixed $value): mixed => $value === '@order' ? $orderId : $value,
                $payload['order_ids'],
            );
        }

        return $payload;
    }

    /**
     * @param  array<int, int>  $orderIds
     */
    private function sendBulk(User $user, array $orderIds): TestResponse
    {
        return $this->sendBulkPayload($user, [
            'order_ids' => $orderIds,
            'lot' => self::LOT,
        ]);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function sendBulkPayload(User $user, array $payload): TestResponse
    {
        return $this
            ->actingAs($user, 'web')
            ->withHeader('Origin', 'http://localhost:8000')
            ->postJson('/api/alerts/bulk', $payload);
    }

    private function sendIndividual(User $user, Order $order): TestResponse
    {
        return $this
            ->actingAs($user, 'web')
            ->withHeader('Origin', 'http://localhost:8000')
            ->postJson('/api/alerts/send', [
                'order_id' => $order->id,
                'lot' => self::LOT,
            ]);
    }
}
