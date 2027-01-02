<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty\Tests\Unit\Prompty;

use AlexSkrypnyk\Prompty\Prompty;
use AlexSkrypnyk\Prompty\PromptyControl;
use AlexSkrypnyk\Prompty\PromptyInputBuffer;
use AlexSkrypnyk\Prompty\PromptyKeyReader;
use AlexSkrypnyk\Prompty\PromptyLayout;
use AlexSkrypnyk\Prompty\PromptyRuntime;
use AlexSkrypnyk\Prompty\PromptyText;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversClassesThatExtendClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests for reading and sanitising input.
 *
 * The readKey() method turns input bytes into key names, including the escape
 * sequences a terminal sends for cursor keys. Control characters in values,
 * labels and messages are filtered to printable text before rendering, and an
 * exhausted input stream yields the 'eof' sentinel that cancels a widget
 * instead of blocking.
 */
#[CoversClass(Prompty::class)]
#[CoversClass(PromptyControl::class)]
#[CoversClass(PromptyInputBuffer::class)]
#[CoversClass(PromptyKeyReader::class)]
#[CoversClass(PromptyLayout::class)]
#[CoversClass(PromptyText::class)]
#[CoversClassesThatExtendClass(PromptyControl::class)]
#[Group('unit')]
#[Group('module:base')]
final class PromptyInputTest extends PromptyTestCase {

  protected const array COURSES = ['starter' => 'Starter', 'main' => 'Main'];

  protected const array EXTRAS = ['bread' => 'Bread', 'olives' => 'Olives'];

  protected function setUp(): void {
    parent::setUp();
    $this->createAndSetInstance();
  }

  #[DataProvider('dataProviderPrintable')]
  public function testPrintable(string $text, string $expected): void {
    $p = $this->createInstance();

    $this->assertSame($expected, $this->promptyRuntime($p)->text->printable($text));
  }

  public static function dataProviderPrintable(): \Iterator {
    yield 'plain text' => ['plum compote', 'plum compote'];
    yield 'newline' => ["first\nsecond", 'first second'];
    yield 'carriage return' => ["over\rwrite", 'over write'];
    yield 'windows newline' => ["first\r\nsecond", 'first second'];
    yield 'tab' => ["first\tsecond", 'first second'];
    yield 'run of newlines' => ["first\n\n\nsecond", 'first second'];
    yield 'erase line sequence' => ["a\033[2Kb", 'ab'];
    yield 'color sequence' => ["\033[31mred\033[0m", 'red'];
    yield 'color sequence with colon sub-parameters' => ["\033[38:5:196mred\033[0m", 'red'];
    yield 'csi with a private marker' => ["a\033[>cb", 'ab'];
    yield 'csi with a less-than marker' => ["a\033[<0;3;4Mb", 'ab'];
    yield 'csi with an intermediate byte' => ["a\033[2 qb", 'ab'];
    yield 'csi with only an intermediate byte' => ["a\033[ qb", 'ab'];
    yield 'csi ending in a tilde' => ["a\033[3~b", 'ab'];
    yield 'csi ending in an at sign' => ["a\033[2@b", 'ab'];
    yield 'csi cut short' => ["a\033[31", 'a[31'];
    yield 'osc ended by a bell' => ["a\033]0;Pear tart\007b", 'ab'];
    yield 'osc ended by a string terminator' => ["a\033]0;Pear tart\033\\b", 'ab'];
    yield 'osc cut short' => ["a\033]0;Pear tart", 'a'];
    yield 'osc cut short by another sequence' => ["a\033]0;Pear tart\033[31mb", 'ab'];
    yield 'device control string' => ["a\033Pq#0\033\\b", 'ab'];
    yield 'application program command' => ["a\033_Gf=1\033\\b", 'ab'];
    yield 'lone escape' => ["a\033b", 'ab'];
    yield 'bell' => ["a\x07b", 'ab'];
    yield 'delete' => ["a\x7fb", 'ab'];
    yield 'c1 sequence introducer' => ["pear\u{009B}2Ktart", 'pear2Ktart'];
    yield 'c1 next line' => ["pear\u{0085}tart", 'peartart'];
    yield 'multibyte character holding a c1 byte' => ["pi\u{0105}tek", "pi\u{0105}tek"];
    yield 'right-to-left override' => ["menu\u{202E}txt.hs", 'menutxt.hs'];
    yield 'directional embeddings' => ["\u{202A}pear\u{202B} tart\u{202C}\u{202D}", 'pear tart'];
    yield 'directional isolates' => ["\u{2066}pear\u{2067} \u{2068}tart\u{2069}", 'pear tart'];
    yield 'directional marks are kept' => ["pear\u{200F} \u{200E}tart", "pear\u{200F} \u{200E}tart"];
    yield 'override inside another in text that is not valid utf8' => ["a\xE2\u{202E}\x80\xAEb", "a\xE2 \xAEb"];
    yield 'multibyte character holding a csi byte' => ["\u{069B}tart", "\u{069B}tart"];
    yield 'text that is not valid utf8' => ["pear\xC3\x28tart\x07", "pear\xC3\x28tart"];
    yield 'c1 sequences in text that is not valid utf8' => ["x\xFF\u{009B}2J\u{009D}0;tart\u{009C}", "x\xFF2J0;tart"];
    yield 'c1 pair formed by a removed c1 pair' => ["pear\xC2\u{009B}\x9Btart", 'peartart'];
    yield 'c1 pair formed by a removed control byte' => ["pear\xC2\x07\x9Btart", 'peartart'];
    yield 'deeply nested c1 pairs' => [str_repeat("\xC2", 64000) . str_repeat("\x9B", 64000) . 'tart', 'tart'];
    yield 'c1 pair after a kept 0xC2 character' => ["\u{00A9}\u{009B}tart", "\u{00A9}tart"];
    yield 'invalid byte before a multibyte character' => ["\xFFpi\u{0105}tek", "\xFFpi\u{0105}tek"];
    yield 'lone c1 byte' => ["pear\x9B2Ktart", 'pear2Ktart'];
    yield 'lone c1 byte after an invalid byte' => ["x\xFF\x9B2Jtart", "x\xFF2Jtart"];
    yield 'lone c1 bytes around a c1 pair' => ["pear\x9D\u{009B}\x9Ctart", 'peartart'];
    yield 'cut short sequence ending in a c1 byte' => ["pear\xE2\x9Btart", "pear\xE2tart"];
    yield 'multibyte character beside a lone c1 byte' => ["pi\u{0105}tek\x9D0;tart", "pi\u{0105}tek0;tart"];
    yield 'four-byte character holding c1 bytes beside a lone c1 byte' => ["\u{1F350}\x90tart", "\u{1F350}tart"];
    yield 'nothing to strip' => ['', ''];
  }

  #[DataProvider('dataProviderTextReturnsPrintableText')]
  #[Group('module:text')]
  public function testTextReturnsPrintableText(string $discovered, string $expected): void {
    $result = NULL;
    $this->captureOutput(function () use ($discovered, &$result): void {
      $result = Prompty::text('Dish name', discovered: $discovered);
    });

    $this->assertSame($expected, $result);
  }

  public static function dataProviderTextReturnsPrintableText(): \Iterator {
    yield 'newline' => ["first\nsecond", 'first second'];
    yield 'carriage return' => ["over\rwrite", 'over write'];
    yield 'erase line sequence' => ["a\033[2Kb", 'ab'];
  }

  #[DataProvider('dataProviderNewlineKeepsTheTreeIntact')]
  #[Group('module:text')]
  #[Group('module:select')]
  public function testNewlineKeepsTheTreeIntact(\Closure $widget, string $expected_result, string $expected_output): void {
    $result = NULL;
    $output = $this->captureOutput(function () use ($widget, &$result): void {
      $result = $widget();
    });

    $this->assertSame($expected_result, $result);
    $this->assertSame($expected_output, $output);
  }

  public static function dataProviderNewlineKeepsTheTreeIntact(): \Iterator {
    $value = fn(): mixed => Prompty::text('Dish name', discovered: "first\nsecond");
    $label = fn(): mixed => Prompty::text("Dish\nname", discovered: 'plum compote');
    $option_label = fn(): mixed => Prompty::select('Course', options: ['alpha' => "Al\npha", 'main' => 'Main'], discovered: 'alpha');

    yield 'newline in the value' => [$value, 'first second', "+  Dish name\n|  first second\n|\n"];
    yield 'newline in the label' => [$label, 'plum compote', "+  Dish name\n|  plum compote\n|\n"];
    yield 'newline in an option label' => [$option_label, 'alpha', "+  Course\n|  Al pha\n|\n"];
  }

  #[DataProvider('dataProviderInteractiveOutputIsPrintable')]
  #[Group('module:text')]
  #[Group('module:select')]
  public function testInteractiveOutputIsPrintable(\Closure $widget, string $keystrokes, mixed $expected, ?string $contains, ?string $not_contains): void {
    $r = $this->promptyRun($widget, $keystrokes);

    $this->assertSame($expected, $r['result']);

    if ($contains !== NULL) {
      $this->assertStringContainsString($contains, $r['output']);
    }

    if ($not_contains !== NULL) {
      $this->assertStringNotContainsString($not_contains, $r['output']);
    }
  }

  public static function dataProviderInteractiveOutputIsPrintable(): \Iterator {
    $select = fn(): mixed => Prompty::select('Course', options: ['alpha' => "Al\npha", 'main' => 'Main']);
    $text_with_default = fn(): mixed => Prompty::text('Dish name', default: "first\nsecond");
    $text = fn(): mixed => Prompty::text('Dish name');

    yield 'focused option label' => [$select, self::KEY_ENTER, 'alpha', 'Al pha', "Al\npha"];
    yield 'cancelled value' => [$text_with_default, self::KEY_CTRL_C, NULL, 'first second', NULL];
    // A paste delivers a character as its bytes, the same way typing does, so
    // a control character can arrive through the input buffer.
    yield 'typed control character' => [$text, "pear\u{0085}tart" . self::KEY_ENTER, 'peartart', NULL, "\u{0085}"];
  }

  #[Group('module:text')]
  public function testDescriptionKeepsItsOwnLineBreaks(): void {
    // A description renders while the widget is active, so this drives it with
    // keystrokes rather than resolving it from a discovered value.
    $r = $this->promptyRun(fn(): mixed => Prompty::text('Dish name', description: "Written on the ticket.\nAnd on the board."), 'plum compote' . self::KEY_ENTER);

    $this->assertStringContainsString('|  Written on the ticket.', $r['output']);
    $this->assertStringContainsString('|  And on the board.', $r['output']);
  }

  public function testConfiguredCancelLabelIsPrintable(): void {
    $p = $this->createAndSetInstance(['labels' => ['yes' => 'Yes', 'no' => 'No', 'cancelled' => "cancel\nled", 'none' => 'None', 'separator' => '/']]);

    $lines = $this->promptyRuntime($p)->layout->cancelled('Dish name', 'plum compote', 0, []);

    $this->assertSame('|  plum compote cancel led', $this->stripAnsi($lines[1]));
  }

  #[Group('module:confirm')]
  public function testConfiguredConfirmLabelsArePrintable(): void {
    $this->createAndSetInstance(['labels' => ['yes' => "A\nye", 'no' => "N\033[2Kay", 'cancelled' => '(cancelled)', 'none' => 'None', 'separator' => '/']]);

    $r = $this->promptyRun(fn(): mixed => Prompty::confirm('Send order?'), self::KEY_ENTER, ['labels' => ['yes' => "A\nye", 'no' => "N\033[2Kay", 'cancelled' => '(cancelled)', 'none' => 'None', 'separator' => '/']]);

    $this->assertStringContainsString('A ye', $r['output']);
    $this->assertStringContainsString('Nay', $r['output']);
    $this->assertStringNotContainsString("A\nye", $r['output']);
  }

  public function testIntroAndOutroArePrintable(): void {
    $output = $this->captureOutput(function (): void {
      Prompty::intro("Kitchen\norder");
      Prompty::outro("Order\nsent");
    });

    $this->assertStringContainsString('Kitchen order', $output);
    $this->assertStringContainsString('Order sent', $output);
  }

  #[DataProvider('dataProviderWidgetCancelsAtEndOfInput')]
  #[Group('module:text')]
  #[Group('module:multiselect')]
  #[Group('module:confirm')]
  #[Group('module:select')]
  public function testWidgetCancelsAtEndOfInput(\Closure $widget, string $keystrokes): void {
    $r = $this->promptyRun($widget, $keystrokes);

    $this->assertNull($r['result']);
    $this->assertStringContainsString('(cancelled)', $r['output']);
  }

  public static function dataProviderWidgetCancelsAtEndOfInput(): \Iterator {
    $text = fn(): mixed => Prompty::text('Dish name', placeholder: 'pear tart');
    $select = fn(): mixed => Prompty::select('Course', options: self::COURSES);
    $multiselect = fn(): mixed => Prompty::multiselect('Extras', options: self::EXTRAS);
    $confirm = fn(): mixed => Prompty::confirm('Send order?');

    yield 'text, nothing to read' => [$text, ''];
    yield 'text, input runs out' => [$text, 'plum compote'];
    yield 'select, nothing to read' => [$select, ''];
    yield 'select, input runs out' => [$select, self::KEY_DOWN];
    yield 'multiselect, nothing to read' => [$multiselect, ''];
    yield 'multiselect, input runs out' => [$multiselect, self::KEY_SPACE];
    yield 'confirm, nothing to read' => [$confirm, ''];
    yield 'confirm, input runs out' => [$confirm, self::KEY_LEFT];
  }

  #[DataProvider('dataProviderStandaloneWidgetCancelsAtEndOfInput')]
  #[Group('module:text')]
  #[Group('module:multiselect')]
  #[Group('module:suggest')]
  #[Group('module:confirm')]
  #[Group('module:select')]
  public function testStandaloneWidgetCancelsAtEndOfInput(\Closure $widget): void {
    $stream = $this->installKeystrokes('', FALSE);

    $result = NULL;
    $output = $this->captureOutput(function () use ($widget, &$result): void {
      $result = $widget();
    });

    $this->assertNull($result);
    $this->assertStringContainsString('(cancelled)', $output);

    fclose($stream);
  }

  public static function dataProviderStandaloneWidgetCancelsAtEndOfInput(): \Iterator {
    yield 'text' => [static fn(): mixed => Prompty::text('Dish name', placeholder: 'pear tart')];
    yield 'select' => [static fn(): mixed => Prompty::select('Course', options: self::COURSES)];
    yield 'multiselect' => [static fn(): mixed => Prompty::multiselect('Course', options: self::COURSES)];
    yield 'suggest' => [static fn(): mixed => Prompty::suggest('Dish', options: ['Pear Tart', 'Onion Soup'])];
    yield 'confirm' => [static fn(): mixed => Prompty::confirm('Send order?')];
  }

  #[Group('module:text')]
  #[Group('module:select')]
  #[Group('module:flow')]
  public function testFlowCancelsWhenInputRunsOut(): void {
    $this->clearEnvVars(['dish', 'course']);

    $r = $this->promptyRun(fn(): mixed => Prompty::flow()
      ->text('dish', 'Dish name', placeholder: 'pear tart')
      ->select('course', 'Course', options: self::COURSES)
      ->run(cancelled: 'Order cancelled.', unicode: FALSE), 'plum compote' . self::KEY_ENTER);

    $this->assertNull($r['result']);
    $this->assertStringContainsString('plum compote', $r['output']);
    $this->assertStringContainsString('Order cancelled.', $r['output']);
  }

  /**
   * Read every key from a memory stream.
   *
   * @param string $input
   *   Raw bytes in the stream.
   * @param list<string> $expected
   *   The keys read, ending with the 'eof' that the end of the stream yields.
   */
  #[DataProvider('dataProviderReadKey')]
  #[Group('module:input')]
  public function testReadKey(string $input, array $expected): void {
    $stream = fopen('php://memory', 'r+');
    $this->assertIsResource($stream);
    fwrite($stream, $input);
    rewind($stream);
    $runtime = new PromptyRuntime();
    $runtime->readFrom($stream);
    $reader = new PromptyKeyReader($runtime);

    $keys = [];

    while (count($keys) < count($expected)) {
      $keys[] = $reader->readKey();
    }

    $this->assertSame($expected, $keys);

    fclose($stream);
  }

  public static function dataProviderReadKey(): \Iterator {
    yield 'exhausted stream' => ['', ['eof']];
    yield 'interrupt' => [self::KEY_CTRL_C, ['ctrl-c', 'eof']];
    yield 'line feed' => ["\n", ['enter', 'eof']];
    yield 'carriage return' => ["\r", ['enter', 'eof']];
    yield 'delete byte' => ["\x7f", ['backspace', 'eof']];
    yield 'backspace byte' => ["\x08", ['backspace', 'eof']];
    yield 'tab' => [self::KEY_TAB, ['tab', 'eof']];
    yield 'space' => [self::KEY_SPACE, ['space', 'eof']];
    yield 'printable character' => ['x', ['x', 'eof']];
    yield 'multibyte character' => ["\u{0105}", ["\xC4", "\x85", 'eof']];
    yield 'lone escape' => [self::KEY_ESCAPE, ['escape', 'eof']];
    yield 'alt and a letter' => ["\x1bx", ['unknown', 'eof']];
    yield 'alt and a letter, then a key' => ["\x1bxy", ['unknown', 'y', 'eof']];
    yield 'alt and a multibyte character, then a key' => ["\x1b\u{0105}y", ['unknown', 'y', 'eof']];
    yield 'alt and enter' => ["\x1b\r", ['unknown', 'eof']];
    yield 'alt and space' => ["\x1b ", ['unknown', 'eof']];
    yield 'alt and tab' => ["\x1b\t", ['unknown', 'eof']];
    yield 'alt and ctrl-c' => ["\x1b\x03", ['unknown', 'eof']];
    yield 'alt and ctrl-w' => ["\x1b\x17", ['unknown', 'eof']];
    yield 'alt and escape' => ["\x1b\x1b", ['unknown', 'eof']];
    yield 'alt and backspace' => [self::KEY_ALT_BACKSPACE, ['word-backspace', 'eof']];
    yield 'alt and the backspace byte' => ["\x1b\x08", ['word-backspace', 'eof']];
    yield 'alt and b' => [self::KEY_ALT_B, ['word-left', 'eof']];
    yield 'alt, shift and b' => ["\x1bB", ['word-left', 'eof']];
    yield 'alt and f' => [self::KEY_ALT_F, ['word-right', 'eof']];
    yield 'alt, shift and f' => ["\x1bF", ['word-right', 'eof']];
    yield 'alt and left' => [self::KEY_ALT_LEFT, ['word-left', 'eof']];
    yield 'alt and right' => [self::KEY_ALT_RIGHT, ['word-right', 'eof']];
    yield 'alt and left as meta' => ["\x1b[1;9D", ['word-left', 'eof']];
    yield 'alt and right as meta' => ["\x1b[1;9C", ['word-right', 'eof']];
    yield 'alt and left after a second escape byte' => ["\x1b" . self::KEY_LEFT, ['word-left', 'eof']];
    yield 'alt and right after a second escape byte' => ["\x1b\x1bOC", ['word-right', 'eof']];
    yield 'alt and up after a second escape byte' => ["\x1b" . self::KEY_UP, ['unknown', 'eof']];
    yield 'ctrl and left' => [self::KEY_CTRL_LEFT, ['word-left', 'eof']];
    yield 'ctrl and right' => [self::KEY_CTRL_RIGHT, ['word-right', 'eof']];
    yield 'shift and left' => ["\x1b[1;2D", ['unknown', 'eof']];
    yield 'ctrl keys' => [self::KEY_CTRL_A . self::KEY_CTRL_E . self::KEY_CTRL_K . self::KEY_CTRL_R . self::KEY_CTRL_W, ['ctrl-a', 'ctrl-e', 'ctrl-k', 'ctrl-r', 'ctrl-w', 'eof']];
    yield 'up' => [self::KEY_UP, ['up', 'eof']];
    yield 'down' => [self::KEY_DOWN, ['down', 'eof']];
    yield 'right' => [self::KEY_RIGHT, ['right', 'eof']];
    yield 'left' => [self::KEY_LEFT, ['left', 'eof']];
    yield 'up in application mode' => ["\x1bOA", ['up', 'eof']];
    yield 'down in application mode' => ["\x1bOB", ['down', 'eof']];
    yield 'right in application mode' => ["\x1bOC", ['right', 'eof']];
    yield 'left in application mode' => ["\x1bOD", ['left', 'eof']];
    yield 'home' => [self::KEY_HOME, ['home', 'eof']];
    yield 'end' => [self::KEY_END, ['end', 'eof']];
    yield 'home in application mode' => ["\x1bOH", ['home', 'eof']];
    yield 'end in application mode' => ["\x1bOF", ['end', 'eof']];
    yield 'home on the linux console' => ["\x1b[1~", ['home', 'eof']];
    yield 'end on the linux console' => ["\x1b[4~", ['end', 'eof']];
    yield 'home on rxvt' => ["\x1b[7~", ['home', 'eof']];
    yield 'end on rxvt' => ["\x1b[8~", ['end', 'eof']];
    yield 'delete key' => [self::KEY_DELETE, ['delete', 'eof']];
    yield 'page up' => [self::KEY_PAGE_UP, ['page-up', 'eof']];
    yield 'page down' => [self::KEY_PAGE_DOWN, ['page-down', 'eof']];
    yield 'page up with ctrl' => ["\x1b[5;5~", ['unknown', 'eof']];
    yield 'alt and page down after a second escape byte' => ["\x1b" . self::KEY_PAGE_DOWN, ['unknown', 'eof']];
    yield 'insert key' => ["\x1b[2~", ['unknown', 'eof']];
    yield 'up with shift' => ["\x1b[1;2A", ['unknown', 'eof']];
    yield 'function key' => ["\x1bOP", ['unknown', 'eof']];
    yield 'key after a cursor key' => [self::KEY_DOWN . 'x', ['down', 'x', 'eof']];
    yield 'key after an unrecognised sequence' => ["\x1b[2~x", ['unknown', 'x', 'eof']];
    yield 'sequence cut short' => ["\x1b[", ['unknown', 'eof']];
    yield 'sequence cut short after a parameter' => ["\x1b[1;", ['unknown', 'eof']];
    yield 'application mode sequence cut short' => ["\x1bO", ['unknown', 'eof']];
  }

  /**
   * Read keys from a live stream that receives bytes between reads.
   *
   * @param list<string> $writes
   *   Bytes written to the stream before each read.
   * @param list<string> $expected
   *   The key each read returns.
   */
  #[DataProvider('dataProviderReadKeyFromLiveStream')]
  #[Group('module:input')]
  public function testReadKeyFromLiveStream(array $writes, array $expected): void {
    // Windows has no Unix domain sockets, and PHP pairs loopback sockets there.
    $sockets = stream_socket_pair(PHP_OS_FAMILY === 'Windows' ? STREAM_PF_INET : STREAM_PF_UNIX, STREAM_SOCK_STREAM, STREAM_IPPROTO_IP);
    $this->assertIsArray($sockets);
    [$input, $sender] = $sockets;
    // A read that waits for a byte the test never sends gives up after this,
    // so a regression fails the test instead of holding the suite.
    stream_set_timeout($input, 5);

    $runtime = new PromptyRuntime();
    $runtime->readFrom($input);
    $reader = new PromptyKeyReader($runtime);

    $keys = [];

    foreach ($writes as $write) {
      fwrite($sender, $write);
      $started = microtime(TRUE);
      $keys[] = $reader->readKey();

      $this->assertLessThan(1, microtime(TRUE) - $started, 'readKey() waited for bytes that had not been sent.');
    }

    $this->assertSame($expected, $keys);

    fclose($input);
    fclose($sender);
  }

  public static function dataProviderReadKeyFromLiveStream(): \Iterator {
    yield 'lone escape, then a key' => [[self::KEY_ESCAPE, 'x'], ['escape', 'x']];
    yield 'cursor key' => [[self::KEY_UP], ['up']];
    yield 'alt and a letter' => [["\x1bx"], ['unknown']];
    yield 'alt and a multibyte character, then a key' => [["\x1b\u{0105}", 'x'], ['unknown', 'x']];
    yield 'alt and backspace, then a key' => [[self::KEY_ALT_BACKSPACE, 'x'], ['word-backspace', 'x']];
    yield 'alt and escape, then a key' => [["\x1b\x1b", 'x'], ['unknown', 'x']];
    yield 'sequence cut short, then the rest' => [["\x1b[", 'A'], ['unknown', 'A']];
  }

  #[DataProvider('dataProviderAltKeyDoesNotCancel')]
  #[Group('module:text')]
  #[Group('module:multiselect')]
  #[Group('module:suggest')]
  #[Group('module:confirm')]
  #[Group('module:select')]
  #[Group('module:pause')]
  public function testAltKeyDoesNotCancel(\Closure $widget, mixed $expected): void {
    foreach (["\x1bx", "\x1by", "\x1b ", "\x1b\r", "\x1b\t", "\x1b\x03", "\x1b\u{0105}", self::KEY_ALT_LEFT, self::KEY_ALT_RIGHT, self::KEY_ALT_B, self::KEY_ALT_F] as $key) {
      $r = $this->promptyRun($widget, $key . self::KEY_ENTER);

      $this->assertSame($expected, $r['result'], sprintf('Key %s changed the answer.', bin2hex($key)));
    }
  }

  public static function dataProviderAltKeyDoesNotCancel(): \Iterator {
    yield 'text' => [static fn(): mixed => Prompty::text('Dish name', default: 'pear tart'), 'pear tart'];
    yield 'suggest' => [static fn(): mixed => Prompty::suggest('Dish', options: ['Onion Soup'], default: 'pear tart'), 'pear tart'];
    yield 'select' => [static fn(): mixed => Prompty::select('Course', options: self::COURSES), 'starter'];
    yield 'multiselect' => [static fn(): mixed => Prompty::multiselect('Extras', options: self::EXTRAS), []];
    yield 'confirm' => [static fn(): mixed => Prompty::confirm('Send order?', default: FALSE), FALSE];
    yield 'pause' => [static fn(): mixed => Prompty::pause('Press any key'), TRUE];
    yield 'pause, enter only' => [static fn(): mixed => Prompty::pause('Press Enter', enter_only: TRUE), TRUE];
  }

  #[DataProvider('dataProviderCancelKey')]
  #[Group('module:text')]
  public function testCancelKey(string $keystrokes, ?string $expected): void {
    $r = $this->promptyRun(fn(): mixed => Prompty::text('Dish name', default: 'tart'), $keystrokes);

    $this->assertSame($expected, $r['result']);
  }

  public static function dataProviderCancelKey(): \Iterator {
    yield 'interrupt' => ["\x03", NULL];
    yield 'escape' => [self::KEY_ESCAPE, NULL];
    yield 'end of input' => ['', NULL];
    yield 'enter' => [self::KEY_ENTER, 'tart'];
    yield 'space' => [self::KEY_SPACE . self::KEY_ENTER, ' '];
    yield 'printable character' => ['x' . self::KEY_ENTER, 'x'];
  }

}
