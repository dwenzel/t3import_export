<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Tests\Unit\Utility;

use CPSIT\T3importExport\Utility\TcaUtility;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class TcaUtilityTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $GLOBALS['TCA']['tx_foo']['columns']['slug'] = [
            'label' => 'Slug',
            'config' => ['type' => 'slug'],
        ];
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['TCA']);
        parent::tearDown();
    }

    #[Test]
    public function getTcaOfFieldReturnsColumnConfiguration(): void
    {
        self::assertSame(
            ['label' => 'Slug', 'config' => ['type' => 'slug']],
            TcaUtility::getTcaOfField('slug', 'tx_foo')
        );
    }

    #[Test]
    public function getTcaOfFieldThrowsExceptionForUnknownField(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionCode(1570026984);

        TcaUtility::getTcaOfField('title', 'tx_foo');
    }

    #[Test]
    public function getTcaOfFieldThrowsExceptionForUnknownTable(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionCode(1570026984);

        TcaUtility::getTcaOfField('slug', 'tx_bar');
    }
}
