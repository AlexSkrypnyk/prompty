<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty\Tests\Unit\Prompty;

use AlexSkrypnyk\Prompty\Prompty;
use AlexSkrypnyk\Prompty\PromptyControl;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversClassesThatExtendClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the disabled options of select and multiselect.
 */
#[CoversClass(Prompty::class)]
#[CoversClass(PromptyControl::class)]
#[CoversClassesThatExtendClass(PromptyControl::class)]
#[Group('unit')]
#[Group('module:base')]
final class PromptyWidgetDisabledTest extends PromptyTestCase {

  protected const array COURSES = ['starter' => 'Starter', 'main' => 'Main', 'dessert' => 'Dessert'];

  protected const array TABLES = ['4' => 'Table 4', '7' => 'Table 7', '12' => 'Table 12'];

  protected const array MENU = [
    'tart' => 'Pear Tart',
    'crumble' => 'Apple Crumble',
    'soup' => 'Onion Soup',
    'stew' => 'Lentil Stew',
    'omelette' => 'Herb Omelette',
    'salad' => 'Barley Salad',
    'compote' => 'Plum Compote',
    'loaf' => 'Walnut Loaf',
  ];

  /**
   * Return the last frame drawn before the answer.
   *
   * @param string $output
   *   ANSI-stripped widget output.
   *
   * @return list<string>
   *   The lines of the frame.
   */
  protected function lastActiveFrame(string $output): array {
    $frames = explode("\r", $output);
    $this->assertGreaterThan(1, count($frames));

    return explode("\n", rtrim($frames[count($frames) - 2], "\n"));
  }

  /**
   * Tests the select widget.
   *
   * @param array<int|string, string> $options
   *   Map of option key to display label.
   * @param array<int|string, string> $disabled
   *   Map of option key to reason.
   * @param string $keystrokes
   *   Keystrokes fed before the final Enter.
   * @param string $expected
   *   The answer.
   * @param list<string> $expected_rows
   *   The option rows of the last active frame.
   */
  #[DataProvider('dataProviderSelect')]
  #[Group('module:select')]
  public function testSelect(array $options, array $disabled, string $keystrokes, string $expected, array $expected_rows): void {
    $r = $this->promptyRun(static fn(): mixed => Prompty::select('Course', options: $options, disabled: $disabled), $keystrokes . self::KEY_ENTER);

    $this->assertSame($expected, $r['result']);
    $this->assertSame(['o  Course', '|', ...$expected_rows, '|'], $this->lastActiveFrame($r['output']));
  }

  public static function dataProviderSelect(): \Iterator {
    yield 'last option' => [self::COURSES, ['dessert' => 'The pastry oven is off'], '', 'starter', ['|> (*) Starter', '|  ( ) Main', '|   -  Dessert (The pastry oven is off)']];
    yield 'opens on the first enabled option' => [self::COURSES, ['starter' => 'Sold out'], '', 'main', ['|   -  Starter (Sold out)', '|> (*) Main', '|  ( ) Dessert']];
    yield 'down skips it' => [self::COURSES, ['main' => 'Sold out'], self::KEY_DOWN, 'dessert', ['|  ( ) Starter', '|   -  Main (Sold out)', '|> (*) Dessert']];
    yield 'up skips it' => [self::COURSES, ['main' => 'Sold out'], self::KEY_DOWN . self::KEY_UP, 'starter', ['|> (*) Starter', '|   -  Main (Sold out)', '|  ( ) Dessert']];
    yield 'down wraps past the end' => [self::COURSES, ['dessert' => 'Sold out'], self::KEY_DOWN . self::KEY_DOWN, 'starter', ['|> (*) Starter', '|  ( ) Main', '|   -  Dessert (Sold out)']];
    yield 'up wraps past the end' => [self::COURSES, ['dessert' => 'Sold out'], self::KEY_UP, 'main', ['|  ( ) Starter', '|> (*) Main', '|   -  Dessert (Sold out)']];
    yield 'only 1 enabled' => [
      self::COURSES,
      ['starter' => 'Sold out', 'dessert' => 'Sold out'],
      self::KEY_DOWN . self::KEY_UP . self::KEY_UP,
      'main',
      ['|   -  Starter (Sold out)', '|> (*) Main', '|   -  Dessert (Sold out)'],
    ];
    yield 'numeric keys' => [self::TABLES, ['4' => 'Reserved'], '', '7', ['|   -  Table 4 (Reserved)', '|> (*) Table 7', '|  ( ) Table 12']];
    yield 'blank reason' => [self::COURSES, ['dessert' => ' '], '', 'starter', ['|> (*) Starter', '|  ( ) Main', '|   -  Dessert']];
    yield 'control characters in the reason' => [self::COURSES, ['dessert' => "Oven\n\e[31moff\e[0m\x07"], '', 'starter', ['|> (*) Starter', '|  ( ) Main', '|   -  Dessert (Oven off)']];
  }

  /**
   * Tests the multiselect widget.
   *
   * @param array<int|string, string> $disabled
   *   Map of option key to reason.
   * @param string $keystrokes
   *   Keystrokes fed before the final Enter.
   * @param list<string> $expected
   *   The answer.
   * @param list<string> $expected_rows
   *   The option rows of the last active frame.
   */
  #[DataProvider('dataProviderMultiselect')]
  #[Group('module:multiselect')]
  public function testMultiselect(array $disabled, string $keystrokes, array $expected, array $expected_rows): void {
    $r = $this->promptyRun(static fn(): mixed => Prompty::multiselect('Courses', options: self::COURSES, disabled: $disabled), $keystrokes . self::KEY_ENTER);

    $this->assertSame($expected, $r['result']);
    $this->assertSame(['o  Courses', '|', ...$expected_rows, '|'], $this->lastActiveFrame($r['output']));
  }

  public static function dataProviderMultiselect(): \Iterator {
    yield 'opens on the first enabled option' => [['starter' => 'Sold out'], self::KEY_SPACE, ['main'], ['|   -  Starter (Sold out)', '|> [x] Main', '|  [ ] Dessert']];
    yield 'focus skips it' => [
      ['main' => 'Sold out'],
      self::KEY_SPACE . self::KEY_DOWN . self::KEY_SPACE,
      ['starter', 'dessert'],
      ['|  [x] Starter', '|   -  Main (Sold out)', '|> [x] Dessert'],
    ];
  }

  /**
   * Tests that the window shows the disabled options beside the focused one.
   *
   * @param list<string> $disabled
   *   The keys of the disabled options.
   * @param string $keystrokes
   *   Keystrokes fed before the final Enter.
   * @param string $expected
   *   The answer.
   * @param list<string> $expected_rows
   *   The rows of the window in the last active frame.
   */
  #[DataProvider('dataProviderWindow')]
  #[Group('module:select')]
  public function testWindow(array $disabled, string $keystrokes, string $expected, array $expected_rows): void {
    $r = $this->promptyRun(static fn(): mixed => Prompty::select('Menu', options: self::MENU, disabled: array_fill_keys($disabled, 'Sold out'), scroll: 3), $keystrokes . self::KEY_ENTER);

    $this->assertSame($expected, $r['result']);
    $this->assertSame(['o  Menu', '|', ...$expected_rows, '|'], $this->lastActiveFrame($r['output']));
  }

  public static function dataProviderWindow(): \Iterator {
    $top = ['|', '|   -  Pear Tart (Sold out)', '|> (*) Apple Crumble', '|  ( ) Onion Soup', '|  v 5 more'];

    yield 'opens with the first one in view' => [['tart'], '', 'crumble', $top];
    yield 'scrolls back to the first one' => [['tart'], str_repeat(self::KEY_DOWN, 4) . str_repeat(self::KEY_UP, 4), 'crumble', $top];
    yield 'scrolls to the last one' => [['loaf'], self::KEY_UP, 'compote', ['|  ^ 5 more', '|  ( ) Barley Salad', '|> (*) Plum Compote', '|   -  Walnut Loaf (Sold out)', '|']];
    yield 'opens at the top when they do not fit' => [
      ['crumble', 'soup', 'stew', 'omelette'],
      '',
      'tart',
      ['|', '|> (*) Pear Tart', '|   -  Apple Crumble (Sold out)', '|   -  Onion Soup (Sold out)', '|  v 5 more'],
    ];
    yield 'home stops at the first enabled one' => [['tart'], self::KEY_UP . self::KEY_HOME, 'crumble', $top];
    yield 'page up stops at the first enabled one' => [['tart'], self::KEY_DOWN . self::KEY_PAGE_UP, 'crumble', $top];
    yield 'end stops at the last enabled one' => [['loaf'], self::KEY_END, 'compote', ['|  ^ 5 more', '|  ( ) Barley Salad', '|> (*) Plum Compote', '|   -  Walnut Loaf (Sold out)', '|']];
    yield 'page down stops at the last enabled one' => [
      ['loaf'],
      str_repeat(self::KEY_PAGE_DOWN, 3),
      'compote',
      ['|  ^ 5 more', '|  ( ) Barley Salad', '|> (*) Plum Compote', '|   -  Walnut Loaf (Sold out)', '|'],
    ];
    yield 'page down goes on past a disabled one' => [
      ['stew'],
      self::KEY_PAGE_DOWN,
      'omelette',
      ['|  ^ 2 more', '|  ( ) Onion Soup', '|   -  Lentil Stew (Sold out)', '|> (*) Herb Omelette', '|  v 3 more'],
    ];
    yield 'page up goes on past a disabled one' => [
      ['omelette'],
      self::KEY_END . self::KEY_PAGE_UP,
      'stew',
      ['|  ^ 3 more', '|> (*) Lentil Stew', '|   -  Herb Omelette (Sold out)', '|  ( ) Barley Salad', '|  v 2 more'],
    ];
    yield 'keeps focus in view past more than fit' => [
      ['crumble', 'soup', 'stew', 'omelette'],
      self::KEY_DOWN,
      'salad',
      ['|  ^ 3 more', '|   -  Lentil Stew (Sold out)', '|   -  Herb Omelette (Sold out)', '|> (*) Barley Salad', '|  v 2 more'],
    ];
  }

  #[DataProvider('dataProviderDisplayModes')]
  #[Group('module:multiselect')]
  #[Group('module:select')]
  public function testDisplayModes(string $widget, bool $unicode, bool $ansi, string $expected): void {
    $raw = '';
    $this->installKeystrokes(self::KEY_ENTER, FALSE);
    Prompty::configure(unicode: $unicode, ansi: $ansi, output: function (string $chunk) use (&$raw): void {
      $raw .= $chunk;
    });

    self::askStep([], $widget, 'Course', options: self::COURSES, disabled: ['dessert' => 'Oven off']);

    $this->assertStringContainsString($expected, $raw);
  }

  public static function dataProviderDisplayModes(): \Iterator {
    foreach (['select', 'multiselect'] as $widget) {
      yield $widget . ', unicode and ansi' => [$widget, TRUE, TRUE, "\e[2m⊘\e[0m \e[2mDessert (Oven off)\e[0m"];
      yield $widget . ', unicode' => [$widget, TRUE, FALSE, '⊘ Dessert (Oven off)'];
      yield $widget . ', ascii and ansi' => [$widget, FALSE, TRUE, "\e[2m - \e[0m \e[2mDessert (Oven off)\e[0m"];
      yield $widget . ', ascii' => [$widget, FALSE, FALSE, ' -  Dessert (Oven off)'];
    }
  }

  /**
   * Tests that a disabled option is not an answer, and bad maps are rejected.
   *
   * @param string $widget
   *   The widget.
   * @param array<string, mixed> $arguments
   *   Its arguments after the label and the options.
   * @param string|null $environment
   *   The value the environment holds for the step.
   * @param string $message
   *   The expected exception message.
   */
  #[DataProvider('dataProviderRejects')]
  #[Group('module:multiselect')]
  #[Group('module:select')]
  public function testRejects(string $widget, array $arguments, ?string $environment, string $message): void {
    $this->assertWidgetRejects(static fn(): mixed => self::askStep(['discovered' => $environment], $widget, 'Course', ...['options' => self::COURSES] + $arguments), $message);
  }

  public static function dataProviderRejects(): \Iterator {
    $disabled = ['dessert' => 'Oven off'];
    $all = array_fill_keys(array_keys(self::COURSES), 'Sold out');
    $rejected = ' value "dessert" for "Course" is disabled (Oven off). Available options: starter, main.';
    $unknown = 'Disabled value "pudding" for "Course" is not a valid option. Available options: starter, main, dessert.';
    $none_enabled = 'Every option for "Course" is disabled. Provide at least one enabled option.';

    yield 'select default' => ['select', ['disabled' => $disabled, 'default' => 'dessert'], NULL, 'Default' . $rejected];
    yield 'select discovered' => ['select', ['disabled' => $disabled, 'discovered' => 'dessert'], NULL, 'Discovered' . $rejected];
    yield 'select environment' => ['select', ['disabled' => $disabled], 'dessert', 'Discovered' . $rejected];
    yield 'select blank reason' => ['select', ['disabled' => ['dessert' => '']], 'dessert', 'Discovered value "dessert" for "Course" is disabled. Available options: starter, main.'];
    yield 'select unknown value lists the enabled options' => ['select', ['disabled' => $disabled], 'pudding', 'Discovered value "pudding" for "Course" is not a valid option. Available options: starter, main.'];
    yield 'select unknown disabled key' => ['select', ['disabled' => $disabled + ['pudding' => 'Gone']], NULL, $unknown];
    yield 'select all disabled' => ['select', ['disabled' => $all], NULL, $none_enabled];
    yield 'select all disabled with a discovered value' => ['select', ['disabled' => $all], 'main', $none_enabled];
    yield 'multiselect default' => ['multiselect', ['disabled' => $disabled, 'default' => ['main', 'dessert']], NULL, 'Default' . $rejected];
    yield 'multiselect discovered' => ['multiselect', ['disabled' => $disabled, 'discovered' => ['main', 'dessert']], NULL, 'Discovered' . $rejected];
    yield 'multiselect environment' => ['multiselect', ['disabled' => $disabled], 'main,dessert', 'Discovered' . $rejected];
    yield 'multiselect unknown disabled key' => ['multiselect', ['disabled' => ['pudding' => 'Gone']], NULL, $unknown];
    yield 'multiselect all disabled' => ['multiselect', ['disabled' => $all], NULL, $none_enabled];
  }

  #[Group('module:select')]
  public function testNonInteractiveTakesTheFirstEnabledOption(): void {
    $r = $this->promptyRun(static fn(): mixed => Prompty::select('Course', options: self::COURSES, disabled: ['starter' => 'Sold out']), '', ['interactive' => FALSE]);

    $this->assertSame('main', $r['result']);
  }

  #[Group('module:select')]
  #[Group('module:flow')]
  public function testFlowRejectsEnvironmentValueDisabledByAnEarlierAnswer(): void {
    $this->createAndSetInstance(['unicode' => FALSE]);
    $this->setEnvVars(['first' => 'main', 'second' => 'dessert']);

    $this->captureOutputThrows(\InvalidArgumentException::class, 'Discovered value "dessert" for "Next" is disabled (After the main). Available options: starter, main.', static fn(): mixed => Prompty::flow()
      ->select('first', 'First', options: self::COURSES)
      ->select('second', 'Next', options: self::COURSES, disabled: static fn(array $r): array => $r['first'] === 'main' ? ['dessert' => 'After the main'] : [])
      ->run(unicode: FALSE));
  }

}
