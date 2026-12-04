<?php

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase as PHPUnitTestCase;
use RuntimeException;
use Tests\TestCase as ApplicationTestCase;

class TestingDatabaseGrantValidationTest extends PHPUnitTestCase
{
    private const GLOBAL_USAGE = 'GRANT USAGE ON *.* TO `pharmacovigilance_test_user`@`%`';

    private const SCHEMA_GRANTEE = ' TO `pharmacovigilance_test_user`@`%`';

    public function test_accepts_real_show_grants_output_for_testing_user(): void
    {
        $grants = [
            self::GLOBAL_USAGE,
            'GRANT ALL PRIVILEGES ON `pharmacovigilance\\_test`.*'.self::SCHEMA_GRANTEE,
        ];

        $this->assertNull(ApplicationTestCase::validateDatabaseGrants($grants));
    }

    public function test_accepts_explicit_required_privileges_on_literal_testing_schema(): void
    {
        $grants = [
            self::GLOBAL_USAGE,
            'GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, DROP, REFERENCES, INDEX, ALTER '
            .'ON `pharmacovigilance\\_test`.*'.self::SCHEMA_GRANTEE,
        ];

        $this->assertNull(ApplicationTestCase::validateDatabaseGrants($grants));
    }

    /**
     * @param  array<int, string>  $grants
     */
    #[DataProvider('unsafeGrantSets')]
    public function test_rejects_unsafe_or_ambiguous_grants(array $grants, string $message): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage($message);

        ApplicationTestCase::validateDatabaseGrants($grants);
    }

    /**
     * @return array<string, array{array<int, string>, string}>
     */
    public static function unsafeGrantSets(): array
    {
        $validSchemaGrant = 'GRANT ALL PRIVILEGES ON `pharmacovigilance\\_test`.*'.self::SCHEMA_GRANTEE;

        return [
            'unescaped underscore wildcard' => [
                [
                    self::GLOBAL_USAGE,
                    'GRANT ALL PRIVILEGES ON `pharmacovigilance_test`.*'.self::SCHEMA_GRANTEE,
                ],
                'unexpected or ambiguous MySQL grant',
            ],
            'percent wildcard' => [
                [
                    self::GLOBAL_USAGE,
                    'GRANT ALL PRIVILEGES ON `pharmacovigilance%`.*'.self::SCHEMA_GRANTEE,
                ],
                'unexpected or ambiguous MySQL grant',
            ],
            'development schema' => [
                [
                    self::GLOBAL_USAGE,
                    'GRANT ALL PRIVILEGES ON `pharmacovigilance`.*'.self::SCHEMA_GRANTEE,
                ],
                'unexpected or ambiguous MySQL grant',
            ],
            'schema matching underscore wildcard' => [
                [
                    self::GLOBAL_USAGE,
                    'GRANT ALL PRIVILEGES ON `pharmacovigilanceXtest`.*'.self::SCHEMA_GRANTEE,
                ],
                'unexpected or ambiguous MySQL grant',
            ],
            'unrelated schema' => [
                [
                    self::GLOBAL_USAGE,
                    'GRANT ALL PRIVILEGES ON `other_schema`.*'.self::SCHEMA_GRANTEE,
                ],
                'unexpected or ambiguous MySQL grant',
            ],
            'administrative global privilege' => [
                [
                    self::GLOBAL_USAGE,
                    'GRANT SUPER ON *.*'.self::SCHEMA_GRANTEE,
                    $validSchemaGrant,
                ],
                'global privileges',
            ],
            'non-usage global privilege' => [
                [
                    self::GLOBAL_USAGE,
                    'GRANT SELECT ON *.*'.self::SCHEMA_GRANTEE,
                    $validSchemaGrant,
                ],
                'global privileges',
            ],
            'grant option' => [
                [
                    self::GLOBAL_USAGE,
                    $validSchemaGrant.' WITH GRANT OPTION',
                ],
                'can grant privileges',
            ],
            'unexpected role' => [
                [
                    self::GLOBAL_USAGE,
                    $validSchemaGrant,
                    'GRANT `database_admin`@`%` TO `pharmacovigilance_test_user`@`%`',
                ],
                'unexpected or ambiguous MySQL grant',
            ],
            'insufficient schema privileges' => [
                [
                    self::GLOBAL_USAGE,
                    'GRANT SELECT ON `pharmacovigilance\\_test`.*'.self::SCHEMA_GRANTEE,
                ],
                'lacks required privileges',
            ],
            'malformed grant' => [
                [
                    self::GLOBAL_USAGE,
                    'THIS IS NOT A GRANT',
                ],
                'unexpected or ambiguous MySQL grant',
            ],
            'missing testing schema grant' => [
                [self::GLOBAL_USAGE],
                'lacks privileges on the isolated database',
            ],
            'valid grant mixed with unsafe schema' => [
                [
                    self::GLOBAL_USAGE,
                    $validSchemaGrant,
                    'GRANT SELECT ON `pharmacovigilance`.*'.self::SCHEMA_GRANTEE,
                ],
                'unexpected or ambiguous MySQL grant',
            ],
            'missing global usage grant' => [
                [$validSchemaGrant],
                'expected global USAGE grant is missing',
            ],
            'duplicate global usage grant' => [
                [
                    self::GLOBAL_USAGE,
                    self::GLOBAL_USAGE,
                    $validSchemaGrant,
                ],
                'duplicate global USAGE grants are ambiguous',
            ],
        ];
    }
}
