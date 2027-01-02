<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty\Tests\Unit\Prompty;

use AlexSkrypnyk\Prompty\Prompty;
use AlexSkrypnyk\Prompty\PromptyControl;
use AlexSkrypnyk\Prompty\PromptyInputBuffer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversClassesThatExtendClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the filter of select and multiselect.
 *
 * Each redraw starts with a carriage return once the cursor sequences are
 * stripped, so the output splits into the frames the widget drew. Most tests
 * assert on the last active frame, the one drawn just before the answer.
 */
#[CoversClass(Prompty::class)]
#[CoversClass(PromptyControl::class)]
#[CoversClass(PromptyInputBuffer::class)]
#[CoversClassesThatExtendClass(PromptyControl::class)]
#[Group('unit')]
#[Group('module:select')]
final class PromptyWidgetFilterTest extends PromptyTestCase {

  protected const string PASTE_START = "\033[200~";

  protected const string PASTE_END = "\033[201~";

  protected const array MENU = [
    'tart' => 'Pear Tart',
    'crumble' => 'Apple Crumble',
    'soup' => 'Onion Soup',
    'stew' => 'Lentil Stew',
    'tartlet' => 'Onion Tartlet',
    'salad' => 'Barley Salad',
    'compote' => 'Plum Compote',
    'loaf' => 'Walnut Loaf',
  ];

  protected const array GROUPS = [
    'Mains' => ['stew' => 'Lentil Stew', 'omelette' => 'Herb Omelette'],
    'Desserts' => ['tart' => 'Pear Tart', 'compote' => 'Plum Compote'],
    'loaf' => 'Walnut Loaf',
  ];

  /**
   * Run a list widget with a filter and injected keystrokes.
   *
   * @param string $widget
   *   The name of the widget method.
   * @param string $keystrokes
   *   Raw keystroke bytes to feed.
   * @param array<string, mixed> $args
   *   Further named arguments for the widget.
   * @param array<string, mixed> $config
   *   Prompty configuration overrides.
   *
   * @return array{result: mixed, output: string}
   *   The widget return value and captured output.
   */
  protected function runFilter(string $widget, string $keystrokes, array $args = [], array $config = []): array {
    return $this->promptyRun(fn(): mixed => self::askStep([], $widget, 'Dish', ...$args + ['options' => self::MENU, 'filter' => TRUE]), $keystrokes, $config);
  }

  /**
   * Return the lines of a frame, counted from the last one drawn.
   *
   * @param string $output
   *   ANSI-stripped widget output.
   * @param int $from_end
   *   Use 1 for the last frame, or 2 for the last one before the answer.
   *
   * @return list<string>
   *   The lines of the frame.
   */
  protected function frame(string $output, int $from_end = 2): array {
    $frames = explode("\r", $output);
    $this->assertGreaterThanOrEqual($from_end, count($frames));

    return explode("\n", rtrim($frames[count($frames) - $from_end], "\n"));
  }

  /**
   * Tests that a text too long for a pattern raises no warning.
   */
  public function testLongTextRaisesNoWarning(): void {
    $label = str_repeat('Pear tart ', 7000);
    set_error_handler(static function (int $severity, string $message): never {
      throw new \ErrorException($message, 0, $severity);
    });

    try {
      $this->createAndSetInstance();
      $control = self::createControl([], 'select', 'Dish', options: ['tart' => 'Pear Tart'], filter: TRUE);
      $matches = $this->callProtected($control, 'matching', ['Plum compote', $label . 'and cream'], strtoupper($label));
    }
    finally {
      restore_error_handler();
    }

    $this->assertSame([1 => $label . 'and cream'], $matches);
  }

  #[DataProvider('dataProviderSelectAnswer')]
  public function testSelectAnswer(string $keystrokes, array $args, string $expected): void {
    $r = $this->runFilter('select', $keystrokes . self::KEY_ENTER, $args);

    $this->assertSame($expected, $r['result']);
  }

  public static function dataProviderSelectAnswer(): \Iterator {
    yield 'nothing typed' => ['', [], 'tart'];
    yield 'nothing typed with a default' => ['', ['default' => 'stew'], 'stew'];
    yield 'timeout answers with the default' => [self::KEY_TIMEOUT, ['default' => 'stew', 'timeout' => 2], 'stew'];
    yield 'typing stops the timeout' => ['onion', ['default' => 'stew', 'timeout' => 2], 'soup'];
    yield 'first match' => ['onion', [], 'soup'];
    yield 'second match' => ['onion' . self::KEY_DOWN, [], 'tartlet'];
    yield 'up from the first match wraps to the last' => ['onion' . self::KEY_UP, [], 'tartlet'];
    yield 'down from the last match wraps to the first' => ['onion' . self::KEY_DOWN . self::KEY_DOWN, [], 'soup'];
    yield 'arrow on the only match' => ['plum' . self::KEY_DOWN, [], 'compote'];
    yield 'space is typed' => ['onion t', [], 'tartlet'];
    yield 'case is ignored' => ['PLUM', [], 'compote'];
    yield 'focused option keeps focus while it matches' => ['ta', ['default' => 'tartlet'], 'tartlet'];
    yield 'default gets the focus back when the filter is cleared' => ['pl' . self::KEY_BACKSPACE . self::KEY_BACKSPACE, ['default' => 'stew'], 'stew'];
    yield 'option moved to keeps focus when the filter is cleared' => ['onion' . self::KEY_DOWN . self::KEY_CTRL_W, [], 'tartlet'];
    yield 'focus returns after nothing matched' => ['zz' . self::KEY_BACKSPACE . self::KEY_BACKSPACE, ['default' => 'compote'], 'compote'];
    yield 'enter does nothing while nothing matches' => ['zz' . self::KEY_ENTER . self::KEY_BACKSPACE . self::KEY_BACKSPACE, [], 'tart'];
    yield 'arrows do nothing while nothing matches' => ['zz' . self::KEY_DOWN . self::KEY_UP . self::KEY_BACKSPACE . self::KEY_BACKSPACE, [], 'tart'];
    yield 'left arrow moves the text cursor' => ['lum' . self::KEY_LEFT . self::KEY_LEFT . self::KEY_LEFT . 'p', [], 'compote'];
    yield 'right arrow moves the text cursor' => ['plm' . self::KEY_LEFT . self::KEY_LEFT . self::KEY_RIGHT . 'u', [], 'compote'];
    yield 'page down moves by the visible matches' => ['l' . self::KEY_PAGE_DOWN, ['scroll' => 2], 'tartlet'];
    yield 'page down stops at the last match' => ['onion' . self::KEY_PAGE_DOWN . self::KEY_PAGE_DOWN, [], 'tartlet'];
    yield 'page up skips a disabled match' => ['onion' . self::KEY_DOWN . self::KEY_PAGE_UP, ['disabled' => ['soup' => 'Sold out']], 'tartlet'];
    yield 'page keys do nothing while nothing matches' => ['zz' . self::KEY_PAGE_DOWN . self::KEY_PAGE_UP . self::KEY_CTRL_W, [], 'tart'];
    yield 'home and end move the text cursor' => ['lu' . self::KEY_HOME . 'p' . self::KEY_END . 'm', [], 'compote'];
    yield 'paste filters and never submits' => [self::PASTE_START . "Onion\nT\n" . self::PASTE_END, [], 'tartlet'];
    yield 'paste goes in at the cursor' => ['pm' . self::KEY_LEFT . self::PASTE_START . 'lu' . self::PASTE_END, [], 'compote'];
    yield 'paste of only a newline keeps the focus' => [self::KEY_DOWN . self::PASTE_START . "\n" . self::PASTE_END, [], 'crumble'];
    yield 'tab types nothing' => ['plum' . self::KEY_TAB, [], 'compote'];
    yield 'pattern characters are literal' => ['.', ['options' => ['tart' => 'Pear Tart', 'soup' => 'Soup No. 2']], 'soup'];
    yield 'focus skips a disabled first match' => ['onion', ['disabled' => ['soup' => 'Sold out']], 'tartlet'];
    yield 'arrows skip a disabled match' => ['l' . self::KEY_DOWN, ['disabled' => ['stew' => 'Sold out']], 'tartlet'];
    yield 'enter does nothing while only disabled options match' => ['soup' . self::KEY_ENTER . self::KEY_DOWN . self::KEY_CTRL_W, ['disabled' => ['soup' => 'Sold out']], 'tart'];
    yield 'numeric keys, 1 disabled' => ['1', ['options' => ['10' => 'Table 10', '11' => 'Table 11'], 'disabled' => ['10' => 'Reserved']], '11'];
    yield 'numeric keys' => ['12', ['options' => ['4' => 'Table 4', '7' => 'Table 7', '12' => 'Table 12']], '12'];
    yield 'key is not matched' => ['stew', ['options' => ['stew' => 'Lentil Pot', 'tart' => 'Pear Stew']], 'tart'];
    yield 'non-ascii case is folded' => ['BRÛ', ['options' => ['tart' => 'Pear Tart', 'brulee' => 'Crème Brûlée']], 'brulee'];
    yield 'label that is not utf8 matches byte by byte' => ['COMP', ['options' => ['tart' => 'Pear Tart', 'compote' => "Plum \xFF Compote"]], 'compote'];
    yield 'label is matched as printable text' => ['m c', ['options' => ['tart' => 'Pear Tart', 'compote' => "Plum\t\033[31mCompote"]], 'compote'];
  }

  #[DataProvider('dataProviderSelectFrame')]
  public function testSelectFrame(string $keystrokes, array $args, array $config, array $expected): void {
    $r = $this->runFilter('select', $keystrokes . self::KEY_ESCAPE, $args, $config);

    $this->assertNull($r['result']);
    $this->assertSame($expected, $this->frame($r['output']));
  }

  public static function dataProviderSelectFrame(): \Iterator {
    yield 'matches only' => ['tar', [], [], ['o  Dish', '|', '|  tar█', '|> (*) Pear Tart', '|  ( ) Onion Tartlet', '|']];
    yield 'window before typing' => [
      '',
      ['scroll' => 2],
      [],
      ['o  Dish', '|', '|  █', '|', '|> (*) Pear Tart', '|  ( ) Apple Crumble', '|  v 6 more', '|'],
    ];
    yield 'window counts the matches' => [
      'l' . self::KEY_DOWN . self::KEY_DOWN,
      ['scroll' => 2],
      [],
      ['o  Dish', '|', '|  l█', '|  ^ 1 more', '|  ( ) Lentil Stew', '|> (*) Onion Tartlet', '|  v 3 more', '|'],
    ];
    yield 'matches within the size draw no counts' => ['tar', ['scroll' => 2], [], ['o  Dish', '|', '|  tar█', '|> (*) Pear Tart', '|  ( ) Onion Tartlet', '|']];
    yield 'window leaves no blank rows after the list shrinks' => [
      'l',
      ['scroll' => 3, 'default' => 'loaf'],
      [],
      ['o  Dish', '|', '|  l█', '|  ^ 3 more', '|  ( ) Barley Salad', '|  ( ) Plum Compote', '|> (*) Walnut Loaf', '|', '|'],
    ];
    yield 'nothing matches' => ['zz', ['scroll' => 2], [], ['o  Dish', '|', '|  zz█', '|  No matches.', '|']];
    yield 'disabled match keeps its reason' => [
      'onion',
      ['disabled' => ['tart' => 'Oven off', 'soup' => 'Sold out']],
      [],
      ['o  Dish', '|', '|  onion█', '|   -  Onion Soup (Sold out)', '|> (*) Onion Tartlet', '|'],
    ];
    yield 'only disabled options match' => [
      'onion',
      ['disabled' => ['soup' => 'Sold out', 'tartlet' => 'Oven off'], 'scroll' => 1],
      [],
      ['o  Dish', '|', '|  onion█', '|', '|   -  Onion Soup (Sold out)', '|  v 1 more', '|'],
    ];
    yield 'reason is not matched' => ['sold', ['disabled' => ['soup' => 'Sold out']], [], ['o  Dish', '|', '|  sold█', '|  No matches.', '|']];
    yield 'enter while nothing matches' => ['zz' . self::KEY_ENTER, [], [], ['o  Dish', '|', '|  zz█', '|  No matches.', '|']];
    yield 'custom label' => ['zz', [], ['labels' => ['no_matches' => 'Not on the menu.']], ['o  Dish', '|', '|  zz█', '|  Not on the menu.', '|']];
    yield 'hint follows its option' => [
      'tartl',
      ['hints' => ['tart' => 'Best warm.', 'tartlet' => 'Baked to order.']],
      [],
      ['o  Dish', '|', '|  tartl█', '|> (*) Onion Tartlet', '|    --> Baked to order.', '|'],
    ];
    yield 'legend' => ['plum', [], ['legend' => TRUE], ['o  Dish', '|', '|  plum█', '|> (*) Plum Compote', '|', '|  type to filter - up/down move - enter confirm', '|']];
    yield 'pasted control characters are not drawn' => ["pl\x00um", [], [], ['o  Dish', '|', '|  plum█', '|> (*) Plum Compote', '|']];
    yield 'unicode' => ['plum', [], ['unicode' => TRUE], ['◇  Dish', '│', '│  plum█', '│❯ ● Plum Compote', '│']];
    yield 'heading of a group with a match' => ['plum', ['options' => self::GROUPS], [], ['o  Dish', '|', '|  plum█', '|  Desserts', '|> (*) Plum Compote', '|']];
    yield 'matches in 2 groups' => [
      'om',
      ['options' => self::GROUPS],
      [],
      ['o  Dish', '|', '|  om█', '|  Mains', '|> (*) Herb Omelette', '|  Desserts', '|  ( ) Plum Compote', '|'],
    ];
    yield 'match outside a group' => ['wal', ['options' => self::GROUPS], [], ['o  Dish', '|', '|  wal█', '|> (*) Walnut Loaf', '|']];
    yield 'heading is not matched' => ['mains', ['options' => self::GROUPS], [], ['o  Dish', '|', '|  mains█', '|  No matches.', '|']];
    yield 'window of grouped matches' => [
      'l',
      ['options' => self::GROUPS, 'scroll' => 1],
      [],
      ['o  Dish', '|', '|  l█', '|', '|  Mains', '|> (*) Lentil Stew', '|  v 3 more', '|'],
    ];
    yield 'window of grouped matches keeps its height' => [
      'l' . self::KEY_UP,
      ['options' => self::GROUPS, 'scroll' => 1],
      [],
      ['o  Dish', '|', '|  l█', '|  ^ 3 more', '|> (*) Walnut Loaf', '|', '|', '|'],
    ];
  }

  #[DataProvider('dataProviderSelectCancelled')]
  public function testSelectCancelled(string $keystrokes, array $expected): void {
    $r = $this->runFilter('select', $keystrokes . self::KEY_ESCAPE);

    $this->assertNull($r['result']);
    $this->assertSame($expected, $this->frame($r['output'], 1));
  }

  public static function dataProviderSelectCancelled(): \Iterator {
    yield 'on a match' => ['plum', ['o  Dish', '|  Plum Compote (cancelled)', '|']];
    yield 'while nothing matches' => ['zz', ['o  Dish', '|  (cancelled)', '|']];
  }

  public function testNoFilterByDefault(): void {
    $r = $this->runFilter('select', 'plum' . self::KEY_ENTER, ['filter' => FALSE]);

    $this->assertSame('tart', $r['result']);
    $this->assertSame('|> (*) Pear Tart', $this->frame($r['output'])[2]);
  }

  #[DataProvider('dataProviderSelectError')]
  public function testSelectError(string $keystrokes, bool $expected): void {
    $r = $this->runFilter('select', self::KEY_ENTER . $keystrokes . self::KEY_ESCAPE, ['validate' => static fn(string $answer): string => 'Sold out.']);

    $this->assertSame($expected, in_array('|  ! Sold out.', $this->frame($r['output']), TRUE));
  }

  public static function dataProviderSelectError(): \Iterator {
    yield 'stays while the same option has focus' => ['pear', TRUE];
    yield 'clears when the filter moves the focus' => ['plum', FALSE];
    yield 'stays when a paste keeps the focus' => [self::PASTE_START . 'pear' . self::PASTE_END, TRUE];
    yield 'clears when a paste moves the focus' => [self::PASTE_START . 'plum' . self::PASTE_END, FALSE];
    yield 'clears when nothing matches' => ['zz', FALSE];
  }

  /**
   * Tests the answer of a filtered multiselect.
   *
   * @param string $keystrokes
   *   Keystrokes fed before the final Enter.
   * @param array<string, mixed> $args
   *   Further named arguments for the widget.
   * @param list<string> $expected
   *   The selected option keys.
   */
  #[DataProvider('dataProviderMultiselectAnswer')]
  #[Group('module:multiselect')]
  public function testMultiselectAnswer(string $keystrokes, array $args, array $expected): void {
    $r = $this->runFilter('multiselect', $keystrokes . self::KEY_ENTER, $args);

    $this->assertSame($expected, $r['result']);
  }

  public static function dataProviderMultiselectAnswer(): \Iterator {
    yield 'nothing typed' => ['', [], []];
    yield 'space toggles the first match' => ['plum' . self::KEY_SPACE, [], ['compote']];
    yield 'space toggles the focused match' => ['onion' . self::KEY_DOWN . self::KEY_SPACE, [], ['tartlet']];
    yield 'space twice unchecks' => ['plum' . self::KEY_SPACE . self::KEY_SPACE, [], []];
    yield 'hidden options stay checked' => ['plum' . self::KEY_SPACE . self::KEY_CTRL_W . 'pear' . self::KEY_SPACE, [], ['tart', 'compote']];
    yield 'hidden default is answered' => ['plum', ['default' => ['stew']], ['stew']];
    yield 'selection order follows the checks across filters' => [
      'plum' . self::KEY_SPACE . self::KEY_CTRL_W . 'pear' . self::KEY_SPACE,
      ['order' => 'selection'],
      ['compote', 'tart'],
    ];
    yield 'toggled option keeps focus when the filter is cleared' => ['plum' . self::KEY_SPACE . self::KEY_CTRL_W . self::KEY_DOWN . self::KEY_SPACE, [], ['compote', 'loaf']];
    yield 'pasted space filters and toggles nothing' => [self::PASTE_START . 'onion t' . self::PASTE_END . self::KEY_SPACE, [], ['tartlet']];
    yield 'ctrl-a checks the matches only' => ['onion' . self::KEY_CTRL_A, ['default' => ['stew']], ['soup', 'stew', 'tartlet']];
    yield 'ctrl-a clears the matches only' => ['onion' . self::KEY_CTRL_A . self::KEY_CTRL_A, ['default' => ['stew']], ['stew']];
    yield 'ctrl-a checks the matches of every group' => ['om' . self::KEY_CTRL_A, ['options' => self::GROUPS], ['omelette', 'compote']];
    yield 'ctrl-a skips a disabled match' => ['onion' . self::KEY_CTRL_A, ['disabled' => ['soup' => 'Sold out']], ['tartlet']];
    yield 'ctrl-r inverts the matches only' => ['onion' . self::KEY_CTRL_R, ['default' => ['tart', 'soup']], ['tart', 'tartlet']];
    yield 'bulk keys do nothing while nothing matches' => ['zz' . self::KEY_CTRL_A . self::KEY_CTRL_R . self::KEY_CTRL_W, ['default' => ['stew']], ['stew']];
    yield 'space does nothing while nothing matches' => ['zz' . self::KEY_SPACE . self::KEY_CTRL_W, [], []];
    yield 'space does nothing while only disabled options match' => ['soup' . self::KEY_SPACE . self::KEY_ENTER . self::KEY_CTRL_W, ['disabled' => ['soup' => 'Sold out']], []];
    yield 'enter does nothing while nothing matches' => ['zz' . self::KEY_ENTER . self::KEY_CTRL_W . self::KEY_SPACE, [], ['tart']];
    yield 'space counts hidden options toward the maximum' => ['onion' . self::KEY_SPACE, ['default' => ['stew'], 'max' => 1], ['stew']];
    yield 'ctrl-a counts hidden options toward the maximum' => ['onion' . self::KEY_CTRL_A, ['default' => ['stew'], 'max' => 2], ['stew']];
    yield 'ctrl-a checks the matches that fit the maximum' => ['onion' . self::KEY_CTRL_A, ['default' => ['stew'], 'max' => 3], ['soup', 'stew', 'tartlet']];
    yield 'hidden options count toward the minimum' => ['onion' . self::KEY_SPACE, ['default' => ['stew'], 'min' => 2], ['soup', 'stew']];
  }

  #[DataProvider('dataProviderMultiselectFrame')]
  #[Group('module:multiselect')]
  public function testMultiselectFrame(string $keystrokes, array $args, array $config, array $expected): void {
    $r = $this->runFilter('multiselect', $keystrokes . self::KEY_ESCAPE, $args, $config);

    $this->assertNull($r['result']);
    $this->assertSame($expected, $this->frame($r['output']));
  }

  public static function dataProviderMultiselectFrame(): \Iterator {
    yield 'checks follow their options' => [
      'onion',
      ['default' => ['tart', 'tartlet']],
      [],
      ['o  Dish', '|', '|  onion█', '|> [ ] Onion Soup', '|  [x] Onion Tartlet', '|'],
    ];
    yield 'window counts the matches' => [
      'l',
      ['scroll' => 2],
      [],
      ['o  Dish', '|', '|  l█', '|', '|> [ ] Apple Crumble', '|  [ ] Lentil Stew', '|  v 4 more', '|'],
    ];
    yield 'nothing matches' => ['zz', ['default' => ['tart']], [], ['o  Dish', '|', '|  zz█', '|  No matches.', '|']];
    yield 'limits while nothing matches' => ['zz', ['max' => 1], [], ['o  Dish', '|', '|  zz█', '|  No matches.', '|', '|  Choose at most 1.', '|']];
    yield 'maximum reached by a hidden option' => [
      'onion' . self::KEY_SPACE,
      ['default' => ['stew'], 'max' => 1],
      [],
      ['o  Dish', '|', '|  onion█', '|> [ ] Onion Soup', '|  [ ] Onion Tartlet', '|', '|  Choose at most 1.', '|  ! Choose at most 1.', '|'],
    ];
    yield 'legend' => [
      'plum',
      [],
      ['legend' => TRUE],
      ['o  Dish', '|', '|  plum█', '|> [ ] Plum Compote', '|', '|  type to filter - up/down move - space toggle - ctrl+a all - ctrl+r invert -', '|  enter confirm', '|'],
    ];
  }

  #[Group('module:multiselect')]
  public function testRequiredErrorStaysWhileFiltering(): void {
    $r = $this->runFilter('multiselect', self::KEY_ENTER . 'plum' . self::KEY_ESCAPE, ['required' => TRUE]);

    $this->assertSame(['o  Dish', '|', '|  plum█', '|> [ ] Plum Compote', '|  ! Required.', '|'], $this->frame($r['output']));
  }

  #[DataProvider('dataProviderAnswerWithoutInput')]
  #[Group('module:multiselect')]
  public function testAnswerWithoutInput(string $widget, array $args, array $config, mixed $expected, string $expected_line): void {
    $r = $this->runFilter($widget, '', $args, $config);

    $this->assertSame($expected, $r['result']);
    $this->assertSame("+  Dish\n|  " . $expected_line . "\n|\n", $r['output']);
  }

  public static function dataProviderAnswerWithoutInput(): \Iterator {
    yield 'select discovered' => ['select', ['discovered' => 'stew'], [], 'stew', 'Lentil Stew'];
    yield 'select default' => ['select', ['default' => 'soup'], ['interactive' => FALSE], 'soup', 'Onion Soup'];
    yield 'multiselect discovered' => ['multiselect', ['discovered' => 'stew,tart'], [], ['tart', 'stew'], 'Pear Tart, Lentil Stew'];
    yield 'multiselect default' => ['multiselect', ['default' => ['soup']], ['interactive' => FALSE], ['soup'], 'Onion Soup'];
  }

  #[Group('module:multiselect')]
  #[Group('module:flow')]
  public function testInFlow(): void {
    $r = $this->promptyRun(fn(): mixed => Prompty::flow()
      ->select('dish', 'Dish', options: self::MENU, filter: TRUE)
      ->multiselect('extras', 'Extras', options: self::MENU, filter: static fn(array $results): bool => $results['dish'] === 'compote')
      ->run(), 'plum' . self::KEY_ENTER . 'walnut' . self::KEY_SPACE . self::KEY_ENTER);

    $this->assertSame(['dish' => 'compote', 'extras' => ['loaf']], $r['result']);
  }

  #[Group('module:flow')]
  public function testStepBackKeepsTheAnswerAndClearsTheFilter(): void {
    $r = $this->promptyRun(fn(): mixed => Prompty::flow()
      ->select('dish', 'Dish', options: self::MENU, filter: TRUE)
      ->select('dessert', 'Dessert', options: self::MENU, filter: TRUE)
      ->run(), 'plum' . self::KEY_ENTER . self::KEY_CTRL_U . self::KEY_ENTER . 'pear' . self::KEY_ENTER);

    $this->assertSame(['dish' => 'compote', 'dessert' => 'tart'], $r['result']);
    $this->assertStringContainsString("|  █\n|  ( ) Pear Tart\n", $r['output']);
  }

}
