<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Tests\Unit\Factory;

use CPSIT\ImportExportCore\Exception\InvalidConfigurationException;
use CPSIT\ImportExportCore\Factory\ComponentRegistry;
use CPSIT\ImportExportCore\Persistence\DataSourceInterface;
use CPSIT\ImportExportCore\Persistence\NullDataSource;
use CPSIT\T3importExport\Factory\ComponentRegistryFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use TYPO3\CMS\Core\Configuration\Exception\ExtensionConfigurationExtensionNotConfiguredException;
use TYPO3\CMS\Core\Configuration\Exception\ExtensionConfigurationPathDoesNotExistException;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;

#[CoversClass(ComponentRegistryFactory::class)]
class ComponentRegistryFactoryTest extends TestCase
{
    private function createFactory(mixed $value): ComponentRegistryFactory
    {
        $extensionConfiguration = self::createStub(ExtensionConfiguration::class);
        $extensionConfiguration->method('get')->willReturn($value);

        return new ComponentRegistryFactory($extensionConfiguration);
    }

    /**
     * @return iterable<string, array{mixed, bool}>
     */
    public static function settingDataProvider(): iterable
    {
        yield 'string 1' => ['1', true];
        yield 'string 0' => ['0', false];
        yield 'true' => [true, true];
        yield 'false' => [false, false];
        yield 'integer 1' => [1, true];
        yield 'integer 0' => [0, false];
        yield 'empty string' => ['', false];
        yield 'other string' => ['maybe', true];
        yield 'null' => [null, true];
        yield 'array' => [[], true];
    }

    #[Test]
    #[DataProvider('settingDataProvider')]
    public function allowClassNamesReadsTheExtensionSetting(mixed $value, bool $expected): void
    {
        self::assertSame($expected, $this->createFactory($value)->allowClassNames());
    }

    /**
     * @return iterable<string, array{\Throwable}>
     */
    public static function missingSettingDataProvider(): iterable
    {
        yield 'extension not configured' => [new ExtensionConfigurationExtensionNotConfiguredException('', 1509654728)];
        yield 'path does not exist' => [new ExtensionConfigurationPathDoesNotExistException('', 1509977699)];
    }

    #[Test]
    #[DataProvider('missingSettingDataProvider')]
    public function allowClassNamesDefaultsToTrue(\Throwable $exception): void
    {
        $extensionConfiguration = self::createStub(ExtensionConfiguration::class);
        $extensionConfiguration->method('get')->willThrowException($exception);

        self::assertTrue((new ComponentRegistryFactory($extensionConfiguration))->allowClassNames());
    }

    #[Test]
    public function createReturnsRegistryThatAcceptsClassNames(): void
    {
        $registry = $this->createFactory('1')->create();

        self::assertSame(NullDataSource::class, $registry->resolve(DataSourceInterface::class, NullDataSource::class));
    }

    #[Test]
    public function createReturnsRegistryThatRejectsClassNames(): void
    {
        $registry = $this->createFactory('0')->create();

        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(ComponentRegistry::CLASS_NAMES_NOT_ALLOWED_EXCEPTION_CODE);

        $registry->resolve(DataSourceInterface::class, NullDataSource::class);
    }
}
