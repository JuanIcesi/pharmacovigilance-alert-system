<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class TestingEnvironmentTest extends TestCase
{
    use RefreshDatabase;

    public function test_uses_the_isolated_mysql_testing_environment(): void
    {
        $identity = (array) DB::selectOne(
            'SELECT DATABASE() AS database_name, CURRENT_USER() AS authenticated_user',
        );
        $authenticatedUser = (string) $identity['authenticated_user'];

        $this->assertSame('testing', app()->environment());
        $this->assertSame('mysql', DB::getDefaultConnection());
        $this->assertSame('pharmacovigilance_test', $identity['database_name']);
        $this->assertSame('pharmacovigilance_test_user', strstr($authenticatedUser, '@', true));
    }

    public function test_uses_isolated_session_cache_mail_and_queue_services(): void
    {
        $this->assertSame('array', config('session.driver'));
        $this->assertSame('array', config('cache.default'));
        $this->assertSame('array', config('mail.default'));
        $this->assertSame('sync', config('queue.default'));
    }

    public function test_migrations_create_the_required_backend_schema(): void
    {
        $requiredTables = [
            'users',
            'customers',
            'medications',
            'orders',
            'order_items',
            'alerts',
        ];

        foreach ($requiredTables as $table) {
            $this->assertTrue(Schema::hasTable($table), "Expected table [{$table}] was not created.");
        }

        $this->assertTrue(Schema::hasColumns('alerts', [
            'user_id',
            'customer_id',
            'order_id',
            'lot_number',
            'recipient_email',
            'status',
            'sent_at',
        ]));
    }
}
