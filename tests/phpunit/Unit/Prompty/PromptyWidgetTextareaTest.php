<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty\Tests\Unit\Prompty;

use AlexSkrypnyk\Prompty\Prompty;
use AlexSkrypnyk\Prompty\PromptyControl;
use AlexSkrypnyk\Prompty\PromptyFlow;
use AlexSkrypnyk\Prompty\PromptyInputBuffer;
use AlexSkrypnyk\Prompty\PromptyLayout;
use AlexSkrypnyk\Prompty\PromptyText;
use AlexSkrypnyk\Prompty\PromptyTextareaBuffer;
use AlexSkrypnyk\Prompty\PromptyTextareaControl;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the textarea widget: its rows, its cursor, its keys and its answer.
 */
#[CoversClass(Prompty::class)]
#[CoversClass(PromptyControl::class)]
#[CoversClass(PromptyFlow::class)]
#[CoversClass(PromptyInputBuffer::class)]
#[CoversClass(PromptyLayout::class)]
#[CoversClass(PromptyText::class)]
#[CoversClass(PromptyTextareaBuffer::class)]
#[CoversClass(PromptyTextareaControl::class)]
#[Group('unit')]
#[Group('module:textarea')]
final class PromptyWidgetTextareaTest extends PromptyTestCase {

  /**
   * A width that leaves 9 columns of text and 1 for the cursor.
   */
  protected const int WIDTH = 13;

  protected const string HINT = "|\n|  ctrl+d submit\n|\n";

  protected const string PASTE_START = "\033[200~";

  protected const string PASTE_END = "\033[201~";

  /**
   * Run a callable, and draw each frame it writes as a terminal does.
   *
   * @return array{result: mixed, frames: list<string>}
   *   The answer, and the screen after each frame.
   */
  protected function runFrames(\Closure $run, string $keystrokes, array $config = []): array {
    $chunks = [];
    $config += ['width' => self::WIDTH, 'ansi' => FALSE];
    $config['output'] = static function (string $chunk) use (&$chunks): void {
      $chunks[] = str_replace(PHP_EOL, "\n", $chunk);
    };

    $result = $this->promptyRun($run, $keystrokes, $config)['result'];
    $rows = [];
    $frames = [];

    foreach ($chunks as $chunk) {
      if (preg_match('/^\033\[(\d+)A\r\033\[J$/', $chunk, $matches) === 1) {
        $this->assertLessThanOrEqual(count($rows), (int) $matches[1], 'A redraw erases rows above the widget.');
        $rows = array_slice($rows, 0, count($rows) - (int) $matches[1]);

        continue;
      }

      $rows = [...$rows, ...array_slice(explode("\n", $chunk), 0, -1)];
      $frames[] = implode("\n", $rows) . "\n";
    }

    return ['result' => $result, 'frames' => $frames];
  }

  /**
   * Type into a widget, and return the last frame before it is submitted.
   */
  protected function typedFrame(string $keystrokes, array $arguments = [], array $config = []): string {
    $r = $this->runFrames(static fn(): mixed => Prompty::textarea('Kitchen note', ...$arguments), $keystrokes . self::KEY_CTRL_D, $config + ['width' => self::WIDTH + 27]);

    return $r['frames'][count($r['frames']) - 2];
  }

  #[DataProvider('dataProviderAnswer')]
  public function testAnswer(string $keystrokes, string $expected, array $arguments = []): void {
    $r = $this->promptyRun(static fn(): mixed => Prompty::textarea('Kitchen note', ...$arguments), $keystrokes . self::KEY_CTRL_D);

    $this->assertSame($expected, $r['result']);
  }

  public static function dataProviderAnswer(): \Iterator {
    $enter = self::KEY_ENTER;
    $left = self::KEY_LEFT;
    $up = self::KEY_UP;
    $down = self::KEY_DOWN;

    yield 'nothing typed' => ['', ''];
    yield '2 lines' => ['no nuts' . $enter . 'cream', "no nuts\ncream"];
    yield 'carriage return' => ["no nuts\rcream", "no nuts\ncream"];
    yield 'empty lines are kept' => [$enter . 'a' . $enter . $enter, "\na\n\n"];
    yield 'spaces are kept' => ['  a  ' . $enter . ' b ', "  a  \n b "];
    yield 'enter splits a line' => ['ab' . $left . $enter, "a\nb"];
    yield 'backspace joins 2 lines' => ['a' . $enter . 'b' . $left . self::KEY_BACKSPACE, 'ab'];
    yield 'delete joins 2 lines' => ['a' . $enter . 'b' . $up . self::KEY_DELETE, 'ab'];
    yield 'left and right cross a newline' => ['a' . $enter . 'b' . $left . $left . 'x' . self::KEY_RIGHT . 'y', "ax\nyb"];

    yield 'home goes to the start of the line' => ['ab' . $enter . 'cd' . self::KEY_HOME . 'x', "ab\nxcd"];
    yield 'ctrl+a goes to the start of the line' => ['ab' . $enter . 'cd' . self::KEY_CTRL_A . 'x', "ab\nxcd"];
    yield 'home on an empty line' => ['ab' . $enter . self::KEY_HOME . 'x', "ab\nx"];
    yield 'end goes to the end of the line' => ['ab' . $enter . 'cd' . $up . self::KEY_HOME . self::KEY_END . 'x', "abx\ncd"];
    yield 'ctrl+e goes to the end of the line' => ['ab' . $enter . 'cd' . $up . self::KEY_HOME . self::KEY_CTRL_E . 'x', "abx\ncd"];
    yield 'ctrl+k deletes to the end of the line' => ['ab' . $enter . 'cd' . $up . $left . self::KEY_CTRL_K, "a\ncd"];
    yield 'word left stops at a newline' => ['ab' . $enter . 'cd' . self::KEY_ALT_B . 'x', "ab\nxcd"];
    yield 'word left crosses a newline' => ['ab' . $enter . 'cd' . self::KEY_ALT_B . self::KEY_ALT_B . 'x', "xab\ncd"];
    yield 'word right stops at a newline' => ['ab' . $enter . 'cd' . $up . self::KEY_HOME . self::KEY_ALT_F . 'x', "abx\ncd"];
    yield 'word right crosses a newline' => ['ab' . $enter . 'cd' . $up . self::KEY_ALT_F . 'x', "ab\ncdx"];
    yield 'ctrl+w deletes a word of the line' => ['ab' . $enter . 'cd' . self::KEY_CTRL_W, "ab\n"];

    yield 'up keeps the column' => ['abcd' . $enter . 'efgh' . $left . $left . $up . 'x', "abxcd\nefgh"];
    yield 'down keeps the column' => ['abcd' . $enter . 'efgh' . self::KEY_HOME . $up . self::KEY_RIGHT . $down . 'x', "abcd\nexfgh"];
    yield 'up stops at the end of a shorter line' => ['a' . $enter . 'bcd' . $up . 'x', "ax\nbcd"];
    yield 'the column survives a shorter line' => ['abcd' . $enter . 'e' . $enter . 'fghi' . $left . $up . $up . 'x', "abcxd\ne\nfghi"];
    yield 'another key ends the column' => ['abcd' . $enter . 'e' . $enter . 'fghi' . $up . $left . $up . 'x', "xabcd\ne\nfghi"];
    yield 'typing ends the column' => ['abcd' . $enter . $enter . 'fghi' . $up . 'y' . $up . 'x', "axbcd\ny\nfghi"];
    yield 'moving the cursor keeps an untouched default' => [$down . 'x', "pear\nsoupx", ['default' => "pear\nsoup"]];
    yield 'moving up keeps an untouched default' => [$up . 'x', "pearx\nsoup", ['default' => "pear\nsoup"]];
    yield 'up on the first row stays' => ['ab' . $up . 'x', 'abx'];
    yield 'down on the last row stays' => ['ab' . $left . $down . 'x', 'axb'];
    yield 'column in a wide character stops before it' => ['日本' . $enter . 'abc' . $up . 'x', "日x本\nabc"];
    yield 'column after a wide character' => ['日本' . $enter . 'ab' . $up . 'x', "日x本\nab"];
    yield 'column from a wide character' => ['abcd' . $enter . '日' . $up . 'x', "abxcd\n日"];
    yield 'column past an emoji sequence' => ['👩‍🍳bc' . $enter . 'ab' . $up . 'x', "👩‍🍳xbc\nab"];

    yield 'a typed character replaces the default' => ['x', 'x', ['default' => "a\nb"]];
    yield 'enter adds a line to the default' => [$enter . 'c', "a\nb\nc", ['default' => "a\nb"]];
    yield 'up edits the default' => [$up . 'x', "ax\nb", ['default' => "a\nb"]];
    yield 'submit accepts the default' => ['', "a\nb", ['default' => "a\r\nb"]];
    yield 'the default is made printable' => ['', "a b\nc", ['default' => "\033[1ma\tb\033[0m\nc\x07"]];
    yield 'a placeholder is no answer' => ['', '', ['placeholder' => 'no nuts']];
    yield 'transform' => ['a' . $enter . 'b', "A\nB", ['transform' => strtoupper(...)]];
    yield 'transform is made printable' => ['a', "a\nb c", ['transform' => static fn(string $note): string => $note . "\r\nb\tc\033[2J"]];
  }

  /**
   * Tests the answer when the text wraps, with 9 columns of text in a row.
   */
  #[DataProvider('dataProviderAnswerOfWrappedText')]
  public function testAnswerOfWrappedText(string $keystrokes, string $expected): void {
    $r = $this->runFrames(static fn(): mixed => Prompty::textarea('Note'), $keystrokes . self::KEY_CTRL_D);

    $this->assertSame($expected, $r['result']);
  }

  public static function dataProviderAnswerOfWrappedText(): \Iterator {
    $up = self::KEY_UP;
    $down = self::KEY_DOWN;
    $home = self::KEY_HOME;

    yield 'wrapping adds no newline' => ['serve with cream', 'serve with cream'];
    yield 'up over a wrapped line' => ['serve cream' . $up . 'x', 'servex cream'];
    yield 'down over a wrapped line' => ['serve cream' . $home . self::KEY_RIGHT . $down . 'x', 'serve cxream'];
    yield 'up into the last row of a wrapped line' => ['serve cream' . self::KEY_ENTER . 'ab' . $up . 'x', "serve crxeam\nab"];
    yield 'a row that wraps in a word' => ['abcdefghijkl' . $up . 'x', 'abcxdefghijkl'];
    yield 'the cursor stays on a full row' => ['ab' . self::KEY_ENTER . 'abcdefghijklmnopqr' . $up . 'x', "ab\nabcdefghxijklmnopqr"];
    yield 'wide characters' => ['日本日本日本' . $up . 'x', '日本x日本日本'];
    yield 'home goes past the wrapped rows' => ['serve cream' . $home . 'x', 'xserve cream'];
    yield 'end goes past the wrapped rows' => ['serve cream' . $home . self::KEY_END . 'x', 'serve creamx'];
  }

  #[DataProvider('dataProviderRows')]
  public function testRows(string $keystrokes, array $expected, bool $ansi = FALSE): void {
    $r = $this->runFrames(static fn(): mixed => Prompty::textarea('Note', rows: 9), $keystrokes . self::KEY_CTRL_D, ['ansi' => $ansi]);

    $frame = $this->stripAnsi($r['frames'][count($r['frames']) - 2]);
    $rows = array_slice(explode("\n", $frame), 2, -5);
    $this->assertSame($expected, array_map(static fn(string $row): string => substr($row, 3), $rows));
  }

  public static function dataProviderRows(): \Iterator {
    $left = self::KEY_LEFT;

    yield 'a full row' => ['abcdefghi', ['abcdefghi█']];
    yield 'a word longer than a row' => ['abcdefghij', ['abcdefghi', 'j█']];
    yield 'a break at a space' => ['serve cream', ['serve', 'cream█']];
    yield 'a space in the last column' => ['serve hot cream', ['serve hot', 'cream█']];
    yield 'the cursor after a space in the last column' => ['serve hot ', ['serve hot', '█']];
    yield 'the cursor on a space in the last column' => ['serve hot x' . $left . $left, ['serve hot█', 'x']];
    yield 'the cursor on a space in the last column, with color' => ['serve hot x' . $left . $left, ['serve hot█', 'x'], TRUE];
    yield 'the cursor in a full row' => ['serve hot x' . $left . $left . $left, ['serve ho█t', 'x']];
    yield 'the cursor in a full row, with color' => ['serve hot x' . $left . $left . $left, ['serve hot', 'x'], TRUE];
    yield 'spaces that do not fit' => ['serve hot  x', ['serve hot', ' x█']];
    yield 'an empty line' => ['a' . self::KEY_ENTER . self::KEY_ENTER . 'b', ['a', '', 'b█']];
    yield 'the cursor on an empty line' => ['a' . self::KEY_ENTER, ['a', '█']];
    yield 'the cursor at the end of a line' => ['ab' . self::KEY_ENTER . 'cd' . self::KEY_UP, ['ab█', 'cd']];
    yield 'wide characters' => ['日本日本日', ['日本日本', '日█']];
    yield 'a wide character moved with its word' => ['a bcdefgh日', ['a', 'bcdefgh日█']];
    yield 'a word that moves, then breaks' => ['a bcdefghi日', ['a', 'bcdefghi', '日█']];
    yield 'a combining mark in the last column' => ["abcdefghe\u{0301}", ["abcdefghe\u{0301}█"]];
  }

  /**
   * Tests that no frame is wider than the terminal at any small width.
   */
  #[DataProvider('dataProviderNarrowTerminal')]
  public function testNarrowTerminal(int $width, string $typed, string $expected): void {
    $r = $this->runFrames(static fn(): mixed => Prompty::textarea('N'), $typed . self::KEY_UP . 'x' . self::KEY_CTRL_D, ['width' => $width]);

    $this->assertSame($expected, $r['result']);
  }

  public static function dataProviderNarrowTerminal(): \Iterator {
    yield '1 column of text' => [5, 'abc', 'axbc'];
    yield '3 columns of text' => [7, 'a 日 bc', 'a 日x bc'];
  }

  #[DataProvider('dataProviderScroll')]
  public function testScroll(string $keystrokes, array $expected, int $rows = 3): void {
    $frame = $this->typedFrame($keystrokes, ['rows' => $rows]);

    $this->assertSame("o  Kitchen note\n|\n" . implode('', array_map(static fn(string $row): string => $row === '' ? "|\n" : '|  ' . $row . "\n", $expected)) . self::HINT, $frame);
  }

  public static function dataProviderScroll(): \Iterator {
    $enter = self::KEY_ENTER;
    $lines = 'a' . $enter . 'b' . $enter . 'c' . $enter . 'd' . $enter . 'e';
    $up = self::KEY_UP;

    yield 'as many lines as rows' => ['a' . $enter . 'b' . $enter . 'c', ['a', 'b', 'c█']];
    yield '1 line more' => ['a' . $enter . 'b' . $enter . 'c' . $enter . 'd', ['^ 1 more', 'b', 'c', 'd█', '']];
    yield 'at the end' => [$lines, ['^ 2 more', 'c', 'd', 'e█', '']];
    yield 'moving inside the window keeps it' => [$lines . $up . $up, ['^ 2 more', 'c█', 'd', 'e', '']];
    yield 'moving out of the window scrolls it' => [$lines . $up . $up . $up, ['^ 1 more', 'b█', 'c', 'd', 'v 1 more']];
    yield 'at the start' => [$lines . $up . $up . $up . $up, ['', 'a█', 'b', 'c', 'v 2 more']];
    yield 'deleting lines fills the window' => [$lines . self::KEY_BACKSPACE . self::KEY_BACKSPACE, ['^ 1 more', 'b', 'c', 'd█', '']];
    yield 'deleting until the text fits' => [$lines . str_repeat(self::KEY_BACKSPACE, 4), ['a', 'b', 'c█']];
    yield 'deleting below the cursor moves the window up' => [$lines . $up . $up . self::KEY_DELETE . self::KEY_DELETE, ['^ 1 more', 'b', 'c█', 'e', '']];
    yield '1 row' => [$lines . $up, ['^ 3 more', 'd█', 'v 1 more'], 1];
  }

  /**
   * Tests that every frame leaves exactly 1 widget on the screen.
   */
  public function testRedrawLeavesNoStaleRows(): void {
    $keystrokes = 'serve hot with cream' . self::KEY_ENTER . 'no nuts' . self::KEY_ENTER . 'late'
      . str_repeat(self::KEY_UP, 6) . 'xy' . str_repeat(self::KEY_DOWN, 4) . str_repeat(self::KEY_BACKSPACE, 14) . self::KEY_CTRL_D;

    $r = $this->runFrames(static fn(): mixed => Prompty::textarea('Note', rows: 2), $keystrokes);

    foreach ($r['frames'] as $frame) {
      $this->assertSame(1, substr_count($frame, 'Note'), $frame);
      $this->assertStringStartsWith(str_contains($frame, '+  ') ? '+  Note' : 'o  Note', $frame);
      $this->assertLessThanOrEqual(1, substr_count($frame, '█'), $frame);

      foreach (explode("\n", $frame) as $row) {
        $this->assertLessThanOrEqual(self::WIDTH, Prompty::width($row), $frame);
      }
    }
  }

  /**
   * Tests that a character is drawn once its last byte arrives.
   */
  public function testCharacterIsDrawnWhole(): void {
    $r = $this->runFrames(static fn(): mixed => Prompty::textarea('Note'), 'é日🍐' . self::KEY_CTRL_D);

    $this->assertSame('é日🍐', $r['result']);
    $this->assertCount(5, $r['frames']);

    foreach ($r['frames'] as $frame) {
      $this->assertMatchesRegularExpression('//u', $frame);
    }
  }

  #[DataProvider('dataProviderSettled')]
  public function testSettled(string $keystrokes, string $expected, array $arguments = []): void {
    $r = $this->runFrames(static fn(): mixed => Prompty::textarea('Note', ...$arguments), $keystrokes);

    $this->assertSame($expected, $r['frames'][count($r['frames']) - 1]);
  }

  public static function dataProviderSettled(): \Iterator {
    $submit = self::KEY_CTRL_D;

    yield 'every line' => ['a' . self::KEY_ENTER . self::KEY_ENTER . 'b' . $submit, "+  Note\n|  a\n|  \n|  b\n|\n"];
    yield 'more lines than rows' => ["a\nb\nc" . $submit, "+  Note\n|  a\n|  b\n|  c\n|\n", ['rows' => 1]];
    yield 'a wrapped line' => ['serve with cream' . $submit, "+  Note\n|  serve with\n|  cream\n|\n"];
    yield 'nothing' => [$submit, "+  Note\n|  \n|\n"];
    yield 'canceled' => ["a\nb" . self::KEY_CTRL_C, "o  Note\n|  a\n|  b\n|  (cancelled\n|  )\n|\n"];
    yield 'canceled with nothing typed' => [self::KEY_ESCAPE, "o  Note\n|  (cancelled\n|  )\n|\n"];
    yield 'canceled on an empty line' => ["a\n" . self::KEY_CTRL_C, "o  Note\n|  a\n|  (cancelled\n|  )\n|\n"];
    yield 'the end of the input' => ['a', "o  Note\n|  a\n|  (cancelled\n|  )\n|\n"];
  }

  public function testCancelledOnEmptyLineWithAnsi(): void {
    $r = $this->promptyRun(static fn(): mixed => Prompty::textarea('Note'), "a\n" . self::KEY_CTRL_C);

    $this->assertStringEndsWith("o  Note\n|  a\n|  (cancelled)\n|\n", $r['output']);
  }

  #[DataProvider('dataProviderKeys')]
  public function testKeys(array $config, array $arguments, string $expected): void {
    $frame = $this->typedFrame('a', $arguments, $config);

    $this->assertStringEndsWith("|  a█\n" . $expected, $frame);
  }

  public static function dataProviderKeys(): \Iterator {
    yield 'legend off' => [[], [], self::HINT];
    yield 'legend on' => [['legend' => TRUE], [], "|\n|  enter new line - ctrl+d submit\n|\n"];
    yield 'below the help' => [[], ['help' => 'Ask the guest.'], "|\n|  Ask the guest.\n" . self::HINT];
  }

  #[DataProvider('dataProviderSubmitLabel')]
  public function testSubmitLabel(string $label, string $expected): void {
    $r = $this->promptyRun(static function () use ($label): mixed {
      Prompty::configure(labels: ['legend_submit' => $label]);

      return Prompty::textarea('Kitchen note');
    }, 'a' . self::KEY_CTRL_D);

    $this->assertStringContainsString("|  a█\n" . $expected . "\r+  ", $r['output']);
  }

  public static function dataProviderSubmitLabel(): \Iterator {
    yield 'changed' => ['ctrl+d send', "|\n|  ctrl+d send\n|\n"];
    yield 'blank' => [' ', "|\n"];
  }

  public function testPlaceholder(): void {
    $this->assertStringContainsString("|\n|  no nuts█\n", $this->typedFrame('', ['placeholder' => "no\nnuts"]));
    $this->assertStringNotContainsString('no nuts', $this->typedFrame('a', ['placeholder' => 'no nuts']));
  }

  public function testDefaultStyle(): void {
    $r = $this->promptyRun(static fn(): mixed => Prompty::textarea('Kitchen note', default: "a\nb"), self::KEY_LEFT . self::KEY_CTRL_D, [
      'output' => static function (string $chunk): void {
        echo str_replace("\033", '~', $chunk);
      },
    ]);

    $this->assertStringContainsString("  ~[2ma~[0m\n", $r['output']);
    $this->assertStringContainsString("  ~[37ma~[0m\n", $r['output']);
  }

  #[DataProvider('dataProviderPaste')]
  public function testPaste(string $keystrokes, string $expected, array $arguments = []): void {
    $r = $this->promptyRun(static fn(): mixed => Prompty::textarea('Kitchen note', ...$arguments), $keystrokes . self::KEY_CTRL_D);

    $this->assertSame($expected, $r['result']);
  }

  public static function dataProviderPaste(): \Iterator {
    $paste = static fn(string $text): string => self::PASTE_START . $text . self::PASTE_END;

    yield 'keeps newlines' => [$paste("no nuts\ncream\n"), "no nuts\ncream\n"];
    yield 'carriage returns' => [$paste("no nuts\rcream\r\nlate"), "no nuts\ncream\nlate"];
    yield 'at the cursor' => ['ab' . self::KEY_LEFT . $paste("1\n2"), "a1\n2b"];
    yield 'replaces the default' => [$paste("1\n2"), "1\n2", ['default' => 'soup']];
    yield 'a submit key in the text' => [$paste("1\x04\n2"), "1\n2"];
    yield 'an escape sequence in the text' => [$paste("1\033[2J\n2"), "1\n2"];
    yield 'nothing printable' => [$paste("\x07") . 'a', 'a'];
    yield 'after a rejected answer' => [self::KEY_CTRL_D . $paste('1'), '1', ['required' => TRUE]];
    yield 'ends the column' => ["abcd\n\nef" . self::KEY_UP . $paste('x') . self::KEY_UP . 'y', "aybcd\nx\nef"];
  }

  public function testRejectedAnswer(): void {
    $r = $this->runFrames(static fn(): mixed => Prompty::textarea('Note', required: 'Type it.', validate: static fn(string $note): ?string => str_contains($note, "\n") ? NULL : '2 lines.'), self::KEY_CTRL_D . self::KEY_LEFT . 'a' . self::KEY_CTRL_D . self::KEY_UP . self::KEY_ENTER . self::KEY_CTRL_D, ['width' => 40]);

    $this->assertSame("a\n", $r['result']);
    $errors = array_map(static fn(string $frame): string => preg_match('/! (.*)/', $frame, $matches) === 1 ? $matches[1] : '', $r['frames']);
    $this->assertSame(['', 'Type it.', 'Type it.', '', '2 lines.', '2 lines.', '', ''], $errors);
  }

  #[DataProvider('dataProviderDiscovered')]
  public function testDiscovered(mixed $discovered, string $expected): void {
    $r = $this->promptyRun(static fn(): mixed => Prompty::textarea('Kitchen note', default: 'soup', discovered: $discovered));

    $this->assertSame($expected, $r['result']);
    $this->assertSame("+  Kitchen note\n|  " . str_replace("\n", "\n|  ", $expected) . "\n|\n", $r['output']);
  }

  public static function dataProviderDiscovered(): \Iterator {
    yield 'lines' => ["no nuts\n\ncream", "no nuts\n\ncream"];
    yield 'not trimmed' => ["  no nuts\ncream \n", "  no nuts\ncream \n"];
    yield 'windows newlines' => ["no nuts\r\ncream", "no nuts\ncream"];
    yield 'control characters' => ["no\tnuts\033[2J\n\x07cream", "no nuts\ncream"];
    yield 'blank' => [" \n ", 'soup'];
    yield 'number' => [12, '12'];
  }

  public function testRejectedDiscovered(): void {
    $this->assertWidgetRejects(
      static fn(): mixed => Prompty::textarea('Kitchen note', discovered: "no nuts\ncream", validate: static fn(string $note): string => 'Too long.'),
      'Discovered value "no nuts cream" for "Kitchen note" is not valid. Too long.',
      output: "o  Kitchen note\n|  no nuts\n|  cream\n|  ! Too long.\n|\n",
    );
  }

  public function testRequiredWithoutInput(): void {
    $this->createAndSetInstance(['interactive' => FALSE]);

    $output = $this->captureOutputThrows(\InvalidArgumentException::class, 'Default value "" for "Kitchen note" is not valid. Required.', static fn(): mixed => Prompty::textarea('Kitchen note', required: TRUE), TRUE);

    $this->assertSame(self::failedOutput('Kitchen note', '', 'Required.'), $output);
  }

  public function testNonInteractive(): void {
    $r = $this->promptyRun(static fn(): mixed => Prompty::textarea('Kitchen note', default: "a\nb"), '', ['interactive' => FALSE]);

    $this->assertSame("a\nb", $r['result']);
    $this->assertSame("+  Kitchen note\n|  a\n|  b\n|\n", $r['output']);
  }

  #[DataProvider('dataProviderInvalidRows')]
  public function testInvalidRows(int $rows): void {
    $this->assertWidgetRejects(static fn(): mixed => Prompty::textarea('Kitchen note', rows: $rows), sprintf('Rows %d for "Kitchen note" is not valid. Use 1 or more rows to show at once.', $rows));
  }

  public static function dataProviderInvalidRows(): \Iterator {
    yield 'none' => [0];
    yield 'negative' => [-1];
  }

  #[Group('module:flow')]
  public function testEnvironment(): void {
    $this->setEnvVars(['note' => "no nuts\ncream"]);

    $r = $this->promptyRun(static fn(): mixed => Prompty::flow()->textarea('note', 'Kitchen note')->run());

    $this->assertSame(['note' => "no nuts\ncream"], $r['result']);
  }

  /**
   * Tests that nested rows keep the bars of the tree.
   */
  #[Group('module:flow')]
  #[Group('module:confirm')]
  public function testNestedInFlow(): void {
    $r = $this->promptyRun(static fn(): mixed => Prompty::flow()
      ->confirm('ask', 'Leave a note?')
      ->children()
        ->textarea('note', 'Kitchen note', rows: static fn(array $results): int => 1)
        ->confirm('send', 'Send?')
      ->end()
      ->run(numbering: FALSE), self::KEY_ENTER . 'a' . self::KEY_ENTER . 'b' . self::KEY_CTRL_D . self::KEY_ENTER);

    $this->assertSame(['ask' => TRUE, 'note' => "a\nb", 'send' => TRUE], $r['result']);
    $this->assertStringContainsString("|  |  ^ 1 more\n|  |  b█\n|  |  \n|  |  \n|  |  ctrl+d submit\n|  |  \n", $r['output']);
    $this->assertStringContainsString("|  +  Kitchen note\n|  |  a\n|  |  b\n|  |  \n", $r['output']);
  }

  /**
   * Tests that a reopened step holds its lines, with the cursor at the end.
   */
  #[Group('module:flow')]
  public function testStepBack(): void {
    $r = $this->promptyRun(static fn(): mixed => Prompty::flow()->textarea('note', 'Kitchen note')->textarea('extra', 'Extra note')->run(), "a\nb" . self::KEY_CTRL_D . self::KEY_CTRL_U . 'c' . self::KEY_CTRL_D . 'd' . self::KEY_CTRL_D);

    $this->assertSame(['note' => "a\nbc", 'extra' => 'd'], $r['result']);
  }

  /**
   * Tests that a back key of Ctrl+D submits a textarea.
   */
  #[Group('module:flow')]
  public function testBackKeyThatSubmits(): void {
    $r = $this->promptyRun(static fn(): mixed => Prompty::flow()
      ->textarea('note', 'Kitchen note')
      ->textarea('extra', 'Extra note')
      ->run(legend: TRUE, back_key: 'ctrl-d'), 'a' . self::KEY_CTRL_D . 'b' . self::KEY_CTRL_D);

    $this->assertSame(['note' => 'a', 'extra' => 'b'], $r['result']);
    $this->assertStringNotContainsString('back', $r['output']);
  }

  #[Group('module:flow')]
  #[Group('module:text')]
  public function testBackKeyThatSubmitsStillStepsBackElsewhere(): void {
    $r = $this->promptyRun(static fn(): mixed => Prompty::flow()
      ->textarea('note', 'Kitchen note')
      ->text('dish', 'Dish')
      ->run(legend: TRUE, back_key: 'ctrl-d'), 'a' . self::KEY_CTRL_D . self::KEY_CTRL_D . 'b' . self::KEY_CTRL_D . 'tart' . self::KEY_ENTER);

    $this->assertSame(['note' => 'ab', 'dish' => 'tart'], $r['result']);
    $this->assertStringContainsString('enter confirm - ctrl+d back', $r['output']);
  }

  #[Group('module:flow')]
  public function testStepProvider(): void {
    $step = new PromptyFlowBuilderTestStep('textarea', ['label' => 'Kitchen note', 'rows' => 2]);

    $r = $this->promptyRun(static fn(): mixed => Prompty::flow()->add($step)->run(), "a\nb" . self::KEY_CTRL_D);

    $this->assertSame(['dessert' => "a\nb"], $r['result']);
  }

}
