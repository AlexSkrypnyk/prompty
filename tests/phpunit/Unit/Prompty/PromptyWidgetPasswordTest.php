<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty\Tests\Unit\Prompty;

use AlexSkrypnyk\Prompty\Prompty;
use AlexSkrypnyk\Prompty\PromptyConfirmControl;
use AlexSkrypnyk\Prompty\PromptyControl;
use AlexSkrypnyk\Prompty\PromptyFlow;
use AlexSkrypnyk\Prompty\PromptyFlowRunner;
use AlexSkrypnyk\Prompty\PromptyFlowStep;
use AlexSkrypnyk\Prompty\PromptyFlowTree;
use AlexSkrypnyk\Prompty\PromptyInputBuffer;
use AlexSkrypnyk\Prompty\PromptyMaskedBuffer;
use AlexSkrypnyk\Prompty\PromptyMultiselectControl;
use AlexSkrypnyk\Prompty\PromptyNumberControl;
use AlexSkrypnyk\Prompty\PromptyPasswordControl;
use AlexSkrypnyk\Prompty\PromptyPathControl;
use AlexSkrypnyk\Prompty\PromptySelectControl;
use AlexSkrypnyk\Prompty\PromptyStepBack;
use AlexSkrypnyk\Prompty\PromptyStepContext;
use AlexSkrypnyk\Prompty\PromptySuggestControl;
use AlexSkrypnyk\Prompty\PromptyTextControl;
use AlexSkrypnyk\Prompty\PromptyTextareaControl;
use AlexSkrypnyk\Prompty\PromptyValidationException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the password widget, and that its answer never leaves it as text.
 */
#[CoversClass(Prompty::class)]
#[CoversClass(PromptyControl::class)]
#[CoversClass(PromptyFlow::class)]
#[CoversClass(PromptyInputBuffer::class)]
#[CoversClass(PromptyMaskedBuffer::class)]
#[CoversClass(PromptyPasswordControl::class)]
#[Group('unit')]
#[Group('module:password')]
final class PromptyWidgetPasswordTest extends PromptyTestCase {

  /**
   * The answer the tests look for in the output. No label holds any of it.
   */
  protected const string CODE = 'quince73';

  protected const string MASK = '********';

  protected const string MESSAGE = 'Ask the head chef.';

  protected function setUp(): void {
    parent::setUp();

    // A trace without arguments, or with cut ones, hides every answer.
    ini_set('zend.exception_ignore_args', '0');
    ini_set('zend.exception_string_param_max_len', '100');
  }

  protected function tearDown(): void {
    ini_restore('zend.exception_ignore_args');
    ini_restore('zend.exception_string_param_max_len');

    parent::tearDown();
  }

  protected static function reject(): \Closure {
    return static fn(): string => self::MESSAGE;
  }

  /**
   * Run a callable, and return all it writes and the exception it throws.
   *
   * @return array{output: string, result: mixed, throwable: \Throwable|null}
   *   The output is raw, with every redraw in it.
   */
  protected function capture(\Closure $run, string $keystrokes): array {
    $output = '';
    $result = NULL;
    $throwable = NULL;
    $config = ['output' => static function (string $chunk) use (&$output): void {
      $output .= $chunk;
    }];

    try {
      $result = $this->promptyRun($run, $keystrokes, $config)['result'];
    }
    catch (\Throwable $caught) {
      $throwable = $caught;
    }

    return ['output' => $output, 'result' => $result, 'throwable' => $throwable];
  }

  /**
   * Assert that no part of a typed answer is in the output or an exception.
   */
  protected function assertHidden(string $output, ?\Throwable $throwable = NULL): void {
    $this->assertStringNotContainsString('qu', $output);
    $this->assertStringNotContainsString('73', $this->stripAnsi($output));

    if ($throwable instanceof \Throwable) {
      $this->assertStringNotContainsString(self::CODE, $throwable->getMessage());
      // A test and its helpers take the answer as an argument.
      $frames = array_filter(explode("\n", $throwable->getTraceAsString()), static fn(string $frame): bool => preg_match('/->(?:promptyRun|capture|test\w+)\(/', $frame) !== 1);
      $this->assertStringNotContainsString(self::CODE, implode("\n", $frames));
      $this->assertArgumentsHidden($throwable);
    }
  }

  /**
   * Assert that no argument of a library frame holds the answer.
   */
  protected function assertArgumentsHidden(\Throwable $throwable): void {
    foreach ($throwable->getTrace() as $frame) {
      // The closures of an application receive the answers.
      if (str_contains($frame['function'], __NAMESPACE__) || !str_starts_with($frame['class'] ?? '', Prompty::class)) {
        continue;
      }

      $arguments = $frame['args'] ?? [];
      array_walk_recursive($arguments, function (mixed $argument) use ($frame): void {
        $this->assertNotSame(self::CODE, $argument, $frame['function']);
      });
    }
  }

  #[DataProvider('dataProviderAnswer')]
  public function testAnswer(string $keystrokes, string $expected, string $drawn): void {
    $r = $this->promptyRun(static fn(): mixed => Prompty::password('Pantry code'), $keystrokes . self::KEY_ENTER);

    $this->assertSame($expected, $r['result']);
    $this->assertStringContainsString("o  Pantry code\n|\n|  " . $drawn . "\n|\n", $r['output']);
    $this->assertStringEndsWith("+  Pantry code\n|  " . ($expected === '' ? '' : self::MASK) . "\n|\n", $r['output']);
  }

  public static function dataProviderAnswer(): \Iterator {
    yield 'nothing typed' => ['', '', '█'];

    yield 'shorter than the fixed mask' => ['abc', 'abc', '***█'];

    yield 'longer than the fixed mask' => ['abcdefghijkl', 'abcdefghijkl', '************█'];

    yield 'spaces are kept' => [' a b ', ' a b ', '*****█'];

    yield 'multibyte characters count once' => ['é日🍐', 'é日🍐', '***█'];

    yield 'backspace' => ['abcd' . self::KEY_BACKSPACE, 'abc', '***█'];

    yield 'insert at the cursor' => ['ac' . self::KEY_LEFT . 'b', 'abc', '***'];

    yield 'delete a word' => ["ab cd\x17", 'ab ', '***█'];

    yield 'emptied again' => ['a' . self::KEY_BACKSPACE, '', '█'];
  }

  public function testEachFrameOfMultibyteCharacterDrawsOneMask(): void {
    $r = $this->promptyRun(static fn(): mixed => Prompty::password('Pantry code'), 'aé日' . self::KEY_ENTER);

    preg_match_all('/^\|  (\*+)█$/m', $r['output'], $frames);
    $this->assertSame(['*', '**', '**', '***', '***', '***'], $frames[1]);
  }

  public function testCursorWithoutAnsi(): void {
    $r = $this->promptyRun(static fn(): mixed => Prompty::password('Pantry code'), 'abc' . self::KEY_LEFT . self::KEY_ENTER, ['ansi' => FALSE]);

    $this->assertStringContainsString('|  **█*', $r['output']);
  }

  #[DataProvider('dataProviderMaskSymbol')]
  public function testMaskSymbol(array $config, string $typed, string $completed): void {
    $r = $this->promptyRun(static function () use ($config): mixed {
      Prompty::configure(...$config);

      return Prompty::password('Pantry code');
    }, 'abc' . self::KEY_ENTER);

    $this->assertStringContainsString('  ' . $typed . '█', $r['output']);
    $this->assertStringContainsString('  ' . $completed . "\n", $r['output']);
  }

  public static function dataProviderMaskSymbol(): \Iterator {
    yield 'ascii' => [['unicode' => FALSE], '***', '********'];

    yield 'unicode' => [['unicode' => TRUE], '•••', '••••••••'];

    yield 'ascii override' => [['symbols_ascii' => ['mask' => '#']], '###', '########'];

    yield 'unicode override' => [['unicode' => TRUE, 'symbols_unicode' => ['mask' => '●']], '●●●', '●●●●●●●●'];

    yield 'no mask' => [['symbols_ascii' => ['mask' => '']], '', ''];
  }

  /**
   * Tests every path that draws or throws with an answer held.
   *
   * @param \Closure $run
   *   Calls the widget.
   * @param string $keystrokes
   *   Raw keystroke bytes to feed.
   * @param mixed $result
   *   What the widget returns.
   * @param string|null $message
   *   The message of the exception, or NULL for none.
   * @param string $drawn
   *   The last lines drawn, or '' when nothing is.
   */
  #[DataProvider('dataProviderAnswerIsHidden')]
  public function testAnswerIsHidden(\Closure $run, string $keystrokes, mixed $result, ?string $message, string $drawn): void {
    $r = $this->capture($run, $keystrokes);

    $this->assertSame($result, $r['result']);
    $this->assertSame($message, $r['throwable']?->getMessage());
    $this->assertHidden($r['output'], $r['throwable']);
    $output = $this->promptyNormalizeOutput($r['output']);
    $this->assertSame($drawn, $drawn === '' ? $output : substr($output, -strlen($drawn)));
  }

  public static function dataProviderAnswerIsHidden(): \Iterator {
    $completed = "+  Pantry code\n|  ********\n|\n";
    $failed = "o  Pantry code\n|  ********\n|  ! " . self::MESSAGE . "\n|\n";
    $cancelled = "o  Pantry code\n|  ******** (cancelled)\n|\n";

    yield 'typed' => [static fn(): mixed => Prompty::password('Pantry code'), self::CODE . self::KEY_ENTER, self::CODE, NULL, $completed];

    yield 'discovered' => [static fn(): mixed => Prompty::password('Pantry code', discovered: self::CODE), '', self::CODE, NULL, $completed];

    yield 'transformed' => [static fn(): mixed => Prompty::password('Pantry code', transform: strrev(...)), self::CODE . self::KEY_ENTER, strrev(self::CODE), NULL, $completed];

    yield 'canceled' => [static fn(): mixed => Prompty::password('Pantry code'), self::CODE . self::KEY_CTRL_C, NULL, NULL, $cancelled];

    yield 'typed, rejected, then canceled' => [static fn(): mixed => Prompty::password('Pantry code', validate: self::reject()), self::CODE . self::KEY_ENTER, NULL, NULL, $cancelled];

    yield 'discovered, rejected' => [
      static fn(): mixed => Prompty::password('Pantry code', discovered: self::CODE, validate: self::reject()),
      '', NULL, 'Discovered value "********" for "Pantry code" is not valid. ' . self::MESSAGE, $failed,
    ];

    yield 'discovered, transform of the wrong type' => [
      static fn(): mixed => Prompty::password('Pantry code', discovered: self::CODE, transform: static fn(string $code): int => 1),
      '', NULL, 'Transform for "Pantry code" returned int. A transform returns a string, the type the widget answers with.', '',
    ];

    yield 'discovered, validator of the wrong type' => [
      static fn(): mixed => Prompty::password('Pantry code', discovered: self::CODE, validate: static fn(string $code): bool => TRUE),
      '', NULL, 'Validator for "Pantry code" returned bool. A validator returns NULL for a valid answer or an error message string.', '',
    ];
  }

  /**
   * Tests that a trace holds no answer when the output target throws.
   */
  public function testTraceOfFailedOutputHidesAnswer(): void {
    try {
      $this->promptyRun(static fn(): mixed => Prompty::password('Pantry code', discovered: self::CODE), '', [
        'output' => static function (string $chunk): never {
          throw new \RuntimeException('The printer is out of paper.');
        },
      ]);
      $this->fail('The output target did not throw.');
    }
    catch (\RuntimeException $exception) {
      $this->assertSame('The printer is out of paper.', $exception->getMessage());
      $this->assertStringNotContainsString(self::CODE, $exception->getTraceAsString());
    }
  }

  #[DataProvider('dataProviderThrowOnInvalidHidesAnswer')]
  public function testThrowOnInvalidHidesAnswer(mixed $discovered): void {
    $this->promptyThrowOnInvalid();

    $r = $this->capture(static fn(): mixed => Prompty::password('Pantry code', discovered: $discovered, validate: self::reject()), self::CODE . self::KEY_ENTER);

    $this->assertInstanceOf(PromptyValidationException::class, $r['throwable']);
    $this->assertSame('Value "********" for "Pantry code" is not valid. ' . self::MESSAGE, $r['throwable']->getMessage());
    $this->assertSame(self::MASK, $r['throwable']->value);
    $this->assertHidden($r['output'], $r['throwable']);
  }

  public static function dataProviderThrowOnInvalidHidesAnswer(): \Iterator {
    yield 'typed' => [NULL];

    yield 'discovered' => [self::CODE];
  }

  #[DataProvider('dataProviderRequired')]
  public function testRequired(mixed $discovered, bool $interactive, string $message): void {
    $this->createAndSetInstance(['interactive' => $interactive]);

    $output = $this->captureOutputThrows(\InvalidArgumentException::class, $message, static fn(): mixed => Prompty::password('Pantry code', discovered: $discovered, required: TRUE), TRUE);

    $this->assertSame(self::failedOutput('Pantry code', '', 'Required.'), $output);
  }

  public static function dataProviderRequired(): \Iterator {
    yield 'blank discovered' => ['  ', TRUE, 'Discovered value "" for "Pantry code" is not valid. Required.'];

    yield 'nothing given without input' => [NULL, FALSE, 'Default value "" for "Pantry code" is not valid. Required.'];
  }

  public function testTypingClearsTheError(): void {
    $r = $this->promptyRun(static fn(): mixed => Prompty::password('Pantry code', required: TRUE), self::KEY_ENTER . self::KEY_LEFT . 'a' . self::KEY_ENTER);

    $this->assertSame('a', $r['result']);
    // Drawn for the rejection and for the key that changes nothing.
    $this->assertSame(2, substr_count($r['output'], '! Required.'));
  }

  #[DataProvider('dataProviderPaste')]
  public function testPaste(string $keystrokes, string $expected, string $drawn): void {
    $r = $this->capture(static fn(): mixed => Prompty::password('Pantry code', required: 'Type the code.'), $keystrokes . self::KEY_ENTER);

    $this->assertSame($expected, $r['result']);
    $this->assertStringContainsString('|  ' . $drawn . "\n", $this->promptyNormalizeOutput($r['output']));
    $this->assertHidden($r['output']);
  }

  public static function dataProviderPaste(): \Iterator {
    $paste = static fn(string $text): string => "\033[200~" . $text . "\033[201~";

    yield 'text' => [$paste(self::CODE), self::CODE, '********█'];

    yield 'a trailing newline does not submit' => [$paste(self::CODE . "\n") . 'x', self::CODE . 'x', '*********█'];

    yield 'at the cursor' => ['ab' . self::KEY_LEFT . $paste(self::CODE), 'a' . self::CODE . 'b', '**********'];

    yield 'only a newline, then text' => [$paste("\n") . 'x', 'x', '*█'];

    yield 'after a rejected answer' => [self::KEY_ENTER . $paste(self::CODE), self::CODE, '********█'];
  }

  public function testNonInteractive(): void {
    $r = $this->promptyRun(static fn(): mixed => Prompty::password('Pantry code'), '', ['interactive' => FALSE]);

    $this->assertSame('', $r['result']);
    $this->assertSame("+  Pantry code\n|  \n|\n", $r['output']);
  }

  #[DataProvider('dataProviderEnvironment')]
  #[Group('module:flow')]
  public function testEnvironment(bool $interactive): void {
    $this->setEnvVars(['code' => self::CODE]);

    $r = $this->capture(static fn(): mixed => Prompty::flow()->password('code', 'Pantry code')->run(interactive: $interactive), '');

    $this->assertSame(['code' => self::CODE], $r['result']);
    $this->assertHidden($r['output']);
  }

  public static function dataProviderEnvironment(): \Iterator {
    yield 'interactive' => [TRUE];

    yield 'non-interactive' => [FALSE];
  }

  #[Group('module:flow')]
  public function testRejectedEnvironment(): void {
    $this->setEnvVars(['code' => self::CODE]);

    $r = $this->capture(static fn(): mixed => Prompty::flow()->password('code', 'Pantry code', validate: self::reject())->run(), '');

    $this->assertSame('Discovered value "********" for "Pantry code" is not valid. ' . self::MESSAGE, $r['throwable']?->getMessage());
    $this->assertHidden($r['output'], $r['throwable']);
  }

  /**
   * Tests that the condition of a later step throws without the answer.
   */
  #[Group('module:flow')]
  public function testTraceOfFailedConditionHidesAnswer(): void {
    $r = $this->capture(static fn(): mixed => Prompty::flow()
      ->password('code', 'Pantry code')
      ->children()
        ->password('spare', 'Spare code')
          ->when(static fn(array $results): bool => throw new \RuntimeException('The pantry is shut.'))
      ->end()
      ->run(), self::CODE . self::KEY_ENTER);

    $this->assertSame('The pantry is shut.', $r['throwable']?->getMessage());
    $this->assertHidden($r['output'], $r['throwable']);
  }

  #[Group('module:flow')]
  public function testTraceOfReusedKeyHidesAnswer(): void {
    $r = $this->capture(static fn(): mixed => Prompty::flow()->password('code', 'Pantry code')->password('code', 'Spare code', discovered: self::CODE), '');

    $this->assertStringStartsWith('Step "code" appears more than once', (string) $r['throwable']?->getMessage());
    $this->assertHidden($r['output'], $r['throwable']);
  }

  /**
   * Tests that a call to a method that no build has hides its arguments.
   */
  #[DataProvider('dataProviderTraceOfMissingMethod')]
  #[Group('module:flow')]
  public function testTraceOfMissingMethod(\Closure $run): void {
    $r = $this->capture($run, '');

    $this->assertInstanceOf(\Error::class, $r['throwable']);
    $this->assertHidden($r['output'], $r['throwable']);
  }

  public static function dataProviderTraceOfMissingMethod(): \Iterator {
    yield 'static API' => [static fn(string $method = 'pantryCode'): mixed => Prompty::$method('Pantry code', discovered: self::CODE)];

    yield 'flow' => [static fn(string $method = 'pantryCode'): mixed => Prompty::flow()->{$method}('code', 'Pantry code', discovered: self::CODE)];
  }

  /**
   * Tests that the typed mask is replaced when a callback throws.
   */
  #[DataProvider('dataProviderThrowingCallbackHidesLength')]
  public function testThrowingCallbackHidesLength(string $keystrokes, array $arguments, string $expected): void {
    $r = $this->capture(static fn(): mixed => Prompty::password('Pantry code', ...$arguments), $keystrokes . self::KEY_ENTER);

    $this->assertSame('The pantry is shut.', $r['throwable']?->getMessage());
    $this->assertStringEndsWith("\ro  Pantry code\n|  " . $expected . "\n|\n", $this->promptyNormalizeOutput($r['output']));
    $this->assertHidden($r['output'], $r['throwable']);
  }

  public static function dataProviderThrowingCallbackHidesLength(): \Iterator {
    $throw = static fn(#[\SensitiveParameter] string $code): never => throw new \RuntimeException('The pantry is shut.');

    yield 'validate' => [self::CODE . 'abc', ['validate' => $throw], self::MASK];

    yield 'transform' => ['abc', ['transform' => $throw], self::MASK];

    yield 'nothing typed' => ['', ['validate' => $throw], ''];
  }

  /**
   * Tests that a failed redraw doesn't replace the exception of a callback.
   */
  public function testThrowingCallbackSurvivesFailedRedraw(): void {
    /** @var \SplQueue<\RuntimeException> $failures */
    $failures = new \SplQueue();
    $output = static function () use ($failures): void {
      if (!$failures->isEmpty()) {
        throw $failures->dequeue();
      }
    };
    $validate = static function () use ($failures): never {
      $failures->enqueue(new \RuntimeException('The printer is out of paper.'));

      throw new \DomainException('The pantry is shut.');
    };

    try {
      $this->promptyRun(static fn(): mixed => Prompty::password('Pantry code', validate: $validate), 'abc' . self::KEY_ENTER, ['output' => $output]);
      $this->fail('The exception of the callback is missing.');
    }
    catch (\DomainException $domain_exception) {
      $this->assertSame('The pantry is shut.', $domain_exception->getMessage());
    }

    // The redraw threw the queued failure.
    $this->assertCount(0, $failures);
  }

  /**
   * Tests that a trace redacts each parameter that takes an answer.
   *
   * @param class-string $class
   *   The class.
   * @param list<string> $names
   *   The names of the parameters that hold an answer.
   */
  #[DataProvider('dataProviderParametersAreSensitive')]
  #[Group('module:flow')]
  public function testParametersAreSensitive(string $class, array $names): void {
    $checked = 0;

    foreach ((new \ReflectionClass($class))->getMethods() as $method) {
      foreach ($method->getParameters() as $parameter) {
        if (in_array($parameter->getName(), $names, TRUE)) {
          $this->assertCount(1, $parameter->getAttributes(\SensitiveParameter::class), $method->getName() . '() $' . $parameter->getName());
          $checked++;
        }
      }
    }

    $this->assertGreaterThan(0, $checked);
  }

  public static function dataProviderParametersAreSensitive(): \Iterator {
    yield 'control' => [PromptyPasswordControl::class, ['answer', 'input', 'discovered', 'shared', 'text']];

    yield 'step context' => [PromptyStepContext::class, ['answer', 'input']];

    yield 'static API' => [Prompty::class, ['default', 'discovered', 'arguments']];

    yield 'base control' => [PromptyControl::class, ['answer', 'input', 'default', 'discovered']];

    $controls = [
      'text' => PromptyTextControl::class,
      'textarea' => PromptyTextareaControl::class,
      'number' => PromptyNumberControl::class,
      'select' => PromptySelectControl::class,
      'multiselect' => PromptyMultiselectControl::class,
      'suggest' => PromptySuggestControl::class,
      'path' => PromptyPathControl::class,
      'confirm' => PromptyConfirmControl::class,
    ];

    foreach ($controls as $module => $class) {
      if (Prompty::has($module)) {
        yield $module . ' control' => [$class, ['answer', 'input', 'default', 'discovered', 'shared', 'text']];
      }
    }

    if (Prompty::has('flow')) {
      yield 'flow' => [PromptyFlow::class, ['arguments', 'default', 'discovered']];

      yield 'flow step' => [PromptyFlowStep::class, ['answer', 'input', 'results']];

      yield 'flow tree' => [PromptyFlowTree::class, ['answer', 'results']];

      yield 'flow runner' => [PromptyFlowRunner::class, ['results']];

      yield 'step back' => [PromptyStepBack::class, ['input', 'results']];
    }
  }

  #[Group('module:flow')]
  public function testStepBackEmptiesTheInput(): void {
    $keystrokes = self::CODE . self::KEY_ENTER . 'x' . self::KEY_CTRL_U . self::KEY_ENTER . 'y' . self::KEY_ENTER;

    $r = $this->capture(static fn(): mixed => Prompty::flow()->password('code', 'Pantry code')->password('spare', 'Spare code')->run(), $keystrokes);

    $this->assertSame(['code' => '', 'spare' => 'y'], $r['result']);
    $this->assertHidden($r['output']);
  }

  #[Group('module:flow')]
  public function testStepProvider(): void {
    $step = new PromptyFlowBuilderTestStep('password', ['label' => 'Pantry code', 'required' => TRUE]);

    $r = $this->capture(static fn(): mixed => Prompty::flow()->add($step)->run(), self::CODE . self::KEY_ENTER);

    $this->assertSame(['dessert' => self::CODE], $r['result']);
    $this->assertHidden($r['output']);
  }

  /**
   * Tests that a default is rejected, and that the trace does not quote it.
   */
  #[Group('module:flow')]
  public function testStepProviderDefaultIsRejected(): void {
    $step = new PromptyFlowBuilderTestStep('password', ['label' => 'Pantry code', 'default' => self::CODE]);

    $r = $this->capture(static fn(): mixed => Prompty::flow()->add($step)->run(), self::KEY_ENTER);

    $this->assertInstanceOf(\Error::class, $r['throwable']);
    $this->assertSame('Unknown named parameter $default', $r['throwable']->getMessage());
    $this->assertHidden($r['output'], $r['throwable']);
  }

}
