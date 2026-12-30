<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty\Tests\Unit\Prompty;

use AlexSkrypnyk\Prompty\Prompty;
use AlexSkrypnyk\Prompty\PromptyConfig;
use AlexSkrypnyk\Prompty\PromptyFlow;
use AlexSkrypnyk\Prompty\PromptyFlowRunner;
use AlexSkrypnyk\Prompty\PromptyFlowStep;
use AlexSkrypnyk\Prompty\PromptyFlowTree;
use AlexSkrypnyk\Prompty\PromptyRuntime;
use AlexSkrypnyk\Prompty\PromptyStepBack;
use AlexSkrypnyk\Prompty\PromptyStepContext;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests how a flow runs, with a closure in place of each widget.
 *
 * @phpstan-import-type PromptyFlowOptions from Prompty
 */
#[CoversClass(PromptyFlowRunner::class)]
#[CoversClass(PromptyFlow::class)]
#[CoversClass(PromptyFlowStep::class)]
#[CoversClass(PromptyFlowTree::class)]
#[CoversClass(PromptyStepBack::class)]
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
   * Tests the message and the answers of each way a flow ends.
   */
  #[DataProvider('dataProviderOutcome')]
  public function testOutcome(?string $sauce, ?array $expected, string $message): void {
    $steps = [
      $this->step('dish', function (): string {
        $this->assertTrue($this->runtime->hasDrawn, 'The intro is drawn.');
        $this->assertTrue($this->runtime->terminal->isActive());

        return 'tart';
      }),
      $this->step('sauce', static fn(): ?string => $sauce),
    ];

    $answers = (new PromptyFlowRunner($this->runtime))->runSteps($steps, [
      'intro' => 'Kitchen order',
      'outro' => static fn(array $r): string => 'Sent the ' . $r['dish'],
      'cancelled' => 'Order cancelled',
    ] + self::OPTIONS);

    $this->assertSame($expected, $answers);
    $this->assertSame(implode(PHP_EOL, ['', '#  Kitchen order', '|', '#  ' . $message, '', '']), $this->written);
    $this->assertSame($expected ?? ['dish' => 'tart'], $this->runtime->results);
    $this->assertFlowReleased();
  }

  public static function dataProviderOutcome(): \Iterator {
    yield 'done' => ['cream', ['dish' => 'tart', 'sauce' => 'cream'], 'Sent the tart'];

    yield 'cancelled' => [NULL, NULL, 'Order cancelled'];
  }

  public function testWalksAgainAfterSteppingBack(): void {
    $seen = [];
    $visits = 0;

    $steps = [
      $this->step('dish', function (PromptyRuntime $runtime, PromptyStepContext $context) use (&$seen): string {
        $seen[] = [$runtime->results, $runtime->hasDrawn];
        $context->recordAsked();
        $runtime->output->printLines(['Dish']);

        return 'tart' . count($seen);
      }),
      $this->step('table', static function (PromptyRuntime $runtime, PromptyStepContext $context) use (&$visits): ?string {
        return ++$visits < 3 && $context->requestBack('ctrl-u') ? NULL : '4';
      }),
    ];

    $answers = (new PromptyFlowRunner($this->runtime))->runSteps($steps, self::OPTIONS);

    $this->assertSame(['dish' => 'tart3', 'table' => '4'], $answers);
    $this->assertSame([[[], FALSE], [[], FALSE], [[], FALSE]], $seen);
    $this->assertSame(str_repeat('Dish' . PHP_EOL . "\033[1A\r\033[J", 2) . 'Dish' . PHP_EOL, $this->written);
    $this->assertFlowReleased();
  }

  /**
   * Tests that the output prints again when a flow ends during a replay.
   *
   * A condition can decide differently when the steps are walked again.
   *
   * @param \Closure $condition
   *   The condition of the reopened step after the user stepped back.
   * @param string|null $expected
   *   The answer of the last step, or NULL when the flow throws.
   * @param string $message
   *   The last message the flow draws.
   */
  #[DataProvider('dataProviderEndsDuringReplay')]
  public function testEndsDuringReplay(\Closure $condition, ?string $expected, string $message): void {
    $backs = new \ArrayObject();
    $steps = [
      $this->step('dish', static fn(): string => 'tart'),
      $this->step('sauce', static function (PromptyRuntime $runtime, PromptyStepContext $context): string {
        $context->recordAsked();
        $runtime->output->printLines(['Sauce']);

        return 'cream';
      }, static fn(): bool => count($backs) === 0 || $condition()),
      $this->step('table', static fn(): string => '4'),
      $this->step('note', static function (PromptyRuntime $runtime, PromptyStepContext $context) use ($backs): ?string {
        if (!$context->requestBack('ctrl-u')) {
          return 'hot';
        }

        $backs->append('note');

        return NULL;
      }),
    ];

    $answers = NULL;

    try {
      $answers = (new PromptyFlowRunner($this->runtime))->runSteps($steps, ['outro' => 'Order sent', 'failed' => 'Burnt'] + self::OPTIONS);
    }
    catch (\RuntimeException $runtime_exception) {
      $this->assertSame('Oven is cold.', $runtime_exception->getMessage());
    }

    $this->assertSame($expected, $answers['note'] ?? NULL);
    $this->assertStringEndsWith('#  ' . $message . PHP_EOL . PHP_EOL, $this->written);
    $this->assertSame(1, $this->runtime->output->printLines(['Next']), 'The output is not muted.');
    $this->assertFlowReleased();
  }

  public static function dataProviderEndsDuringReplay(): \Iterator {
    yield 'reopened step is skipped' => [static fn(): bool => FALSE, 'hot', 'Order sent'];

    yield 'condition throws' => [static fn(): never => throw new \RuntimeException('Oven is cold.'), NULL, 'Burnt'];
  }

  /**
   * Tests a later sibling whose condition fails until a child is answered.
   *
   * @param list<string>|null $extras
   *   The answer of the child, or NULL when its condition skips it.
   * @param int $depth
   *   The depth of the step with the child.
   * @param array<string, mixed>|null $expected
   *   The answers, or NULL when the flow throws.
   */
  #[DataProvider('dataProviderConditionReadsChildLater')]
  public function testConditionReadsChildLater(?array $extras, int $depth, ?array $expected): void {
    $steps = [
      $this->step('course', static fn(): string => 'dessert', NULL, [$this->step('extras', static fn(): ?array => $extras, static fn(): bool => $extras !== NULL)]),
      $this->step('note', static fn(): string => 'both', static fn(array $r): bool => count($r['extras']) > 1),
    ];

    if ($depth > 0) {
      $steps = [$this->step('dish', static fn(): string => 'tart', NULL, $steps)];
    }

    if ($expected === NULL) {
      $this->expectException(\TypeError::class);
    }

    $this->assertSame($expected, (new PromptyFlowRunner($this->runtime))->runSteps($steps, self::OPTIONS));
    $this->assertFlowReleased();
  }

  public static function dataProviderConditionReadsChildLater(): \Iterator {
    $answers = ['course' => 'dessert', 'extras' => ['cream', 'berries'], 'note' => 'both'];

    yield 'due' => [['cream', 'berries'], 0, $answers];

    yield 'nested, due' => [['cream', 'berries'], 1, ['dish' => 'tart'] + $answers];

    yield 'not due' => [['cream'], 0, ['course' => 'dessert', 'extras' => ['cream'], 'note' => NULL]];

    yield 'nested, not due' => [['cream'], 1, ['dish' => 'tart', 'course' => 'dessert', 'extras' => ['cream'], 'note' => NULL]];

    // The error is real here, because the skipped child never gets an answer.
    yield 'child is skipped' => [NULL, 0, NULL];

    yield 'nested, child is skipped' => [NULL, 1, NULL];
  }

  /**
   * Tests that a flow a step runs leaves the flow around it alone.
   */
  public function testFlowInsideStep(): void {
    $visits = 0;
    $seen = [];

    $inner = [
      $this->step('guest', static function (PromptyRuntime $runtime, PromptyStepContext $context): string {
        $context->recordAsked();
        $runtime->output->printLines(['Guest']);

        return 'Ann';
      }),
    ];

    $steps = [
      $this->step('dish', static function (PromptyRuntime $runtime, PromptyStepContext $context): string {
        $context->recordAsked();
        $runtime->output->printLines(['Dish']);

        return 'tart';
      }),
      $this->step('send', static function (PromptyRuntime $runtime) use ($inner, &$seen): bool {
        $seen[] = (new PromptyFlowRunner($runtime))->runSteps($inner, ['outro' => 'Guest added'] + self::OPTIONS);
        $seen[] = $runtime->results;
        $seen[] = $runtime->hasDrawn;

        return TRUE;
      }),
      $this->step('table', static function (PromptyRuntime $runtime, PromptyStepContext $context) use (&$visits, &$seen): ?string {
        $seen[] = $runtime->results;

        return ++$visits === 1 && $context->requestBack('ctrl-u') ? NULL : '4';
      }),
    ];

    $answers = (new PromptyFlowRunner($this->runtime))->runSteps($steps, self::OPTIONS);

    $visit = [['guest' => 'Ann'], ['guest' => 'Ann'], TRUE, ['dish' => 'tart', 'send' => TRUE]];
    $this->assertSame([...$visit, ...$visit], $seen);
    $this->assertSame(['dish' => 'tart', 'send' => TRUE, 'table' => '4'], $answers);

    // Stepping back erases the rows of both flows, down to the first step.
    $drawn = implode(PHP_EOL, ['Dish', 'Guest', '#  Guest added', '', '']);
    $this->assertSame($drawn . "\033[4A\r\033[J" . $drawn, $this->written);
    $this->assertFlowReleased();
  }

  /**
   * Tests the failed message when a step throws.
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
    // Rows printed before the flow are not part of it.
    $this->runtime->output->printLines(['Menu']);
    $this->written = '';

    $step = $this->step('dish', function () use ($has_rows, $exception): never {
      $this->assertSame(60, $this->runtime->settings->current()->width);

      if ($has_rows) {
        $this->runtime->output->printLines(['Dish']);
      }

      throw $exception;
    });

    try {
      (new PromptyFlowRunner($this->runtime))->runSteps([$step], ['failed' => $failed, 'config' => self::widthOption(60)] + self::OPTIONS);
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
      (new PromptyFlowRunner($this->runtime))->runSteps($steps, $options);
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
    $step = static fn(string $key, array $children = []): array => ['__key' => $key, '__call' => static fn(): never => self::fail('The step was run.'), '__children' => $children];

    yield 'numbering' => [[], ['numbering' => 'soup'] + self::OPTIONS, \InvalidArgumentException::class, 'Numbering "soup"'];

    yield 'configuration' => [[], ['config' => self::widthOption(-1)] + self::OPTIONS, \InvalidArgumentException::class, 'width'];

    yield 'step' => [[$step('di-sh')], self::OPTIONS, \InvalidArgumentException::class, 'Step "di-sh"'];

    yield 'child' => [[$step('dish', [$step('sa uce')])], self::OPTIONS, \InvalidArgumentException::class, 'Step "sa uce"'];

    yield 'note' => [[['__note' => 'Hot', '__type' => 'soup']], self::OPTIONS, \InvalidArgumentException::class, 'Note type "soup"'];

    yield 'intro' => [[], ['intro' => static fn(array $r): int => 7] + self::OPTIONS, \UnexpectedValueException::class, 'The intro callable of a flow returned int.'];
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
  }

  /**
   * Create a step array as the builder does.
   *
   * @param string $key
   *   The step key.
   * @param \Closure $call
   *   Receives the runtime and the context, and returns the answer.
   * @param \Closure|null $condition
   *   The condition.
   * @param list<array<string, mixed>> $children
   *   The children.
   *
   * @return array<string, mixed>
   *   The step array.
   */
  protected function step(string $key, \Closure $call, ?\Closure $condition = NULL, array $children = []): array {
    return ['__key' => $key, '__call' => $call, '__children' => $children, '__condition' => $condition];
  }

}
