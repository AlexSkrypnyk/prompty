<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty\Tests\Unit\Prompty;

use AlexSkrypnyk\Prompty\Prompty;
use AlexSkrypnyk\Prompty\PromptyControl;
use AlexSkrypnyk\Prompty\PromptyFlow;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversClassesThatExtendClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the grouped options of select and multiselect.
 */
#[CoversClass(Prompty::class)]
#[CoversClass(PromptyControl::class)]
#[CoversClass(PromptyFlow::class)]
#[CoversClassesThatExtendClass(PromptyControl::class)]
#[Group('unit')]
#[Group('module:base')]
final class PromptyWidgetGroupsTest extends PromptyTestCase {

  protected const array DISHES = [
    'Mains' => ['stew' => 'Lentil Stew', 'omelette' => 'Herb Omelette'],
    'Desserts' => ['tart' => 'Pear Tart', 'compote' => 'Plum Compote'],
  ];

  /**
   * Options outside a group before, between and after groups.
   */
  protected const array MIXED = [
    'soup' => 'Onion Soup',
    'Mains' => ['stew' => 'Lentil Stew', 'omelette' => 'Herb Omelette'],
    'loaf' => 'Walnut Loaf',
    'Desserts' => ['tart' => 'Pear Tart', 'compote' => 'Plum Compote'],
  ];

  protected const array TABLES = ['Window' => ['4' => 'Table 4'], 'Corner' => ['7' => 'Table 7', '12' => 'Table 12']];

  /**
   * Split captured output into the frames the widget drew before its answer.
   *
   * @param string $output
   *   ANSI-stripped widget output.
   *
   * @return non-empty-list<list<string>>
   *   The lines of each frame, in the order drawn.
   */
  protected function activeFrames(string $output): array {
    $frames = array_map(static fn(string $frame): array => explode("\n", rtrim($frame, "\n")), explode("\r", $output));
    array_pop($frames);
    $this->assertNotEmpty($frames);

    return $frames;
  }

  /**
   * Tests the answer and the rows of the last active frame.
   *
   * @param string $widget
   *   The widget.
   * @param array<string, mixed> $arguments
   *   Its arguments after the label.
   * @param string $keystrokes
   *   Keystrokes fed before the final Enter.
   * @param string|list<string> $expected
   *   The answer.
   * @param list<string> $expected_rows
   *   The rows between the label and the closing row.
   */
  #[DataProvider('dataProviderFrame')]
  #[Group('module:multiselect')]
  #[Group('module:select')]
  public function testFrame(string $widget, array $arguments, string $keystrokes, string|array $expected, array $expected_rows): void {
    $r = $this->promptyRun(static fn(): mixed => self::askStep([], $widget, 'Dish', ...$arguments + ['options' => self::DISHES]), $keystrokes . self::KEY_ENTER);
    $frames = $this->activeFrames($r['output']);

    $this->assertSame($expected, $r['result']);
    $this->assertSame(['o  Dish', '|', ...$expected_rows, '|'], $frames[count($frames) - 1]);
  }

  public static function dataProviderFrame(): \Iterator {
    $down = self::KEY_DOWN;
    $last = ['|  Mains', '|  ( ) Lentil Stew', '|  ( ) Herb Omelette', '|  Desserts', '|  ( ) Pear Tart', '|> (*) Plum Compote'];
    $first = ['|  Mains', '|> (*) Lentil Stew', '|  ( ) Herb Omelette', '|  Desserts', '|  ( ) Pear Tart', '|  ( ) Plum Compote'];

    yield 'opens on the first option' => ['select', [], '', 'stew', $first];
    yield 'down skips a heading' => ['select', [], $down . $down, 'tart', ['|  Mains', '|  ( ) Lentil Stew', '|  ( ) Herb Omelette', '|  Desserts', '|> (*) Pear Tart', '|  ( ) Plum Compote']];
    yield 'up skips a heading' => ['select', [], $down . $down . self::KEY_UP, 'omelette', ['|  Mains', '|  ( ) Lentil Stew', '|> (*) Herb Omelette', '|  Desserts', '|  ( ) Pear Tart', '|  ( ) Plum Compote']];
    yield 'up wraps past the first heading' => ['select', [], self::KEY_UP, 'compote', $last];
    yield 'down wraps to below the first heading' => ['select', [], self::KEY_UP . $down, 'stew', $first];
    yield 'end' => ['select', [], self::KEY_END, 'compote', $last];
    yield 'home' => ['select', [], self::KEY_END . self::KEY_HOME, 'stew', $first];
    yield 'default' => ['select', ['default' => 'compote'], '', 'compote', $last];
    yield 'hint' => [
      'select',
      ['default' => 'compote', 'hints' => ['compote' => 'Served cold.']],
      '',
      'compote',
      [...$last, '|    --> Served cold.'],
    ];
    yield 'disabled option below a heading' => [
      'select',
      ['disabled' => ['tart' => 'Sold out']],
      $down . $down,
      'compote',
      ['|  Mains', '|  ( ) Lentil Stew', '|  ( ) Herb Omelette', '|  Desserts', '|   -  Pear Tart (Sold out)', '|> (*) Plum Compote'],
    ];
    yield 'mixed options' => [
      'select',
      ['options' => self::MIXED],
      '',
      'soup',
      ['|> (*) Onion Soup', '|  Mains', '|  ( ) Lentil Stew', '|  ( ) Herb Omelette', '|', '|  ( ) Walnut Loaf', '|  Desserts', '|  ( ) Pear Tart', '|  ( ) Plum Compote'],
    ];
    yield 'numeric keys' => ['select', ['options' => self::TABLES, 'default' => '7'], '', '7', ['|  Window', '|  ( ) Table 4', '|  Corner', '|> (*) Table 7', '|  ( ) Table 12']];
    yield 'numeric heading' => ['select', ['options' => ['4' => ['tart' => 'Pear Tart']]], '', 'tart', ['|  4', '|> (*) Pear Tart']];
    yield 'heading equal to an option key' => ['select', ['options' => ['tart' => ['tart' => 'Pear Tart']]], '', 'tart', ['|  tart', '|> (*) Pear Tart']];
    yield 'control characters in a heading' => ['select', ['options' => ["Sweet\n\e[31mthings\e[0m\x07" => ['tart' => 'Pear Tart']]], '', 'tart', ['|  Sweet things', '|> (*) Pear Tart']];

    yield 'headings that print the same' => [
      'select',
      ['options' => ['Mains' => ['stew' => 'Lentil Stew'], "\e[31mMains\e[0m" => ['tart' => 'Onion Tart']]],
      '',
      'stew',
      ['|  Mains', '|> (*) Lentil Stew', '|  Mains', '|  ( ) Onion Tart'],
    ];

    yield 'multiselect in option order' => [
      'multiselect',
      ['default' => ['tart']],
      self::KEY_SPACE,
      ['stew', 'tart'],
      ['|  Mains', '|> [x] Lentil Stew', '|  [ ] Herb Omelette', '|  Desserts', '|  [x] Pear Tart', '|  [ ] Plum Compote'],
    ];
    yield 'multiselect in default order' => [
      'multiselect',
      ['default' => ['tart', 'stew'], 'order' => 'default'],
      '',
      ['tart', 'stew'],
      ['|  Mains', '|> [x] Lentil Stew', '|  [ ] Herb Omelette', '|  Desserts', '|  [x] Pear Tart', '|  [ ] Plum Compote'],
    ];
    yield 'multiselect in selection order' => [
      'multiselect',
      ['order' => 'selection'],
      self::KEY_UP . self::KEY_SPACE . $down . self::KEY_SPACE,
      ['compote', 'stew'],
      ['|  Mains', '|> [x] Lentil Stew', '|  [ ] Herb Omelette', '|  Desserts', '|  [ ] Pear Tart', '|  [x] Plum Compote'],
    ];
    yield 'multiselect checks every option' => [
      'multiselect',
      [],
      "\x01",
      ['stew', 'omelette', 'tart', 'compote'],
      ['|  Mains', '|> [x] Lentil Stew', '|  [x] Herb Omelette', '|  Desserts', '|  [x] Pear Tart', '|  [x] Plum Compote'],
    ];

    yield 'window at the top' => ['select', ['scroll' => 2], '', 'stew', ['|', '|  Mains', '|> (*) Lentil Stew', '|  ( ) Herb Omelette', '|', '|  v 2 more']];
    yield 'window across 2 groups' => ['select', ['scroll' => 2], $down . $down, 'tart', ['|  ^ 1 more', '|  Mains', '|  ( ) Herb Omelette', '|  Desserts', '|> (*) Pear Tart', '|  v 1 more']];
    yield 'window at the bottom' => ['select', ['scroll' => 2], self::KEY_END, 'compote', ['|  ^ 2 more', '|  Desserts', '|  ( ) Pear Tart', '|> (*) Plum Compote', '|', '|']];
    yield 'page down counts options' => ['select', ['scroll' => 2], self::KEY_PAGE_DOWN, 'tart', ['|  ^ 1 more', '|  Mains', '|  ( ) Herb Omelette', '|  Desserts', '|> (*) Pear Tart', '|  v 1 more']];
    yield 'page up counts options' => ['select', ['scroll' => 2, 'default' => 'compote'], self::KEY_PAGE_UP, 'omelette', ['|  ^ 1 more', '|  Mains', '|> (*) Herb Omelette', '|  Desserts', '|  ( ) Pear Tart', '|  v 1 more']];
    yield 'mixed window' => [
      'select',
      ['options' => self::MIXED, 'scroll' => 3, 'default' => 'tart'],
      '',
      'tart',
      ['|  ^ 2 more', '|  Mains', '|  ( ) Herb Omelette', '|', '|  ( ) Walnut Loaf', '|  Desserts', '|> (*) Pear Tart', '|  v 1 more'],
    ];
    yield 'mixed window starting outside a group' => [
      'select',
      ['options' => self::MIXED, 'scroll' => 3],
      self::KEY_END,
      'compote',
      ['|  ^ 3 more', '|  ( ) Walnut Loaf', '|  Desserts', '|  ( ) Pear Tart', '|> (*) Plum Compote', '|', '|', '|'],
    ];
    yield 'scroll equal to the option count' => ['select', ['scroll' => 4], '', 'stew', $first];
    yield 'multiselect window opens on the first checked option' => [
      'multiselect',
      ['scroll' => 2, 'default' => ['tart']],
      '',
      ['tart'],
      ['|  ^ 1 more', '|  Mains', '|  [ ] Herb Omelette', '|  Desserts', '|> [x] Pear Tart', '|  v 1 more'],
    ];
  }

  /**
   * Tests that every frame of a scrolled list has the same height.
   *
   * @param string $widget
   *   The widget.
   * @param array<int|string, string|array<int|string, string>> $options
   *   The options.
   * @param int $scroll
   *   The scroll size.
   * @param int $expected
   *   The rows of each frame.
   * @param int $width
   *   The columns of the terminal.
   */
  #[DataProvider('dataProviderWindowKeepsItsHeight')]
  #[Group('module:multiselect')]
  #[Group('module:select')]
  public function testWindowKeepsItsHeight(string $widget, array $options, int $scroll, int $expected, int $width = 80): void {
    $keys = str_repeat(self::KEY_DOWN, 8) . str_repeat(self::KEY_UP, 8) . self::KEY_END . self::KEY_PAGE_UP . self::KEY_HOME . self::KEY_PAGE_DOWN . self::KEY_ENTER;
    $r = $this->promptyRun(static fn(): mixed => self::askStep([], $widget, 'Dish', options: $options, scroll: $scroll), $keys, ['width' => $width]);

    $this->assertSame([$expected], array_values(array_unique(array_map(count(...), $this->activeFrames($r['output'])))));
  }

  public static function dataProviderWindowKeepsItsHeight(): \Iterator {
    // The label, 2 blank rows and the 2 counts add 5 rows to the options and
    // the headings.
    foreach (['select', 'multiselect'] as $widget) {
      yield $widget . ', 1 option at a time' => [$widget, self::DISHES, 1, 5 + 1 + 1];
      yield $widget . ', 2 options at a time' => [$widget, self::DISHES, 2, 5 + 2 + 2];
      yield $widget . ', mixed options' => [$widget, self::MIXED, 3, 5 + 3 + 3];
      yield $widget . ', flat options' => [$widget, ['stew' => 'Lentil Stew', 'tart' => 'Pear Tart', 'loaf' => 'Walnut Loaf'], 2, 5 + 2];
      yield $widget . ', a heading that wraps' => [$widget, ['Served after the mains' => ['tart' => 'Tart', 'compote' => 'Compote'], 'Cold' => ['soup' => 'Soup', 'loaf' => 'Loaf']], 1, 5 + 1 + 2, 20];
    }
  }

  /**
   * Tests a value that answers without input.
   */
  #[DataProvider('dataProviderDiscovered')]
  #[Group('module:multiselect')]
  #[Group('module:select')]
  public function testDiscovered(string $widget, array $arguments, ?string $environment, mixed $expected, string $expected_output): void {
    $r = $this->promptyRun(static fn(): mixed => self::askStep(['discovered' => $environment], $widget, 'Dish', ...['options' => self::DISHES] + $arguments), '');

    $this->assertSame($expected, $r['result']);
    $this->assertSame("+  Dish\n|  " . $expected_output . "\n|\n", $r['output']);
  }

  public static function dataProviderDiscovered(): \Iterator {
    yield 'select argument' => ['select', ['discovered' => 'tart'], NULL, 'tart', 'Pear Tart'];
    yield 'select environment' => ['select', [], 'tart', 'tart', 'Pear Tart'];
    yield 'multiselect argument' => ['multiselect', ['discovered' => ['tart', 'stew']], NULL, ['stew', 'tart'], 'Lentil Stew, Pear Tart'];
    yield 'multiselect environment' => ['multiselect', ['order' => 'selection'], 'tart,stew', ['tart', 'stew'], 'Pear Tart, Lentil Stew'];
  }

  #[DataProvider('dataProviderRejects')]
  #[Group('module:multiselect')]
  #[Group('module:select')]
  public function testRejects(string $widget, array $arguments, string $message): void {
    $this->assertWidgetRejects(static fn(): mixed => self::askStep([], $widget, 'Dish', ...$arguments + ['options' => self::DISHES]), $message);
  }

  public static function dataProviderRejects(): \Iterator {
    $twice = 'Option "tart" for "Dish" is declared twice. Use each option key only once, also across groups.';
    $empty = 'Group "Mains" for "Dish" has no options. Provide at least one option in each group.';
    $unknown = ' value "Mains" for "Dish" is not a valid option. Available options: stew, omelette, tart, compote.';

    foreach (['select', 'multiselect'] as $widget) {
      yield $widget . ', key in 2 groups' => [$widget, ['options' => ['Mains' => ['tart' => 'Onion Tart'], 'Desserts' => ['tart' => 'Pear Tart']]], $twice];
      yield $widget . ', key in a group and after it' => [$widget, ['options' => ['Desserts' => ['tart' => 'Pear Tart'], 'tart' => 'Pear Tart']], $twice];
      yield $widget . ', key in a group and before it' => [$widget, ['options' => ['tart' => 'Pear Tart', 'Desserts' => ['tart' => 'Pear Tart']]], $twice];
      yield $widget . ', numeric key in 2 groups' => [$widget, ['options' => ['Mains' => ['Lentil Stew'], 'Desserts' => ['Pear Tart']]], str_replace('tart', '0', $twice)];
      yield $widget . ', empty group' => [$widget, ['options' => ['Mains' => []] + self::DISHES], $empty];
      yield $widget . ', empty group with a discovered value' => [$widget, ['options' => ['tart' => 'Pear Tart', 'Mains' => []], 'discovered' => 'tart'], $empty];
      yield $widget . ', control characters in an empty group' => [$widget, ['options' => ["Ma\x07ins" => []]], $empty];
      yield $widget . ', discovered heading' => [$widget, ['discovered' => 'Mains'], 'Discovered' . $unknown];
      yield $widget . ', disabled heading' => [$widget, ['disabled' => ['Mains' => 'Sold out']], 'Disabled' . $unknown];
    }

    yield 'select, default heading' => ['select', ['default' => 'Mains'], 'Default' . $unknown];
    yield 'multiselect, default heading' => ['multiselect', ['default' => ['Mains']], 'Default' . $unknown];
    yield 'multiselect, minimum above the option count' => ['multiselect', ['min' => 5], 'Minimum 5 for "Dish" is above the number of enabled options, 4.'];
  }

  #[Group('module:flow')]
  #[Group('module:multiselect')]
  #[Group('module:select')]
  public function testFlow(): void {
    $r = $this->promptyRun(static fn(): mixed => Prompty::flow()
      ->select('dish', 'Dish', options: self::DISHES)
      ->children()
        ->multiselect('next', 'Next', options: static fn(array $r): array => ['After ' . (is_string($r['dish']) ? $r['dish'] : '') => ['tart' => 'Pear Tart'], 'loaf' => 'Walnut Loaf'])
      ->end()
      ->run(), self::KEY_DOWN . self::KEY_ENTER . self::KEY_DOWN . self::KEY_SPACE . self::KEY_ENTER);

    $this->assertSame(['dish' => 'omelette', 'next' => ['loaf']], $r['result']);
    $this->assertStringContainsString("|       After omelette\n|     > [ ] Pear Tart\n|     \n|       [ ] Walnut Loaf\n", $r['output']);
  }

  #[Group('module:select')]
  public function testLongHeadingWraps(): void {
    $r = $this->promptyRun(static fn(): mixed => Prompty::select('Dish', options: ['Served after the mains' => ['tart' => 'Pear Tart']]), self::KEY_ENTER, ['width' => 20]);

    $this->assertStringContainsString("|\n|  Served after the\n|  mains\n|> (*) Pear Tart\n", $r['output']);
  }

  #[DataProvider('dataProviderDisplayModes')]
  #[Group('module:select')]
  public function testDisplayModes(bool $unicode, bool $ansi, string $expected): void {
    $raw = '';
    $this->installKeystrokes(self::KEY_ENTER, FALSE);
    Prompty::configure(unicode: $unicode, ansi: $ansi, output: function (string $chunk) use (&$raw): void {
      $raw .= $chunk;
    });

    Prompty::select('Dish', options: self::DISHES);

    $this->assertStringContainsString($expected, $raw);
  }

  public static function dataProviderDisplayModes(): \Iterator {
    yield 'unicode and ansi' => [TRUE, TRUE, "\e[90m│\e[0m  \e[1mMains\e[0m"];
    yield 'unicode' => [TRUE, FALSE, '│  Mains'];
    yield 'ascii and ansi' => [FALSE, TRUE, "\e[90m|\e[0m  \e[1mMains\e[0m"];
    yield 'ascii' => [FALSE, FALSE, '|  Mains'];
  }

}
