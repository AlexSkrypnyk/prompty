<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty\Tests\Unit\Prompty;

use AlexSkrypnyk\Prompty\Prompty;
use AlexSkrypnyk\Prompty\PromptyConfig;
use AlexSkrypnyk\Prompty\PromptyControl;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversClassesThatExtendClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the limits on how many options a multiselect accepts.
 */
#[CoversClass(Prompty::class)]
#[CoversClass(PromptyConfig::class)]
#[CoversClass(PromptyControl::class)]
#[CoversClassesThatExtendClass(PromptyControl::class)]
#[Group('unit')]
#[Group('module:multiselect')]
final class PromptyMultiselectLimitsTest extends PromptyTestCase {

  protected const array EXTRAS = ['bread' => 'Bread', 'olives' => 'Olives', 'herbs' => 'Herbs'];

  /**
   * Tests the lines below the options, and the answer.
   *
   * @param array<string, mixed> $arguments
   *   The arguments after the label and the options.
   * @param string $keystrokes
   *   The keys to press before the final Enter.
   * @param list<string> $expected_lines
   *   The lines between the options and the end of the last active frame.
   * @param list<string> $expected
   *   The answer.
   * @param array<string, mixed> $config
   *   The configuration.
   */
  #[DataProvider('dataProviderFrame')]
  public function testFrame(array $arguments, string $keystrokes, array $expected_lines, array $expected, array $config = []): void {
    $r = $this->promptyRun(static fn(): mixed => self::askStep([], 'multiselect', 'Extras', ...['options' => self::EXTRAS] + $arguments), $keystrokes . self::KEY_ENTER, $config);

    $this->assertSame($expected, $r['result']);

    $frames = explode("\r", $r['output']);
    $lines = explode("\n", rtrim($frames[count($frames) - 2], "\n"));
    $this->assertSame([...$expected_lines, '|'], array_slice($lines, 5));
  }

  public static function dataProviderFrame(): \Iterator {
    $space = self::KEY_SPACE;
    $next = self::KEY_DOWN . self::KEY_SPACE;
    $two = $space . $next;

    yield 'no limits' => [[], '', [], []];
    yield 'minimum of 0' => [['min' => 0], '', [], []];
    yield 'minimum' => [['min' => 1], $space, ['|', '|  Choose at least 1.'], ['bread']];
    yield 'maximum' => [['max' => 2], '', ['|', '|  Choose at most 2.'], []];
    yield 'maximum of 0' => [['max' => 0], '', ['|', '|  Choose at most 0.'], []];
    yield 'maximum above the number of options' => [['max' => 9], self::KEY_CTRL_A, ['|', '|  Choose at most 9.'], ['bread', 'olives', 'herbs']];
    yield 'range' => [['min' => 1, 'max' => 2], $space, ['|', '|  Choose 1 to 2.'], ['bread']];
    yield 'exact' => [['min' => 2, 'max' => 2], $two, ['|', '|  Choose exactly 2.'], ['bread', 'olives']];
    yield 'help and legend follow' => [
      ['max' => 2, 'help' => 'Space to toggle.'],
      '',
      ['|', '|  Choose at most 2.', '|', '|  Space to toggle.', '|', '|  up/down move - space toggle - ctrl+a all - ctrl+r invert - enter confirm'],
      [],
      ['legend' => TRUE],
    ];

    yield 'blocked at the maximum' => [['max' => 2], $two . $next, ['|', '|  Choose at most 2.', '|  ! Choose at most 2.'], ['bread', 'olives']];
    yield 'blocked at an exact number' => [['min' => 2, 'max' => 2], $two . $next, ['|', '|  Choose exactly 2.', '|  ! Choose at most 2.'], ['bread', 'olives']];
    yield 'clearing at the maximum removes the message' => [['max' => 2], $two . $next . self::KEY_UP . $space, ['|', '|  Choose at most 2.'], ['bread']];
    yield 'another option fits after clearing' => [['max' => 2], $two . $next . self::KEY_UP . $space . $next, ['|', '|  Choose at most 2.'], ['bread', 'herbs']];
    yield 'message stays when the focus moves' => [['max' => 1], $space . $next . self::KEY_UP, ['|', '|  Choose at most 1.', '|  ! Choose at most 1.'], ['bread']];

    yield 'all is blocked above the maximum' => [['max' => 2], $space . self::KEY_CTRL_A, ['|', '|  Choose at most 2.', '|  ! Choose at most 2.'], ['bread']];
    yield 'invert is blocked above the maximum' => [['max' => 1], $space . self::KEY_CTRL_R, ['|', '|  Choose at most 1.', '|  ! Choose at most 1.'], ['bread']];
    yield 'invert within the maximum' => [['max' => 2], $space . self::KEY_CTRL_R, ['|', '|  Choose at most 2.'], ['olives', 'herbs']];
    yield 'all clears a default above the maximum' => [['default' => ['bread', 'olives', 'herbs'], 'max' => 2], self::KEY_CTRL_A, ['|', '|  Choose at most 2.'], []];

    yield 'custom labels' => [
      ['min' => 1, 'max' => 2],
      $two . $next,
      ['|', '|  Pick 1-2', '|  ! No more than 2'],
      ['bread', 'olives'],
      ['labels' => ['limit_range' => 'Pick %d-%d', 'limit_max' => 'No more than %d']],
    ];
    yield 'custom exact label' => [['min' => 1, 'max' => 1], $space, ['|', '|  Pick just 1'], ['bread'], ['labels' => ['limit_exact' => 'Pick just %d']]];
    yield 'blank label draws no line' => [['max' => 2], '', [], [], ['labels' => ['limit_max' => '']]];
  }

  /**
   * Tests that Enter keeps the widget open while the answer is out of limits.
   *
   * @param array<string, mixed> $arguments
   *   The arguments after the label and the options.
   * @param string $keystrokes
   *   The keys to press, with an Enter that is rejected.
   * @param string $message
   *   The message of the rejected answer.
   * @param list<string> $expected
   *   The answer.
   */
  #[DataProvider('dataProviderEnterRejects')]
  public function testEnterRejects(array $arguments, string $keystrokes, string $message, array $expected): void {
    $r = $this->promptyRun(static fn(): mixed => self::askStep([], 'multiselect', 'Extras', ...['options' => self::EXTRAS] + $arguments), $keystrokes . self::KEY_ENTER);

    $this->assertSame($expected, $r['result']);
    $this->assertStringContainsString('|  ! ' . $message . "\n", $r['output']);
  }

  public static function dataProviderEnterRejects(): \Iterator {
    $enter = self::KEY_ENTER;
    $space = self::KEY_SPACE;
    $all = ['bread', 'olives', 'herbs'];

    yield 'nothing checked' => [['min' => 1], $enter . $space, 'Choose at least 1.', ['bread']];
    yield 'too few' => [['min' => 2], $space . $enter . self::KEY_DOWN . $space, 'Choose at least 2.', ['bread', 'olives']];
    yield 'default above the maximum' => [['default' => $all, 'max' => 2], $enter . $space, 'Choose at most 2.', ['olives', 'herbs']];
    yield 'default below the minimum' => [['default' => ['herbs'], 'min' => 2], $enter . $space, 'Choose at least 2.', ['bread', 'herbs']];
    yield 'transform removes entries' => [
      ['min' => 1, 'transform' => static fn(array $keys): array => array_values(array_diff($keys, ['bread']))],
      $space . $enter . self::KEY_DOWN . $space,
      'Choose at least 1.',
      ['olives'],
    ];
    yield 'transform adds entries' => [
      ['max' => 2, 'transform' => static fn(array $keys): array => [...$keys, 'lemon']],
      $space . self::KEY_DOWN . $space . $enter . $space,
      'Choose at most 2.',
      ['bread', 'lemon'],
    ];
    yield 'required message wins' => [['min' => 1, 'required' => 'Pick an extra.'], $enter . $space, 'Pick an extra.', ['bread']];
    yield 'required label wins' => [['min' => 1, 'required' => TRUE], $enter . $space, 'Required.', ['bread']];
    yield 'minimum after required' => [['min' => 2, 'required' => TRUE], $space . $enter . self::KEY_DOWN . $space, 'Choose at least 2.', ['bread', 'olives']];
  }

  public function testValidateReceivesOnlyAnswersWithinLimits(): void {
    $received = [];
    $validate = static function (array $keys) use (&$received): null {
      $received[] = $keys;

      return NULL;
    };

    $r = $this->promptyRun(static fn(): mixed => Prompty::multiselect('Extras', options: self::EXTRAS, min: 1, validate: $validate), self::KEY_ENTER . self::KEY_SPACE . self::KEY_ENTER);

    $this->assertSame(['bread'], $r['result']);
    $this->assertSame([['bread']], $received);
  }

  /**
   * Tests an answer given without input.
   *
   * @param array<string, mixed> $arguments
   *   The arguments after the label and the options.
   * @param string|null $environment
   *   The value the environment holds for the step.
   * @param bool $interactive
   *   Whether the widget reads input.
   * @param list<string> $expected
   *   The answer.
   */
  #[DataProvider('dataProviderAcceptsWithoutInput')]
  public function testAcceptsWithoutInput(array $arguments, ?string $environment, bool $interactive, array $expected): void {
    $r = $this->promptyRun(static fn(): mixed => self::askStep(['discovered' => $environment], 'multiselect', 'Extras', ...['options' => self::EXTRAS, 'min' => 1, 'max' => 2] + $arguments), '', ['interactive' => $interactive]);

    $this->assertSame($expected, $r['result']);
    $this->assertStringNotContainsString('Choose', $r['output']);
  }

  public static function dataProviderAcceptsWithoutInput(): \Iterator {
    yield 'discovered' => [['discovered' => ['bread']], NULL, TRUE, ['bread']];
    yield 'environment' => [[], 'bread,herbs', TRUE, ['bread', 'herbs']];
    yield 'default' => [['default' => ['olives']], NULL, FALSE, ['olives']];
  }

  /**
   * Tests that an answer given without input follows the limits.
   *
   * @param array<string, mixed> $arguments
   *   The arguments after the label and the options.
   * @param string|null $environment
   *   The value the environment holds for the step.
   * @param bool $interactive
   *   Whether the widget reads input.
   * @param string $message
   *   The message of the exception.
   * @param string $output
   *   The rows drawn before the exception.
   */
  #[DataProvider('dataProviderRejectsWithoutInput')]
  public function testRejectsWithoutInput(array $arguments, ?string $environment, bool $interactive, string $message, string $output): void {
    $this->assertWidgetRejects(static function () use ($arguments, $environment, $interactive): mixed {
      Prompty::configure(interactive: $interactive);

      return self::askStep(['discovered' => $environment], 'multiselect', 'Extras', ...['options' => self::EXTRAS] + $arguments);
    }, $message, output: $output);
  }

  public static function dataProviderRejectsWithoutInput(): \Iterator {
    $few = "o  Extras\n|  None\n|  ! Choose at least 1.\n|\n";
    $many = "o  Extras\n|  Bread, Olives, Herbs\n|  ! Choose at most 2.\n|\n";

    yield 'discovered, too few' => [['discovered' => '', 'min' => 1], NULL, TRUE, 'Discovered value "" for "Extras" is not valid. Choose at least 1.', $few];
    yield 'discovered, too many' => [['discovered' => 'bread,olives,herbs', 'max' => 2], NULL, TRUE, 'Discovered value "bread,olives,herbs" for "Extras" is not valid. Choose at most 2.', $many];
    yield 'environment, too few' => [['min' => 1], '', TRUE, 'Discovered value "" for "Extras" is not valid. Choose at least 1.', $few];
    yield 'environment, too many' => [['max' => 2], 'bread,olives,herbs', TRUE, 'Discovered value "bread,olives,herbs" for "Extras" is not valid. Choose at most 2.', $many];
    yield 'default, too few' => [['min' => 1], NULL, FALSE, 'Default value "" for "Extras" is not valid. Choose at least 1.', $few];
    yield 'default, too many' => [['default' => ['bread', 'olives', 'herbs'], 'max' => 2], NULL, FALSE, 'Default value "bread,olives,herbs" for "Extras" is not valid. Choose at most 2.', $many];
  }

  /**
   * Tests that limits no answer can meet are rejected before anything is drawn.
   *
   * @param array<string, mixed> $arguments
   *   The arguments after the label and the options.
   * @param string $message
   *   The message of the exception.
   */
  #[DataProvider('dataProviderRejectsLimits')]
  public function testRejectsLimits(array $arguments, string $message): void {
    $this->assertWidgetRejects(static fn(): mixed => self::askStep([], 'multiselect', "Ex\e[31mtras", ...['options' => self::EXTRAS] + $arguments), $message);
  }

  public static function dataProviderRejectsLimits(): \Iterator {
    yield 'negative minimum' => [['min' => -1], 'Minimum -1 for "Extras" is not valid. Use 0 or more.'];
    yield 'negative maximum' => [['max' => -1], 'Maximum -1 for "Extras" is not valid. Use 0 or more.'];
    yield 'minimum above the maximum' => [['min' => 3, 'max' => 2], 'Minimum 3 for "Extras" is above the maximum of 2.'];
    yield 'minimum above the options' => [['min' => 4], 'Minimum 4 for "Extras" is above the number of enabled options, 3.'];
    yield 'minimum above the enabled options' => [['min' => 3, 'disabled' => ['olives' => 'Sold out']], 'Minimum 3 for "Extras" is above the number of enabled options, 2.'];
    yield 'with a discovered value' => [['min' => 4, 'discovered' => 'bread'], 'Minimum 4 for "Extras" is above the number of enabled options, 3.'];
  }

  #[DataProvider('dataProviderRejectsLabelFormat')]
  public function testRejectsLabelFormat(string $label, string $format, string $reason, string $advice): void {
    $this->captureOutputThrows(\InvalidArgumentException::class, sprintf('Format "%s" for the "%s" label is not valid (%s). Use a format that takes %s.', $format, $label, $reason, $advice), static fn() => Prompty::configure(labels: [$label => $format]));
  }

  public static function dataProviderRejectsLabelFormat(): \Iterator {
    yield 'minimum' => ['limit_min', '%d or %d', '3 arguments are required, 2 given', 'the minimum, such as "Choose at least %d."'];
    yield 'maximum' => ['limit_max', '%y', 'Unknown format specifier "y"', 'the maximum, such as "Choose at most %d."'];
    yield 'range' => ['limit_range', '%d %d %d', '4 arguments are required, 3 given', 'the minimum and the maximum, such as "Choose %d to %d."'];
    yield 'exact' => ['limit_exact', '%d %d', '3 arguments are required, 2 given', 'the number of options, such as "Choose exactly %d."'];
    yield 'number range' => ['number_range', '%d %d %d', '4 arguments are required, 3 given', 'the minimum and the maximum, such as "Enter a whole number from %d to %d."'];
  }

  #[Group('module:flow')]
  public function testFlow(): void {
    $r = $this->promptyRun(static fn(): mixed => Prompty::flow()
      ->multiselect('extras', 'Extras', options: self::EXTRAS, min: 1, max: 1)
      ->run(unicode: FALSE), self::KEY_ENTER . self::KEY_SPACE . self::KEY_DOWN . self::KEY_SPACE . self::KEY_ENTER);

    $this->assertSame(['extras' => ['bread']], $r['result']);
    $this->assertStringContainsString('|  Choose exactly 1.', $r['output']);
    $this->assertStringContainsString('|  ! Choose at least 1.', $r['output']);
    $this->assertStringContainsString('|  ! Choose at most 1.', $r['output']);
  }

}
