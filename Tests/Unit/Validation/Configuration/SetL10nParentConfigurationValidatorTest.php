<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Tests\Unit\Validation\Configuration;

use CPSIT\T3importExport\Validation\Configuration\SetL10nParentConfigurationValidator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class SetL10nParentConfigurationValidatorTest extends TestCase
{
    private const array VALID_CONFIGURATION = [
        'subject' => ['parentField' => 'l10n_parent'],
        'parent' => [
            'table' => 'tx_foo',
            'matchField' => 'import_id',
            'identityField' => 'uid',
        ],
    ];

    #[Test]
    public function isValidReturnsTrueForCompleteConfiguration(): void
    {
        self::assertTrue((new SetL10nParentConfigurationValidator())->isValid(self::VALID_CONFIGURATION));
    }

    #[Test]
    public function isValidAcceptsEmptyValuesForIssetChecks(): void
    {
        $configuration = self::VALID_CONFIGURATION;
        $configuration['subject']['parentField'] = '';
        $configuration['parent']['table'] = '';
        $configuration['parent']['matchField'] = '';

        self::assertTrue((new SetL10nParentConfigurationValidator())->isValid($configuration));
    }

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function invalidConfigurationDataProvider(): array
    {
        $withoutParentField = self::VALID_CONFIGURATION;
        unset($withoutParentField['subject']['parentField']);
        $withoutTable = self::VALID_CONFIGURATION;
        unset($withoutTable['parent']['table']);
        $withoutMatchField = self::VALID_CONFIGURATION;
        unset($withoutMatchField['parent']['matchField']);
        $withEmptyIdentityField = self::VALID_CONFIGURATION;
        $withEmptyIdentityField['parent']['identityField'] = '';

        return [
            'empty configuration' => [[]],
            'missing subject parent field' => [$withoutParentField],
            'missing parent table' => [$withoutTable],
            'missing parent match field' => [$withoutMatchField],
            'empty parent identity field' => [$withEmptyIdentityField],
        ];
    }

    /**
     * @param array<string, mixed> $configuration
     */
    #[Test]
    #[DataProvider('invalidConfigurationDataProvider')]
    public function isValidReturnsFalseForIncompleteConfiguration(array $configuration): void
    {
        self::assertFalse((new SetL10nParentConfigurationValidator())->isValid($configuration));
    }

    #[Test]
    public function validatorSettingsWithoutClassOrArgumentsAreSkipped(): void
    {
        $subject = new SetL10nParentConfigurationValidator();
        $method = new \ReflectionMethod($subject, 'isBasicConfigurationValid');

        self::assertTrue($method->invoke($subject, [['class' => 'Foo'], ['arguments' => ['bar']]], []));
    }
}
