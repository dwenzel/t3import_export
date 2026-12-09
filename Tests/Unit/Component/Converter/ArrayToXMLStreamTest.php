<?php

declare(strict_types=1);
/** @noinspection PhpUnitTestsInspection */

namespace CPSIT\T3importExport\Tests\Unit\Component\Converter;

use CPSIT\T3importExport\Component\Converter\ArrayToXMLStream;
use CPSIT\ImportExportCore\Domain\Model\DataStream;
use CPSIT\T3importExport\Domain\Model\DataStream as LegacyDataStream;
use CPSIT\T3importExport\Property\PropertyMappingConfigurationBuilder;
use CPSIT\T3importExport\Validation\Configuration\MappingConfigurationValidator;
use CPSIT\T3importExport\Validation\Configuration\TargetClassConfigurationValidator;
use CPSIT\T3importExport\Utility\DeprecationUtility;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use TYPO3\CMS\Extbase\Object\ObjectManager;
use TYPO3\CMS\Extbase\Property\PropertyMapper;
use TYPO3\CMS\Extbase\Property\PropertyMappingConfiguration;

/***************************************************************
 *
 *  Copyright notice
 *
 *  (c) 2015 Dirk Wenzel <dirk.wenzel@cps-it.de>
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

/**
 * Class ArrayToDomainObjectTest
 *
 * @coversDefaultClass \CPSIT\T3importExport\Component\Converter\ArrayToDomainObject
 */
class ArrayToXMLStreamTest extends TestCase
{
    /**
     * @var ArrayToXMLStream
     */
    protected ArrayToXMLStream $subject;

    protected function setUp(): void
    {
        $this->subject = new ArrayToXMLStream();
    }

    public function testGetMappingConfiguration(): void
    {
        $deprecations = $this->collectDeprecations(function (): void {
            // Test that getMappingConfiguration returns a PropertyMappingConfiguration instance
            $configuration = $this->subject->getMappingConfiguration();
            $this->assertInstanceOf(PropertyMappingConfiguration::class, $configuration);

            // Test that the configuration has skip unknown properties enabled
            $this->assertTrue($configuration->shouldSkipUnknownProperties());

            // Test caching - second call should return the same instance
            $secondConfiguration = $this->subject->getMappingConfiguration();
            $this->assertSame($configuration, $secondConfiguration);
        });

        self::assertCount(1, $deprecations);
        self::assertStringContainsString('ArrayToXMLStream::getMappingConfiguration() is deprecated', $deprecations[0]);
    }

    #[Test]
    public function isConfigurationValidValidatesTargetClass(): void
    {
        /** @var TargetClassConfigurationValidator|MockObject $mockedTargetValidator */
        $mockedTargetValidator = $this->getMockBuilder(TargetClassConfigurationValidator::class)
            ->onlyMethods(['isValid'])
            ->getMock();
        $this->subject->injectTargetClassConfigurationValidator($mockedTargetValidator);
        /** @var MappingConfigurationValidator|MockObject $mockedMappingValidator */
        $mockedMappingValidator = $this->getMockBuilder(MappingConfigurationValidator::class)
            ->getMock();
        $this->subject->injectMappingConfigurationValidator($mockedMappingValidator);

        $config = [
            'targetClass' => DataStream::class,
        ];
        $mockedTargetValidator->expects($this->once())
            ->method('isValid')
            ->with($config);
        $this->subject->isConfigurationValid($config);
    }

    #[Test]
    public function isConfigurationValidValidatesMappingClass(): void
    {
        /** @var TargetClassConfigurationValidator|MockObject $mockedTargetValidator */
        $mockedTargetValidator = $this->getMockBuilder(TargetClassConfigurationValidator::class)
            ->onlyMethods(['isValid'])
            ->getMock();
        $this->subject->injectTargetClassConfigurationValidator($mockedTargetValidator);

        /** @var MappingConfigurationValidator|MockObject $mockedMappingValidator */
        $mockedMappingValidator = $this->getMockBuilder(
            MappingConfigurationValidator::class
        )->onlyMethods(['isValid'])
            ->getMock();
        $this->subject->injectMappingConfigurationValidator($mockedMappingValidator);

        $config = [
            'targetClass' => DataStream::class,
        ];
        $mockedTargetValidator->expects($this->once())
            ->method('isValid')
            ->with($config)
            ->willReturn(true);
        $mockedMappingValidator->expects($this->once())
            ->method('isValid')
            ->with($config);
        $this->subject->isConfigurationValid($config);
    }

    #[Test]
    public function defaultConfigurationRootEnclosure(): void
    {
        $testArray = ['value' => 'a'];
        $testConfig = [
            'targetClass' => DataStream::class,
        ];
        $resultObject = new DataStream();
        $result = $this->subject->convert($testArray, $testConfig);
        $this->assertInstanceOf(DataStream::class, $result);
        $this->assertEquals('<row><value>a</value></row>', $result->getStreamBuffer());
    }

    #[Test]
    public function convertWritesToStreamAndRewindsIt(): void
    {
        $testArray = ['value' => 'a'];
        $result = $this->subject->convert($testArray, ['targetClass' => DataStream::class]);

        self::assertInstanceOf(DataStream::class, $result);
        self::assertSame(0, $result->getStream()->tell());
        self::assertSame('<row><value>a</value></row>', $result->getStream()->getContents());
    }

    #[Test]
    public function convertKeepsSupportingDeprecatedDataStreamAsTargetClass(): void
    {
        $deprecations = [];
        set_error_handler(
            static function (int $level, string $message) use (&$deprecations): bool {
                $deprecations[] = $message;
                return true;
            },
            E_USER_DEPRECATED
        );
        try {
            $testArray = ['value' => 'a'];
            $result = $this->subject->convert($testArray, ['targetClass' => LegacyDataStream::class]);
        } finally {
            restore_error_handler();
            DeprecationUtility::reset();
        }

        self::assertInstanceOf(LegacyDataStream::class, $result);
        self::assertSame('<row><value>a</value></row>', $result->getStreamBuffer());
        self::assertCount(1, $deprecations);
    }

    #[Test]
    public function customConfigurationRootEnclosure(): void
    {
        $testArray = ['value' => 'a'];
        $testConfig = [
            'targetClass' => DataStream::class,
            'nodeName' => 'unitTest',
        ];
        /** @var DataStream $result */
        $result = $this->subject->convert($testArray, $testConfig);
        $this->assertInstanceOf(DataStream::class, $result);
        $expected = '<unitTest><value>a</value></unitTest>';
        $this->assertEquals($expected, $result->getStreamBuffer());
    }

    #[Test]
    public function mappingXMLGeneration(): void
    {
        $testArray = [
            'value' => 'a',
            '@mapTo' => 'unitTest',
            'childNodeArray' => [
                '@mapTo' => 'customSubNode',
                'v' => 'a',
            ],
            'childs' => [
                '@mapTo' => 'someChilds',
                [
                    '@mapTo' => 'child',
                    'v' => 'a',
                ],
                [
                    '@mapTo' => 'child',
                    'v' => 'a',
                ],
            ],
        ];
        $testConfig = [
            'targetClass' => DataStream::class,
        ];
        /** @var DataStream $result */
        $result = $this->subject->convert($testArray, $testConfig);
        $this->assertInstanceOf(DataStream::class, $result);
        // phpcs:ignore
        $expected = "<unitTest><value>a</value><customSubNode><v>a</v></customSubNode><someChilds><child><v>a</v></child><child><v>a</v></child></someChilds></unitTest>";
        $expected = preg_replace("/\r|\n|\t/", "", $expected);
        $this->assertEquals($expected, $result->getStreamBuffer());
    }

    #[Test]
    public function attributeXMLGeneration(): void
    {
        $testArray = [
            'value' => 'a',
            '@attribute' => [
                'key' => '1',
                'otherKey' => '2',
            ],
            'childNodeArray' => [
                'v' => 'a',
                '@attribute' => [
                    'key' => '1',
                    'otherKey' => '2',
                ],
            ],
            'childs' => [
                '@attribute' => [
                    'key' => '1',
                ],
                [
                    'v' => 'a',
                    '@attribute' => [
                        'key' => '1',
                    ],
                ],
                [
                    'v' => 'a',
                ],
            ],
        ];
        $testConfig = [
            'targetClass' => DataStream::class,
        ];
        $result = $this->subject->convert($testArray, $testConfig);
        //phpcs:ignore
        $expected = '<row key="1" otherKey="2"><value>a</value><childNodeArray key="1" otherKey="2"><v>a</v></childNodeArray><childs key="1"><row key="1"><v>a</v></row><row><v>a</v></row></childs></row>';
        $this->assertEquals($expected, $result->getStreamBuffer());
    }

    #[Test]
    public function convertReturnsXmlStringIfTargetClassIsNoDataStream(): void
    {
        $testArray = ['value' => 'a'];

        $result = $this->subject->convert($testArray, ['targetClass' => \ArrayObject::class]);

        self::assertSame('<row><value>a</value></row>', $result);
    }

    #[Test]
    public function convertWritesValueAndCdata(): void
    {
        $testArray = [
            'plain' => ['@value' => 'a & b', '@attribute' => ['lang' => 'en']],
            'cdata' => ['@value' => '<p>text</p>', '@cdata' => 1],
            'emptyValue' => ['@value' => '', '@attribute' => ['empty' => '1']],
        ];

        $result = $this->subject->convert($testArray, ['targetClass' => \ArrayObject::class]);

        self::assertSame(
            '<row><plain lang="en">a &amp; b</plain><cdata><![CDATA[<p>text</p>]]></cdata><emptyValue empty="1"/></row>',
            $result
        );
    }

    #[Test]
    public function convertSplitsTheEndMarkerOfCdataSections(): void
    {
        $testArray = [
            'cdata' => ['@value' => 'foo]]><b>x</b>', '@cdata' => 1],
        ];

        $result = $this->subject->convert($testArray, ['targetClass' => \ArrayObject::class]);

        self::assertSame('<row><cdata><![CDATA[foo]]]]><![CDATA[><b>x</b>]]></cdata></row>', $result);
        // the text of the element is the original value, no element is added
        $document = new \DOMDocument();
        self::assertTrue($document->loadXML($result));
        self::assertSame(0, $document->getElementsByTagName('b')->length);
        self::assertSame('foo]]><b>x</b>', $document->getElementsByTagName('cdata')->item(0)?->textContent);
    }

    #[Test]
    public function convertWritesCdataWithoutEndMarkerUnchanged(): void
    {
        $testArray = [
            'cdata' => ['@value' => 'a ]] > b ]>', '@cdata' => 1],
        ];

        $result = $this->subject->convert($testArray, ['targetClass' => \ArrayObject::class]);

        self::assertSame('<row><cdata><![CDATA[a ]] > b ]>]]></cdata></row>', $result);
    }

    #[Test]
    public function convertWritesChildrenOfSeparateRowWithKeyOfParent(): void
    {
        $testArray = [
            'category' => [
                '@separateRow' => 1,
                ['title' => 'first'],
                ['title' => 'second'],
            ],
        ];

        $result = $this->subject->convert($testArray, ['targetClass' => \ArrayObject::class]);

        self::assertSame(
            '<row><category><title>first</title></category><category><title>second</title></category></row>',
            $result
        );
    }

    #[Test]
    public function convertSkipsEmptyValuesButKeepsZeroAndSkipsTextOfObjects(): void
    {
        $testArray = [
            'null' => null,
            'emptyString' => '',
            'emptyArray' => [],
            'zero' => '0',
            'object' => new \stdClass(),
        ];

        $result = $this->subject->convert($testArray, ['targetClass' => \ArrayObject::class]);

        self::assertSame('<row><zero>0</zero><object/></row>', $result);
    }

    #[Test]
    public function convertWritesIntegerFloatAndBooleanValuesAsString(): void
    {
        $testArray = [
            'zero' => 0,
            'count' => 3,
            'price' => 1.5,
            'active' => true,
            // false is an empty value (see isValueEmpty()) and is skipped
            'hidden' => false,
        ];

        $result = $this->subject->convert($testArray, ['targetClass' => \ArrayObject::class]);

        self::assertSame(
            '<row><zero>0</zero><count>3</count><price>1.5</price><active>1</active></row>',
            $result
        );
    }

    #[Test]
    public function convertWritesScalarValueAndAttributes(): void
    {
        $testArray = [
            'price' => ['@value' => 1.5, '@attribute' => ['quantity' => 2, 'discount' => 0.1, 'net' => true]],
            'cdata' => ['@value' => 7, '@cdata' => 1],
        ];

        $result = $this->subject->convert($testArray, ['targetClass' => \ArrayObject::class]);

        self::assertSame(
            '<row><price quantity="2" discount="0.1" net="1">1.5</price><cdata><![CDATA[7]]></cdata></row>',
            $result
        );
    }

    #[Test]
    public function isValueEmptyTreatsOnlyNullEmptyStringAndEmptyArrayAsEmpty(): void
    {
        self::assertTrue($this->subject->isValueEmpty(null));
        self::assertTrue($this->subject->isValueEmpty(''));
        self::assertTrue($this->subject->isValueEmpty([]));
        self::assertFalse($this->subject->isValueEmpty(' '));
        self::assertFalse($this->subject->isValueEmpty(0));
        self::assertFalse($this->subject->isValueEmpty('0'));
        self::assertFalse($this->subject->isValueEmpty(['a']));
        self::assertFalse($this->subject->isValueEmpty(new \stdClass()));
        self::assertTrue($this->subject->isValueEmpty(false));
        self::assertFalse($this->subject->isValueEmpty(true));
    }

    #[Test]
    public function getMappingConfigurationBuildsConfigurationWithBuilder(): void
    {
        $configuration = ['allowProperties' => 'title'];
        $propertyMappingConfiguration = new PropertyMappingConfiguration();
        $builder = $this->injectPropertyMappingConfigurationBuilderObject();
        $builder->expects($this->once())->method('build')
            ->with($configuration)
            ->willReturn($propertyMappingConfiguration);

        $this->collectDeprecations(function () use ($configuration, $propertyMappingConfiguration): void {
            self::assertSame($propertyMappingConfiguration, $this->subject->getMappingConfiguration($configuration));
            self::assertSame($propertyMappingConfiguration, $this->subject->getMappingConfiguration($configuration));
        });
    }

    /**
     * @return list<string>
     */
    private function collectDeprecations(callable $callback): array
    {
        $deprecations = [];
        set_error_handler(
            static function (int $level, string $message) use (&$deprecations): bool {
                $deprecations[] = $message;
                return true;
            },
            E_USER_DEPRECATED
        );
        try {
            $callback();
        } finally {
            restore_error_handler();
            DeprecationUtility::reset();
        }
        return $deprecations;
    }

    protected function injectPropertyMapperObject(): MockObject|PropertyMapper
    {
        /** @var PropertyMapper|MockObject $mockPropertyMapper */
        $mockPropertyMapper = $this->getMockBuilder(PropertyMapper::class)
            ->disableOriginalConstructor()
            ->getMock();
        $this->subject->injectPropertyMapper($mockPropertyMapper);
        return $mockPropertyMapper;
    }

    /**
     * @return PropertyMappingConfigurationBuilder|MockObject
     */
    protected function injectPropertyMappingConfigurationBuilderObject()
    {
        /** @var PropertyMappingConfigurationBuilder|MockObject $mockPropertyMappingBuilder */
        $mockPropertyMappingBuilder = $this->getMockBuilder(PropertyMappingConfigurationBuilder::class)
            ->getMock();
        $this->subject->injectPropertyMappingConfigurationBuilder($mockPropertyMappingBuilder);
        return $mockPropertyMappingBuilder;
    }

    /**
     * @return TargetClassConfigurationValidator|MockObject
     */
    protected function injectTargetClassConfigurationValidatorObject()
    {
        /** @var TargetClassConfigurationValidator|MockObject $targetClassConfigurationValidator */
        $targetClassConfigurationValidator = $this->getMockBuilder(TargetClassConfigurationValidator::class)
            ->getMock();
        $this->subject->injectTargetClassConfigurationValidator($targetClassConfigurationValidator);
        return $targetClassConfigurationValidator;
    }

    protected function injectMappingConfigurationValidatorObject()
    {
        /** @var MappingConfigurationValidator $configurationValidator */
        $configurationValidator = $this->getMockBuilder(MappingConfigurationValidator::class)
            ->getMock();
        $this->subject->injectMappingConfigurationValidator($configurationValidator);
        return $configurationValidator;
    }
}
