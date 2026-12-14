<?php
namespace CPSIT\T3importExport\Tests\Unit\Messaging;

/***************************************************************
 *  Copyright notice
 *
 *  (c) 2017 Dirk Wenzel <wenzel@cps-it.de>
 *  All rights reserved
 *
 * The GNU General Public License can be found at
 * http://www.gnu.org/copyleft/gpl.html.
 * A copy is found in the text file GPL.txt and important notices to the license
 * from the author is found in LICENSE.txt distributed with these scripts.
 * This script is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 * This copyright notice MUST APPEAR in all copies of the script!
 ***************************************************************/

use CPSIT\T3importExport\Messaging\Message;
use PHPUnit\Framework\TestCase;
use TYPO3\CMS\Core\Type\ContextualFeedbackSeverity;

/**
 * Class MessageTest
 */
class MessageTest extends TestCase
{

    /**
     * @var Message|\PHPUnit_Framework_MockObject_MockObject
     */
    protected $subject;

    /**
     * set up subject
     */
    protected function setUp(): void
    {
        $this->subject = $this->getMockBuilder(Message::class)
            ->disableOriginalConstructor()
            ->setMethods(['dummy'])
            ->getMock();
    }

    /**
     * @test
     */
    public function constructorSetsProperties()
    {
        $message = 'foo';
        $title = 'bar';
        $severity = ContextualFeedbackSeverity::ERROR;
        $id = 12;
        $additionalInformation = ['baz'];

        $this->subject->__construct($message, $title, $severity, $id, $additionalInformation);

        $this->assertSame(
            $message,
            $this->subject->getMessage()
        );

        $this->assertSame(
            $title,
            $this->subject->getTitle()
        );

        $this->assertSame(
            $severity,
            $this->subject->getSeverity()
        );

        $this->assertSame(
            $id,
            $this->subject->getId()
        );

        $this->assertSame(
            $additionalInformation,
            $this->subject->getAdditionalInformation()
        );
    }

    /**
     * @test
     */
    public function constructorSetsDefaultValues()
    {
        $message = 'foo';
        $defaultTitle = '';
        $defaultSeverity = ContextualFeedbackSeverity::OK;
        $additionalInformation = [];

        $this->subject->__construct($message);

        $this->assertSame(
            $defaultTitle,
            $this->subject->getTitle()
        );

        $this->assertSame(
            $defaultSeverity,
            $this->subject->getSeverity()
        );

        $this->assertSame(
            $additionalInformation,
            $this->subject->getAdditionalInformation()
        );
        $this->assertNull(
            $this->subject->getId()
        );
    }

    /**
     * @return array<string, array{int, ContextualFeedbackSeverity}>
     */
    public function integerSeverityDataProvider(): array
    {
        return [
            'notice' => [-2, ContextualFeedbackSeverity::NOTICE],
            'info' => [-1, ContextualFeedbackSeverity::INFO],
            'ok' => [0, ContextualFeedbackSeverity::OK],
            'warning' => [1, ContextualFeedbackSeverity::WARNING],
            'error' => [2, ContextualFeedbackSeverity::ERROR],
            'unknown' => [99, ContextualFeedbackSeverity::OK],
        ];
    }

    /**
     * @test
     * @dataProvider integerSeverityDataProvider
     */
    public function constructorConvertsIntegerSeverity(int $severity, ContextualFeedbackSeverity $expected): void
    {
        $this->subject->__construct('foo', 'bar', $severity);

        $this->assertSame(
            $expected,
            $this->subject->getSeverity()
        );
    }

    /**
     * @test
     * @dataProvider integerSeverityDataProvider
     */
    public function constructorDoesNotTriggerDeprecationForIntegerSeverity(int $severity): void
    {
        $deprecations = [];
        set_error_handler(
            static function (int $errno, string $errstr) use (&$deprecations): bool {
                $deprecations[] = $errstr;
                return true;
            },
            E_USER_DEPRECATED | E_DEPRECATED
        );
        try {
            new Message('foo', 'bar', $severity);
        } finally {
            restore_error_handler();
        }

        $this->assertSame([], $deprecations);
    }

    /**
     * @test
     */
    public function constructorDoesNotTriggerDeprecationForDefaultSeverity(): void
    {
        $deprecations = [];
        set_error_handler(
            static function (int $errno, string $errstr) use (&$deprecations): bool {
                $deprecations[] = $errstr;
                return true;
            },
            E_USER_DEPRECATED | E_DEPRECATED
        );
        try {
            $message = new Message('foo');
        } finally {
            restore_error_handler();
        }

        $this->assertSame([], $deprecations);
        $this->assertSame(ContextualFeedbackSeverity::OK, $message->getSeverity());
    }
}
