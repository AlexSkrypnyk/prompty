<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty\Tests\Unit\Prompty;

use AlexSkrypnyk\Prompty\Prompty;
use AlexSkrypnyk\Prompty\PromptyConfig;
use AlexSkrypnyk\Prompty\PromptyFlowRunner;
use AlexSkrypnyk\Prompty\PromptyFlowTree;
use AlexSkrypnyk\Prompty\PromptyRuntime;
use AlexSkrypnyk\Prompty\PromptyStepBack;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests how a flow runs around the walk over its steps.
 *
 * @phpstan-import-type PromptyFlowOptions from Prompty
 */
#[CoversClass(PromptyFlowRunner::class)]
#[Group('unit')]
#[Group('module:flow')]
final class PromptyFlowRunnerTest extends PromptyTestCase {

  protected const array OPTIONS = ['intro' => NULL, 'outro' => NULL, 'cancelled' => NULL, 'failed' => NULL, 'numbering' => FALSE, 'config' => []];

  /**
   * The bytes the output has written.
   */
  protected string $written = '';

  /**
   * The runtime of the runner.
   */
  protected PromptyRuntime $runtime;

  protected function setUp(): void {
    parent::setUp();
    $this->written = '';
    $this->runtime = new PromptyRuntime(new PromptyConfig(unicode: FALSE, ansi: FALSE, output: function (string $chunk): void {
      $this->written .= $chunk;
    }, interactive: FALSE, width: 40));
  }

  /**
   * Tests the message and the answers of each way a walk ends.
   */
  #[DataProvider('dataProviderOutcome')]
  public function testOutcome(string $outcome, ?array $expected, string $message): void {
    $runner = $this->createRunner();

    $answers = $runner->runSteps([], [
      'intro' => 'Kitchen order',
      'outro' => static fn(array $r): string => 'Sent the ' . $r['dish'],
      'cancelled' => 'Order cancelled',
    ] + self::OPTIONS, function () use ($outcome): string {
      $this->assertTrue($this->runtime->hasDrawn, 'The intro is drawn.');
      $this->assertTrue($this->runtime->terminal->isActive());
      $this->runtime->results['dish'] = 'tart';

      return $outcome;
    });

    $this->assertSame($expected, $answers);
    $this->assertSame(implode(PHP_EOL, ['', '#  Kitchen order', '|', '#  ' . $message, '', '']), $this->written);
    $this->assertSame(['dish' => 'tart'], $this->runtime->results);
    $this->assertFlowReleased();
  }

  public static function dataProviderOutcome(): \Iterator {
    yield 'done' => ['done', ['dish' => 'tart'], 'Sent the tart'];

    yield 'cancelled' => ['cancelled', NULL, 'Order cancelled'];
  }

  public function testWalksAgainAfterSteppingBack(): void {
    $outcomes = ['back', 'back', 'done'];
    $seen = [];

    $answers = $this->createRunner()->runSteps([], self::OPTIONS, function () use (&$outcomes, &$seen): string {
      $seen[] = [$this->runtime->results, $this->runtime->hasDrawn];
      $this->runtime->results['walk' . count($seen)] = 'tart';
      $this->runtime->hasDrawn = TRUE;

      return (string) array_shift($outcomes);
    });

    $this->assertSame(['walk3' => 'tart'], $answers);
    $this->assertSame([[[], FALSE], [[], FALSE], [[], FALSE]], $seen);
  }

  /**
   * Tests the failed message when the walk throws.
   *
   * @param bool $has_rows
   *   Whether the step printed rows before it threw.
   * @param string|null $failed
   *   The failed message.
   * @param string $expected
   *   What is written.
   */
  #[DataProvider('dataProviderFailure')]
  public function testFailure(bool $has_rows, ?string $failed, string $expected): void {
    $exception = new \RuntimeException('Oven is cold.');
    $thrown = NULL;

    try {
      $this->createRunner()->runSteps([], ['failed' => $failed, 'config' => self::widthOption(60)] + self::OPTIONS, function () use ($has_rows, $exception): never {
        $this->assertSame(60, $this->runtime->settings->current()->width);

        if ($has_rows) {
          $this->runtime->output->printLines(['Dish']);
        }

        throw $exception;
      });
    }
    catch (\RuntimeException $throwable) {
      $thrown = $throwable;
    }

    $this->assertSame($exception, $thrown);
    $this->assertSame($expected, $this->written);
    $this->assertSame(40, $this->runtime->settings->current()->width);
    $this->assertFlowReleased();
  }

  public static function dataProviderFailure(): \Iterator {
    yield 'nothing drawn' => [FALSE, 'Burnt', ''];

    yield 'default message' => [TRUE, NULL, implode(PHP_EOL, ['Dish', '#  Failed', '', ''])];

    yield 'own message' => [TRUE, 'Burnt', implode(PHP_EOL, ['Dish', '#  Burnt', '', ''])];
  }

  /**
   * Tests that an invalid option or step stops the flow before it is walked.
   *
   * @param list<array<string, mixed>> $steps
   *   The steps.
   * @param PromptyFlowOptions $options
   *   The options.
   * @param class-string<\Throwable> $exception
   *   The exception thrown.
   * @param string $message
   *   Text its message holds.
   */
  #[DataProvider('dataProviderRejected')]
  public function testRejected(array $steps, array $options, string $exception, string $message): void {
    $thrown = NULL;

    try {
      $this->createRunner()->runSteps($steps, $options, fn(): never => $this->fail('The steps were walked.'));
    }
    catch (\InvalidArgumentException | \UnexpectedValueException $throwable) {
      $thrown = $throwable;
    }

    $this->assertInstanceOf($exception, $thrown);
    $this->assertStringContainsString($message, $thrown->getMessage());
    $this->assertSame('', $this->written);
    $this->assertFlowReleased();
  }

  public static function dataProviderRejected(): \Iterator {
    $step = static fn(string $key, array $children = []): array => ['__key' => $key, '__children' => $children];

    yield 'numbering' => [[], ['numbering' => 'soup'] + self::OPTIONS, \InvalidArgumentException::class, 'Numbering "soup"'];

    yield 'configuration' => [[], ['config' => self::widthOption(-1)] + self::OPTIONS, \InvalidArgumentException::class, 'width'];

    yield 'step' => [[$step('di-sh')], self::OPTIONS, \InvalidArgumentException::class, 'Step "di-sh"'];

    yield 'child' => [[$step('dish', [$step('sa uce')])], self::OPTIONS, \InvalidArgumentException::class, 'Step "sa uce"'];

    yield 'note' => [[['__note' => 'Hot', '__type' => 'soup']], self::OPTIONS, \InvalidArgumentException::class, 'Note type "soup"'];

    yield 'intro' => [[], ['intro' => static fn(array $r): int => 7] + self::OPTIONS, \UnexpectedValueException::class, 'The intro callable of a flow returned int.'];
  }

  /**
   * Tests that the seams of the flow reach the tree and the journal.
   */
  public function testSeamsReachTheFlow(): void {
    $p = $this->createInstance();
    $step_back = $this->callProtected($p, 'stepBack');
    $this->assertInstanceOf(PromptyStepBack::class, $step_back);
    $step_back->keepInput('dish', 'tart');

    $this->callProtected($p, 'resetStepBack');
    $this->assertNull($step_back->keptInput('dish'));

    $this->expectException(\InvalidArgumentException::class);
    $this->callProtected($p, 'assertEntry', ['__note' => 'Hot', '__type' => 'soup']);
  }

  /**
   * List the configuration options by position, with only the width set.
   *
   * @return array<int, mixed>
   *   The options.
   */
  protected static function widthOption(int $width): array {
    return array_map(static fn(\ReflectionParameter $parameter): ?int => $parameter->getName() === 'width' ? $width : NULL, (new \ReflectionMethod(Prompty::class, 'configure'))->getParameters());
  }

  /**
   * Assert that nothing of the flow is left.
   */
  protected function assertFlowReleased(): void {
    $this->assertFalse($this->runtime->terminal->isActive());
    $this->assertFalse($this->runtime->hasDrawn);
    $this->assertSame(0, $this->runtime->output->rows());
  }

  /**
   * Create a runner with a tree and a journal of its own.
   */
  protected function createRunner(): PromptyFlowRunner {
    $runtime = $this->runtime;

    return new PromptyFlowRunner($runtime, new PromptyFlowTree($runtime->settings, $runtime->text, $runtime->style, $runtime->layout, $runtime->note), new PromptyStepBack($runtime->settings, $runtime->output));
  }

}
