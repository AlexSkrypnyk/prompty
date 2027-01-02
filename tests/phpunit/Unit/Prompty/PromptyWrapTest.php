<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty\Tests\Unit\Prompty;

use AlexSkrypnyk\Prompty\Prompty;
use AlexSkrypnyk\Prompty\PromptyBanner;
use AlexSkrypnyk\Prompty\PromptyControl;
use AlexSkrypnyk\Prompty\PromptyInputBuffer;
use AlexSkrypnyk\Prompty\PromptyLayout;
use AlexSkrypnyk\Prompty\PromptyNote;
use AlexSkrypnyk\Prompty\PromptyOutput;
use AlexSkrypnyk\Prompty\PromptyTerminal;
use AlexSkrypnyk\Prompty\PromptyText;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversClassesThatExtendClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests for wrapping rendered lines to the terminal width.
 */
#[CoversClass(Prompty::class)]
#[CoversClass(PromptyBanner::class)]
#[CoversClass(PromptyControl::class)]
#[CoversClass(PromptyInputBuffer::class)]
#[CoversClass(PromptyLayout::class)]
#[CoversClass(PromptyNote::class)]
#[CoversClass(PromptyOutput::class)]
#[CoversClass(PromptyTerminal::class)]
#[CoversClass(PromptyText::class)]
#[CoversClassesThatExtendClass(PromptyControl::class)]
#[Group('unit')]
#[Group('module:base')]
final class PromptyWrapTest extends PromptyTestCase {

  /**
   * Context of a nested widget with a following sibling.
   */
  protected const array STEP_NESTED = ['depth' => 1, 'open' => [1 => TRUE]];

  /**
   * Values setRawEnv() replaced, FALSE for a variable that was not set.
   *
   * @var array<string, string|false>
   */
  protected array $rawEnv = [];

  #[DataProvider('dataProviderDisplayWidth')]
  public function testDisplayWidth(string $text, int $expected): void {
    $p = $this->createInstance();

    $this->assertSame($expected, $this->promptyRuntime($p)->text->displayWidth($text));
  }

  public static function dataProviderDisplayWidth(): \Iterator {
    yield 'empty' => ['', 0];
    yield 'ascii' => ['Plum compote', 12];
    yield 'color sequences' => ["\033[2;3mPlum\033[0m", 4];
    yield 'cursor sequence' => ["\033[?25lPlum", 4];
    yield 'colon parameters' => ["\033[4:3mPlum\033[0m", 4];
    yield 'tree symbols' => ['│◆◇❯●○◼◻↳▲↑↓', 12];
    yield 'wide characters' => ['日本', 4];
    yield 'hangul' => ['한', 2];
    yield 'fullwidth' => ['Ａ', 2];
    yield 'emoji' => ['🍐', 2];
    yield 'emoji with variation selector' => ["\u{2764}\u{FE0F}", 2];
    yield 'flag' => ["\u{1F1FA}\u{1F1E6}", 2];
    yield 'adjacent pictographs' => ['◼◻◼', 3];
    yield 'zero-width joiner sequence' => ["\u{1F469}\u{200D}\u{1F373}", 2];
    yield 'skin tone' => ["\u{1F44D}\u{1F3FD}", 2];
    yield 'two flags' => ["\u{1F1FA}\u{1F1E6}\u{1F1FA}\u{1F1E6}", 4];
    yield 'combining mark' => ["e\u{0301}", 1];
    yield 'leading combining mark' => ["\u{0301}e", 1];
    yield 'zero-width space' => ["\u{200B}", 0];
    yield 'spacing mark' => ["\u{0915}\u{093F}", 2];
    yield '2 spacing marks' => ["\u{0D15}\u{0D46}\u{0D3E}", 3];
    yield 'leading spacing mark' => ["\u{093F}", 1];
    yield 'letters with a joiner' => ["\u{0915}\u{094D}\u{200D}\u{0937}", 2];
    yield 'emoji with a joiner and a letter' => ["\u{1F469}\u{200D}a", 3];
    yield 'letter with a joiner and an emoji' => ["a\u{200D}\u{1F373}", 3];
    yield 'narrow emoji with a joiner' => ["\u{2764}\u{FE0F}\u{200D}\u{1F525}", 2];
    yield 'joined emoji with skin tones' => ["\u{1F469}\u{1F3FD}\u{200D}\u{1F91D}\u{200D}\u{1F469}\u{1F3FB}", 2];
    yield 'longest emoji sequence' => ["\u{1F469}\u{1F3FD}\u{200D}\u{2764}\u{FE0F}\u{200D}\u{1F48B}\u{200D}\u{1F468}\u{1F3FD}", 2];
    yield 'letter and a skin tone' => ["a\u{1F3FD}", 3];
    yield 'space and a skin tone' => [" \u{1F3FD}", 3];
    yield 'color sequence inside a flag' => ["\u{1F1FA}\033[2m\u{1F1E6}", 2];
    yield 'invalid utf-8' => ["Plum\xff", 5];
    yield 'multibyte character next to invalid utf-8' => ["Cr\u{E8}me\xff", 6];
    yield 'marks after invalid utf-8' => ["\xff\u{093F}\u{093F}", 3];
    yield 'soft hyphens' => ["Plum\u{AD}\u{AD}", 6];
    yield 'arabic number sign' => ["\u{600}", 1];
    yield 'tangut' => ["\u{17000}\u{18800}", 4];
    yield 'kana supplement' => ["\u{1B000}", 2];
  }

  /**
   * Tests wrapping plain content after a gutter.
   *
   * @param int $width
   *   The terminal width.
   * @param string $gutter
   *   The prefix of the first row.
   * @param string $content
   *   The text to wrap.
   * @param string $continuation
   *   The prefix of every further row.
   * @param list<string> $expected
   *   The expected rows.
   */
  #[DataProvider('dataProviderWrap')]
  public function testWrap(int $width, string $gutter, string $content, string $continuation, array $expected): void {
    $p = $this->createInstance(['ansi' => FALSE, 'width' => $width]);

    $this->assertSame($expected, $this->promptyRuntime($p)->text->wrap($gutter, $content, $continuation));
  }

  public static function dataProviderWrap(): \Iterator {
    yield 'fits' => [20, '|  ', 'Plum compote', '|  ', ['|  Plum compote']];

    yield 'fits exactly' => [15, '|  ', 'Plum compote', '|  ', ['|  Plum compote']];

    yield 'empty content' => [10, '|  ', '', '|  ', ['|  ']];

    yield 'breaks at a space' => [16, '|  ', 'Plum compote with cream', '|  ', ['|  Plum compote', '|  with cream']];

    yield 'breaks across several rows' => [12, '|  ', 'Bring the bread first, then the olives', '|  ', ['|  Bring the', '|  bread', '|  first,', '|  then the', '|  olives']];

    yield 'continuation differs from gutter' => [14, 'o  ', 'Plum compote with cream', '|  ', ['o  Plum', '|  compote', '|  with cream']];

    yield 'keeps spaces inside a row' => [20, '|  ', 'Plum  compote and cream', '|  ', ['|  Plum  compote and', '|  cream']];

    yield 'drops several spaces at a break' => [16, '|  ', 'Plum compote    with cream', '|  ', ['|  Plum compote', '|  with cream']];

    yield 'keeps leading spaces' => [10, '|  ', '  Plum tart', '|  ', ['|    Plum', '|  tart']];

    yield 'keeps trailing spaces that fit' => [20, '|  ', 'Plum compote and ', '|  ', ['|  Plum compote and ']];

    yield 'keeps trailing spaces that fit after a break' => [13, '|  ', 'Plum compote  ', '|  ', ['|  Plum', '|  compote  ']];

    yield 'drops trailing spaces that do not fit' => [10, '|  ', 'Plum tart    ', '|  ', ['|  Plum', '|  tart']];

    yield 'long word breaks at the width' => [8, '|  ', 'Sourdoughbread', '|  ', ['|  Sourd', '|  oughb', '|  read']];

    yield 'long word starts a new row' => [10, '|  ', 'Hot sourdoughbread', '|  ', ['|  Hot', '|  sourdou', '|  ghbread']];

    yield 'wide characters' => [9, '|  ', '日本 日本語', '|  ', ['|  日本', '|  日本語']];

    yield 'wide characters in a long word' => [8, '|  ', '日本語日本', '|  ', ['|  日本', '|  語日', '|  本']];

    yield 'flags break whole' => [6, '|  ', "\u{1F1FA}\u{1F1E6}\u{1F1FA}\u{1F1E6}", '|  ', ['|  ' . "\u{1F1FA}\u{1F1E6}", '|  ' . "\u{1F1FA}\u{1F1E6}"]];

    yield 'combining marks break with their letter' => [6, '|  ', "e\u{0301}e\u{0301}e\u{0301}e\u{0301}", '|  ', ['|  ' . "e\u{0301}e\u{0301}e\u{0301}", '|  ' . "e\u{0301}"]];

    yield 'spacing marks break with their letter' => [7, '|  ', "\u{0915}\u{093F}\u{0915}\u{093F}\u{0915}\u{093F}", '|  ', ['|  ' . "\u{0915}\u{093F}\u{0915}\u{093F}", '|  ' . "\u{0915}\u{093F}"]];

    yield 'spacing mark that does not fit takes its letter along' => [6, '|  ', "a\u{0915}\u{093F}\u{0915}\u{093F}", '|  ', ['|  ' . "a\u{0915}\u{093F}", '|  ' . "\u{0915}\u{093F}"]];

    yield 'letters with a joiner break apart' => [4, '|  ', "\u{0915}\u{094D}\u{200D}\u{0937}", '|  ', ['|  ' . "\u{0915}\u{094D}\u{200D}", '|  ' . "\u{0937}"]];

    yield 'color sequence inside a flag' => [6, '|  ', "\u{1F1FA}\033[2m\u{1F1E6}\u{1F1FA}\u{1F1E6}", '|  ', ['|  ' . "\u{1F1FA}\033[2m\u{1F1E6}", '|  ' . "\033[2m\u{1F1FA}\u{1F1E6}"]];

    yield 'color sequence inside joined emoji' => [6, '|  ', "\u{1F469}\u{200D}\033[2m\u{1F373}\u{1F350}", '|  ', ['|  ' . "\u{1F469}\u{200D}\033[2m\u{1F373}", '|  ' . "\033[2m\u{1F350}"]];

    yield 'color sequence before a spacing mark' => [6, '|  ', "a\u{0915}\033[2m\u{093F}\u{0915}\u{093F}", '|  ', ['|  ' . "a\u{0915}\033[2m\u{093F}", '|  ' . "\033[2m\u{0915}\u{093F}"]];

    yield 'color sequence before a variation selector' => [6, '|  ', "\u{2764}\033[2m\u{FE0F}ab", '|  ', ['|  ' . "\u{2764}\033[2m\u{FE0F}a", '|  ' . "\033[2mb"]];

    yield 'space that carries a mark is not a break' => [8, '|  ', "Plum \u{0301}tart", '|  ', ['|  ' . "Plum \u{0301}", '|  tart']];

    yield 'cluster wider than the row stays whole' => [4, '|  ', "\u{1F1FA}\033[2m\u{1F1E6}a", '|  ', ['|  ' . "\u{1F1FA}\033[2m\u{1F1E6}", '|  ' . "\033[2ma"]];

    yield 'multibyte character next to invalid utf-8 stays whole' => [6, '', "\xFFabcd\u{201B}2J", '', ["\xFFabcd\u{201B}", '2J']];

    yield 'soft hyphens take columns' => [6, '|  ', "\u{AD}\u{AD}\u{AD}ab", '|  ', ['|  ' . "\u{AD}\u{AD}\u{AD}", '|  ab']];

    yield 'gutter fills the width' => [3, '|  ', 'Plum compote', '|  ', ['|  Plum compote']];

    yield 'continuation fills the width' => [8, '|', 'Plum compote', '|       ', ['|Plum compote']];
  }

  /**
   * Tests that each further row repeats a limited part of the open styles.
   */
  public function testWrapLimitsOpenStyles(): void {
    $printer = $this->promptyRuntime($this->createInstance(['ansi' => TRUE, 'width' => 40]))->text;
    $styles = implode('', array_map(static fn(int $color): string => "\033[38;5;" . $color . 'm', range(0, 4999)));

    $rows = $printer->wrapWithin('', $styles . str_repeat('a', 1000), '', 10, 10);

    $this->assertCount(100, $rows);
    $this->assertLessThan(1200, strlen($rows[1]));
    $this->assertStringEndsWith("\033[38;5;4999maaaaaaaaaa\033[0m", $rows[1]);
  }

  /**
   * Tests that characters that keep joining wrap at the width, and in time.
   *
   * @param string $first
   *   The first character.
   * @param string $joined
   *   The text that joins it, which is repeated.
   */
  #[DataProvider('dataProviderWrapLongCluster')]
  public function testWrapLongCluster(string $first, string $joined): void {
    $printer = $this->promptyRuntime($this->createInstance(['width' => 40]))->text;
    $text = $first . str_repeat($joined, 20000);
    $start = hrtime(TRUE);
    $width = $printer->displayWidth($text);
    $rows = $printer->wrapWithin('', $text, '', 10, 10);

    $this->assertLessThan(3, (hrtime(TRUE) - $start) / 1e9);
    $this->assertSame($text, implode('', $rows));
    $this->assertSame($width, array_sum(array_map($printer->displayWidth(...), $rows)));

    foreach (array_unique($rows) as $row) {
      $this->assertLessThanOrEqual(10, $printer->displayWidth($row));
    }
  }

  public static function dataProviderWrapLongCluster(): \Iterator {
    yield 'spacing marks' => ["\u{0915}", "\u{093F}"];
    yield 'spacing marks after a wide character' => ["\u{65E5}", "\u{093F}"];
    yield 'combining marks' => ['e', "\u{0301}"];
    yield 'joined emoji' => ["\u{1F469}", "\u{200D}\u{1F373}"];
    yield 'joined narrow emoji' => ["\u{2764}", "\u{200D}\u{2764}"];
    yield 'skin tones' => ["\u{1F44D}", "\u{1F3FD}"];
    yield 'joiners' => ['a', "\u{200D}"];
  }

  /**
   * Tests that wrapping counts the columns that displayWidth() measures.
   *
   * @param string $text
   *   The text to wrap.
   */
  #[DataProvider('dataProviderWrapAgreesWithDisplayWidth')]
  public function testWrapAgreesWithDisplayWidth(string $text): void {
    $printer = $this->promptyRuntime($this->createInstance(['width' => 40]))->text;
    $styled = implode("\033[2m", mb_str_split($text));

    foreach ([$text, $styled] as $content) {
      $runs = $this->callProtected($printer, 'wrapRuns', $content);
      $this->assertIsArray($runs);
      $this->assertSame($printer->displayWidth($text), array_sum(array_column($runs, 'width')));
      $this->assertSame($printer->displayWidth($text), $printer->displayWidth($content));

      for ($columns = 3; $columns < 12; $columns++) {
        foreach ($printer->wrapWithin('', $content, '', $columns, $columns) as $row) {
          $this->assertLessThanOrEqual($columns, $printer->displayWidth($row));
        }
      }
    }
  }

  public static function dataProviderWrapAgreesWithDisplayWidth(): \Iterator {
    yield 'latin' => ["Cre\u{0300}me bru\u{0302}le\u{0301}e"];

    yield 'devanagari' => ["\u{0939}\u{093F}\u{0928}\u{094D}\u{0926}\u{0940} \u{0915}\u{094D}\u{200D}\u{0937}"];

    yield 'malayalam' => ["\u{0D15}\u{0D4A}\u{0D1A}\u{0D4D}\u{0D1A}\u{0D3F} \u{0D2E}\u{0D40}\u{0D7B}"];

    yield 'arabic with a joiner' => ["\u{0647}\u{200D} \u{0644}\u{0628}\u{0646}"];

    yield 'japanese' => ['日本語のお茶'];

    yield 'emoji' => ["\u{1F469}\u{200D}\u{1F373} \u{1F44D}\u{1F3FD} \u{2764}\u{FE0F}\u{200D}\u{1F525} 1\u{FE0F}\u{20E3}"];

    yield 'flags' => ["\u{1F1FA}\u{1F1E6}\u{1F1EB}\u{1F1F7}\u{1F1E6} \u{1F3F4}\u{200D}\u{2620}\u{FE0F}"];

    yield 'marks without a letter' => ["\u{093F} \u{0301} \u{FE0F} \u{200D} \u{1F3FD}"];
  }

  /**
   * Tests wrapping content whose further rows keep its leading spaces.
   *
   * @param int $width
   *   The terminal width.
   * @param string $content
   *   The text to wrap.
   * @param list<string> $expected
   *   The expected rows.
   */
  #[DataProvider('dataProviderWrapIndented')]
  public function testWrapIndented(int $width, string $content, array $expected): void {
    $p = $this->createInstance(['ansi' => FALSE, 'width' => $width]);

    $this->assertSame($expected, $this->promptyRuntime($p)->text->wrapIndented('|  ', $content, '|  '));
  }

  public static function dataProviderWrapIndented(): \Iterator {
    yield 'fits' => [20, '  Plum tart', ['|    Plum tart']];

    yield 'empty content' => [10, '', ['|  ']];

    yield 'no leading spaces' => [16, 'Plum compote with cream', ['|  Plum compote', '|  with cream']];

    yield 'keeps leading spaces' => [14, '  Plum compote with cream', ['|    Plum', '|    compote', '|    with', '|    cream']];

    yield 'keeps deeper leading spaces' => [16, '    1. Plum tart with cream', ['|      1. Plum', '|      tart with', '|      cream']];

    yield 'drops leading spaces that leave no room' => [6, '   Plum tart', ['|     ', '|  Plu', '|  m', '|  tar', '|  t']];

    yield 'drops leading spaces that leave no room for a wide character' => [8, '    日本', ['|      ', '|  日本']];

    yield 'drops leading spaces that leave no room for a spacing mark' => [8, "    \u{0915}\u{093F}\u{0915}\u{093F}", ['|      ', "|  \u{0915}\u{093F}\u{0915}\u{093F}"]];

    yield 'keeps leading spaces that leave room for a wide character' => [9, '    日本', ['|      ', '|      日', '|      本']];
  }

  public function testWrapIndentedMeasuresSpacesInsideStyle(): void {
    $p = $this->createInstance(['ansi' => TRUE, 'width' => 12]);

    $lines = $this->promptyRuntime($p)->text->wrapIndented('| ', "\033[2m  one two three\033[0m", '| ');

    $this->assertSame(["| \033[2m  one two\033[0m", "|   \033[2mthree\033[0m"], $lines);
  }

  /**
   * Tests each text body keeps a wrapped line's leading spaces.
   *
   * @param \Closure $render
   *   Receives the test and the instance, and returns the rows.
   * @param list<string> $expected
   *   The expected rows.
   */
  #[DataProvider('dataProviderTextBodiesKeepLeadingSpaces')]
  #[Group('module:flow')]
  #[Group('module:tasks')]
  public function testTextBodiesKeepLeadingSpaces(\Closure $render, array $expected): void {
    $p = $this->createInstance(['ansi' => FALSE, 'width' => 24]);

    $this->assertSame($expected, $render($this, $p));
  }

  public static function dataProviderTextBodiesKeepLeadingSpaces(): \Iterator {
    $text = "Dishes:\n  1. Plum compote with cream";

    yield 'single-line note' => [static fn(self $test, Prompty $p): array => $test->promptyRuntime($p)->note->lines('  Plum compote with cream', 'info'), ['*    Plum compote with', '|    cream', '|']];

    yield 'label' => [static fn(self $test, Prompty $p): array => $test->promptyRuntime($p)->layout->label('  Plum compote with cream', 'active', 'cyan'), ['o    Plum compote with', '|    cream']];

    yield 'note' => [static fn(self $test, Prompty $p): array => $test->promptyRuntime($p)->note->lines($text, 'info'), ['*  Dishes:', '|    1. Plum compote', '|    with cream', '|']];

    yield 'nested note' => [static fn(self $test, Prompty $p): array => $test->promptyRuntime($p)->note->lines($text, 'info', 1, [1 => TRUE]), ['|  *  Dishes:', '|  |    1. Plum compote', '|  |    with cream', '|  |  ']];

    yield 'description' => [static fn(self $test, Prompty $p): array => $test->promptyRuntime($p)->layout->description($text), ['|  Dishes:', '|    1. Plum compote', '|    with cream', '|']];

    yield 'help' => [static fn(self $test, Prompty $p): array => $test->promptyRuntime($p)->layout->help($text), ['|', '|  Dishes:', '|    1. Plum compote', '|    with cream']];

    yield 'hint' => [static fn(self $test, Prompty $p): array => $test->promptyRuntime($p)->layout->hint($text), ['|    --> Dishes:', '|        1. Plum compote', '|        with cream']];

    yield 'section description' => [static fn(self $test, Prompty $p): array => $test->callProtectedLines($test->flowTree($p), 'sectionLines', 'Order', $text, FALSE), ['#  Order', '|  Dishes:', '|    1. Plum compote', '|    with cream', '|']];

    yield 'task line' => [static fn(self $test, Prompty $p): array => $test->callProtectedLines($test->createTask($p), 'renderLine', '  1. Plum compote with cream'), ['|      1. Plum compote', '|      with cream']];

    yield 'task hint' => [static fn(self $test, Prompty $p): array => $test->callProtectedLines($test->createTask($p), 'renderResult', TRUE, $text, [], 'Done'), ['|  Dishes:', '|    1. Plum compote', '|    with cream', '|  + Done', '|']];
  }

  public function testWrapReopensStyleAfterTheContinuation(): void {
    $p = $this->createInstance(['ansi' => TRUE, 'width' => 10]);

    $lines = $this->promptyRuntime($p)->text->wrap('| ', "\033[2mone two three\033[0m", '| ');

    $this->assertSame(["| \033[2mone two\033[0m", "| \033[2mthree\033[0m"], $lines);
  }

  public function testWrapClosesEveryStyleAtBreak(): void {
    $p = $this->createInstance(['ansi' => TRUE, 'width' => 10]);

    $lines = $this->promptyRuntime($p)->text->wrap('| ', "\033[2mone\033[0m \033[31mtwo three\033[0m", "\033[90m|\033[0m ");

    $this->assertSame(["| \033[2mone\033[0m \033[31mtwo\033[0m", "\033[90m|\033[0m \033[31mthree\033[0m"], $lines);
  }

  public function testDescriptionKeepsInlineStylingAcrossBreak(): void {
    $p = $this->createInstance(['ansi' => TRUE, 'width' => 20]);
    $gutter = "\033[90m|\033[0m  ";

    $lines = $this->promptyRuntime($p)->layout->description("Pear \033[1mtart\033[22m with cream and almonds");

    $this->assertSame([
      $gutter . "\033[2;3mPear \033[1mtart\033[22m\033[2;3m with\033[0m",
      $gutter . "\033[2;3m\033[1m\033[22m\033[2;3mcream and almonds\033[0m",
      "\033[90m|\033[0m",
    ], $lines);
  }

  #[Group('module:flow')]
  public function testSectionWraps(): void {
    $p = $this->createInstance(['ansi' => FALSE, 'width' => 30]);

    $lines = $this->callProtectedLines($this->flowTree($p), 'sectionLines', 'Kitchen order for table 12 at the window', 'Read out at the pass with the order.', TRUE);

    $this->assertSame(['', '#  Kitchen order for table 12', '|  at the window', '|  Read out at the pass with', '|  the order.', '|'], $lines);
  }

  public function testWrapSplitsTextThatIsNotUtf8ByByte(): void {
    $p = $this->createInstance(['ansi' => FALSE, 'width' => 8]);

    $lines = $this->promptyRuntime($p)->text->wrap('|  ', "Plum\xff compote", '|  ');

    $this->assertSame(["|  Plum\xff", '|  compo', '|  te'], $lines);
  }

  public function testColumnsUsesConfiguredWidth(): void {
    $this->setRawEnv('COLUMNS', '100');
    $p = $this->createInstance(['width' => 42]);

    $this->assertSame(42, $this->promptyRuntime($p)->terminal->columns());
  }

  #[DataProvider('dataProviderColumnsReadsEnvironment')]
  public function testColumnsReadsEnvironment(string $value, int $expected): void {
    $this->setRawEnv('COLUMNS', $value);
    $p = $this->createInstance(['width' => 0]);

    $this->assertSame($expected, $this->promptyRuntime($p)->terminal->columns());
  }

  public static function dataProviderColumnsReadsEnvironment(): \Iterator {
    yield 'number' => ['120', 120];
    yield 'padded number' => [' 64 ', 64];
  }

  #[DataProvider('dataProviderColumnsIgnoresInvalidEnvironment')]
  public function testColumnsIgnoresInvalidEnvironment(string $value): void {
    $this->setRawEnv('COLUMNS', NULL);
    $fallback = $this->promptyRuntime($this->createInstance(['width' => 0]))->terminal->columns();

    $this->setRawEnv('COLUMNS', $value);
    $columns = $this->promptyRuntime($this->createInstance(['width' => 0]))->terminal->columns();

    $this->assertGreaterThan(0, $fallback);
    $this->assertSame($fallback, $columns);
  }

  public static function dataProviderColumnsIgnoresInvalidEnvironment(): \Iterator {
    yield 'empty' => [''];
    yield 'zero' => ['0'];
    yield 'negative' => ['-80'];
    yield 'text' => ['wide'];
    yield 'fraction' => ['33.5'];
  }

  public function testColumnsAreKeptWithinRefreshWindow(): void {
    $this->setRawEnv('COLUMNS', '50');
    $p = $this->createInstance(['width' => 0]);
    $this->configureInstance($p, output: static fn(string $chunk): null => NULL);

    $this->assertSame(50, $this->promptyRuntime($p)->terminal->columns());

    $this->setRawEnv('COLUMNS', '70');
    $this->assertSame(50, $this->promptyRuntime($p)->terminal->columns());

    $this->promptyRuntime($p)->output->printLines(['Plum compote']);
    $this->promptyRuntime($p)->output->printLines(['Lemon tart']);

    $columns = $this->promptyRuntime($p)->terminal->columns();
    $this->assertSame(50, $columns);
  }

  public function testColumnsAreFixedUntilFrameIsPrinted(): void {
    $this->setRawEnv('COLUMNS', '50');
    $p = $this->createInstance(['width' => 0]);
    $this->configureInstance($p, output: static fn(string $chunk): null => NULL);

    $this->assertSame(50, $this->promptyRuntime($p)->terminal->columns());

    $this->setRawEnv('COLUMNS', '70');
    $this->setProperty($this->promptyRuntime($p)->terminal, 'columnsMeasuredAt', microtime(TRUE) - 2);
    $this->assertSame(50, $this->promptyRuntime($p)->terminal->columns(), 'An expired width is kept until the frame is printed.');

    $this->promptyRuntime($p)->output->printLines(['Plum compote']);
    $this->assertSame(70, $this->promptyRuntime($p)->terminal->columns());
  }

  public function testColumnsAreMeasuredAgainWhenFrameStartsAfterRefreshWindow(): void {
    $this->setRawEnv('COLUMNS', '50');
    $p = $this->createInstance(['width' => 0]);
    $this->configureInstance($p, output: static fn(string $chunk): null => NULL);

    $this->promptyRuntime($p)->terminal->columns();
    $this->promptyRuntime($p)->output->printLines(['Plum compote']);

    $this->setRawEnv('COLUMNS', '70');
    $this->setProperty($this->promptyRuntime($p)->terminal, 'columnsMeasuredAt', microtime(TRUE) - 2);

    $this->assertSame(70, $this->promptyRuntime($p)->terminal->columns());
  }

  public function testTerminalWidthLeavesFrameWidthUnfixed(): void {
    $this->setRawEnv('COLUMNS', '50');
    $p = $this->createAndSetInstance(['width' => 0]);

    $this->assertSame(50, Prompty::terminalWidth());
    $this->assertNull($this->getProperty($this->promptyRuntime($p)->terminal, 'columns'));
  }

  public function testTerminalWidthMeasuresAgainAfterRefreshWindow(): void {
    $this->setRawEnv('COLUMNS', '50');
    $p = $this->createAndSetInstance(['width' => 0]);

    $this->assertSame(50, $this->promptyRuntime($p)->terminal->columns());

    $this->setRawEnv('COLUMNS', '70');
    $this->assertSame(50, Prompty::terminalWidth());

    $this->setProperty($this->promptyRuntime($p)->terminal, 'columnsMeasuredAt', microtime(TRUE) - 2);
    $this->assertSame(70, Prompty::terminalWidth());
    $this->assertSame(50, $this->promptyRuntime($p)->terminal->columns(), 'The frame keeps its width.');
  }

  public function testColumnsRecordMeasurementTime(): void {
    $this->setRawEnv('COLUMNS', '50');
    $p = $this->createInstance(['width' => 0]);

    $before = microtime(TRUE);
    $this->promptyRuntime($p)->terminal->columns();

    $measured_at = $this->getProperty($this->promptyRuntime($p)->terminal, 'columnsMeasuredAt');
    $this->assertIsFloat($measured_at);
    $this->assertGreaterThanOrEqual($before, $measured_at);
    $this->assertLessThanOrEqual(microtime(TRUE), $measured_at);
  }

  public function testColumnsSkipMeasurementWithConfiguredWidth(): void {
    $p = $this->createInstance(['width' => 42]);

    $this->promptyRuntime($p)->terminal->columns();

    $this->assertNull($this->getProperty($this->promptyRuntime($p)->terminal, 'columns'));
    $this->assertNull($this->getProperty($this->promptyRuntime($p)->terminal, 'detectedColumns'));
    $this->assertEqualsWithDelta(0.0, $this->getProperty($this->promptyRuntime($p)->terminal, 'columnsMeasuredAt'), PHP_FLOAT_EPSILON);
  }

  public function testMeasureColumnsFallsBackWithoutTerminal(): void {
    if (stream_isatty(STDIN)) {
      $this->markTestSkipped('Standard input is a terminal.');
    }

    $this->setRawEnv('COLUMNS', '');
    $p = $this->createInstance(['width' => 0]);

    $this->assertSame(80, $this->callProtected($this->promptyRuntime($p)->terminal, 'measureColumns'));
  }

  /**
   * Tests printLines() counts the terminal rows its lines occupy.
   *
   * @param list<string> $lines
   *   The lines to print.
   * @param int $expected
   *   The expected row count.
   */
  #[DataProvider('dataProviderPrintLinesCountsRows')]
  public function testPrintLinesCountsRows(array $lines, int $expected): void {
    $p = $this->createInstance(['width' => 10]);
    $this->configureInstance($p, output: static fn(string $chunk): null => NULL);

    $this->assertSame($expected, $this->promptyRuntime($p)->output->printLines($lines));
  }

  public static function dataProviderPrintLinesCountsRows(): \Iterator {
    yield 'short lines' => [['Plum', 'Pear'], 2];
    yield 'empty line' => [[''], 1];
    yield 'exactly the width' => [[str_repeat('x', 10)], 1];
    yield 'over the width' => [[str_repeat('x', 11)], 2];
    yield 'several rows' => [['Plum', str_repeat('x', 25), ''], 5];
    yield 'color sequences have no width' => [["\033[2m" . str_repeat('x', 10) . "\033[0m"], 1];
    yield 'wide characters' => [[str_repeat('日', 6)], 2];
    yield 'newline inside a line' => [["Plum\nPear"], 2];
    yield 'newline and a wrapped row' => [["Plum\n" . str_repeat('x', 11), 'Pear'], 4];
    yield 'no lines' => [[], 0];
  }

  public function testOutputReturnsTheLineCount(): void {
    $this->createAndSetInstance(['width' => 10]);
    Prompty::configure(output: static fn(string $chunk): null => NULL);

    $this->assertSame(2, Prompty::output([str_repeat('x', 25), 'Plum']));
  }

  #[Group('module:select')]
  public function testRedrawErasesEveryRowOfWrappedFrame(): void {
    $description = 'Where the dish sits in the meal, which decides the plate and the moment it leaves the kitchen.';
    $raw = '';

    $this->promptyRun(function () use ($description, &$raw): void {
      Prompty::configure(output: function (string $chunk) use (&$raw): void {
        $raw .= $chunk;
      });
      Prompty::select('Course', options: ['starter' => 'Starter', 'main' => 'Main'], description: $description);
    }, self::KEY_DOWN . self::KEY_ENTER, ['width' => 40]);

    preg_match_all('/\033\[(\d+)A\r\033\[J/', $raw, $matches);
    $frames = preg_split('/\033\[\d+A\r\033\[J/', $raw) ?: [];

    // The first redraw follows the down key, the second the enter key.
    $this->assertCount(2, $matches[1]);

    foreach ($matches[1] as $index => $up) {
      $lines = explode(PHP_EOL, rtrim($this->stripAnsi($frames[$index]), PHP_EOL));

      $this->assertSame(count($lines), (int) $up);

      foreach ($lines as $line) {
        $this->assertLessThanOrEqual(40, strlen($line), $line);
      }
    }
  }

  /**
   * Tests each widget wraps its lines with the tree gutter on every row.
   */
  #[DataProvider('dataProviderWidgetsWrap')]
  #[Group('module:text')]
  #[Group('module:multiselect')]
  #[Group('module:suggest')]
  #[Group('module:confirm')]
  #[Group('module:select')]
  public function testWidgetsWrap(\Closure $run, string $keystrokes, string $expected): void {
    $r = $this->promptyRun($run, $keystrokes, ['width' => 30]);

    $this->assertSame($expected, $this->trimLines($r['output']));
  }

  public static function dataProviderWidgetsWrap(): \Iterator {
    yield 'text' => [
      static fn(): mixed => Prompty::text('Note for the kitchen about table 12', default: 'Bring the bread first, then the olives', description: 'Written on the ticket and read out at the pass.', help: 'Type the note, then press enter.'),
      self::KEY_ENTER,
      <<<'EXPECTED'
o  Note for the kitchen about
|  table 12
|  Written on the ticket and
|  read out at the pass.
|
|  Bring the bread first, then
|  the olives█
|
|  Type the note, then press
|  enter.
|
+  Note for the kitchen about
|  table 12
|  Bring the bread first, then
|  the olives
|

EXPECTED,
    ];

    yield 'select' => [
      static fn(): mixed => Prompty::select('Course', options: ['starter' => 'Starter served with warm sourdough bread', 'main' => 'Main'], hints: ['starter' => 'Comes out first, before the mains reach the pass.']),
      self::KEY_ENTER,
      <<<'EXPECTED'
o  Course
|
|> (*) Starter served with
|      warm sourdough bread
|    --> Comes out first,
|      before the mains reach
|      the pass.
|  ( ) Main
|
+  Course
|  Starter served with warm
|  sourdough bread
|

EXPECTED,
    ];

    yield 'multiselect' => [
      static fn(): mixed => Prompty::multiselect('Extras', options: ['bread' => 'Sourdough bread, warm, cut at the table', 'olives' => 'Marinated olives, served in oil', 'herbs' => 'Herbs picked the same morning'], default: ['bread', 'olives', 'herbs']),
      self::KEY_ENTER,
      <<<'EXPECTED'
o  Extras
|
|> [x] Sourdough bread, warm,
|      cut at the table
|  [x] Marinated olives,
|      served in oil
|  [x] Herbs picked the same
|      morning
|
+  Extras
|  Sourdough bread, warm, cut
|  at the table, Marinated
|  olives, served in oil,
|  Herbs picked the same
|  morning
|

EXPECTED,
    ];

    yield 'suggest' => [
      static fn(): mixed => Prompty::suggest('Dish', options: ['Plum compote with vanilla cream and toasted almonds', 'Pear tart'], default: 'P'),
      self::KEY_DOWN . self::KEY_ENTER,
      <<<'EXPECTED'
o  Dish
|
|  P█
|  Plum compote with vanilla
|  cream and toasted almonds
|  Pear tart
|
o  Dish
|
|  P█
|> Plum compote with vanilla
|  cream and toasted almonds
|  Pear tart
|
+  Dish
|  Plum compote with vanilla
|  cream and toasted almonds
|

EXPECTED,
    ];

    yield 'confirm' => [
      static fn(): mixed => Prompty::confirm('Send the order to the kitchen now?', validate: fn(bool $value): ?string => $value ? NULL : 'The kitchen needs the order before the first course can start.'),
      self::KEY_RIGHT . self::KEY_ENTER . self::KEY_LEFT . self::KEY_ENTER,
      <<<'EXPECTED'
o  Send the order to the
|  kitchen now?
|
|  (*) Yes / ( ) No
|
o  Send the order to the
|  kitchen now?
|
|  ( ) Yes / (*) No
|
o  Send the order to the
|  kitchen now?
|
|  ( ) Yes / (*) No
|  ! The kitchen needs the
|    order before the first
|    course can start.
|
o  Send the order to the
|  kitchen now?
|
|  (*) Yes / ( ) No
|
+  Send the order to the
|  kitchen now?
|  Yes
|

EXPECTED,
    ];

    yield 'cancelled' => [
      static fn(): mixed => Prompty::text('Dish', default: 'Plum compote with vanilla cream and toasted almonds'),
      self::KEY_ESCAPE,
      <<<'EXPECTED'
o  Dish
|
|  Plum compote with vanilla
|  cream and toasted almonds█
|
o  Dish
|  Plum compote with vanilla
|  cream and toasted almonds
|  (cancelled)
|

EXPECTED,
    ];

    yield 'nested' => [
      static fn(): mixed => self::askStep(self::STEP_NESTED, 'select', 'Course for the second table', options: ['starter' => 'Starter served with warm sourdough bread', 'main' => 'Main'], description: 'Where the dish sits in the meal.', hints: ['starter' => 'Comes out first, before the mains.']),
      self::KEY_ENTER,
      <<<'EXPECTED'
|  o  Course for the second
|  |  table
|  |  Where the dish sits in
|  |  the meal.
|  |
|  |  > (*) Starter served
|  |        with warm
|  |        sourdough bread
|  |      --> Comes out first,
|  |        before the mains.
|  |    ( ) Main
|  |
|  +  Course for the second
|  |  table
|  |  Starter served with warm
|  |  sourdough bread
|  |

EXPECTED,
    ];
  }

  #[Group('module:text')]
  #[Group('module:confirm')]
  #[Group('module:flow')]
  public function testNestedFlowWraps(): void {
    $r = $this->promptyRun(fn(): mixed => Prompty::flow()
      ->confirm('extras', 'Extras')
        ->children()
          ->text('note', 'Note about the extras for table 12')
          ->confirm('bread', 'Bread')
        ->end()
      ->run(intro: 'Kitchen order for table 12 at the window', outro: 'The order is on the pass and the kitchen has started.', interactive: FALSE), '', ['width' => 30]);

    $this->assertSame(<<<'EXPECTED'

#  Kitchen order for table 12
|  at the window
|
+  Extras
|  Yes
|
|  |
|  +  Note about the extras
|  |  for table 12
|  |
|  |
|  +  Bread
|     Yes
|
#  The order is on the pass
   and the kitchen has
   started.


EXPECTED, $this->trimLines($r['output']));
  }

  /**
   * Removes redraw carriage returns and the spaces that end each line.
   *
   * Blank lines inside a nested frame end with the body prefix's spaces.
   */
  protected function trimLines(string $output): string {
    return preg_replace('/ +$/m', '', str_replace("\r", '', $output)) ?? $output;
  }

  /**
   * Sets an environment variable restored when the test ends.
   *
   * @param string $name
   *   The variable name.
   * @param string|null $value
   *   The value, or NULL to unset the variable.
   */
  protected function setRawEnv(string $name, ?string $value): void {
    if (!array_key_exists($name, $this->rawEnv)) {
      $this->rawEnv[$name] = getenv($name);
    }

    putenv($value === NULL ? $name : $name . '=' . $value);
  }

  protected function tearDown(): void {
    foreach ($this->rawEnv as $name => $value) {
      putenv($value === FALSE ? $name : $name . '=' . $value);
    }

    $this->rawEnv = [];

    parent::tearDown();
  }

}
