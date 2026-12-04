<?php
namespace CPSIT\T3importExport\Tests;

use CPSIT\T3importExport\Exception\InvalidArgumentException;
use CPSIT\T3importExport\Resource\FileSourceGuard;
use CPSIT\T3importExport\Resource\ResourceTrait;
use CPSIT\T3importExport\Validation\Configuration\ResourcePathConfigurationValidator;
use org\bovigo\vfs\vfsStream;
use org\bovigo\vfs\vfsStreamWrapper;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use TYPO3\CMS\Core\Http\RequestFactory;
use TYPO3\CMS\Core\Http\Response;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/***************************************************************
 *
 *  Copyright notice
 *
 *  (c) 2017 Dirk Wenzel <dirk.wenzel@cps-it.de>
 *
 *  All rights reserved
 *
 *  This script is part of the TYPO3 project. The TYPO3 project is
 *  free software; you can redistribute it and/or modify
 *  it under the terms of the GNU General Public License as published by
 *  the Free Software Foundation; either version 3 of the License, or
 *  (at your option) any later version.
 *
 *  The GNU General Public License can be found at
 *  http://www.gnu.org/copyleft/gpl.html.
 *
 *  This script is distributed in the hope that it will be useful,
 *  but WITHOUT ANY WARRANTY; without even the implied warranty of
 *  MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 *  GNU General Public License for more details.
 *
 *  This copyright notice MUST APPEAR in all copies of the script!
 ***************************************************************/
class ResourceTraitTest extends TestCase
{

    /**
     * @var ResourceTrait
     */
    protected $subject;

    /** @noinspection ReturnTypeCanBeDeclaredInspection */
    protected function setUp(): void
    {
        $this->subject = $this->getMockForTrait(
            ResourceTrait::class, [], '', false, true, true, ['dummy', 'getAbsoluteFilePath']
        );
        vfsStreamWrapper::register();
        $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['allowedHosts'] = ['data.example.org'];
    }

    protected function tearDown(): void
    {
        GeneralUtility::purgeInstances();
        unset($GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['allowedHosts']);
        parent::tearDown();
    }

    /**
     * @return RequestFactory&MockObject
     */
    protected function requestFactory(): RequestFactory
    {
        $requestFactory = $this->createMock(RequestFactory::class);
        GeneralUtility::addInstance(RequestFactory::class, $requestFactory);

        return $requestFactory;
    }

    /**
     * @test
     */
    public function loadResourceGetsFileResource(): void
    {
        $fileContent = 'foo';

        $fileDirectory = 'typo3temp';
        $fileName = 'foo.csv';
        $relativePath = $fileDirectory . '/' . $fileName;

        $configuration = [
            'file' => $relativePath,
        ];

        vfsStream::setup($fileDirectory);
        $mockFile = vfsStream::newFile($fileName);
        $mockFile->setContent($fileContent);
        vfsStreamWrapper::getRoot()->addChild($mockFile);

        $this->subject->expects($this->once())
            ->method('getAbsoluteFilePath')
            ->with(...[$relativePath])
            ->willReturn(vfsStream::url($relativePath));

        $this->assertSame(
            $fileContent,
            $this->subject->loadResource($configuration)
        );
    }

    /**
     * @test
     */
    public function loadResourceLoadsUrlOfAllowedHost(): void
    {
        $response = new Response();
        $response->getBody()->write('content');
        $response->getBody()->rewind();
        $this->requestFactory()->expects(self::once())
            ->method('request')
            ->with('https://data.example.org/source.csv', 'GET', self::callback(
                static fn(array $options): bool => $options['allow_redirects'] === false
            ))
            ->willReturn($response);

        self::assertSame('content', $this->subject->loadResource(['url' => 'https://data.example.org/source.csv']));
    }

    /**
     * @test
     */
    public function loadResourceReturnsNullIfUrlCannotBeLoaded(): void
    {
        $this->requestFactory()->method('request')->willReturn(new Response('php://temp', 404));

        self::assertNull($this->subject->loadResource(['url' => 'https://data.example.org/source.csv']));
    }

    /**
     * @test
     */
    public function loadResourceRejectsUrlOfOtherHostWithoutRequest(): void
    {
        $this->requestFactory()->expects(self::never())->method('request');
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionCode(FileSourceGuard::ERROR_HOST_NOT_ALLOWED);

        $this->subject->loadResource(['url' => 'http://other.example.org/source.csv']);
    }

    /**
     * @test
     */
    public function loadResourceRejectsOtherSchemes(): void
    {
        $this->requestFactory()->expects(self::never())->method('request');
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionCode(FileSourceGuard::ERROR_URL_NOT_ALLOWED);

        $this->subject->loadResource(['file' => 'file:///tmp/source.csv']);
    }

    /**
     * @test
     */
    public function loadResourceRejectsRedirectToOtherHost(): void
    {
        $this->requestFactory()->expects(self::once())
            ->method('request')
            ->willReturn(new Response('php://temp', 302, ['Location' => 'http://other.example.org/source.csv']));
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionCode(FileSourceGuard::ERROR_HOST_NOT_ALLOWED);

        $this->subject->loadResource(['url' => 'https://data.example.org/source.csv']);
    }
}
