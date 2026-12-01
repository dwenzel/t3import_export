<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Tests\Unit\Validation\Configuration;

use CPSIT\ImportExportCore\Exception\InvalidArgumentException;
use CPSIT\T3importExport\Resource\ResourceAccess;
use CPSIT\T3importExport\Validation\Configuration\ResourcePathConfigurationValidator;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Validates paths and URLs with an injected ResourceAccess
 */
class ResourcePathConfigurationValidatorResourceAccessTest extends TestCase
{
    #[Test]
    public function validateResolvesFileWithResourceAccess(): void
    {
        $resourceAccess = $this->createMock(ResourceAccess::class);
        $resourceAccess->expects($this->once())->method('resolveFile')
            ->with('fileadmin/import.csv')
            ->willReturn('/var/www/fileadmin/import.csv');

        $subject = new ResourcePathConfigurationValidator($resourceAccess);

        self::assertTrue($subject->isValid(['file' => 'fileadmin/import.csv']));
    }

    #[Test]
    public function validateReturnsFalseIfResourceAccessRefusesFile(): void
    {
        $resourceAccess = $this->createStub(ResourceAccess::class);
        $resourceAccess->method('resolveFile')
            ->willThrowException(new InvalidArgumentException('not allowed', 1));

        $subject = new ResourcePathConfigurationValidator($resourceAccess);

        self::assertFalse($subject->isValid(['file' => '../secret.csv']));
    }

    #[Test]
    public function validateChecksUrlWithResourceAccess(): void
    {
        $resourceAccess = $this->createMock(ResourceAccess::class);
        $resourceAccess->expects($this->exactly(2))->method('isUrlAllowed')
            ->willReturnMap([
                ['https://typo3.org/feed.xml', true],
                ['https://example.org/feed.xml', false],
            ]);

        $subject = new ResourcePathConfigurationValidator($resourceAccess);

        self::assertTrue($subject->isValid(['url' => 'https://typo3.org/feed.xml']));
        self::assertFalse($subject->isValid(['url' => 'https://example.org/feed.xml']));
    }
}
