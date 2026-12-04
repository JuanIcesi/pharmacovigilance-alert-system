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
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\Email;
use Tests\TestCase;

class IndividualAlertTest extends TestCase
{
    use RefreshDatabase;

    private const LOT = 'LOT-INDIVIDUAL-001';

    public function test_individual_alert_sends_email_creates_audit_record_and_ignores_spoofed_fields(): void
    {
        $this->travelTo('2026-12-04 14:30:00');
        $user = User::factory()->create();
        $spoofedUser = User::factory()->create();
        $customer = $this->createCustomer(
            "Safe <script>alert('customer')</script>",
            'individual-recipient@example.test',
        );
        $otherCustomer = $this->createCustomer('Other Buyer', 'other-buyer@example.test');
        $firstAffected = $this->createMedication(
            "Affected <script>alert('medicine')</script>",
            self::LOT,
        );
        $secondAffected = $this->createMedication('Second Affected Medicine', self::LOT);
        $unaffected = $this->createMedication('Unrelated Medicine', 'OTHER-LOT');
        $order = $this->createOrder($customer, [
            [$firstAffected, 2],
            [$secondAffected, 5],
            [$unaffected, 9],
        ]);
        $otherOrder = $this->createOrder($otherCustomer, [[$firstAffected, 7]]);
        $transport = $this->arrayTransport();

        $response = $this->sendIndividual($user, [
            'order_id' => $order->id,
            'lot' => self::LOT,
            'user_id' => $spoofedUser->id,
            'customer_id' => $otherCustomer->id,
            'recipient_email' => 'attacker@example.test',
            'status' => Alert::STATUS_PENDING,
            'sent_at' => null,
        ]);

        $response
            ->assertCreated()
            ->assertJsonPath('message', 'Safety alert sent successfully.')
            ->assertJsonPath('data.order_id', $order->id)
            ->assertJsonPath('data.customer_id', $customer->id)
            ->assertJsonPath('data.lot_number', self::LOT)
            ->assertJsonPath('data.recipient_email', 'individual-recipient@example.test')
            ->assertJsonPath('data.status', Alert::STATUS_SENT);
        $this->assertIsInt($response->json('data.id'));
        $this->assertNotNull($response->json('data.sent_at'));
        $this->assertDatabaseCount('alerts', 1);
        $this->assertDatabaseHas('alerts', [
            'id' => $response->json('data.id'),
            'user_id' => $user->id,
            'customer_id' => $customer->id,
            'order_id' => $order->id,
            'lot_number' => self::LOT,
            'recipient_email' => 'individual-recipient@example.test',
            'status' => Alert::STATUS_SENT,
        ]);
        $alert = Alert::query()->sole();
        $this->assertNotNull($alert->sent_at);

        $email = $this->onlyEmail($transport);
        $html = (string) $email->getHtmlBody();
        $this->assertSame('individual-recipient@example.test', $email->getTo()[0]->getAddress());
        $this->assertSame('Important Medication Safety Alert - Lot '.self::LOT, $email->getSubject());
        $this->assertStringContainsString('&lt;script&gt;', $html);
        $this->assertStringNotContainsString("<script>alert('customer')</script>", $html);
        $this->assertStringNotContainsString("<script>alert('medicine')</script>", $html);
        $this->assertStringContainsString('Order ID:</strong> #'.$order->id, $html);
        $this->assertStringContainsString(self::LOT, $html);
        $this->assertStringContainsString('Second Affected Medicine', $html);
        $this->assertMatchesRegularExpression('/>\s*5\s*</', $html);
        $this->assertStringContainsString('Recommended action', $html);
        $this->assertStringContainsString('contact your', $html);
        $this->assertStringNotContainsString('Unrelated Medicine', $html);
        $this->assertStringNotContainsString('Other Buyer', $html);
        $this->assertStringNotContainsString('Order ID:</strong> #'.$otherOrder->id, $html);
        $this->assertStringNotContainsString('attacker@example.test', $html);
    }

    public function test_duplicate_individual_alert_returns_409_without_another_email(): void
    {
        $user = User::factory()->create();
        $customer = $this->createCustomer();
        $medication = $this->createMedication('Affected Medicine', self::LOT);
        $order = $this->createOrder($customer, [[$medication, 1]]);
        $transport = $this->arrayTransport();

        $firstResponse = $this->sendIndividual($user, [
            'order_id' => $order->id,
            'lot' => self::LOT,
        ]);
        $originalAlert = Alert::query()->sole();
        $secondResponse = $this->sendIndividual($user, [
            'order_id' => $order->id,
            'lot' => self::LOT,
        ]);

        $firstResponse->assertCreated();
        $secondResponse
            ->assertConflict()
            ->assertJsonPath('message', 'An alert already exists for this order and lot.');
        $this->assertDatabaseCount('alerts', 1);
        $this->assertCount(1, $transport->messages());
        $preservedAlert = Alert::query()->sole();
        $this->assertSame($originalAlert->id, $preservedAlert->id);
        $this->assertSame(Alert::STATUS_SENT, $preservedAlert->status);
        $this->assertNotNull($preservedAlert->sent_at);
    }

    #[DataProvider('historicalStatuses')]
    public function test_historical_individual_alert_returns_409_without_modifying_record(
        string $status,
    ): void {
        $user = User::factory()->create();
        $customer = $this->createCustomer();
        $medication = $this->createMedication('Affected Medicine', self::LOT);
        $order = $this->createOrder($customer, [[$medication, 1]]);
        $sentAt = $status === Alert::STATUS_SENT ? '2026-12-01 09:00:00' : null;
        $alert = $this->createAlert($user, $customer, $order, self::LOT, $status, $sentAt);
        $transport = $this->arrayTransport();

        $response = $this->sendIndividual($user, [
            'order_id' => $order->id,
            'lot' => self::LOT,
        ]);

        $response->assertConflict();
        $this->assertDatabaseCount('alerts', 1);
        $this->assertCount(0, $transport->messages());
        $preservedAlert = $alert->fresh();
        $this->assertSame($status, $preservedAlert->status);
        $this->assertSame($alert->sent_at?->toISOString(), $preservedAlert->sent_at?->toISOString());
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

    public function test_same_order_allows_independent_alerts_for_different_lots(): void
    {
        $user = User::factory()->create();
        $customer = $this->createCustomer();
        $firstMedication = $this->createMedication('First Medicine', self::LOT);
        $secondMedication = $this->createMedication('Second Medicine', 'LOT-INDIVIDUAL-002');
        $order = $this->createOrder($customer, [
            [$firstMedication, 2],
            [$secondMedication, 4],
        ]);
        $transport = $this->arrayTransport();

        $this->sendIndividual($user, ['order_id' => $order->id, 'lot' => self::LOT])
            ->assertCreated();
        $this->sendIndividual($user, ['order_id' => $order->id, 'lot' => 'LOT-INDIVIDUAL-002'])
            ->assertCreated();

        $this->assertDatabaseCount('alerts', 2);
        $this->assertDatabaseHas('alerts', ['order_id' => $order->id, 'lot_number' => self::LOT]);
        $this->assertDatabaseHas('alerts', [
            'order_id' => $order->id,
            'lot_number' => 'LOT-INDIVIDUAL-002',
        ]);
        $this->assertCount(2, $transport->messages());
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    #[DataProvider('invalidIndividualPayloads')]
    public function test_individual_alert_returns_422_for_invalid_payload(
        array $payload,
        string $invalidField,
    ): void {
        $user = User::factory()->create();
        $customer = $this->createCustomer();
        $medication = $this->createMedication('Affected Medicine', self::LOT);
        $order = $this->createOrder($customer, [[$medication, 1]]);
        $transport = $this->arrayTransport();
        $resolvedPayload = array_map(
            static fn (mixed $value): mixed => $value === '@order' ? $order->id : $value,
            $payload,
        );

        $response = $this->sendIndividual($user, $resolvedPayload);

        $response
            ->assertUnprocessable()
            ->assertJsonValidationErrors([$invalidField]);
        $this->assertDatabaseCount('alerts', 0);
        $this->assertCount(0, $transport->messages());
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function invalidIndividualPayloads(): array
    {
        return [
            'order ID is absent' => [['lot' => self::LOT], 'order_id'],
            'order ID is invalid' => [['order_id' => 0, 'lot' => self::LOT], 'order_id'],
            'order does not exist' => [['order_id' => 999999, 'lot' => self::LOT], 'order_id'],
            'lot is absent' => [['order_id' => '@order'], 'lot'],
            'lot is empty' => [['order_id' => '@order', 'lot' => ''], 'lot'],
            'lot has invalid type' => [['order_id' => '@order', 'lot' => [self::LOT]], 'lot'],
            'lot exceeds maximum length' => [['order_id' => '@order', 'lot' => 'L'.str_repeat('X', 50)], 'lot'],
            'lot does not belong to order' => [['order_id' => '@order', 'lot' => 'OTHER-LOT'], 'lot'],
        ];
    }

    public function test_individual_alert_returns_422_for_invalid_customer_email(): void
    {
        $user = User::factory()->create();
        $customer = $this->createCustomer('Invalid Recipient', 'not-an-email');
        $medication = $this->createMedication('Affected Medicine', self::LOT);
        $order = $this->createOrder($customer, [[$medication, 1]]);
        $transport = $this->arrayTransport();

        $response = $this->sendIndividual($user, [
            'order_id' => $order->id,
            'lot' => self::LOT,
        ]);

        $response
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['order_id'])
            ->assertJsonPath('errors.order_id.0', 'The customer does not have a valid email address.');
        $this->assertDatabaseCount('alerts', 0);
        $this->assertCount(0, $transport->messages());
    }

    public function test_failed_mail_transport_returns_503_and_marks_alert_unconfirmed(): void
    {
        $user = User::factory()->create();
        $customer = $this->createCustomer();
        $medication = $this->createMedication('Affected Medicine', self::LOT);
        $order = $this->createOrder($customer, [[$medication, 1]]);
        $transport = Mockery::mock(TransportInterface::class);
        $transport->shouldReceive('send')->once()->andThrow(new RuntimeException('Transport failed.'));
        Mail::mailer()->setSymfonyTransport($transport);

        $response = $this->sendIndividual($user, [
            'order_id' => $order->id,
            'lot' => self::LOT,
        ]);
        $repeatResponse = $this->sendIndividual($user, [
            'order_id' => $order->id,
            'lot' => self::LOT,
        ]);

        $response
            ->assertServiceUnavailable()
            ->assertJsonPath(
                'message',
                'The email delivery could not be confirmed. Manual review is required.',
            );
        $repeatResponse->assertConflict();
        $this->assertDatabaseCount('alerts', 1);
        $this->assertDatabaseHas('alerts', [
            'user_id' => $user->id,
            'customer_id' => $customer->id,
            'order_id' => $order->id,
            'recipient_email' => $customer->email,
            'status' => Alert::STATUS_UNCONFIRMED,
            'sent_at' => null,
        ]);
    }

    public function test_unconfirmed_mail_transport_returns_503_and_does_not_mark_alert_sent(): void
    {
        $user = User::factory()->create();
        $customer = $this->createCustomer();
        $medication = $this->createMedication('Affected Medicine', self::LOT);
        $order = $this->createOrder($customer, [[$medication, 1]]);
        $transport = Mockery::mock(TransportInterface::class);
        $transport->shouldReceive('send')->once()->andReturnNull();
        Mail::mailer()->setSymfonyTransport($transport);

        $response = $this->sendIndividual($user, [
            'order_id' => $order->id,
            'lot' => self::LOT,
        ]);

        $response->assertServiceUnavailable();
        $this->assertDatabaseCount('alerts', 1);
        $this->assertDatabaseHas('alerts', [
            'order_id' => $order->id,
            'status' => Alert::STATUS_UNCONFIRMED,
            'sent_at' => null,
        ]);
    }

    private function createCustomer(
        string $name = 'Individual Customer',
        string $email = 'individual-customer@example.test',
    ): Customer {
        return Customer::query()->create([
            'name' => $name,
            'email' => $email,
            'phone' => '+1-555-0101',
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
    private function createOrder(Customer $customer, array $items): Order
    {
        $order = Order::query()->create([
            'customer_id' => $customer->id,
            'purchase_date' => '2026-12-01',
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
     * @param  array<string, mixed>  $payload
     */
    private function sendIndividual(User $user, array $payload): TestResponse
    {
        return $this
            ->actingAs($user, 'web')
            ->withHeader('Origin', 'http://localhost:8000')
            ->postJson('/api/alerts/send', $payload);
    }
}
