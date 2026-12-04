<?php

namespace Tests;

use Illuminate\Database\Connection;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;
use Throwable;

/**
 * Base class for Laravel integration tests.
 *
 * Enforce an isolated MySQL testing environment before database lifecycle
 * operations can run. Fail closed when the connection, configuration,
 * identity or privileges cannot be verified.
 */
abstract class TestCase extends BaseTestCase
{
    private const TEST_DATABASE = 'pharmacovigilance_test';

    private const TEST_DATABASE_USER = 'pharmacovigilance_test_user';

    // With partial_revokes disabled, the escaped underscore identifies a
    // literal schema name rather than a MySQL database wildcard.
    private const TEST_DATABASE_GRANT_TARGET = '`pharmacovigilance\\_test`.*';

    private const TEST_DATABASE_GRANTEE = '`pharmacovigilance_test_user`@`%`';

    private const GLOBAL_USAGE_GRANT = 'GRANT USAGE ON *.* TO `pharmacovigilance_test_user`@`%`';

    public function createApplication(): Application
    {
        $application = parent::createApplication();
        // Verify isolation before RefreshDatabase can migrate or reset the schema.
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
                'SELECT DATABASE() AS database_name, CURRENT_USER() AS authenticated_user, '
                .'@@GLOBAL.partial_revokes AS partial_revokes',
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

        if ((int) ($identity['partial_revokes'] ?? -1) !== 0) {
            throw new RuntimeException(
                'Testing is blocked because MySQL partial_revokes is incompatible with the expected grant format.',
            );
        }

        $this->guardDatabaseGrants($grants);
    }

    /**
     * @param  array<int, object>  $grantRows
     */
    private function guardDatabaseGrants(array $grantRows): void
    {
        $grants = [];

        foreach ($grantRows as $grantRow) {
            $values = array_values((array) $grantRow);

            if (count($values) !== 1 || ! is_string($values[0]) || $values[0] === '') {
                throw new RuntimeException('Testing is blocked because a MySQL grant row is malformed.');
            }

            $grants[] = $values[0];
        }

        self::validateDatabaseGrants($grants);
    }

    /**
     * Validate the MySQL account privileges against the expected testing scope.
     *
     * Require global USAGE and sufficient privileges on the literal testing
     * schema. Reject unexpected grants, administrative access and ambiguous
     * schema targets before allowing database tests to proceed.
     *
     * @param  array<int, string>  $grants
     *
     * @throws RuntimeException If the grant configuration is unsafe or incomplete.
     */
    public static function validateDatabaseGrants(array $grants): void
    {
        $hasGlobalUsageGrant = false;
        $hasTestingSchemaGrant = false;
        $schemaPrivileges = [];
        $schemaGrantPattern = sprintf(
            '/^GRANT (.+) ON %s TO %s$/',
            preg_quote(self::TEST_DATABASE_GRANT_TARGET, '/'),
            preg_quote(self::TEST_DATABASE_GRANTEE, '/'),
        );

        foreach ($grants as $grant) {
            if (str_contains(strtoupper($grant), 'WITH GRANT OPTION')) {
                throw new RuntimeException('Testing is blocked because the MySQL user can grant privileges.');
            }

            if ($grant === self::GLOBAL_USAGE_GRANT) {
                if ($hasGlobalUsageGrant) {
                    throw new RuntimeException(
                        'Testing is blocked because duplicate global USAGE grants are ambiguous.',
                    );
                }

                $hasGlobalUsageGrant = true;

                continue;
            }

            if (preg_match('/^GRANT .+ ON \*\.\* TO .+$/', $grant) === 1) {
                throw new RuntimeException('Testing is blocked because the MySQL user has global privileges.');
            }

            if (preg_match($schemaGrantPattern, $grant, $privilegeMatches) !== 1) {
                throw new RuntimeException(
                    'Testing is blocked because an unexpected or ambiguous MySQL grant was detected.',
                );
            }

            $hasTestingSchemaGrant = true;
            $schemaPrivileges = array_merge(
                $schemaPrivileges,
                array_map('trim', explode(',', strtoupper($privilegeMatches[1]))),
            );
        }

        if (! $hasGlobalUsageGrant) {
            throw new RuntimeException(
                'Testing is blocked because the expected global USAGE grant is missing.',
            );
        }

        if (! $hasTestingSchemaGrant) {
            throw new RuntimeException(
                'Testing is blocked because the MySQL user lacks privileges on the isolated database.',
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
