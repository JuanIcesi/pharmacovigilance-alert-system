<?php

namespace Tests\Feature\Customers;

use App\Models\Customer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class CustomerDetailsTest extends TestCase
{
    use RefreshDatabase;

    public function test_existing_customer_returns_expected_details(): void
    {
        $this->authenticate();
        $customer = $this->createCustomer(
            'Detailed Customer',
            'detailed@example.test',
            '+1-555-0123',
        );

        $response = $this->getCustomer($customer->id);

        $response->assertOk()->assertExactJson([
            'data' => [
                'id' => $customer->id,
                'name' => 'Detailed Customer',
                'email' => 'detailed@example.test',
                'phone' => '+1-555-0123',
            ],
        ]);
    }

    public function test_customer_details_support_nullable_phone(): void
    {
        $this->authenticate();
        $customer = $this->createCustomer(
            'Customer Without Phone',
            'nullable@example.test',
            null,
        );

        $response = $this->getCustomer($customer->id);

        $response
            ->assertOk()
            ->assertJsonPath('data.id', $customer->id)
            ->assertJsonPath('data.phone', null);
    }

    public function test_customer_details_do_not_include_another_customer(): void
    {
        $this->authenticate();
        $requestedCustomer = $this->createCustomer('Requested Customer', 'requested@example.test');
        $otherCustomer = $this->createCustomer('Other Customer', 'other@example.test');

        $response = $this->getCustomer($requestedCustomer->id);

        $response
            ->assertOk()
            ->assertJsonPath('data.id', $requestedCustomer->id)
            ->assertJsonMissing(['id' => $otherCustomer->id])
            ->assertJsonMissing(['email' => 'other@example.test']);
    }

    public function test_missing_customer_returns_404_json_without_private_data(): void
    {
        $this->authenticate();

        $response = $this->getCustomer(999999);

        $response
            ->assertNotFound()
            ->assertHeader('Content-Type', 'application/json')
            ->assertJsonStructure(['message'])
            ->assertJsonMissingPaths(['data', 'email', 'phone']);
    }

    public function test_non_numeric_customer_identifier_respects_route_constraint(): void
    {
        $this->authenticate();

        $response = $this->getCustomer('not-a-number');

        $response
            ->assertNotFound()
            ->assertHeader('Content-Type', 'application/json')
            ->assertJsonStructure(['message'])
            ->assertJsonMissingPath('data');
    }

    private function authenticate(): void
    {
        $this->actingAs(User::factory()->create(), 'web');
    }

    private function createCustomer(
        string $name,
        string $email,
        ?string $phone = '+1-555-0199',
    ): Customer {
        return Customer::query()->create([
            'name' => $name,
            'email' => $email,
            'phone' => $phone,
        ]);
    }

    private function getCustomer(int|string $customerId): TestResponse
    {
        return $this
            ->withHeader('Origin', 'http://localhost:8000')
            ->getJson("/api/customers/{$customerId}");
    }
}
