<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    private const FRONTEND_ORIGIN = 'http://localhost:8000';

    public function test_user_can_login_with_valid_credentials(): void
    {
        $password = 'Correct-password-123';
        $user = User::factory()->create([
            'name' => 'Test User',
            'username' => 'test-user',
            'password' => $password,
        ]);

        $this->assertNotSame($password, $user->getRawOriginal('password'));
        $this->assertTrue(Hash::check($password, $user->getRawOriginal('password')));

        $response = $this->withStatefulHeaders()->postJson('/api/login', [
            'username' => $user->username,
            'password' => $password,
        ]);

        $response
            ->assertOk()
            ->assertExactJson([
                'message' => 'Login successful.',
                'user' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'username' => $user->username,
                ],
            ])
            ->assertJsonMissingPaths([
                'user.password',
                'user.remember_token',
            ]);
        $this->assertAuthenticatedAs($user, 'web');
    }

    public function test_user_cannot_login_with_invalid_password(): void
    {
        $user = User::factory()->create([
            'password' => 'Correct-password-123',
        ]);

        $response = $this->withStatefulHeaders()->postJson('/api/login', [
            'username' => $user->username,
            'password' => 'Incorrect-password-123',
        ]);

        $response
            ->assertUnauthorized()
            ->assertExactJson([
                'message' => 'Invalid username or password.',
            ])
            ->assertJsonMissingPaths([
                'user',
                'password',
                'remember_token',
            ]);
        $this->assertGuest('web');
    }

    public function test_nonexistent_user_receives_the_same_invalid_credentials_response(): void
    {
        $response = $this->withStatefulHeaders()->postJson('/api/login', [
            'username' => 'nonexistent-user',
            'password' => 'Incorrect-password-123',
        ]);

        $response
            ->assertUnauthorized()
            ->assertExactJson([
                'message' => 'Invalid username or password.',
            ])
            ->assertJsonMissingPaths([
                'user',
                'password',
                'remember_token',
            ]);
        $this->assertGuest('web');
    }

    public function test_login_returns_422_when_username_is_missing(): void
    {
        $response = $this->withStatefulHeaders()->postJson('/api/login', [
            'password' => 'Correct-password-123',
        ]);

        $response
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['username'])
            ->assertJsonPath('errors.username.0', 'The username is required.');
        $this->assertGuest('web');
    }

    public function test_login_returns_422_when_password_is_missing(): void
    {
        $response = $this->withStatefulHeaders()->postJson('/api/login', [
            'username' => 'test-user',
        ]);

        $response
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['password'])
            ->assertJsonPath('errors.password.0', 'The password is required.');
        $this->assertGuest('web');
    }

    /**
     * @param  array{username: mixed, password: mixed}  $credentials
     */
    #[DataProvider('invalidCredentialTypes')]
    public function test_login_returns_422_for_invalid_credential_types(
        array $credentials,
        string $invalidField,
    ): void {
        $response = $this->withStatefulHeaders()->postJson('/api/login', $credentials);

        $response
            ->assertUnprocessable()
            ->assertJsonValidationErrors([$invalidField]);
        $this->assertGuest('web');
    }

    /**
     * @return array<string, array{array{username: mixed, password: mixed}, string}>
     */
    public static function invalidCredentialTypes(): array
    {
        return [
            'username is an array' => [
                [
                    'username' => ['test-user'],
                    'password' => 'Correct-password-123',
                ],
                'username',
            ],
            'password is an array' => [
                [
                    'username' => 'test-user',
                    'password' => ['Correct-password-123'],
                ],
                'password',
            ],
        ];
    }

    #[DataProvider('credentialsExceedingMaximumLength')]
    public function test_login_returns_422_when_a_credential_exceeds_its_maximum_length(
        string $username,
        string $password,
        string $invalidField,
    ): void {
        $response = $this->withStatefulHeaders()->postJson('/api/login', [
            'username' => $username,
            'password' => $password,
        ]);

        $response
            ->assertUnprocessable()
            ->assertJsonValidationErrors([$invalidField]);
        $this->assertGuest('web');
    }

    /**
     * @return array<string, array{string, string, string}>
     */
    public static function credentialsExceedingMaximumLength(): array
    {
        return [
            'username exceeds 50 characters' => [
                str_repeat('u', 51),
                'Correct-password-123',
                'username',
            ],
            'password exceeds 255 characters' => [
                'test-user',
                str_repeat('p', 256),
                'password',
            ],
        ];
    }

    public function test_authenticated_user_can_retrieve_profile(): void
    {
        $user = User::factory()->create([
            'name' => 'Authenticated User',
            'username' => 'authenticated-user',
        ]);

        $response = $this
            ->actingAs($user, 'web')
            ->withStatefulHeaders()
            ->getJson('/api/user');

        $response
            ->assertOk()
            ->assertExactJson([
                'user' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'username' => $user->username,
                ],
            ])
            ->assertJsonMissingPaths([
                'user.password',
                'user.remember_token',
            ]);
        $this->assertAuthenticatedAs($user, 'web');
    }

    public function test_unauthenticated_user_cannot_retrieve_profile(): void
    {
        $response = $this->withStatefulHeaders()->getJson('/api/user');

        $response
            ->assertUnauthorized()
            ->assertHeaderMissing('Location')
            ->assertExactJson([
                'message' => 'Unauthenticated.',
            ]);
        $this->assertGuest('web');
    }

    public function test_user_can_login_access_profile_logout_and_is_then_rejected(): void
    {
        $password = 'Correct-password-123';
        $user = User::factory()->create([
            'name' => 'Session User',
            'username' => 'session-user',
            'password' => $password,
        ]);

        $loginResponse = $this->withStatefulHeaders()->postJson('/api/login', [
            'username' => $user->username,
            'password' => $password,
        ]);
        $sessionAuthKey = Auth::guard('web')->getName();

        $loginResponse
            ->assertOk()
            ->assertSessionHas($sessionAuthKey, $user->getAuthIdentifier());
        $this->withStatefulHeaders()->getJson('/api/user')
            ->assertOk()
            ->assertJsonPath('user.id', $user->id);

        $logoutResponse = $this->withStatefulHeaders()->postJson('/api/logout');

        $logoutResponse
            ->assertOk()
            ->assertExactJson([
                'message' => 'Logout successful.',
            ])
            ->assertSessionMissing($sessionAuthKey);
        $this->assertGuest('web');

        // A production request resolves fresh guards; the test kernel reuses them across calls.
        Auth::forgetGuards();

        $this->withStatefulHeaders()->getJson('/api/user')
            ->assertUnauthorized()
            ->assertExactJson([
                'message' => 'Unauthenticated.',
            ]);
    }

    public function test_unauthenticated_user_cannot_logout(): void
    {
        $response = $this->withStatefulHeaders()->postJson('/api/logout');

        $response
            ->assertUnauthorized()
            ->assertExactJson([
                'message' => 'Unauthenticated.',
            ]);
        $this->assertGuest('web');
    }

    public function test_login_is_rate_limited_after_five_attempts(): void
    {
        $this->withServerVariables([
            'REMOTE_ADDR' => '198.51.100.10',
        ]);
        $credentials = [
            'username' => 'rate-limited-user',
            'password' => 'Incorrect-password-123',
        ];

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->withStatefulHeaders()->postJson('/api/login', $credentials)
                ->assertUnauthorized()
                ->assertExactJson([
                    'message' => 'Invalid username or password.',
                ]);
        }

        $this->withStatefulHeaders()->postJson('/api/login', $credentials)
            ->assertTooManyRequests()
            ->assertHeader('Retry-After');
    }

    private function withStatefulHeaders(): self
    {
        return $this->withHeaders([
            'Origin' => self::FRONTEND_ORIGIN,
            'Referer' => self::FRONTEND_ORIGIN.'/pharmacovigilance/login',
        ]);
    }
}
