<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Tests\Unit\Traits;

use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Extbase\Reflection\ClassSchema;
use TYPO3\CMS\Extbase\Reflection\ReflectionService;

/**
 * Class schemas without the cache of the reflection service
 */
trait MockReflectionServiceTrait
{
    protected function mockReflectionService(): void
    {
        $reflectionService = $this->createMock(ReflectionService::class);
        $reflectionService->method('getClassSchema')
            ->willReturnCallback(static fn (string $className): ClassSchema => new ClassSchema($className));
        GeneralUtility::setSingletonInstance(ReflectionService::class, $reflectionService);
    }
}
