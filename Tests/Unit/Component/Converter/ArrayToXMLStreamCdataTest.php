<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Tests\Unit\Component\Converter;

use CPSIT\T3importExport\Component\Converter\ArrayToXMLStream;
use CPSIT\T3importExport\Domain\Model\DataStream;
use CPSIT\T3importExport\Property\PropertyMappingConfigurationBuilder;
use CPSIT\T3importExport\Validation\Configuration\MappingConfigurationValidator;
use CPSIT\T3importExport\Validation\Configuration\TargetClassConfigurationValidator;
use PHPUnit\Framework\TestCase;
use TYPO3\CMS\Extbase\Property\PropertyMapper;
use TYPO3\CMS\Extbase\Property\PropertyMappingConfiguration;

/**
 * Values of `@cdata` fields cannot end the CDATA section.
 */
class ArrayToXMLStreamCdataTest extends TestCase
{
    protected ArrayToXMLStream $subject;

    protected function setUp(): void
    {
        $this->subject = new ArrayToXMLStream(
            $this->createMock(PropertyMapper::class),
            $this->createMock(PropertyMappingConfiguration::class),
            $this->createMock(PropertyMappingConfigurationBuilder::class),
            $this->createMock(TargetClassConfigurationValidator::class),
            $this->createMock(MappingConfigurationValidator::class)
        );
    }

    protected function convertCdata($value): string
    {
        $record = [
            'text' => [
                '@value' => $value,
                '@cdata' => 1,
            ],
        ];
        $result = $this->subject->convert($record, ['targetClass' => DataStream::class]);
        self::assertInstanceOf(DataStream::class, $result);

        return (string)$result->getStreamBuffer();
    }

    public function cdataValueDataProvider(): array
    {
        return [
            'plain text' => ['plain text', '<row><text><![CDATA[plain text]]></text></row>'],
            'markup' => ['<b>bold</b> & more', '<row><text><![CDATA[<b>bold</b> & more]]></text></row>'],
            'end marker' => [
                'foo]]><b>x</b>',
                '<row><text><![CDATA[foo]]]]><![CDATA[><b>x</b>]]></text></row>',
            ],
            'end marker twice' => [
                ']]>]]>',
                '<row><text><![CDATA[]]]]><![CDATA[>]]]]><![CDATA[>]]></text></row>',
            ],
            'brackets without end marker' => ['a]]b]>c', '<row><text><![CDATA[a]]b]>c]]></text></row>'],
            'integer' => [5, '<row><text><![CDATA[5]]></text></row>'],
        ];
    }

    /**
     * @test
     * @dataProvider cdataValueDataProvider
     * @param mixed $value
     */
    public function convertWritesCdataSectionWhichCannotBeEnded($value, string $expected): void
    {
        self::assertSame($expected, $this->convertCdata($value));
    }

    public function cdataRoundTripDataProvider(): array
    {
        return [
            'end marker' => ['foo]]><b>x</b>'],
            'end marker twice' => [']]>]]>'],
            'end marker at the end' => ['text]]>'],
            'markup' => ['<b>bold</b>'],
        ];
    }

    /**
     * @test
     * @dataProvider cdataRoundTripDataProvider
     */
    public function convertKeepsTheValueOfCdataSection(string $value): void
    {
        $document = new \DOMDocument();
        self::assertTrue($document->loadXML($this->convertCdata($value)));

        $text = $document->getElementsByTagName('text')->item(0);
        self::assertSame($value, $text->textContent);
        self::assertSame(0, $document->getElementsByTagName('b')->length);
    }
}
