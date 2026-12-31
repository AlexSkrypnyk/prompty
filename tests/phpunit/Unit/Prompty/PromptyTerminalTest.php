<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty\Tests\Unit\Prompty;

use AlexSkrypnyk\Prompty\Prompty;
use AlexSkrypnyk\Prompty\PromptyConfig;
use AlexSkrypnyk\Prompty\PromptyControl;
use AlexSkrypnyk\Prompty\PromptyRuntime;
use AlexSkrypnyk\Prompty\PromptySettings;
use AlexSkrypnyk\Prompty\PromptyStepContext;
use AlexSkrypnyk\Prompty\PromptyTask;
use AlexSkrypnyk\Prompty\PromptyTerminal;
use AlexSkrypnyk\Prompty\PromptyTextControl;
use AlexSkrypnyk\Prompty\PromptyValidationException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests for the terminal session and the cursor.
 */
#[CoversClass(PromptyTerminal::class)]
#[CoversClass(Prompty::class)]
#[CoversClass(PromptyControl::class)]
#[CoversClass(PromptyRuntime::class)]
#[CoversClass(PromptyTask::class)]
#[Group('module:input')]
final class PromptyTerminalTest extends PromptyTestCase {

  protected const string RAW = 'stty -echo -icanon -isig -icrnl -ixon -iexten min 1 time 0';

  protected const string SHOW = "\033[?25h";

  protected const string PASTE_ON = "\033[?2004h";

  protected const string PASTE_OFF = "\033[?2004l";

  /**
   * The commands run and the bytes written, in order.
   *
   * @var \ArrayObject<int, string>
   */
  protected \ArrayObject $log;

  protected function setUp(): void {
    parent::setUp();
    $this->log = new \ArrayObject();
  }

  public function testSessionSwitchesToRawModeAndBack(): void {
    $terminal = $this->createTerminal('cooked');

    $this->assertFalse($terminal->isActive());
    $this->assertTrue($terminal->begin(TRUE));
    $this->assertTrue($terminal->isActive());
    $this->assertSame(['stty -g', "\033[?25l", self::PASTE_ON, self::RAW], $this->log->exchangeArray([]));

    $terminal->finish();
    $this->assertFalse($terminal->isActive());
    $this->assertSame(['stty cooked', self::PASTE_OFF, self::SHOW], $this->log->exchangeArray([]));

    $this->assertTrue($terminal->begin(TRUE), 'A finished session can begin again.');
  }

  public function testOnlyTheFirstCallerOwnsTheSession(): void {
    $terminal = $this->createTerminal('cooked');
    $terminal->begin(TRUE);
    $this->log->exchangeArray([]);

    $this->assertFalse($terminal->begin(TRUE));
    $this->assertFalse($terminal->begin(FALSE));
    $this->assertSame([], $this->log->getArrayCopy());
  }

  #[DataProvider('dataProviderSessionWithoutRawMode')]
  public function testSessionWithoutRawMode(bool $is_raw, array $expected): void {
    $terminal = $this->createTerminal('');

    $this->assertTrue($terminal->begin($is_raw));
    $this->assertFalse($terminal->begin($is_raw));
    $terminal->suspend();
    $terminal->resume();
    $terminal->restore();
    $terminal->finish();

    $this->assertFalse($terminal->isActive());
    $this->assertSame($expected, $this->log->getArrayCopy());
  }

  public static function dataProviderSessionWithoutRawMode(): \Iterator {
    yield 'not asked for' => [FALSE, []];
    yield 'stdin is not a terminal' => [TRUE, ['stty -g']];
  }

  public function testSuspendLeavesRawModeUntilResume(): void {
    $terminal = $this->createTerminal('cooked');
    $terminal->begin(TRUE);
    $this->log->exchangeArray([]);

    $this->assertTrue($terminal->suspend());
    $this->assertFalse($terminal->suspend(), 'Only the first caller resumes.');
    $terminal->resume();
    $terminal->resume();

    $this->assertTrue($terminal->isActive());
    $this->assertSame(['stty cooked', self::PASTE_OFF, self::PASTE_ON, self::RAW], $this->log->getArrayCopy());
  }

  /**
   * Tests a flow that runs inside the action of another flow's task.
   */
  #[DataProvider('dataProviderSessionInsideSuspendedOne')]
  public function testSessionInsideSuspendedOne(bool $has_failed): void {
    $terminal = $this->createTerminal('cooked');
    $terminal->begin(TRUE);
    $terminal->suspend();
    $this->log->exchangeArray([]);

    $this->assertFalse($terminal->begin(FALSE), 'A session that reads no keys leaves the terminal suspended.');
    $this->assertTrue($terminal->begin(TRUE));
    $this->assertFalse($terminal->begin(TRUE));
    $this->assertSame([self::PASTE_ON, self::RAW], $this->log->exchangeArray([]));

    if ($has_failed) {
      $terminal->restore();
    }

    $terminal->finish();
    $this->assertTrue($terminal->isActive());
    $this->assertSame(['stty cooked', self::PASTE_OFF], $this->log->exchangeArray([]));

    $terminal->resume();
    $this->assertSame([self::PASTE_ON, self::RAW], $this->log->exchangeArray([]));

    $terminal->finish();
    $this->assertFalse($terminal->isActive());
    $this->assertSame(['stty cooked', self::PASTE_OFF, self::SHOW], $this->log->getArrayCopy());
  }

  public static function dataProviderSessionInsideSuspendedOne(): \Iterator {
    yield 'finished' => [FALSE];
    yield 'restored for an exception, then finished' => [TRUE];
  }

  public function testRestoreWhileSuspendedKeepsTheSavedSettings(): void {
    $terminal = $this->createTerminal('cooked');
    $terminal->begin(TRUE);
    $terminal->suspend();
    $this->log->exchangeArray([]);

    $terminal->restore();
    $this->assertSame([], $this->log->getArrayCopy());

    $terminal->resume();
    $this->assertSame([self::PASTE_ON, self::RAW], $this->log->getArrayCopy());
  }

  #[Group('module:tasks')]
  public function testNestedTaskLeavesTheTerminalSuspended(): void {
    $p = $this->createAndSetInstance(['unicode' => FALSE]);
    $terminal = $this->createTerminal('cooked');
    $this->replaceTerminal($p, $terminal);
    $terminal->begin(TRUE);
    $this->log->exchangeArray([]);

    $this->captureOutput(function (): void {
      Prompty::task('Preparing the order', action: function (): void {
        Prompty::task('Preheating the oven', action: fn() => $this->log->append('inner action'));
        $this->log->append('outer action');
      });
    });

    $this->assertSame(['stty cooked', self::PASTE_OFF, 'inner action', 'outer action', self::PASTE_ON, self::RAW], $this->log->getArrayCopy());
  }

  /**
   * Give an instance a copy of its runtime with another terminal.
   *
   * A runtime creates its terminal, and the property is read-only.
   */
  protected function replaceTerminal(Prompty $p, PromptyTerminal $terminal): void {
    $class = new \ReflectionClass(PromptyRuntime::class);
    $runtime = $class->newInstanceWithoutConstructor();

    foreach ($class->getProperties() as $property) {
      if (!$property->isStatic()) {
        $property->setValue($runtime, $property->getName() === 'terminal' ? $terminal : $property->getValue($this->promptyRuntime($p)));
      }
    }

    $this->setProperty($p, 'runtime', $runtime);
  }

  #[DataProvider('dataProviderDiscardInput')]
  #[Group('module:input')]
  public function testDiscardInput(string $settings, array $expected): void {
    $this->createTerminal($settings)->discardInput();

    $this->assertSame($expected, $this->log->getArrayCopy());
  }

  public static function dataProviderDiscardInput(): \Iterator {
    yield 'terminal' => ['cooked', ['stty -g', 'stty -echo -isig -icanon min 1 time 0', 'stty cooked']];
    yield 'no terminal' => ['', ['stty -g']];
  }

  /**
   * Tests that a control drops the input of a terminal, and never of a stream.
   */
  #[DataProvider('dataProviderControlDiscardsInput')]
  #[Group('module:text')]
  public function testControlDiscardsInput(bool $has_stream, array $expected): void {
    $p = $this->createAndSetInstance();
    $this->replaceTerminal($p, $this->createTerminal(''));
    $runtime = $this->promptyRuntime($p);
    $stream = fopen('php://memory', 'r+');
    $this->assertIsResource($stream);
    $runtime->readFrom($has_stream ? $stream : NULL);

    $this->callProtected(new PromptyTextControl($runtime, new PromptyStepContext($runtime->text), 'Dish name'), 'discardInput');

    $this->assertSame($expected, $this->log->getArrayCopy());
    fclose($stream);
  }

  public static function dataProviderControlDiscardsInput(): \Iterator {
    yield 'terminal' => [FALSE, ['stty -g']];
    yield 'stream' => [TRUE, []];
  }

  #[DataProvider('dataProviderHideInput')]
  #[Group('module:password')]
  public function testHideInput(string $settings, array $expected): void {
    $terminal = $this->createTerminal($settings);

    $saved = $terminal->hideInput();
    $terminal->showInput($saved);

    $this->assertSame($settings, $saved);
    $this->assertSame($expected, $this->log->getArrayCopy());
  }

  public static function dataProviderHideInput(): \Iterator {
    yield 'terminal' => ['cooked', ['stty -g', "stty -echo -isig eol '^C'", 'stty cooked']];
    yield 'no terminal' => ['', ['stty -g']];
  }

  /**
   * Tests a plain question that a callback asks while keys are read.
   */
  #[Group('module:text')]
  public function testPlainQuestionLeavesRawMode(): void {
    $stream = $this->installKeystrokes("pear tart\n");
    $p = $this->getStaticProperty('instance');
    $this->assertInstanceOf(Prompty::class, $p);
    $terminal = $this->createTerminal('cooked');
    $this->replaceTerminal($p, $terminal);
    $terminal->begin(TRUE);
    $this->log->exchangeArray([]);
    Prompty::configure(plain: TRUE);

    $this->captureOutput(fn(): mixed => Prompty::text('Dish name', validate: function (): null {
      $this->log->append('validate');

      return NULL;
    }));

    $this->assertSame(['stty cooked', self::PASTE_OFF, 'validate', self::PASTE_ON, self::RAW], $this->log->getArrayCopy());
    fclose($stream);
  }

  public function testReleaseWhileSuspendedRestoresTheTerminal(): void {
    $terminal = $this->createTerminal('cooked');
    $terminal->begin(TRUE);
    $terminal->suspend();
    $this->log->exchangeArray([]);

    // What the shutdown function calls when the action ends the script.
    $this->callProtected($terminal, 'release');

    $this->assertSame(['stty cooked', self::SHOW], $this->log->getArrayCopy());
  }

  public function testRestoreKeepsTheSessionAndRunsOnce(): void {
    $terminal = $this->createTerminal('cooked');
    $terminal->begin(TRUE);
    $this->log->exchangeArray([]);

    $terminal->restore();
    $terminal->resume();
    $terminal->restore();
    $terminal->finish();

    $this->assertSame(['stty cooked', self::PASTE_OFF, self::SHOW], $this->log->getArrayCopy());
  }

  #[DataProvider('dataProviderTargetThatThrowsLeavesTheTerminalAlone')]
  public function testTargetThatThrowsLeavesTheTerminalAlone(string $rejected): void {
    $terminal = $this->createTerminal('cooked', static function (string $chunk) use ($rejected): void {
      if ($chunk === $rejected) {
        throw new \RuntimeException('Printer is out of paper');
      }
    });

    try {
      $terminal->begin(TRUE);
      $this->fail('The target did not throw.');
    }
    catch (\RuntimeException $exception) {
      $this->assertSame('Printer is out of paper', $exception->getMessage());
    }

    $this->assertFalse($terminal->isActive());
    $this->assertSame(['stty -g'], $this->log->getArrayCopy());
  }

  public static function dataProviderTargetThatThrowsLeavesTheTerminalAlone(): \Iterator {
    yield 'hiding the cursor' => ["\033[?25l"];
    yield 'turning the paste mode on' => [self::PASTE_ON];
  }

  /**
   * Tests that a target can't stop the settings from being restored.
   */
  public function testTargetThatThrowsOnTheWayOutRestoresTheSettings(): void {
    $terminal = $this->createTerminal('cooked', static function (string $chunk): void {
      if ($chunk === self::PASTE_OFF) {
        throw new \RuntimeException('Printer is out of paper');
      }
    });
    $terminal->begin(TRUE);
    $this->log->exchangeArray([]);

    try {
      $terminal->suspend();
      $this->fail('The target did not throw.');
    }
    catch (\RuntimeException) {
      $this->assertSame(['stty cooked'], $this->log->exchangeArray([]));
    }

    $terminal->finish();
    $this->assertSame(['stty cooked'], $this->log->getArrayCopy());
  }

  public function testSttyReadsStdin(): void {
    // 'stty -g' prints nothing when STDIN is not a terminal. Windows has no
    // stty.
    $is_tty = PHP_OS_FAMILY !== 'Windows' && stream_isatty(STDIN);
    $terminal = $this->promptyRuntime($this->createInstance())->terminal;

    $saved = $this->callProtected($terminal, 'stty', '-g');

    $this->assertIsString($saved);
    $this->assertSame($is_tty, $saved !== '');
    $this->assertSame(trim($saved), $saved);
  }

  #[DataProvider('dataProviderCursorVisibility')]
  public function testCursorVisibility(string $method, string $expected): void {
    $terminal = $this->promptyRuntime($this->createInstance())->terminal;

    // Asserts on the raw escape sequence, which captureOutput() strips.
    ob_start();
    $this->callProtected($terminal, $method);
    $output = ob_get_clean();

    $this->assertSame($expected, $output);
  }

  public static function dataProviderCursorVisibility(): \Iterator {
    yield 'show cursor' => ['showCursor', "\033[?25h"];
    yield 'hide cursor' => ['hideCursor', "\033[?25l"];
  }

  /**
   * Tests a widget inside the session of a caller that can catch the exception.
   */
  #[Group('module:number')]
  public function testInvalidHandlerThatThrowsRestoresTheTerminal(): void {
    $this->promptyThrowOnInvalid();
    $stream = $this->installKeystrokes('13' . self::KEY_ENTER);
    $terminal = $this->createTerminal('cooked');
    $p = $this->getStaticProperty('instance');
    $this->assertInstanceOf(Prompty::class, $p);
    $this->replaceTerminal($p, $terminal);
    $terminal->begin(TRUE);
    $this->log->exchangeArray([]);

    $this->captureOutputThrows(PromptyValidationException::class, 'Value "13" for "Guests" is not valid. Enter a whole number, 12 or less.', static fn(): mixed => Prompty::number('Guests', max: 12));

    $this->assertTrue($terminal->isActive());
    $this->assertSame(['stty cooked', self::PASTE_OFF, self::SHOW], $this->log->getArrayCopy());
    fclose($stream);
  }

  #[Group('module:text')]
  public function testStandaloneWidgetReleasesTheTerminal(): void {
    $p = $this->createAndSetInstance(['unicode' => FALSE]);
    $stream = fopen('php://memory', 'r+');
    $this->assertIsResource($stream);
    fwrite($stream, 'Pie' . self::KEY_ENTER);
    rewind($stream);
    $this->promptyRuntime($p)->readFrom($stream);
    $was_active = NULL;

    $this->captureOutput(function () use ($p, &$was_active): void {
      Prompty::text('Dish', validate: function () use ($p, &$was_active): ?string {
        $was_active = $this->promptyRuntime($p)->terminal->isActive();

        return NULL;
      });
    });

    $this->assertTrue($was_active);
    $this->assertTerminalReleased();
    fclose($stream);
  }

  /**
   * Tests that a widget called by a step's callback draws at the top level.
   */
  #[Group('module:text')]
  #[Group('module:flow')]
  public function testWidgetInsideStepCallbackDrawsAtTopLevel(): void {
    $active = [];

    $r = $this->promptyRunScript(function () use (&$active): void {
      Prompty::flow()
        ->text('course', 'Course')
        ->children()
          ->text('dish', 'Dish', validate: function () use (&$active): ?string {
            $instance = $this->getStaticProperty('instance');
            $this->assertInstanceOf(Prompty::class, $instance);
            $terminal = $this->promptyRuntime($instance)->terminal;
            Prompty::text('Garnish');
            $active[] = $terminal->isActive();

            return NULL;
          })
        ->end()
        ->run();
    }, 'Main' . self::KEY_ENTER . 'Pie' . self::KEY_ENTER . 'Mint' . self::KEY_ENTER);

    $this->assertSame(['course' => 'Main', 'dish' => 'Pie'], Prompty::results());
    $this->assertSame([TRUE], $active, 'The nested widget ended the session of the flow.');
    $this->assertMatchesRegularExpression('/^\S  Garnish$/m', $r['output']);
    $this->assertMatchesRegularExpression('/^\S  \S  Dish$/m', $r['output']);
    $this->assertTerminalReleased();
  }

  /**
   * Create a terminal that logs its commands instead of running them.
   *
   * @param string $settings
   *   What 'stty -g' prints.
   * @param \Closure|null $write
   *   Receives the bytes written, or NULL to log them.
   */
  protected function createTerminal(string $settings, ?\Closure $write = NULL): PromptyTerminal {
    $log = $this->log;
    $write ??= $log->append(...);

    $terminal = new class(new PromptySettings(new PromptyConfig()), $write) extends PromptyTerminal {

      /**
       * The commands run.
       *
       * @var \ArrayObject<int, string>
       */
      public \ArrayObject $log;

      /**
       * What 'stty -g' prints.
       */
      public string $printed = '';

      /**
       * {@inheritdoc}
       */
      #[\Override]
      protected function stty(string $arguments): string {
        $this->log->append('stty ' . $arguments);

        return $arguments === '-g' ? $this->printed : '';
      }

    };
    $terminal->log = $log;
    $terminal->printed = $settings;

    return $terminal;
  }

}
