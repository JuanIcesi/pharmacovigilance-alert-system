<?php

namespace Tests;

use Illuminate\Database\Connection;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;
use Throwable;

abstract class TestCase extends BaseTestCase
{
    private const TEST_DATABASE = 'pharmacovigilance_test';

    private const TEST_DATABASE_USER = 'pharmacovigilance_test_user';

    public function createApplication(): Application
    {
        $application = parent::createApplication();

        $this->guardTestingEnvironment($application);

        return $application;
    }

    private function guardTestingEnvironment(Application $application): void
    {
        if ($application->configurationIsCached()) {
            throw new RuntimeException(
                'Testing is blocked because Laravel configuration is cached. Remove the incompatible cache before running tests.',
            );
        }

        $expectedConfiguration = [
            'app.env' => 'testing',
            'app.debug' => false,
            'app.url' => 'http://localhost:8000',
            'database.default' => 'mysql',
            'database.connections.mysql.driver' => 'mysql',
            'database.connections.mysql.host' => '127.0.0.1',
            'database.connections.mysql.port' => '3307',
            'database.connections.mysql.database' => self::TEST_DATABASE,
            'database.connections.mysql.username' => self::TEST_DATABASE_USER,
            'mail.default' => 'array',
            'session.driver' => 'array',
            'cache.default' => 'array',
            'queue.default' => 'sync',
        ];

        foreach ($expectedConfiguration as $key => $expectedValue) {
            $actualValue = $application['config']->get($key);

            if ($actualValue !== $expectedValue) {
                throw new RuntimeException(sprintf(
                    'Testing is blocked because configuration [%s] does not match the isolated testing environment.',
                    $key,
                ));
            }
        }

        if (! $application->environment('testing')) {
            throw new RuntimeException('Testing is blocked because the effective application environment is not testing.');
        }

        foreach (['database.connections.mysql.url', 'database.connections.mysql.unix_socket'] as $key) {
            if (! in_array($application['config']->get($key), [null, ''], true)) {
                throw new RuntimeException(sprintf(
                    'Testing is blocked because configuration [%s] could redirect the database connection.',
                    $key,
                ));
            }
        }

        try {
            /** @var Connection $connection */
            $connection = $application['db']->connection('mysql');
            $identity = (array) $connection->selectOne(
                'SELECT DATABASE() AS database_name, CURRENT_USER() AS authenticated_user',
            );
            $grants = $connection->select('SHOW GRANTS');
        } catch (Throwable $exception) {
            throw new RuntimeException(
                'Testing is blocked because the isolated MySQL connection could not be verified.',
                previous: $exception,
            );
        }

        if (($identity['database_name'] ?? null) !== self::TEST_DATABASE) {
            throw new RuntimeException('Testing is blocked because MySQL selected an unexpected database.');
        }

        $authenticatedUser = (string) ($identity['authenticated_user'] ?? '');
        $separatorPosition = strpos($authenticatedUser, '@');
        $authenticatedUsername = $separatorPosition === false
            ? $authenticatedUser
            : substr($authenticatedUser, 0, $separatorPosition);

        if ($authenticatedUsername !== self::TEST_DATABASE_USER) {
            throw new RuntimeException('Testing is blocked because MySQL authenticated an unexpected user.');
        }

        $this->guardDatabaseGrants($grants);
    }

    /**
     * @param  array<int, object>  $grantRows
     */
    private function guardDatabaseGrants(array $grantRows): void
    {
        $schemaPrivileges = [];

        foreach ($grantRows as $grantRow) {
            $grant = (string) array_values((array) $grantRow)[0];

            if (str_contains(strtoupper($grant), 'WITH GRANT OPTION')) {
                throw new RuntimeException('Testing is blocked because the MySQL user can grant privileges.');
            }

            if (preg_match('/\sON\s+(.+?)\s+TO\s/i', $grant, $targetMatches) !== 1) {
                throw new RuntimeException('Testing is blocked because an unexpected MySQL grant was detected.');
            }

            $target = str_replace(['`', '\\_', '\\%'], ['', '_', '%'], trim($targetMatches[1]));

            if ($target === '*.*') {
                if (preg_match('/^GRANT\s+USAGE\s+ON\s+\*\.\*\s+TO\s/i', $grant) !== 1) {
                    throw new RuntimeException('Testing is blocked because the MySQL user has global privileges.');
                }

                continue;
            }

            if ($target !== self::TEST_DATABASE.'.*') {
                throw new RuntimeException('Testing is blocked because the MySQL user can access an unexpected schema.');
            }

            if (preg_match('/^GRANT\s+(.+?)\s+ON\s+/i', $grant, $privilegeMatches) !== 1) {
                throw new RuntimeException('Testing is blocked because the MySQL schema privileges could not be verified.');
            }

            $schemaPrivileges = array_merge(
                $schemaPrivileges,
                array_map('trim', explode(',', strtoupper($privilegeMatches[1]))),
            );
        }

        if (in_array('ALL PRIVILEGES', $schemaPrivileges, true)) {
            return;
        }

        $requiredPrivileges = [
            'SELECT',
            'INSERT',
            'UPDATE',
            'DELETE',
            'CREATE',
            'DROP',
            'REFERENCES',
            'INDEX',
            'ALTER',
        ];

        if (array_diff($requiredPrivileges, array_unique($schemaPrivileges)) !== []) {
            throw new RuntimeException(
                'Testing is blocked because the MySQL user lacks required privileges on the isolated database.',
            );
        }
    }
}
