<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty\Tests\Unit\Prompty;

use AlexSkrypnyk\Prompty\Prompty;
use AlexSkrypnyk\Prompty\PromptyFlowRunner;
use AlexSkrypnyk\Prompty\PromptyRuntime;
use AlexSkrypnyk\Prompty\PromptyTask;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests for the record of the exceptions whose failure is on screen.
 */
#[CoversClass(Prompty::class)]
#[CoversClass(PromptyFlowRunner::class)]
#[CoversClass(PromptyTask::class)]
#[CoversClass(PromptyRuntime::class)]
#[Group('unit')]
#[Group('module:base')]
final class PromptyDrawnFailureTest extends PromptyTestCase {

  public function testRuntimeRecordsWhatItThrows(): void {
    $runtime = new PromptyRuntime();
    $drawn = new \RuntimeException('The oven door is open.');

    $this->assertFalse($runtime->isDrawn($drawn));

    try {
      $runtime->throwDrawn($drawn);
    }
    catch (\RuntimeException $runtime_exception) {
      $this->assertSame($drawn, $runtime_exception);
    }

    $this->assertTrue($runtime->isDrawn($drawn));
    $this->assertFalse($runtime->isDrawn(new \RuntimeException('The oven door is open.')));
    $this->assertFalse($runtime->isDrawn(new \RuntimeException('The oven is cold.', 0, $drawn)));
    $this->assertFalse((new PromptyRuntime())->isDrawn($drawn));
  }

  /**
   * Tests that a drawn failure stays drawn on its way through outer calls.
   *
   * @param \Closure $run
   *   Runs the calls, and throws.
   * @param string $message
   *   The message of the exception.
   */
  #[DataProvider('dataProviderNestedFailureStaysDrawn')]
  #[Group('module:input')]
  #[Group('module:text')]
  #[Group('module:flow')]
  #[Group('module:tasks')]
  public function testNestedFailureStaysDrawn(\Closure $run, string $message): void {
    $this->createAndSetInstance();

    $output = $this->captureOutputThrows(\Exception::class, $message, $run, TRUE);

    $this->assertStringContainsString('(failed)', $output);
  }

  public static function dataProviderNestedFailureStaysDrawn(): \Iterator {
    $inner = static fn(): mixed => Prompty::flow()->text('dish', 'Dish name', required: TRUE)->run(failed: 'Order (failed)', interactive: FALSE);
    $break = static fn(): never => throw new \RuntimeException('The oven door is open.');
    $rejected = 'Default value "" for "Dish name" is not valid. Required.';

    yield 'step of a flow' => [$inner, $rejected];

    yield 'flow in the action of a task' => [static fn(): mixed => Prompty::task('Take the order', $inner), $rejected];

    yield 'flow in the action of a task of a flow' => [static fn(): mixed => Prompty::flow()->task('order', 'Take the order', $inner)->run(failed: 'Shift (failed)', interactive: FALSE), $rejected];

    yield 'flow in a condition of a flow' => [static fn(): mixed => Prompty::flow()->text('table', 'Table', default: '4')->text('note', 'Note')->when(static fn(): bool => $inner() !== [])->run(failed: 'Shift (failed)', interactive: FALSE), $rejected];

    yield 'task in the action of a task of a flow' => [static fn(): mixed => Prompty::flow()->task('oven', 'Preheating the oven', static fn(): mixed => Prompty::task('Close the door', $break))->run(failed: 'Shift (failed)', interactive: FALSE), 'The oven door is open.'];
  }

  /**
   * Tests that the record belongs to the instance that drew the failure.
   */
  #[Group('module:tasks')]
  public function testRecordEndsWithTheInstance(): void {
    $thrown = NULL;

    try {
      $this->promptyRun(function () use (&$is_drawn): void {
        try {
          Prompty::task('Preheating the oven', static fn(): never => throw new \RuntimeException('The oven door is open.'));
        }
        catch (\RuntimeException $runtime_exception) {
          $is_drawn = Prompty::isDrawn($runtime_exception);

          throw $runtime_exception;
        }
      });
    }
    catch (\RuntimeException $runtime_exception) {
      $thrown = $runtime_exception;
    }

    $this->assertInstanceOf(\RuntimeException::class, $thrown);
    $this->assertTrue($is_drawn);
    $this->assertFalse(Prompty::isDrawn($thrown));
  }

}
