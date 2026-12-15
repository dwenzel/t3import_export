<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Tests\Unit\Component\Converter;

use CPSIT\T3importExport\Component\Converter\ArrayToXMLStream;
use CPSIT\T3importExport\Domain\Model\DataStream;
use PHPUnit\Framework\TestCase;

/**
 * Content of `@cdata` fields cannot end the CDATA section.
 *
 * @coversDefaultClass \CPSIT\T3importExport\Component\Converter\ArrayToXMLStream
 */
class ArrayToXMLStreamCdataTest extends TestCase
{
    protected ArrayToXMLStream $subject;

    protected function setUp(): void
    {
        $this->subject = new ArrayToXMLStream();
    }

    protected function convert(string $content): string
    {
        $record = [
            'text' => [
                '@value' => $content,
                '@cdata' => 1,
            ],
        ];
        $stream = $this->subject->convert($record, ['targetClass' => DataStream::class]);
        self::assertInstanceOf(DataStream::class, $stream);

        return (string)$stream->getStreamBuffer();
    }

    /**
     * @return array<string, array{string}>
     */
    public function cdataContentDataProvider(): array
    {
        return [
            'plain text' => ['foo <b>bar</b> & baz'],
            'end of section' => ['foo]]><b>x</b>'],
            'end of section twice' => [']]>a]]>'],
            'brackets only' => [']]]]>]'],
            'empty' => [''],
        ];
    }

    /**
     * @test
     * @dataProvider cdataContentDataProvider
     */
    public function convertWritesCdataContentWhichParsesToTheSameText(string $content): void
    {
        $buffer = $this->convert($content);

        $document = new \DOMDocument();
        self::assertTrue($document->loadXML($buffer, LIBXML_NONET), 'XML is well-formed: ' . $buffer);
        $text = $document->getElementsByTagName('text');
        self::assertSame(1, $text->length);
        self::assertSame($content, $text->item(0)->textContent);
        self::assertSame(0, $document->getElementsByTagName('b')->length);
    }

    /**
     * @test
     */
    public function convertSplitsEndOfCdataSection(): void
    {
        self::assertSame(
            '<row><text><![CDATA[a]]]]><![CDATA[>b]]></text></row>',
            $this->convert('a]]>b')
        );
    }
}
