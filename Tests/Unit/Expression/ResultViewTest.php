<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Tests\Unit\Expression;

use CPSIT\ImportExportCore\Domain\Model\TaskResult;
use CPSIT\ImportExportCore\Messaging\Message;
use CPSIT\T3importExport\Expression\ExpressionEvaluator;
use CPSIT\T3importExport\Expression\ResultView;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(ResultView::class)]
class ResultViewTest extends TestCase
{
    #[Test]
    public function hasMessageWithIdReadsMessagesOfTheResult(): void
    {
        $result = new TaskResult();
        $result->addMessages([new Message('description', 'title', Message::SEVERITY_NOTICE, 12345)]);
        $view = new ResultView($result);

        self::assertTrue($view->hasMessageWithId(12345));
        self::assertFalse($view->hasMessageWithId(54321));
    }

    #[Test]
    public function expressionsCanReadMessages(): void
    {
        $result = new TaskResult();
        $result->addMessages([new Message('description', 'title', Message::SEVERITY_NOTICE, 12345)]);

        self::assertTrue(
            (new ExpressionEvaluator())->isTrue(
                'result != null and result.hasMessageWithId(12345)',
                ['result' => new ResultView($result)]
            )
        );
    }

    public static function methodsOfTheResultDataProvider(): \Generator
    {
        yield 'setInfo' => ['result.setInfo("other.txt")'];
        yield 'getInfo' => ['result.getInfo()'];
        yield 'add' => ['result.add(1)'];
        yield 'setElements' => ['result.setElements([])'];
        yield 'addMessages' => ['result.addMessages([])'];
        yield 'getAndPurgeMessages' => ['result.getAndPurgeMessages()'];
    }

    #[Test]
    #[DataProvider('methodsOfTheResultDataProvider')]
    public function expressionsCannotCallOtherMethodsOfTheResult(string $expression): void
    {
        $result = new TaskResult();
        $result->setInfo('info');

        try {
            (new ExpressionEvaluator())->evaluate($expression, ['result' => new ResultView($result)]);
            self::fail('The expression must not call methods of the result.');
        } catch (\Throwable $exception) {
            self::assertStringContainsString('Unable to call method', $exception->getMessage());
        }

        self::assertSame('info', $result->getInfo());
        self::assertCount(0, $result);
    }

    #[Test]
    public function expressionsCannotReadPropertiesOfTheResult(): void
    {
        $this->expectException(\Throwable::class);

        (new ExpressionEvaluator())->evaluate('result.result', ['result' => new ResultView(new TaskResult())]);
    }
}
