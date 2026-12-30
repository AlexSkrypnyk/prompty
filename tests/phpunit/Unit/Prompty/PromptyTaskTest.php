<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty\Tests\Unit\Prompty;

use AlexSkrypnyk\Prompty\Prompty;
use AlexSkrypnyk\Prompty\PromptyControl;
use AlexSkrypnyk\Prompty\PromptyFlow;
use AlexSkrypnyk\Prompty\PromptyInputBuffer;
use AlexSkrypnyk\Prompty\PromptyOutput;
use AlexSkrypnyk\Prompty\PromptyRunningTasks;
use AlexSkrypnyk\Prompty\PromptyTask;
use AlexSkrypnyk\Prompty\PromptyTaskStreams;
use AlexSkrypnyk\Prompty\PromptyTerminal;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversClassesThatExtendClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests for Prompty::task(), which runs an action and reports the result.
 */
#[CoversClass(Prompty::class)]
#[CoversClass(PromptyControl::class)]
#[CoversClass(PromptyInputBuffer::class)]
#[CoversClass(PromptyOutput::class)]
#[CoversClass(PromptyRunningTasks::class)]
#[CoversClass(PromptyTask::class)]
#[CoversClass(PromptyTaskStreams::class)]
#[CoversClass(PromptyTerminal::class)]
#[CoversClassesThatExtendClass(PromptyControl::class)]
#[Group('unit')]
#[Group('module:base')]
final class PromptyTaskTest extends PromptyTestCase {

  #[DataProvider('dataProviderTaskPrinted')]
  #[Group('module:tasks')]
  public function testTaskPrinted(\Closure $run, string $expected): void {
    $this->createAndSetInstance(['unicode' => TRUE, 'interactive' => FALSE]);

    $output = $this->captureOutput($run);

    $this->assertSame($expected, $output);
  }

  public static function dataProviderTaskPrinted(): \Iterator {
    yield 'success' => [
      fn(): mixed => Prompty::task('Preheating the oven', action: fn(): bool => TRUE, success: 'Oven ready'),
      "◆  Preheating the oven\n│  ✓ Oven ready\n│\n",
    ];

    yield 'failure' => [
      fn(): mixed => Prompty::task('Preheating the oven', action: fn(): bool => FALSE, failure: 'Oven did not reach temperature'),
      "◇  Preheating the oven\n│  ▲ Oven did not reach temperature\n│\n",
    ];

    yield 'default success line' => [
      fn(): mixed => Prompty::task('Preheating the oven', action: fn(): bool => TRUE),
      "◆  Preheating the oven\n│  ✓ Done\n│\n",
    ];

    yield 'default failure line' => [
      fn(): mixed => Prompty::task('Preheating the oven', action: fn(): bool => FALSE),
      "◇  Preheating the oven\n│  ▲ Failed\n│\n",
    ];

    yield 'NULL is a success' => [
      fn(): mixed => Prompty::task('Preheating the oven', action: fn(): null => NULL, success: 'Oven ready', failure: 'Oven cold'),
      "◆  Preheating the oven\n│  ✓ Oven ready\n│\n",
    ];

    yield 'hint' => [
      fn(): mixed => Prompty::task('Preheating the oven', action: fn(): bool => TRUE, hint: 'Fan oven, 180°C', success: 'Oven ready'),
      "◆  Preheating the oven\n│  Fan oven, 180°C\n│  ✓ Oven ready\n│\n",
    ];

    yield 'multiline hint' => [
      fn(): mixed => Prompty::task('Preheating the oven', action: fn(): bool => TRUE, hint: "Fan oven, 180°C\nShelf 2"),
      "◆  Preheating the oven\n│  Fan oven, 180°C\n│  Shelf 2\n│  ✓ Done\n│\n",
    ];

    yield 'callables receive the return value' => [
      fn(): mixed => Prompty::task('Weighing the flour',
        action: fn(): int => 450,
        hint: fn(int $grams): string => sprintf('Scale shows %dg', $grams),
        success: fn(int $grams): string => sprintf('Weighed %dg', $grams),
      ),
      "◆  Weighing the flour\n│  Scale shows 450g\n│  ✓ Weighed 450g\n│\n",
    ];

    yield 'failure callable receives FALSE' => [
      fn(): mixed => Prompty::task('Weighing the flour', action: fn(): bool => FALSE, failure: fn(bool $value): string => $value ? 'yes' : 'Scale returned no reading'),
      "◇  Weighing the flour\n│  ▲ Scale returned no reading\n│\n",
    ];

    yield 'list of strings as details' => [
      fn(): mixed => Prompty::task('Setting the table', action: fn(): array => ['Table 7', 'Seats 2 and 4'], success: 'Table set'),
      "◆  Setting the table\n│    Table 7\n│    Seats 2 and 4\n│  ✓ Table set\n│\n",
    ];

    yield 'array that is not a list draws no details' => [
      fn(): mixed => Prompty::task('Setting the table', action: fn(): array => ['table' => 'Table 7'], success: 'Table set'),
      "◆  Setting the table\n│  ✓ Table set\n│\n",
    ];

    yield 'list with a non-string draws no details' => [
      fn(): mixed => Prompty::task('Setting the table', action: fn(): array => ['Table 7', 4], success: 'Table set'),
      "◆  Setting the table\n│  ✓ Table set\n│\n",
    ];

    yield 'text is printable' => [
      fn(): mixed => Prompty::task("Preheating\tthe oven\033[2J", action: fn(): array => ["Fan\x07 on"], hint: "Shelf\033[2J 2", success: "Oven\x07 ready"),
      "◆  Preheating the oven\n│  Shelf 2\n│    Fan on\n│  ✓ Oven ready\n│\n",
    ];

    yield 'long result wraps under its text' => [
      fn(): mixed => Prompty::task('Preheating the oven', action: fn(): bool => FALSE, failure: str_repeat('Oven cold ', 9) . 'and the fan is off'),
      "◇  Preheating the oven\n│  ▲ Oven cold Oven cold Oven cold Oven cold Oven cold Oven cold Oven cold Oven\n│    cold Oven cold and the fan is off\n│\n",
    ];
  }

  #[Group('module:tasks')]
  public function testTaskAscii(): void {
    $this->createAndSetInstance(['interactive' => FALSE]);

    $output = $this->captureOutput(fn(): mixed => Prompty::task('Preheating the oven', action: fn(): bool => TRUE, success: 'Oven ready'));

    $this->assertSame("+  Preheating the oven\n|  + Oven ready\n|\n", $output);
  }

  #[Group('module:tasks')]
  public function testTaskColors(): void {
    $this->createAndSetInstance(['interactive' => FALSE]);

    $output = $this->captureRaw(function (): void {
      Prompty::task('Preheating the oven', action: fn(): array => ['Fan on'], hint: 'Shelf 2', success: 'Oven ready');
      Prompty::task('Proving the dough', action: fn(): bool => FALSE, failure: 'Dough did not rise');
    });

    $bar = "\033[90m|\033[0m";
    $this->assertSame(implode(PHP_EOL, [
      "\033[36m+\033[0m  Preheating the oven",
      $bar . "  \033[2mShelf 2\033[0m",
      $bar . "    \033[2mFan on\033[0m",
      $bar . "  \033[32m+ Oven ready\033[0m",
      $bar,
      "\033[31mo\033[0m  Proving the dough",
      $bar . "  \033[31m! Dough did not rise\033[0m",
      $bar,
    ]) . PHP_EOL, $output);
  }

  #[DataProvider('dataProviderTaskReturnsActionValue')]
  #[Group('module:tasks')]
  public function testTaskReturnsActionValue(mixed $value): void {
    $this->createAndSetInstance(['interactive' => FALSE]);

    $result = NULL;
    $this->captureOutput(function () use ($value, &$result): void {
      $result = Prompty::task('Preheating the oven', action: fn(): mixed => $value);
    });

    $this->assertSame($value, $result);
  }

  public static function dataProviderTaskReturnsActionValue(): \Iterator {
    yield 'true' => [TRUE];
    yield 'false' => [FALSE];
    yield 'null' => [NULL];
    yield 'string' => ['1.40.0'];
    yield 'list' => [['Fan on']];
  }

  #[DataProvider('dataProviderTaskLabelIsPrintedAfterActionRuns')]
  #[Group('module:tasks')]
  public function testTaskLabelIsPrintedAfterActionRuns(bool $result, string $expected): void {
    $this->createAndSetInstance(['interactive' => FALSE]);

    $seen = NULL;
    $output = $this->captureOutput(function () use (&$seen, $result): void {
      Prompty::task('Preheating the oven', action: function () use (&$seen, $result): bool {
        $seen = (string) ob_get_contents();

        return $result;
      });
    });

    $this->assertSame('', $seen);
    $this->assertSame($expected, $output);
  }

  public static function dataProviderTaskLabelIsPrintedAfterActionRuns(): \Iterator {
    yield 'success' => [TRUE, "+  Preheating the oven\n|  + Done\n|\n"];
    yield 'failure' => [FALSE, "o  Preheating the oven\n|  ! Failed\n|\n"];
  }

  #[DataProvider('dataProviderTaskLive')]
  #[Group('module:tasks')]
  public function testTaskLive(\Closure $run, bool $is_in_flow, string $expected): void {
    $p = $this->createAndSetInstance([], $is_in_flow);
    $this->setProperty($this->runningTasks($p), 'isTerminal', TRUE);

    ob_start();
    $run();
    $output = (string) ob_get_clean();

    $this->assertSame($expected, str_replace(PHP_EOL, "\n", $this->stripColors($output)));
  }

  public static function dataProviderTaskLive(): \Iterator {
    yield 'success' => [
      fn(): mixed => Prompty::task('Preheating the oven', action: fn(): bool => TRUE, hint: 'Fan oven, 180°C', success: 'Oven ready'),
      FALSE,
      "\033[?25l|  Preheating the oven\n\033[1A\r\033[J+  Preheating the oven\n|  Fan oven, 180°C\n|  + Oven ready\n|\n\033[?25h",
    ];

    yield 'failure' => [
      fn(): mixed => Prompty::task('Preheating the oven', action: fn(): bool => FALSE, failure: 'Oven cold'),
      FALSE,
      "\033[?25l|  Preheating the oven\n\033[1A\r\033[Jo  Preheating the oven\n|  ! Oven cold\n|\n\033[?25h",
    ];

    yield 'in a flow leaves the cursor to the flow' => [
      fn(): mixed => Prompty::task('Preheating the oven', action: fn(): bool => TRUE),
      TRUE,
      "|  Preheating the oven\n\033[1A\r\033[J+  Preheating the oven\n|  + Done\n|\n",
    ];
  }

  #[Group('module:tasks')]
  public function testTaskLiveColors(): void {
    $p = $this->createAndSetInstance();
    $this->setProperty($this->runningTasks($p), 'isTerminal', TRUE);

    ob_start();
    Prompty::task('Preheating the oven', action: fn(): bool => FALSE);
    $output = (string) ob_get_clean();

    $this->assertStringContainsString("\033[36m|\033[0m  Preheating the oven", $output);
    $this->assertStringContainsString("\033[31mo\033[0m  Preheating the oven", $output);
  }

  #[DataProvider('dataProviderTaskSpinnerFrames')]
  #[Group('module:tasks')]
  public function testTaskSpinnerFrames(string $spinner, string $expected): void {
    $p = $this->createAndSetInstance();
    $this->configureInstance($p, symbols_ascii: ['spinner' => $spinner]);
    $this->setProperty($this->runningTasks($p), 'isTerminal', TRUE);

    $output = $this->captureOutput(fn(): mixed => Prompty::task('Preheating the oven', action: fn(): bool => TRUE));

    $this->assertSame($expected, explode("\n", $output)[0]);
  }

  public static function dataProviderTaskSpinnerFrames(): \Iterator {
    yield 'first frame' => ['*+', '*  Preheating the oven'];
    yield 'multibyte frame' => ['◐◓', '◐  Preheating the oven'];
    yield 'empty spinner' => ['', '  Preheating the oven'];
  }

  #[Group('module:tasks')]
  public function testTaskLiveExceptionDrawsFailure(): void {
    $p = $this->createAndSetInstance();
    $this->setProperty($this->runningTasks($p), 'isTerminal', TRUE);

    ob_start();

    try {
      Prompty::task('Preheating the oven', action: function (): never {
        throw new \RuntimeException('The oven door is open.');
      });
      $this->fail('The exception was not rethrown.');
    }
    catch (\RuntimeException $runtime_exception) {
      $this->assertSame('The oven door is open.', $runtime_exception->getMessage());
      $this->assertTrue(Prompty::isDrawn($runtime_exception));
    }

    $output = (string) ob_get_clean();

    $this->assertSame("\033[?25l|  Preheating the oven\n\033[1A\r\033[Jo  Preheating the oven\n|  ! The oven door is open.\n|\n\033[?25h", str_replace(PHP_EOL, "\n", $this->stripColors($output)));
    $this->assertStringContainsString("\033[31mo\033[0m  Preheating the oven", $output);
    $this->assertStringContainsString("\033[31m! The oven door is open.\033[0m", $output);
  }

  #[Group('module:tasks')]
  public function testTaskLiveExceptionInFlowKeepsCursorHidden(): void {
    $p = $this->createAndSetInstance([], TRUE);
    $this->setProperty($this->runningTasks($p), 'isTerminal', TRUE);

    $thrown = NULL;
    ob_start();

    try {
      Prompty::task('Preheating the oven', action: function (): never {
        throw new \RuntimeException('The oven door is open.');
      });
    }
    catch (\RuntimeException $runtime_exception) {
      $thrown = $runtime_exception;
    }

    $output = (string) ob_get_clean();

    $this->assertInstanceOf(\RuntimeException::class, $thrown);
    $this->assertSame('The oven door is open.', $thrown->getMessage());
    $this->assertSame("|  Preheating the oven\n\033[1A\r\033[Jo  Preheating the oven\n|  ! The oven door is open.\n|\n", str_replace(PHP_EOL, "\n", $this->stripColors($output)));
  }

  #[DataProvider('dataProviderTaskPrintedException')]
  #[Group('module:tasks')]
  public function testTaskPrintedException(array $arguments, string $expected): void {
    $this->createAndSetInstance(['interactive' => FALSE]);

    $action = function (): never {
      throw new \RuntimeException('The oven door is open.');
    };

    $output = $this->captureOutputThrows(\RuntimeException::class, 'The oven door is open.', fn(): mixed => Prompty::task('Preheating the oven', ...['action' => $action, ...$arguments]), TRUE);

    $this->assertSame($expected, $output);
  }

  public static function dataProviderTaskPrintedException(): \Iterator {
    yield 'exception message as the failure line' => [
      [],
      "o  Preheating the oven\n|  ! The oven door is open.\n|\n",
    ];

    yield 'failure string replaces the message' => [
      ['failure' => 'Oven did not reach temperature'],
      "o  Preheating the oven\n|  ! Oven did not reach temperature\n|\n",
    ];

    yield 'failure callable receives the exception' => [
      ['failure' => fn(\Throwable $throwable): string => 'Oven failed: ' . $throwable->getMessage()],
      "o  Preheating the oven\n|  ! Oven failed: The oven door is open.\n|\n",
    ];

    yield 'failure callable returning empty draws the message' => [
      ['failure' => fn(): string => ''],
      "o  Preheating the oven\n|  ! The oven door is open.\n|\n",
    ];

    yield 'string hint is drawn' => [
      ['hint' => 'Fan oven, 180°C'],
      "o  Preheating the oven\n|  Fan oven, 180°C\n|  ! The oven door is open.\n|\n",
    ];

    yield 'hint callable is not called' => [
      ['hint' => fn(int $degrees): string => sprintf('Oven at %d°C', $degrees)],
      "o  Preheating the oven\n|  ! The oven door is open.\n|\n",
    ];

    yield 'success callable is not called' => [
      ['success' => fn(int $degrees): string => sprintf('Oven at %d°C', $degrees)],
      "o  Preheating the oven\n|  ! The oven door is open.\n|\n",
    ];
  }

  #[Group('module:tasks')]
  public function testTaskPrintedExceptionWithoutMessage(): void {
    $this->createAndSetInstance(['interactive' => FALSE]);

    $output = $this->captureOutputThrows(\RuntimeException::class, '', fn(): mixed => Prompty::task('Preheating the oven', action: function (): never {
      throw new \RuntimeException();
    }), TRUE);

    $this->assertSame("o  Preheating the oven\n|  ! Failed\n|\n", $output);
  }

  #[Group('module:tasks')]
  public function testTaskExceptionFailureCallableInvalid(): void {
    $this->createAndSetInstance(['interactive' => FALSE]);
    $thrown = NULL;

    ob_start();

    try {
      Prompty::task('Preheating the oven', action: function (): never {
        throw new \RuntimeException('The oven door is open.');
      }, failure: fn(): int => 180);
    }
    catch (\UnexpectedValueException $unexpected_value_exception) {
      $thrown = $unexpected_value_exception;
    }

    $output = $this->promptyNormalizeOutput((string) ob_get_clean());

    $this->assertInstanceOf(\UnexpectedValueException::class, $thrown);
    $this->assertSame('The failure callable for task "Preheating the oven" returned int. It must return the text to draw.', $thrown->getMessage());
    $this->assertInstanceOf(\RuntimeException::class, $thrown->getPrevious());
    $this->assertSame('The oven door is open.', $thrown->getPrevious()->getMessage());
    $this->assertFalse(Prompty::isDrawn($thrown));
    $this->assertFalse(Prompty::isDrawn($thrown->getPrevious()));
    $this->assertSame('', $output);
  }

  #[DataProvider('dataProviderTaskTextCallableInvalid')]
  #[Group('module:tasks')]
  public function testTaskTextCallableInvalid(array $arguments, string $message): void {
    $this->createAndSetInstance(['interactive' => FALSE]);

    $output = $this->captureOutputThrows(\UnexpectedValueException::class, $message, fn(): mixed => Prompty::task('Preheating the oven', ...$arguments));

    $this->assertSame('', $output);
  }

  public static function dataProviderTaskTextCallableInvalid(): \Iterator {
    yield 'hint' => [
      ['action' => fn(): bool => TRUE, 'hint' => fn(): int => 180],
      'The hint callable for task "Preheating the oven" returned int. It must return the text to draw.',
    ];

    yield 'success' => [
      ['action' => fn(): bool => TRUE, 'success' => fn(): null => NULL],
      'The success callable for task "Preheating the oven" returned null. It must return the text to draw.',
    ];

    yield 'failure' => [
      ['action' => fn(): bool => FALSE, 'failure' => fn(): bool => FALSE],
      'The failure callable for task "Preheating the oven" returned bool. It must return the text to draw.',
    ];
  }

  #[Group('module:tasks')]
  public function testLiveTaskTextCallableInvalidErasesTheLabel(): void {
    $p = $this->createAndSetInstance();
    $this->setProperty($this->runningTasks($p), 'isTerminal', TRUE);
    $written = '';
    $this->configureInstance($p, output: function (string $chunk) use (&$written): void {
      $written .= $chunk;
    });

    $this->captureOutputThrows(\UnexpectedValueException::class, 'The hint callable for task "Preheating the oven" returned int. It must return the text to draw.', fn(): mixed => Prompty::task('Preheating the oven', action: fn(): bool => TRUE, hint: fn(): int => 180), FALSE);

    $this->assertStringEndsWith("Preheating the oven\n\033[1A\r\033[J\033[?25h", str_replace(PHP_EOL, "\n", $this->stripColors($written)));
    $this->assertSame(0, $this->promptyRuntime($p)->output->rows());
  }

  #[Group('module:tasks')]
  public function testTaskTextStringIsNeverCalled(): void {
    $this->createAndSetInstance(['interactive' => FALSE]);

    $output = $this->captureOutput(fn(): mixed => Prompty::task('Preheating the oven', action: fn(): bool => TRUE, success: 'strtoupper'));

    $this->assertStringContainsString('|  + strtoupper', $output);
  }

  #[Group('module:flow')]
  #[Group('module:tasks')]
  public function testTaskInFlowRunsActionWhenReached(): void {
    $runs = new \ArrayObject();
    $flow = Prompty::flow()->task('oven', 'Preheating the oven', action: function () use ($runs): bool {
      $runs->append('oven');

      return TRUE;
    });

    $this->assertCount(0, $runs);

    $this->captureOutput(fn(): mixed => $flow->run(interactive: FALSE));

    $this->assertCount(1, $runs);
  }

  #[Group('module:tasks')]
  public function testTaskActionWithoutFlowGetsNoArguments(): void {
    $this->createAndSetInstance(['interactive' => FALSE]);
    $calls = new \ArrayObject();

    $this->captureOutput(fn(): mixed => Prompty::task('Preheating the oven', action: function () use ($calls): bool {
      $calls->append(func_get_args());

      return TRUE;
    }));

    $this->assertSame([[]], $calls->getArrayCopy());
  }

  #[Group('module:text')]
  #[Group('module:confirm')]
  #[Group('module:flow')]
  #[Group('module:tasks')]
  public function testTaskInFlowActionGetsAnswers(): void {
    $result = NULL;
    $answers = NULL;
    $output = $this->captureOutput(function () use (&$result, &$answers): void {
      $result = Prompty::flow()
        ->text('dish', 'Dish name', discovered: 'Pear tart')
        ->confirm('rush', 'Rush order?', default: FALSE)
        ->text('note', 'Note for the kitchen', default: 'No nuts')
          ->when(fn(array $r): bool => $r['rush'] === TRUE)
        ->task('oven', 'Preheating the oven', action: function (array $results) use (&$answers): string {
          $answers = $results;

          return 'Oven ready for ' . $results['dish'];
        }, success: fn(string $value): string => $value)
        ->run(intro: 'Compose an order', unicode: TRUE, interactive: FALSE);
    });

    $this->assertSame(['dish' => 'Pear tart', 'rush' => FALSE, 'note' => NULL], $answers);
    $this->assertSame(['dish' => 'Pear tart', 'rush' => FALSE, 'note' => NULL, 'oven' => TRUE], $result);
    $this->assertStringContainsString("◆  Preheating the oven\n│  ✓ Oven ready for Pear tart\n│\n", $output);
  }

  #[Group('module:text')]
  #[Group('module:flow')]
  #[Group('module:tasks')]
  public function testTaskInFlowActionCallableGetsAnswers(): void {
    $result = NULL;
    $this->captureOutput(function () use (&$result): void {
      $result = Prompty::flow()
        ->text('dish', 'Dish name', default: 'pear tart')
        ->task('count', 'Counting the orders', action: 'count')
        ->run(interactive: FALSE);
    });

    $this->assertSame(['dish' => 'pear tart', 'count' => TRUE], $result);
  }

  #[Group('module:text')]
  #[Group('module:confirm')]
  #[Group('module:flow')]
  #[Group('module:tasks')]
  public function testTaskInFlow(): void {
    $result = NULL;
    $output = $this->captureOutput(function () use (&$result): void {
      $result = Prompty::flow()
        ->text('dish', 'Dish name', default: 'pear tart')
        ->task('oven', 'Preheating the oven', action: fn(): string => '180', success: 'Oven ready')
        ->task('proof', 'Proving the dough', action: fn(): bool => FALSE, failure: 'Dough did not rise')
        ->task('unused', 'Lighting the grill', action: fn(): bool => TRUE)
          ->when(fn(array $r): bool => $r['proof'] === TRUE)
        ->confirm('send', 'Send order?')
        ->run(intro: 'Compose an order', unicode: TRUE, interactive: FALSE);
    });

    $this->assertSame(['dish' => 'pear tart', 'oven' => TRUE, 'proof' => FALSE, 'unused' => NULL, 'send' => TRUE], $result);
    $this->assertSame("\n┌  Compose an order\n│\n◆  Dish name\n│  pear tart\n│\n◆  Preheating the oven\n│  ✓ Oven ready\n│\n◇  Proving the dough\n│  ▲ Dough did not rise\n│\n◆  Send order?\n│  Yes\n│\n", $output);
  }

  #[Group('module:select')]
  #[Group('module:confirm')]
  #[Group('module:flow')]
  #[Group('module:tasks')]
  public function testTaskInFlowNestedAndNumbered(): void {
    $output = $this->captureOutput(function (): void {
      Prompty::flow()
        ->select('course', 'Course', options: ['main' => 'Main', 'dessert' => 'Dessert'], default: 'main')
          ->children()
            ->task('oven', 'Preheating the oven', action: fn(): array => ['Fan on'], hint: 'Fan oven, 180°C', success: 'Oven ready')
            ->confirm('rest', 'Rest before serving?')
          ->end()
        ->run(numbering: TRUE, unicode: TRUE, interactive: FALSE);
    });

    $this->assertSame("◆  Course (1)\n│  Main\n│\n│  │\n│  ◆  Preheating the oven (1.1)\n│  │  Fan oven, 180°C\n│  │    Fan on\n│  │  ✓ Oven ready\n│  │  \n│  ◆  Rest before serving? (1.2)\n│     Yes\n│     \n", $output);
  }

  #[Group('module:select')]
  #[Group('module:confirm')]
  #[Group('module:flow')]
  #[Group('module:tasks')]
  public function testTaskInFlowNestedFailure(): void {
    $output = $this->captureOutput(function (): void {
      Prompty::flow()
        ->select('course', 'Course', options: ['main' => 'Main', 'dessert' => 'Dessert'], default: 'main')
          ->children()
            ->task('oven', 'Preheating the oven', action: fn(): bool => FALSE, failure: 'Oven cold')
            ->confirm('rest', 'Rest before serving?')
              ->when(fn(array $r): bool => $r['oven'] === TRUE)
          ->end()
        ->run(unicode: TRUE, interactive: FALSE);
    });

    $this->assertSame("◆  Course\n│  Main\n│\n│  │\n│  ◇  Preheating the oven\n│     ▲ Oven cold\n│     \n", $output);
  }

  #[Group('module:confirm')]
  #[Group('module:flow')]
  #[Group('module:tasks')]
  public function testTaskInFlowChildrenRun(): void {
    $result = NULL;
    $this->captureOutput(function () use (&$result): void {
      $result = Prompty::flow()
        ->task('oven', 'Preheating the oven', action: fn(): bool => TRUE)
          ->children()
            ->confirm('warm', 'Serve warm?')
          ->end()
        ->run(interactive: FALSE);
    });

    $this->assertSame(['oven' => TRUE, 'warm' => TRUE], $result);
  }

  /**
   * Tests that a task called by a callback leaves the step around it alone.
   *
   * The condition of the next step runs when the step is settled, so it shows
   * which outcome the step was settled with.
   *
   * @param \Closure $add
   *   Receives the flow and the callback that runs a failing task, and adds
   *   the step to it.
   * @param mixed $answer
   *   The answer of the step.
   * @param string $expected
   *   The rows below the parent step.
   */
  #[DataProvider('dataProviderTaskInCallbackIsStandalone')]
  #[Group('module:select')]
  #[Group('module:text')]
  #[Group('module:confirm')]
  #[Group('module:flow')]
  #[Group('module:tasks')]
  public function testTaskInCallbackIsStandalone(\Closure $add, mixed $answer, string $expected): void {
    $seen = [];
    $result = NULL;
    $output = $this->captureOutput(function () use ($add, &$seen, &$result): void {
      $flow = Prompty::flow()->select('course', 'Course', options: ['main' => 'Main'], default: 'main')->children();
      $add($flow, static fn(): mixed => Prompty::task('Checking the fan', action: fn(): bool => FALSE, failure: 'Fan off'));
      $result = $flow
        ->confirm('rest', 'Rest before serving?')
          ->when(function (array $r) use (&$seen): bool {
            $seen[] = $r['step'];

            return $r['step'] !== FALSE;
          })
        ->end()
        ->run(numbering: TRUE, unicode: FALSE, interactive: FALSE);
    });

    $this->assertSame([$answer], array_values(array_unique($seen, SORT_REGULAR)));
    $this->assertSame(['course' => 'main', 'step' => $answer, 'rest' => TRUE], $result);
    $this->assertSame("+  Course (1)\n|  Main\n|\n|  |\n" . $expected . "|  +  Rest before serving? (1.2)\n|     Yes\n|     \n", $output);
  }

  public static function dataProviderTaskInCallbackIsStandalone(): \Iterator {
    $inner = "o  Checking the fan\n|  ! Fan off\n|\n";

    yield 'action' => [
      static fn(PromptyFlow $flow, \Closure $check): PromptyFlow => $flow->task('step', 'Preheating the oven', action: function () use ($check): bool {
        $check();

        return TRUE;
      }, success: 'Oven ready'),
      TRUE,
      $inner . "|  +  Preheating the oven (1.1)\n|  |  + Oven ready\n|  |  \n",
    ];

    yield 'action of a streamed task' => [
      static fn(PromptyFlow $flow, \Closure $check): PromptyFlow => $flow->task('step', 'Preheating the oven', action: function () use ($check): bool {
        $check();

        return TRUE;
      }, success: 'Oven ready', stream: TRUE),
      TRUE,
      "|  o  Preheating the oven (1.1)\n|  |    o  Checking the fan\n|  |    |  ! Fan off\n|  |    |\n|  |  \n|  |  + Oven ready\n|  |  \n",
    ];

    yield 'result text of a task' => [
      static fn(PromptyFlow $flow, \Closure $check): PromptyFlow => $flow->task('step', 'Preheating the oven', action: fn(): bool => TRUE, success: function () use ($check): string {
        $check();

        return 'Oven ready';
      }),
      TRUE,
      $inner . "|  +  Preheating the oven (1.1)\n|  |  + Oven ready\n|  |  \n",
    ];

    yield 'transform of a widget' => [
      static fn(PromptyFlow $flow, \Closure $check): PromptyFlow => $flow->text('step', 'Dish name', default: 'pear tart', transform: function (string $value) use ($check): string {
        $check();

        return $value;
      }),
      'pear tart',
      $inner . "|  +  Dish name (1.1)\n|  |  pear tart\n|  |  \n",
    ];
  }

  #[DataProvider('dataProviderIsLive')]
  #[Group('module:tasks')]
  public function testIsLive(array $config, ?bool $is_terminal, \Closure|string|null $output, bool $expected): void {
    $p = $this->createInstance($config);
    $this->setProperty($this->runningTasks($p), 'isTerminal', $is_terminal);

    if ($output !== NULL) {
      $this->configureInstance($p, output: $output instanceof \Closure ? $output : fopen($output, 'w'));
    }

    $this->assertSame($expected, $this->runningTasks($p)->isLive());
  }

  public static function dataProviderIsLive(): \Iterator {
    yield 'non-interactive' => [['interactive' => FALSE], TRUE, NULL, FALSE];
    yield 'ANSI off' => [['ansi' => FALSE], TRUE, NULL, FALSE];
    yield 'terminal set' => [[], TRUE, NULL, TRUE];
    yield 'terminal unset' => [[], FALSE, NULL, FALSE];
    yield 'callable target' => [[], NULL, fn(string $chunk): null => NULL, FALSE];
    yield 'stream target' => [[], NULL, 'php://memory', FALSE];
  }

  #[Group('module:tasks')]
  public function testIsLiveDetectsStdout(): void {
    $p = $this->createInstance();

    $this->assertSame(stream_isatty(STDOUT), $this->runningTasks($p)->isLive());
  }

  /**
   * Tests that only the process that ran the tasks shows the cursor again.
   */
  #[DataProvider('dataProviderRunningTasksEnd')]
  #[Group('module:tasks')]
  public function testRunningTasksEnd(bool $is_owner, array $hidden, string $expected): void {
    $tasks = $this->runningTasks($this->createInstance());
    $this->setProperty($tasks, 'process', $is_owner ? getmypid() : 0);
    $this->setProperty($tasks, 'hiddenCursors', $hidden);

    $this->assertSame($expected, $this->captureRaw(fn(): mixed => $this->callProtected($tasks, 'end')));
    $this->assertSame($is_owner ? [] : $hidden, $this->getProperty($tasks, 'hiddenCursors'));
  }

  public static function dataProviderRunningTasksEnd(): \Iterator {
    yield 'cursor hidden' => [TRUE, [NULL], "\033[?25h"];
    yield 'cursor hidden by 2 tasks' => [TRUE, [NULL, NULL], "\033[?25h"];
    yield 'cursor shown' => [TRUE, [], ''];
    yield 'forked process' => [FALSE, [NULL], ''];
  }

  /**
   * Tests that an output callable that throws stops no part of the cleanup.
   */
  #[Group('module:tasks')]
  public function testRunningTasksEndWithFailingOutput(): void {
    $tasks = $this->runningTasks($this->createInstance());
    $level = ob_get_level();
    $written = [];
    $fail = function (string $text) use (&$written): never {
      $written[] = $text;

      throw new \RuntimeException('The ticket printer is out of paper.');
    };

    foreach (['Rolled', 'Wrapped'] as $line) {
      $tasks->streams->startStream(NULL, FALSE, $fail);
      echo $line;
    }

    $this->setProperty($tasks, 'process', getmypid());
    $this->setProperty($tasks, 'hiddenCursors', [$fail]);
    $this->callProtected($tasks, 'end');

    $this->assertSame(['Wrapped', 'Rolled', "\033[?25h"], $written);
    $this->assertSame($level, ob_get_level());
    $this->assertFalse($tasks->streams->isCapturing());
    $this->assertSame([], $this->getProperty($tasks, 'hiddenCursors'));
  }

  public function testClearRows(): void {
    $p = $this->createAndSetInstance();

    $output = $this->captureRaw(fn() => $this->promptyRuntime($p)->output->clearRows(3));
    $this->assertSame("\033[3A\r\033[J", $output);

    $output = $this->captureRaw(fn() => $this->promptyRuntime($p)->output->clearRows(0));
    $this->assertSame('', $output);
  }

  /**
   * Run a callable and return its raw output.
   */
  protected function captureRaw(callable $fn): string {
    ob_start();
    $fn();

    return (string) ob_get_clean();
  }

  /**
   * Strip SGR sequences and keep cursor movement.
   */
  protected function stripColors(string $text): string {
    return preg_replace('/\033\[[0-9;]*m/', '', $text) ?? $text;
  }

}
