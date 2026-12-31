<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty\Tests\Unit\Prompty;

use AlexSkrypnyk\Prompty\Prompty;
use AlexSkrypnyk\Prompty\PromptyControl;
use AlexSkrypnyk\Prompty\PromptyFlow;
use AlexSkrypnyk\Prompty\PromptyNumberControl;
use AlexSkrypnyk\Prompty\PromptyValidationException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the number widget.
 *
 * @phpstan-type NumberArguments array{default?: int, min?: int, max?: int, step?: int, discovered?: mixed, required?: bool|string}
 */
#[CoversClass(Prompty::class)]
#[CoversClass(PromptyControl::class)]
#[CoversClass(PromptyFlow::class)]
#[CoversClass(PromptyNumberControl::class)]
#[Group('unit')]
#[Group('module:number')]
final class PromptyWidgetNumberTest extends PromptyTestCase {

  protected const string RANGE = 'Enter a whole number from 1 to 12.';

  /**
   * Tests the answer that keys give.
   *
   * @param NumberArguments $arguments
   *   The arguments after the label.
   * @param string $keystrokes
   *   Raw keystroke bytes to feed before Enter.
   * @param int $expected
   *   The answer.
   */
  #[DataProvider('dataProviderAnswer')]
  public function testAnswer(array $arguments, string $keystrokes, int $expected): void {
    $r = $this->promptyRun(static fn(): mixed => Prompty::number('Guests', ...$arguments), $keystrokes . self::KEY_ENTER);

    $this->assertSame($expected, $r['result']);
    $this->assertStringEndsWith("+  Guests\n|  " . $expected . "\n|\n", $r['output']);
    $this->assertStringNotContainsString('!', $r['output']);
  }

  public static function dataProviderAnswer(): \Iterator {
    $range = ['min' => 1, 'max' => 12];
    $paste = static fn(string $text): string => "\033[200~" . $text . "\033[201~";

    yield 'typed' => [[], '42', 42];
    yield 'negative' => [[], '-42', -42];
    yield 'zero' => [[], '0', 0];
    yield 'negative zero' => [[], '-0', 0];
    yield 'leading zeros' => [[], '007', 7];
    yield 'highest integer' => [[], (string) PHP_INT_MAX, PHP_INT_MAX];
    yield 'lowest integer' => [[], (string) PHP_INT_MIN, PHP_INT_MIN];
    yield 'at the minimum' => [$range, '1', 1];
    yield 'at the maximum' => [$range, '12', 12];
    yield 'outside a multiple of the step' => [['min' => 0, 'step' => 5], '7', 7];

    yield 'other characters do nothing' => [[], 'a1 .,+e2é', 12];
    yield 'minus after a digit does nothing' => [[], '4-2', 42];
    yield 'second minus does nothing' => [[], '--4', -4];
    yield 'minus does nothing without negative numbers' => [['min' => 0], '-4', 4];
    yield 'minus at the start' => [[], '4' . self::KEY_HOME . '-', -4];
    yield 'digit before a minus does nothing' => [[], '-4' . self::KEY_HOME . '5', -4];
    yield 'backspace' => [[], '42' . self::KEY_BACKSPACE, 4];
    yield 'insert at the cursor' => [[], '42' . self::KEY_LEFT . '0', 402];

    yield 'default accepted' => [['default' => 2], '', 2];
    yield 'default replaced' => [['default' => 2], '7', 7];
    yield 'default replaced by a minus' => [['default' => 2], '-7', -7];
    yield 'default kept by an ignored key' => [['default' => 2], 'x7', 7];
    yield 'default edited' => [['default' => 2], self::KEY_LEFT . '1', 12];

    yield 'up' => [['default' => 2], self::KEY_UP, 3];
    yield 'down' => [['default' => 2], self::KEY_DOWN, 1];
    yield 'down past zero' => [['default' => 0], self::KEY_DOWN . self::KEY_DOWN, -2];
    yield 'up by the step' => [['default' => 2, 'step' => 5], self::KEY_UP . self::KEY_UP, 12];
    yield 'up stops at the maximum' => [['default' => 11] + $range, self::KEY_UP . self::KEY_UP . self::KEY_UP, 12];
    yield 'down stops at the minimum' => [['default' => 2] + $range, self::KEY_DOWN . self::KEY_DOWN . self::KEY_DOWN, 1];
    yield 'step above the distance to the maximum' => [['default' => 10, 'step' => 5] + $range, self::KEY_UP, 12];
    yield 'step above the distance to the minimum' => [['default' => 3, 'step' => 5] + $range, self::KEY_DOWN, 1];
    yield 'down from above the limits' => [$range, '50' . self::KEY_DOWN, 12];
    yield 'up from below the limits' => [['min' => 10], '3' . self::KEY_UP, 10];
    yield 'typing after an arrow key edits' => [['default' => 1], self::KEY_UP . '0', 20];
    yield 'untouched default at the limit is still replaced' => [['default' => 12] + $range, self::KEY_UP . '3', 3];
    yield 'up at the highest integer' => [['default' => PHP_INT_MAX], self::KEY_UP, PHP_INT_MAX];
    yield 'down at the lowest integer' => [['default' => PHP_INT_MIN], self::KEY_DOWN, PHP_INT_MIN];
    yield 'step of the highest integer' => [['default' => -5, 'step' => PHP_INT_MAX], self::KEY_DOWN, PHP_INT_MIN];
    yield 'down from a number that does not fit' => [$range, str_repeat('9', 30) . self::KEY_DOWN, 12];

    yield 'up on an empty input' => [[], self::KEY_UP, 0];
    yield 'down on an empty input' => [[], self::KEY_DOWN, 0];
    yield 'up on an empty input above zero' => [$range, self::KEY_UP, 1];
    yield 'down on an empty input below zero' => [['max' => -3], self::KEY_DOWN, -3];
    yield 'up on a minus' => [[], '-' . self::KEY_UP, 0];

    yield 'pasted' => [[], $paste('42'), 42];
    yield 'pasted with spaces and a newline' => [[], $paste(" 42 \r\n"), 42];
    yield 'pasted over a default' => [['default' => 2], $paste('42'), 42];
    yield 'pasted text does nothing' => [['default' => 2], $paste('4 pears'), 2];
    yield 'pasted decimal does nothing' => [['default' => 2], $paste('4.2'), 2];
    yield 'empty paste does nothing' => [['default' => 2], $paste("\n"), 2];
  }

  /**
   * Tests that a rejected input shows a message and keeps the widget open.
   *
   * @param NumberArguments $arguments
   *   The arguments after the label.
   * @param string $keystrokes
   *   Raw keystroke bytes to feed before Enter.
   * @param string $message
   *   The message.
   */
  #[DataProvider('dataProviderRejectedInput')]
  public function testRejectedInput(array $arguments, string $keystrokes, string $message): void {
    $called = 0;
    $count = static function (int $guests) use (&$called): int {
      $called++;

      return $guests;
    };

    $r = $this->promptyRun(static fn(): mixed => Prompty::number('Guests', ...$arguments, transform: $count), $keystrokes . self::KEY_ENTER . "\x01\x0b" . '8' . self::KEY_ENTER);

    $this->assertSame(8, $r['result']);
    $this->assertStringContainsString("|  ! " . $message . "\n", $r['output']);
    $this->assertSame(1, $called);
  }

  public static function dataProviderRejectedInput(): \Iterator {
    $range = ['min' => 1, 'max' => 12];

    yield 'above the maximum' => [$range, '13', self::RANGE];
    yield 'below the minimum' => [$range, '0', self::RANGE];
    yield 'below a lone minimum' => [['min' => 5], '4', 'Enter a whole number, 5 or more.'];
    yield 'above a lone maximum' => [['max' => 9], '10', 'Enter a whole number, 9 or less.'];
    yield 'too large for an integer' => [[], '9223372036854775808', 'Enter a whole number.'];
    yield 'too small for an integer' => [[], '-9223372036854775809', 'Enter a whole number.'];
    yield 'empty' => [$range, '', self::RANGE];
    yield 'only a minus' => [[], '-', 'Enter a whole number.'];
    yield 'empty and required' => [$range + ['required' => TRUE], '', 'Required.'];
    yield 'empty and required with a message' => [$range + ['required' => 'Count the guests.'], '', 'Count the guests.'];
    yield 'empty and required with a blank message' => [$range + ['required' => ' '], '', 'Required.'];
    yield 'above the maximum and required' => [$range + ['required' => TRUE], '13', self::RANGE];
  }

  #[DataProvider('dataProviderErrorClears')]
  public function testErrorClears(string $key, int $drawn): void {
    $r = $this->promptyRun(static fn(): mixed => Prompty::number('Guests', min: 1, max: 12), '13' . self::KEY_ENTER . $key . self::KEY_CTRL_C);

    $this->assertNull($r['result']);
    $this->assertSame($drawn, substr_count($r['output'], '! ' . self::RANGE));
  }

  public static function dataProviderErrorClears(): \Iterator {
    yield 'changed by a key' => [self::KEY_BACKSPACE, 1];
    yield 'changed by an arrow key' => [self::KEY_DOWN, 1];
    yield 'changed by a paste' => [self::KEY_HOME . "\033[200~1\033[201~", 2];
    yield 'cursor moved' => [self::KEY_LEFT, 2];
    yield 'ignored key' => ['x', 1];
  }

  public function testLabels(): void {
    $r = $this->promptyRun(static function (): mixed {
      Prompty::configure(labels: ['number_range' => 'Up to {max}, at least {min}!']);

      return Prompty::number('Guests', min: 1, max: 12);
    }, '13' . self::KEY_ENTER . self::KEY_CTRL_C);

    $this->assertStringContainsString("|  ! Up to 12, at least 1!\n", $r['output']);
  }

  #[DataProvider('dataProviderCancelled')]
  public function testCancelled(string $keystrokes, string $drawn): void {
    $r = $this->promptyRun(static fn(): mixed => Prompty::number('Guests', min: -5), $keystrokes . self::KEY_CTRL_C);

    $this->assertNull($r['result']);
    $this->assertStringEndsWith("o  Guests\n|  " . $drawn . "(cancelled)\n|\n", $r['output']);
  }

  public static function dataProviderCancelled(): \Iterator {
    yield 'number' => ['42', '42 '];
    yield 'only a minus' => ['-', '- '];
  }

  #[DataProvider('dataProviderDiscovered')]
  public function testDiscovered(mixed $discovered, ?int $default, int $expected): void {
    $r = $this->promptyRun(static fn(): mixed => Prompty::number('Guests', default: $default, min: -5, max: 12, discovered: $discovered));

    $this->assertSame($expected, $r['result']);
    $this->assertSame("+  Guests\n|  " . $expected . "\n|\n", $r['output']);
  }

  public static function dataProviderDiscovered(): \Iterator {
    yield 'integer' => [7, NULL, 7];
    yield 'string' => ['7', NULL, 7];
    yield 'string with spaces' => [" 7\n", NULL, 7];
    yield 'negative string' => ['-5', NULL, -5];
    yield 'leading zero' => ['07', NULL, 7];
    yield 'whole float' => [7.0, NULL, 7];
    yield 'negative whole float' => [-5.0, NULL, -5];
    yield 'zero over a default' => [0, 2, 0];
    yield 'blank takes the default' => ['  ', 2, 2];
  }

  /**
   * Tests arguments that throw before anything is drawn.
   *
   * @param NumberArguments $arguments
   *   The arguments after the label.
   * @param string $message
   *   The message of the exception.
   * @param bool $interactive
   *   Whether input is read.
   */
  #[DataProvider('dataProviderRejectedArguments')]
  public function testRejectedArguments(array $arguments, string $message, bool $interactive = TRUE): void {
    $this->createAndSetInstance(['interactive' => $interactive]);

    $output = $this->captureOutputThrows(\InvalidArgumentException::class, $message, static fn(): mixed => Prompty::number('Guests', ...$arguments));

    $this->assertSame('', $output);
  }

  public static function dataProviderRejectedArguments(): \Iterator {
    $range = ['min' => 1, 'max' => 12];
    $discovered = static fn(string $value): string => 'Discovered value "' . $value . '" for "Guests" is not valid. ' . self::RANGE;

    yield 'minimum above maximum' => [['min' => 5, 'max' => 2], 'Minimum 5 for "Guests" is above the maximum 2. Use a minimum that is not above the maximum.'];
    yield 'step of zero' => [['step' => 0], 'Step 0 for "Guests" is not valid. Use a step of 1 or more.'];
    yield 'negative step with a discovered value' => [['step' => -1, 'discovered' => 2], 'Step -1 for "Guests" is not valid. Use a step of 1 or more.'];

    yield 'default above the maximum' => [['default' => 13] + $range, 'Default value "13" for "Guests" is not valid. ' . self::RANGE];
    yield 'default below the minimum' => [['default' => 0] + $range, 'Default value "0" for "Guests" is not valid. ' . self::RANGE];

    yield 'discovered above the maximum' => [['discovered' => '13'] + $range, $discovered('13')];
    yield 'discovered below the minimum' => [['discovered' => 0] + $range, $discovered('0')];
    yield 'discovered word' => [['discovered' => 'two'] + $range, $discovered('two')];
    yield 'discovered decimal string' => [['discovered' => '2.5'] + $range, $discovered('2.5')];
    yield 'discovered float' => [['discovered' => 2.5] + $range, $discovered('2.5')];
    yield 'discovered float close to a whole number' => [['discovered' => 1.000000000000001] + $range, $discovered('1.000000000000001')];
    yield 'discovered float too large for an integer' => [['discovered' => 1e20] + $range, $discovered('100000000000000000000')];
    yield 'discovered infinity' => [['discovered' => INF] + $range, $discovered('INF')];
    yield 'discovered exponent' => [['discovered' => '1e1'] + $range, $discovered('1e1')];
    yield 'discovered plus sign' => [['discovered' => '+2'] + $range, $discovered('+2')];
    yield 'discovered boolean' => [['discovered' => TRUE] + $range, $discovered('bool')];
    yield 'discovered array' => [['discovered' => [2]] + $range, $discovered('array')];
    yield 'discovered blank without a default' => [['discovered' => ' '] + $range, $discovered('')];
    yield 'discovered too large for an integer' => [['discovered' => '9223372036854775808'], 'Discovered value "9223372036854775808" for "Guests" is not valid. Enter a whole number.'];
    yield 'discovered blank and required' => [['discovered' => '', 'required' => 'Count the guests.'], 'Discovered value "" for "Guests" is not valid. Count the guests.'];

    yield 'no default without input' => [$range, 'Default value "" for "Guests" is not valid. ' . self::RANGE, FALSE];
    yield 'no default without input, required' => [['required' => TRUE], 'Default value "" for "Guests" is not valid. Required.', FALSE];
  }

  public function testNonInteractive(): void {
    $r = $this->promptyRun(static fn(): mixed => Prompty::number('Guests', default: 2), '', ['interactive' => FALSE]);

    $this->assertSame(2, $r['result']);
    $this->assertSame("+  Guests\n|  2\n|\n", $r['output']);
  }

  public function testTransformAndValidateReceiveInteger(): void {
    $received = [];
    $transform = static function (mixed $guests) use (&$received): int {
      $received[] = $guests;

      return is_int($guests) ? $guests * 10 : 0;
    };
    $validate = static function (mixed $guests) use (&$received): ?string {
      $received[] = $guests;

      return $guests === 30 ? 'Not today.' : NULL;
    };

    $r = $this->promptyRun(static fn(): mixed => Prompty::number('Guests', max: 12, transform: $transform, validate: $validate), '3' . self::KEY_ENTER . self::KEY_UP . self::KEY_ENTER);

    // The result of the transform is not checked against the limits.
    $this->assertSame(40, $r['result']);
    $this->assertSame([3, 30, 4, 40], $received);
    $this->assertStringContainsString("|  ! Not today.\n", $r['output']);
  }

  public function testDiscoveredRejectedByValidate(): void {
    $this->createAndSetInstance();

    $output = $this->captureOutputThrows(\InvalidArgumentException::class, 'Discovered value "3" for "Guests" is not valid. Not today.', static fn(): mixed => Prompty::number('Guests', discovered: '3', validate: static fn(int $guests): string => 'Not today.'), TRUE);

    $this->assertSame(self::failedOutput('Guests', '3', 'Not today.'), $output);
  }

  public function testTransformOfWrongType(): void {
    $this->expectException(\UnexpectedValueException::class);
    $this->expectExceptionMessage('Transform for "Guests" returned string. A transform returns an integer, the type the widget answers with.');

    $this->promptyRun(static fn(): mixed => Prompty::number('Guests', discovered: 3, transform: strval(...)));
  }

  #[DataProvider('dataProviderThrowOnInvalid')]
  public function testThrowOnInvalid(string $keystrokes, string|int $value, string $reason): void {
    $this->promptyThrowOnInvalid();

    try {
      $this->promptyRun(static fn(): mixed => Prompty::number('Guests', min: 1, max: 12, validate: static fn(int $guests): string => 'Not today.'), $keystrokes . self::KEY_ENTER);
      $this->fail('The answer was not rejected.');
    }
    catch (PromptyValidationException $exception) {
      $this->assertSame($value, $exception->value);
      $this->assertSame($reason, $exception->reason);
      $this->assertSame('Value "' . $value . '" for "Guests" is not valid. ' . $reason, $exception->getMessage());
    }
  }

  public static function dataProviderThrowOnInvalid(): \Iterator {
    yield 'outside the limits' => ['13', '13', self::RANGE];
    yield 'rejected by the validator' => ['3', 3, 'Not today.'];
  }

  #[Group('module:flow')]
  public function testFlow(): void {
    $flow = static fn(): mixed => Prompty::flow()
      ->number('guests', 'Guests', default: 2, min: 1, max: 12)
      ->number('portions', 'Portions', default: static fn(array $r): mixed => $r['guests'], min: static fn(array $r): mixed => $r['guests'], step: static fn(): int => 2)
      ->run();

    $r = $this->promptyRun($flow, self::KEY_UP . self::KEY_ENTER . self::KEY_DOWN . self::KEY_UP . self::KEY_ENTER);

    $this->assertSame(['guests' => 3, 'portions' => 5], $r['result']);
  }

  #[Group('module:flow')]
  public function testEnvironment(): void {
    $this->setEnvVars(['guests' => '7']);

    $r = $this->promptyRun(static fn(): mixed => Prompty::flow()->number('guests', 'Guests')->run());

    $this->assertSame(['guests' => 7], $r['result']);
  }

  #[Group('module:flow')]
  public function testRejectedEnvironment(): void {
    $this->setEnvVars(['guests' => '13']);

    $this->expectException(\InvalidArgumentException::class);
    $this->expectExceptionMessage('Discovered value "13" for "Guests" is not valid. ' . self::RANGE);

    $this->promptyRun(static fn(): mixed => Prompty::flow()->number('guests', 'Guests', min: 1, max: 12)->run());
  }

  /**
   * Tests the input of a step that is reached again after stepping back.
   *
   * @param string $keystrokes
   *   Raw keystroke bytes to feed after the first answer, which is 5.
   * @param array<string, int> $expected
   *   The answers.
   */
  #[DataProvider('dataProviderStepBack')]
  #[Group('module:flow')]
  public function testStepBack(string $keystrokes, array $expected): void {
    $flow = static fn(): mixed => Prompty::flow()
      ->number('guests', 'Guests', default: 2)
      ->number('portions', 'Portions', default: 1, max: static fn(array $r): mixed => $r['guests'])
      ->number('tables', 'Tables', default: 1)
      ->run();

    $r = $this->promptyRun($flow, '5' . self::KEY_ENTER . $keystrokes);

    $this->assertSame($expected, $r['result']);
  }

  public static function dataProviderStepBack(): \Iterator {
    $enter = self::KEY_ENTER;
    $back = self::KEY_CTRL_U;

    yield 'previous answer is edited' => [$back . '0' . $enter . $enter . $enter, ['guests' => 50, 'portions' => 1, 'tables' => 1]];
    yield 'previous answer above a new limit gives the default' => ['4' . $enter . $back . $back . self::KEY_BACKSPACE . '3' . $enter . $enter . $enter, ['guests' => 3, 'portions' => 1, 'tables' => 1]];
  }

  #[Group('module:flow')]
  public function testStepProvider(): void {
    $step = new PromptyFlowBuilderTestStep('number', ['label' => 'Guests', 'default' => 2, 'min' => 1, 'max' => 12, 'step' => 3]);

    $r = $this->promptyRun(static fn(): mixed => Prompty::flow()->add($step)->run(), self::KEY_UP . self::KEY_ENTER);

    $this->assertSame(['dessert' => 5], $r['result']);
  }

}
