<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Tests\Unit\Configuration;

use CPSIT\T3importExport\Component\Converter\ConverterInterface;
use CPSIT\T3importExport\Component\Finisher\FinisherInterface;
use CPSIT\T3importExport\Component\Initializer\InitializerInterface;
use CPSIT\T3importExport\Component\PostProcessor\PostProcessorInterface;
use CPSIT\T3importExport\Component\PreProcessor\PreProcessorInterface;
use CPSIT\T3importExport\Persistence\DataSourceInterface;
use CPSIT\T3importExport\Persistence\DataTargetInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * The factories create the components with makeInstance(), which gets only
 * public services from the container; only the container calls the
 * inject*() methods. Components with inject*() methods were created without
 * these dependencies (#254). See also
 * Tests/Functional/Component/PublicComponentsTest.
 */
class ComponentServicesTest extends TestCase
{
    /**
     * The interfaces that the factories of the components check
     */
    private const COMPONENT_INTERFACES = [
        ConverterInterface::class,
        DataSourceInterface::class,
        DataTargetInterface::class,
        FinisherInterface::class,
        InitializerInterface::class,
        PostProcessorInterface::class,
        PreProcessorInterface::class,
    ];

    /**
     * The concrete classes in Classes/ that implement one of the interfaces
     * of the components and have inject*() methods
     *
     * @return array<string, array{class-string}>
     */
    public function componentsWithInjectMethodsDataProvider(): array
    {
        $directory = (string)realpath(__DIR__ . '/../../../Classes');
        $files = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS)
        );
        $classNames = [];
        foreach ($files as $file) {
            if (!$file instanceof \SplFileInfo || $file->getExtension() !== 'php') {
                continue;
            }
            $relative = substr($file->getPathname(), strlen($directory) + 1, -4);
            $className = 'CPSIT\\T3importExport\\' . str_replace('/', '\\', $relative);
            try {
                if (!class_exists($className)) {
                    continue;
                }
            } catch (\Error $error) {
                // legacy classes of removed TYPO3 APIs cannot be loaded
                continue;
            }
            $class = new \ReflectionClass($className);
            if ($class->isAbstract() || !$this->isComponent($class) || !$this->hasInjectMethods($class)) {
                continue;
            }
            $classNames[] = $className;
        }
        sort($classNames);
        $data = [];
        foreach ($classNames as $className) {
            $data[$className] = [$className];
        }

        return $data;
    }

    /**
     * @test
     */
    public function componentsWithInjectMethodsAreFound(): void
    {
        self::assertNotEmpty($this->componentsWithInjectMethodsDataProvider());
    }

    /**
     * Components that get the message container from the container must not
     * share it: messages of one component would reach the others
     *
     * @test
     */
    public function messageContainerIsNotSharedService(): void
    {
        $services = Yaml::parseFile(__DIR__ . '/../../../Configuration/Services.yaml')['services'] ?? [];

        self::assertFalse(
            $services['CPSIT\\T3importExport\\Messaging\\MessageContainer']['shared'] ?? true,
            'MessageContainer is a shared service in Configuration/Services.yaml'
        );
    }

    /**
     * @test
     * @dataProvider componentsWithInjectMethodsDataProvider
     */
    public function componentWithInjectMethodsIsPublicAndNotSharedService(string $className): void
    {
        $services = Yaml::parseFile(__DIR__ . '/../../../Configuration/Services.yaml')['services'] ?? [];

        self::assertTrue(
            ($services[$className]['public'] ?? false) === true,
            $className . ' is not a public service in Configuration/Services.yaml'
        );
        // the factories do not clone the components
        self::assertFalse(
            $services[$className]['shared'] ?? true,
            $className . ' is a shared service in Configuration/Services.yaml'
        );
    }

    private function isComponent(\ReflectionClass $class): bool
    {
        foreach (self::COMPONENT_INTERFACES as $interface) {
            if ($class->implementsInterface($interface)) {
                return true;
            }
        }

        return false;
    }

    private function hasInjectMethods(\ReflectionClass $class): bool
    {
        foreach ($class->getMethods(\ReflectionMethod::IS_PUBLIC) as $method) {
            if (strpos($method->getName(), 'inject') === 0) {
                return true;
            }
        }

        return false;
    }
}
