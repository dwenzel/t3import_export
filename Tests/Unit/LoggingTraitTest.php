<?php

namespace CPSIT\T3importExport\Tests\Unit;

/***************************************************************
 *  Copyright notice
 *  (c) 2016 Dirk Wenzel <dirk.wenzel@cps-it.de>
 *  All rights reserved
 *  This script is part of the TYPO3 project. The TYPO3 project is
 *  free software; you can redistribute it and/or modify
 *  it under the terms of the GNU General Public License as published by
 *  the Free Software Foundation; either version 3 of the License, or
 *  (at your option) any later version.
 *  The GNU General Public License can be found at
 *  http://www.gnu.org/copyleft/gpl.html.
 *  This script is distributed in the hope that it will be useful,
 *  but WITHOUT ANY WARRANTY; without even the implied warranty of
 *  MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 *  GNU General Public License for more details.
 *  This copyright notice MUST APPEAR in all copies of the script!
 ***************************************************************/

use CPSIT\T3importExport\LoggingInterface;
use CPSIT\T3importExport\LoggingTrait;
use CPSIT\T3importExport\Messaging\Message;
use CPSIT\T3importExport\Messaging\MessageContainer;
use CPSIT\T3importExport\Tests\Unit\Traits\MockMessageContainerTrait;
use CPSIT\T3importExport\Tests\Unit\Traits\MockObjectManagerTrait;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use TYPO3\CMS\Core\Type\ContextualFeedbackSeverity;
use TYPO3\CMS\Extbase\Object\ObjectManager;

/**
 * Class LoggingTraitTest
 *
 * @package CPSIT\T3importExport\Tests\Unit
 */
class LoggingTraitTest extends TestCase
{
    use
        MockMessageContainerTrait;
    /**
     * @var LoggingTrait|MockObject
     */
    protected $subject;

    /**
     * @var MessageContainer|MockObject
     */
    protected $messageContainer;

    /**
     * set up subject
     * @noinspection ReturnTypeCanBeDeclaredInspection
     */
    protected function setUp(): void
    {
        $this->mockMessageContainer();
        $this->subject = $this->getMockBuilder(LoggingTrait::class)
            ->setConstructorArgs([$this->messageContainer])
            ->setMethods(['getErrorCodes', 'getNoticeCodes'])
            ->getMockForTrait();
    }

    public function testLogErrorCreatesDefaultMessage(): void
    {
        $fooErrorId = 0;
        $this->subject->method('getErrorCodes')
            ->willReturn([]);
        $this->messageContainer->expects($this->once())
            ->method('addMessage');
        $this->subject->logError($fooErrorId);
    }

    public function testGetNoticeCodesInitiallyReturnsEmptyArray(): void
    {
        $this->subject = $this->getMockBuilder(LoggingTrait::class)
            ->setMethods(['dummy'])
            ->getMockForTrait();
        $expected = [];
        $this->assertSame(
            $expected,
            $this->subject->getNoticeCodes()
        );
    }

    public function testLogErrorCreatesMessageWithSeverityError(): void
    {
        $this->subject->method('getErrorCodes')
            ->willReturn([]);
        $this->messageContainer->expects($this->once())
            ->method('addMessage')
            ->with($this->callback(
                static fn(Message $message): bool => $message->getSeverity() === ContextualFeedbackSeverity::ERROR
            ));
        $this->subject->logError(1);
    }

    public function testLogNoticeCreatesMessageWithSeverityNotice(): void
    {
        $this->subject->method('getNoticeCodes')
            ->willReturn([]);
        $this->messageContainer->expects($this->once())
            ->method('addMessage')
            ->with($this->callback(
                static fn(Message $message): bool => $message->getSeverity() === ContextualFeedbackSeverity::NOTICE
            ));
        $this->subject->logNotice(1);
    }

    public function testLogMessageAcceptsIntegerSeverity(): void
    {
        $this->messageContainer->expects($this->once())
            ->method('addMessage')
            ->with($this->callback(
                static fn(Message $message): bool => $message->getSeverity() === ContextualFeedbackSeverity::WARNING
            ));
        $this->subject->logMessage('title', 'description', Message::WARNING);
    }
}
