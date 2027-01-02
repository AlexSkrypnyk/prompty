<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty\Tests\Unit\Prompty;

use AlexSkrypnyk\Prompty\Prompty;
use AlexSkrypnyk\Prompty\PromptyControl;
use AlexSkrypnyk\Prompty\PromptyInputBuffer;
use AlexSkrypnyk\Prompty\PromptyStyle;
use AlexSkrypnyk\Prompty\PromptyText;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversClassesThatExtendClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests for editing the text and suggest input at a movable cursor.
 */
#[CoversClass(Prompty::class)]
#[CoversClass(PromptyControl::class)]
#[CoversClass(PromptyInputBuffer::class)]
#[CoversClass(PromptyStyle::class)]
#[CoversClass(PromptyText::class)]
#[CoversClassesThatExtendClass(PromptyControl::class)]
#[Group('unit')]
#[Group('module:base')]
final class PromptyInputEditTest extends PromptyTestCase {

  #[DataProvider('dataProviderEditInput')]
  #[Group('module:input')]
  public function testEditInput(string $key, string $before, string $after, array $expected): void {
    $buffer = $this->createBuffer($before, $after);

    $buffer->edit($key);

    $this->assertSame($expected, [$this->getProperty($buffer, 'before'), $this->getProperty($buffer, 'after')]);
  }

  #[DataProvider('dataProviderEditInputReplacing')]
  #[Group('module:input')]
  public function testEditInputReplacing(string $key, array $expected): void {
    $buffer = $this->createBuffer('pe', 'ar', TRUE);

    $buffer->edit($key);

    $this->assertSame($expected, [$this->getProperty($buffer, 'before'), $this->getProperty($buffer, 'after')]);
  }

  public static function dataProviderEditInputReplacing(): \Iterator {
    yield 'character replaces the buffer' => ['x', ['x', '']];
    yield 'space replaces the buffer' => ['space', [' ', '']];
    yield 'utf8 byte replaces the buffer' => ["\xC4", ["\xC4", '']];
    yield 'left still moves' => ['left', ['p', 'ear']];
    yield 'backspace still deletes' => ['backspace', ['p', 'ar']];
    yield 'word left still moves' => ['word-left', ['', 'pear']];
    yield 'word backspace still deletes' => ['word-backspace', ['', 'ar']];
    yield 'ctrl-k still deletes' => ['ctrl-k', ['pe', '']];
    yield 'control byte is still rejected' => ["\x1c", ['pe', 'ar']];
  }

  #[DataProvider('dataProviderTypedCharacter')]
  #[Group('module:input')]
  public function testTypedCharacter(string $key, ?string $expected): void {
    $buffer = $this->createBuffer('pe', 'ar');

    $this->assertSame($expected, $this->callProtected($buffer, 'typedCharacter', $key));
    $this->assertSame($expected !== NULL, $buffer->edit($key));
  }

  public static function dataProviderTypedCharacter(): \Iterator {
    yield 'character' => ['x', 'x'];
    yield 'utf8 byte' => ["\xC4", "\xC4"];
    yield 'space' => ['space', ' '];
    yield 'control byte' => ["\x1c", NULL];
    yield 'named key' => ['left', NULL];
  }

  #[DataProvider('dataProviderEditTouchesDefault')]
  #[Group('module:input')]
  public function testEditTouchesDefault(string $key, bool $expected): void {
    $buffer = $this->createBuffer('pe', 'ar', TRUE);

    $buffer->edit($key);

    $this->assertSame(!$expected, $this->getProperty($buffer, 'isDefaultUntouched'));
  }

  public static function dataProviderEditTouchesDefault(): \Iterator {
    yield 'character' => ['x', TRUE];
    yield 'utf8 byte' => ["\xC4", TRUE];
    yield 'space' => ['space', TRUE];
    yield 'left' => ['left', TRUE];
    yield 'right' => ['right', TRUE];
    yield 'home' => ['home', TRUE];
    yield 'end' => ['end', TRUE];
    yield 'backspace' => ['backspace', TRUE];
    yield 'delete' => ['delete', TRUE];
    yield 'word left' => ['word-left', TRUE];
    yield 'word right' => ['word-right', TRUE];
    yield 'word backspace' => ['word-backspace', TRUE];
    yield 'ctrl-a' => ['ctrl-a', TRUE];
    yield 'ctrl-e' => ['ctrl-e', TRUE];
    yield 'ctrl-k' => ['ctrl-k', TRUE];
    yield 'ctrl-w' => ['ctrl-w', TRUE];
    yield 'other ctrl key' => ['ctrl-u', FALSE];
    yield 'up' => ['up', FALSE];
    yield 'down' => ['down', FALSE];
    yield 'tab' => ['tab', FALSE];
    yield 'control byte' => ["\x1c", FALSE];
    yield 'unknown sequence' => ['unknown', FALSE];
  }

  public static function dataProviderEditInput(): \Iterator {
    yield 'left moves 1 character back' => ['left', 'abc', '', ['ab', 'c']];
    yield 'left at the start does nothing' => ['left', '', 'abc', ['', 'abc']];
    yield 'right moves 1 character on' => ['right', 'a', 'bc', ['ab', 'c']];
    yield 'right at the end does nothing' => ['right', 'abc', '', ['abc', '']];
    yield 'home jumps to the start' => ['home', 'ab', 'c', ['', 'abc']];
    yield 'end jumps to the end' => ['end', 'a', 'bc', ['abc', '']];
    yield 'backspace deletes before the cursor' => ['backspace', 'ab', 'c', ['a', 'c']];
    yield 'backspace at the start does nothing' => ['backspace', '', 'abc', ['', 'abc']];
    yield 'delete deletes under the cursor' => ['delete', 'a', 'bc', ['a', 'c']];
    yield 'delete at the end does nothing' => ['delete', 'abc', '', ['abc', '']];
    yield 'space inserts at the cursor' => ['space', 'a', 'b', ['a ', 'b']];
    yield 'character inserts at the cursor' => ['x', 'a', 'b', ['ax', 'b']];
    yield 'utf8 byte inserts at the cursor' => ["\xC4", 'a', 'b', ["a\xC4", 'b']];
    yield 'control byte is rejected' => ["\x1c", 'a', 'b', ['a', 'b']];
    yield 'unhandled key is ignored' => ['up', 'a', 'b', ['a', 'b']];
    yield 'left steps over a two-byte character' => ['left', "pi\u{0105}", '', ['pi', "\u{0105}"]];
    yield 'right steps over a four-byte character' => ['right', '', "\u{1F350}a", ["\u{1F350}", 'a']];
    yield 'left steps over a combining mark with its base' => ['left', "cafe\u{0301}", '', ['caf', "e\u{0301}"]];
    yield 'delete removes a joined emoji sequence' => ['delete', '', "\u{1F469}\u{200D}\u{1F373}a", ['', 'a']];
    yield 'left steps over a spacing mark with its letter' => ['left', "a\u{0915}\u{093F}", '', ['a', "\u{0915}\u{093F}"]];
    yield 'right steps over a spacing mark with its letter' => ['right', '', "\u{0915}\u{093F}a", ["\u{0915}\u{093F}", 'a']];
    yield 'backspace removes a spacing mark with its letter' => ['backspace', "a\u{0915}\u{093F}", '', ['a', '']];
    yield 'backspace removes 1 of 2 letters with a joiner' => ['backspace', "\u{0915}\u{094D}\u{200D}\u{0937}", '', ["\u{0915}\u{094D}\u{200D}", '']];
    yield 'delete removes 1 of 2 letters with a joiner' => ['delete', '', "\u{0915}\u{094D}\u{200D}\u{0937}", ['', "\u{0937}"]];
    yield 'delete removes a joined emoji with a skin tone' => ['delete', '', "\u{1F469}\u{1F3FD}\u{200D}\u{1F373}a", ['', 'a']];
    yield 'backspace removes a skin tone alone after a letter' => ['backspace', "a\u{1F3FD}", '', ['a', '']];
    yield 'backspace removes a flag' => ['backspace', "a\u{1F1EB}\u{1F1F7}", '', ['a', '']];
    yield 'left steps over 1 byte of text that is not utf8' => ['left', "ab\xFF", '', ['ab', "\xFF"]];
    yield 'delete removes 1 byte of text that is not utf8' => ['delete', '', "\xFFab", ['', 'ab']];
    yield 'ctrl-a jumps to the start' => ['ctrl-a', 'ab', 'c', ['', 'abc']];
    yield 'ctrl-e jumps to the end' => ['ctrl-e', 'a', 'bc', ['abc', '']];
    yield 'ctrl-k deletes to the end' => ['ctrl-k', 'pear', ' tart', ['pear', '']];
    yield 'ctrl-k at the end does nothing' => ['ctrl-k', 'pear', '', ['pear', '']];
    yield 'word left moves to the start of the word' => ['word-left', 'pear tart', '', ['pear ', 'tart']];
    yield 'word left inside a word' => ['word-left', 'pear ta', 'rt', ['pear ', 'tart']];
    yield 'word left passes the spaces' => ['word-left', 'pear  ', 'tart', ['', 'pear  tart']];
    yield 'word left at the start does nothing' => ['word-left', '', 'pear', ['', 'pear']];
    yield 'word left over leading spaces' => ['word-left', '  ', 'pear', ['', '  pear']];
    yield 'word right moves to the end of the word' => ['word-right', '', 'pear tart', ['pear', ' tart']];
    yield 'word right passes the spaces' => ['word-right', 'pear', '  tart loaf', ['pear  tart', ' loaf']];
    yield 'word right at the end does nothing' => ['word-right', 'pear', '', ['pear', '']];
    yield 'word right over trailing spaces' => ['word-right', 'pear', '  ', ['pear  ', '']];
    yield 'word backspace deletes the word' => ['word-backspace', 'plum pear', ' tart', ['plum ', ' tart']];
    yield 'word backspace deletes the spaces after the word' => ['word-backspace', 'plum pear  ', 'tart', ['plum ', 'tart']];
    yield 'word backspace inside a word' => ['word-backspace', 'pe', 'ar', ['', 'ar']];
    yield 'word backspace at the start does nothing' => ['word-backspace', '', 'pear', ['', 'pear']];
    yield 'ctrl-w deletes the word' => ['ctrl-w', 'pear tart', '', ['pear ', '']];
    yield 'word left over accented letters' => ['word-left', "pi\u{0105}tek cr\u{00E8}me", '', ["pi\u{0105}tek ", "cr\u{00E8}me"]];
    yield 'word right over combining marks' => ['word-right', '', "cafe\u{0301} noir", ["cafe\u{0301}", ' noir']];
    yield 'word backspace over wide characters' => ['word-backspace', "\u{6D0B}\u{68A8} \u{679C}\u{4ED6}", '', ["\u{6D0B}\u{68A8} ", '']];
    yield 'word backspace over a joined emoji' => ['word-backspace', "pear \u{1F469}\u{200D}\u{1F373}", '', ['pear ', '']];
    yield 'word backspace over text that is not utf8' => ['word-backspace', "pear t\xFFrt", '', ['pear ', '']];
  }

  #[DataProvider('dataProviderRenderInput')]
  #[Group('module:input')]
  public function testRenderInput(bool $is_ansi, string $before, string $after, bool $is_default_untouched, string $placeholder, string $expected): void {
    $buffer = $this->createBuffer($before, $after, $is_default_untouched, $placeholder, ['ansi' => $is_ansi]);

    $this->assertSame($expected, $buffer->rendered());
  }

  public static function dataProviderRenderInput(): \Iterator {
    $block = "\033[36m█\033[0m";
    yield 'empty shows the placeholder' => [TRUE, '', '', FALSE, 'e.g. tart', "\033[90me.g. tart\033[0m" . $block];
    yield 'untouched default is dim' => [TRUE, 'tart', '', TRUE, '', "\033[2mtart\033[0m" . $block];
    yield 'touched default is white' => [TRUE, 'tart', '', FALSE, '', "\033[37mtart\033[0m" . $block];
    yield 'cursor inside the default' => [TRUE, 'ta', 'rt', TRUE, '', "\033[2mta\033[0m\033[36;7mr\033[0m\033[2mt\033[0m"];
    yield 'cursor on a wide character' => [TRUE, 'a', "\u{1F350}b", FALSE, '', "\033[37ma\033[0m\033[36;7m\u{1F350}\033[0m\033[37mb\033[0m"];
    yield 'cursor at the start' => [TRUE, '', 'ab', FALSE, '', "\033[37m\033[0m\033[36;7ma\033[0m\033[37mb\033[0m"];
    yield 'cursor on a character next to invalid utf-8' => [TRUE, '', "\xC3\x9B2J\xFF", FALSE, '', "\033[37m\033[0m\033[36;7m\xC3\x9B\033[0m\033[37m2J\xFF\033[0m"];
    yield 'control characters are removed' => [TRUE, "a\u{0085}", "\u{0085}b", FALSE, '', "\033[37ma\033[0m\033[36;7mb\033[0m\033[37m\033[0m"];
    yield 'no ansi draws the block at the end' => [FALSE, 'tart', '', TRUE, '', 'tart█'];
    yield 'no ansi draws the block before the character' => [FALSE, 'ta', 'rt', TRUE, '', 'ta█rt'];
    yield 'no ansi empty shows the placeholder' => [FALSE, '', '', FALSE, 'tart', 'tart█'];
  }

  #[Group('module:input')]
  public function testRenderInputDrawsTheBlockWhenTheCursorStyleIsEmpty(): void {
    $buffer = $this->createBuffer('ta', 'rt', FALSE, '', ['ansi' => TRUE]);
    $p = $this->getStaticProperty('instance');
    $this->assertInstanceOf(Prompty::class, $p);
    $this->configureInstance($p, colors: ['input_cursor' => '']);

    $this->assertSame("\033[37mta\033[0m\033[36m█\033[0mr\033[37mt\033[0m", $buffer->rendered());
  }

  #[Group('module:input')]
  public function testRenderInputUsesColorsOfItsInstance(): void {
    $this->createAndSetInstance(['ansi' => TRUE]);
    $p = $this->createInstance(['ansi' => TRUE]);
    $this->configureInstance($p, ansi: FALSE);
    $runtime = $this->promptyRuntime($p);
    $buffer = new PromptyInputBuffer($runtime->text, $runtime->style, 'tart', '', FALSE);

    $buffer->edit('left');

    $this->assertSame('tar█t', $buffer->rendered());
  }

  /**
   * Create a buffer with its cursor at a position.
   */
  protected function createBuffer(string $before, string $after, bool $is_default = FALSE, string $placeholder = '', array $config = []): PromptyInputBuffer {
    $p = $this->createInstance($config);
    $this->setStaticProperty('instance', $p);
    $runtime = $this->promptyRuntime($p);
    $buffer = new PromptyInputBuffer($runtime->text, $runtime->style, $before . $after, $placeholder, $is_default);
    $this->setProperty($buffer, 'before', $before);
    $this->setProperty($buffer, 'after', $after);

    return $buffer;
  }

  #[DataProvider('dataProviderTextEdit')]
  #[Group('module:text')]
  public function testTextEdit(string $keystrokes, string $default, string $expected): void {
    $r = $this->promptyRun(fn(): mixed => Prompty::text('Dish name', default: $default), $keystrokes . self::KEY_ENTER);

    $this->assertSame($expected, $r['result']);
  }

  public static function dataProviderTextEdit(): \Iterator {
    yield 'spacing mark typed after its letter' => ["\u{0915}\u{093F}\u{0917}" . self::KEY_LEFT . self::KEY_BACKSPACE, '', "\u{0917}"];
    yield 'letters with a joiner' => ["\u{0915}\u{094D}\u{200D}\u{0937}" . self::KEY_BACKSPACE . 'a', '', "\u{0915}\u{094D}\u{200D}a"];
    yield 'insert before the last character' => ['abc' . self::KEY_LEFT . 'x', '', 'abxc'];
    yield 'backspace in the middle' => ['abc' . self::KEY_LEFT . self::KEY_LEFT . self::KEY_BACKSPACE, '', 'bc'];
    yield 'delete at the start' => ['abc' . self::KEY_HOME . self::KEY_DELETE, '', 'bc'];
    yield 'type at the end after home' => ['abc' . self::KEY_HOME . self::KEY_END . 'x', '', 'abcx'];
    yield 'right past the end' => ['ab' . self::KEY_RIGHT . 'c', '', 'abc'];
    yield 'left past the start' => ['ab' . self::KEY_HOME . self::KEY_LEFT . 'x', '', 'xab'];
    yield 'insert before a multibyte character' => ["pi\u{0105}" . self::KEY_LEFT . 'x', '', "pix\u{0105}"];
    yield 'utf8 typed in the middle' => ['ab' . self::KEY_LEFT . "\u{0105}", '', "a\u{0105}b"];
    yield 'edit inside the default' => [self::KEY_HOME . 'ripe ', 'pear tart', 'ripe pear tart'];
    yield 'alt backspace' => ['pear tart' . self::KEY_ALT_BACKSPACE . 'loaf', '', 'pear loaf'];
    yield 'ctrl-w' => ['pear tart' . self::KEY_CTRL_W . 'loaf', '', 'pear loaf'];
    yield 'alt left' => ['pear tart' . self::KEY_ALT_LEFT . 'x', '', 'pear xtart'];
    yield 'ctrl left' => ['pear tart' . self::KEY_CTRL_LEFT . 'x', '', 'pear xtart'];
    yield 'alt b' => ['pear tart' . self::KEY_ALT_B . 'x', '', 'pear xtart'];
    yield 'alt right' => ['pear tart' . self::KEY_HOME . self::KEY_ALT_RIGHT . 'x', '', 'pearx tart'];
    yield 'ctrl right' => ['pear tart' . self::KEY_HOME . self::KEY_CTRL_RIGHT . 'x', '', 'pearx tart'];
    yield 'alt f' => ['pear tart' . self::KEY_HOME . self::KEY_ALT_F . 'x', '', 'pearx tart'];
    yield 'ctrl-a and ctrl-e' => ['ear' . self::KEY_CTRL_A . 'p' . self::KEY_CTRL_E . 's', '', 'pears'];
    yield 'ctrl-k' => ['pear tart' . self::KEY_ALT_LEFT . self::KEY_CTRL_K . 'loaf', '', 'pear loaf'];
    yield 'ctrl-u changes nothing' => ['pear' . self::KEY_CTRL_U . 's', '', 'pears'];
    yield 'typed accented word' => ["tarte cr\u{00E8}me" . self::KEY_CTRL_W . 'noix', '', 'tarte noix'];
    yield 'delete a word of the default' => [self::KEY_ALT_BACKSPACE . 'loaf', 'pear tart', 'pear loaf'];
    yield 'move by a word in the default' => [self::KEY_ALT_LEFT . 'ripe ', 'pear tart', 'pear ripe tart'];
    yield 'ctrl-e keeps the default' => [self::KEY_CTRL_E . 's', 'pear tart', 'pear tarts'];
    yield 'ctrl-k at the end keeps the default' => [self::KEY_CTRL_K . 's', 'pear tart', 'pear tarts'];
    yield 'replace a word in the default' => [str_repeat(self::KEY_LEFT, 5) . str_repeat(self::KEY_BACKSPACE, 4) . 'plum', 'pear tart', 'plum tart'];
  }

  #[Group('module:text')]
  public function testTextMovesTheCursorWithoutClearingTheError(): void {
    $r = $this->promptyRun(fn(): mixed => Prompty::text('Dish name', required: TRUE), self::KEY_ENTER . self::KEY_LEFT . 'x' . self::KEY_ENTER);
    $output = $this->stripAnsi($r['output']);

    $this->assertSame('x', $r['result']);
    $this->assertSame(2, substr_count($output, 'Required.'));
  }

  #[DataProvider('dataProviderSuggestEdit')]
  #[Group('module:suggest')]
  public function testSuggestEdit(string $keystrokes, string $default, string $expected): void {
    $r = $this->promptyRun(fn(): mixed => Prompty::suggest('Dessert', options: ['Pear Tart', 'Plum Compote'], default: $default), $keystrokes . self::KEY_ENTER);

    $this->assertSame($expected, $r['result']);
  }

  public static function dataProviderSuggestEdit(): \Iterator {
    yield 'insert in the middle' => ['Par' . self::KEY_LEFT . self::KEY_LEFT . 'e', '', 'Pear'];
    yield 'edit inside the default' => [self::KEY_HOME . self::KEY_DELETE . 'R', 'pear', 'Rear'];
    yield 'delete a word' => ['Pear Tart' . self::KEY_ALT_BACKSPACE . 'Loaf', '', 'Pear Loaf'];
    yield 'ctrl-w' => ['Pear Tart' . self::KEY_CTRL_W . 'Loaf', '', 'Pear Loaf'];
    yield 'move by a word' => ['Pear Tart' . self::KEY_ALT_LEFT . self::KEY_ALT_LEFT . self::KEY_ALT_RIGHT . 's', '', 'Pears Tart'];
    yield 'ctrl-a and ctrl-e' => ['ear' . self::KEY_CTRL_A . 'P' . self::KEY_CTRL_E . 's', '', 'Pears'];
    yield 'delete a word of the default' => [self::KEY_CTRL_W . 'Loaf', 'Pear Tart', 'Pear Loaf'];
    yield 'ctrl-k refreshes the matches' => ['Plumx' . self::KEY_LEFT . self::KEY_CTRL_K . self::KEY_DOWN, '', 'Plum Compote'];
    yield 'moving by a word keeps the focused match' => ['P' . self::KEY_DOWN . self::KEY_ALT_LEFT, '', 'Pear Tart'];
    yield 'deleting a word clears the focused match' => ['Pear T' . self::KEY_DOWN . self::KEY_CTRL_W, '', 'Pear '];
    yield 'moving keeps the focused match' => ['P' . self::KEY_DOWN . self::KEY_LEFT, '', 'Pear Tart'];
    yield 'editing clears the focused match' => ['P' . self::KEY_DOWN . self::KEY_END . 'l', '', 'Pl'];
  }

}
