<?php

namespace Tests\Feature\Auth;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ProtectedEndpointsTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @param  array<string, mixed>  $payload
     */
    #[DataProvider('protectedEndpoints')]
    public function test_unauthenticated_user_receives_401_from_protected_endpoint(
        string $method,
        string $uri,
        array $payload,
    ): void {
        Mail::fake();

        $response = $this
            ->withHeaders([
                'Origin' => 'http://localhost:8000',
                'Referer' => 'http://localhost:8000/pharmacovigilance/orders',
            ])
            ->json($method, $uri, $payload);

        $response
            ->assertUnauthorized()
            ->assertHeader('Content-Type', 'application/json')
            ->assertHeaderMissing('Location')
            ->assertHeaderMissing('Content-Disposition')
            ->assertExactJson([
                'message' => 'Unauthenticated.',
            ]);
        $this->assertDatabaseCount('alerts', 0);
        Mail::assertNothingSent();
    }

    /**
     * @return array<string, array{string, string, array<string, mixed>}>
     */
    public static function protectedEndpoints(): array
    {
        $validSearchQuery = http_build_query([
            'lot' => 'LOT-001',
            'start_date' => '2026-01-01',
            'end_date' => '2026-01-31',
        ]);

        return [
            'profile' => ['GET', '/api/user', []],
            'logout' => ['POST', '/api/logout', []],
            'medication search' => ['GET', "/api/medications/search?{$validSearchQuery}", []],
            'orders search' => ['GET', "/api/orders?{$validSearchQuery}", []],
            'order details' => ['GET', '/api/orders/1', []],
            'customer details' => ['GET', '/api/customers/1', []],
            'single alert' => [
                'POST',
                '/api/alerts/send',
                [
                    'order_id' => 1,
                    'lot' => 'LOT-001',
                ],
            ],
            'bulk alert' => [
                'POST',
                '/api/alerts/bulk',
                [
                    'order_ids' => [1],
                    'lot' => 'LOT-001',
                ],
            ],
            'CSV export' => ['GET', "/api/orders/export?{$validSearchQuery}", []],
        ];
    }
}
