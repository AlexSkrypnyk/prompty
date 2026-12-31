<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty\Tests\Unit\Prompty;

use AlexSkrypnyk\Prompty\Prompty;
use AlexSkrypnyk\Prompty\PromptyControl;
use AlexSkrypnyk\Prompty\PromptyInputBuffer;
use AlexSkrypnyk\Prompty\PromptyKeyReader;
use AlexSkrypnyk\Prompty\PromptyRuntime;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversClassesThatExtendClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests for text that a terminal wraps in paste markers.
 */
#[CoversClass(PromptyControl::class)]
#[CoversClass(PromptyInputBuffer::class)]
#[CoversClass(PromptyKeyReader::class)]
#[CoversClass(PromptyRuntime::class)]
#[CoversClassesThatExtendClass(PromptyControl::class)]
#[Group('unit')]
#[Group('module:input')]
final class PromptyPasteTest extends PromptyTestCase {

  protected const string START = "\033[200~";

  protected const string END = "\033[201~";

  /**
   * Tests the keys and pasted texts read from a memory stream.
   *
   * @param string $input
   *   Raw bytes in the stream.
   * @param list<string> $expected
   *   The keys read, with each paste as its text in brackets.
   */
  #[DataProvider('dataProviderReadPaste')]
  public function testReadPaste(string $input, array $expected): void {
    $stream = fopen('php://memory', 'r+');
    $this->assertIsResource($stream);
    fwrite($stream, $input);
    rewind($stream);

    $this->assertSame($expected, $this->readKeys($stream));

    fclose($stream);
  }

  /**
   * Tests a stream that delivers bytes as a terminal does.
   *
   * @param string $input
   *   Raw bytes in the stream.
   * @param list<string> $expected
   *   The keys read, with each paste as its text in brackets.
   */
  #[DataProvider('dataProviderReadPasteFromLiveStream')]
  public function testReadPasteFromLiveStream(string $input, array $expected): void {
    [$stream, $sender] = $this->createSockets();
    fwrite($sender, $input);
    fclose($sender);

    $this->assertSame($expected, $this->readKeys($stream));

    fclose($stream);
  }

  public static function dataProviderReadPasteFromLiveStream(): \Iterator {
    $keys = self::KEY_ENTER . 'y' . self::KEY_ENTER;

    yield '2 lines, then keys' => [self::START . "No nuts\nyes" . self::END . 'x' . self::KEY_DOWN, ["[No nuts\nyes]", 'x', 'down', 'eof']];
    yield 'end marker in the text' => [self::START . 'a' . self::END . $keys . self::END . 'x', ['[a' . self::END . $keys . ']', 'x', 'eof']];
    yield '2 end markers in the text' => [self::START . 'a' . self::END . 'b' . self::END . $keys . self::END, ['[a' . self::END . 'b' . self::END . $keys . ']', 'eof']];
    yield 'end and start markers in the text' => [self::START . 'a' . self::END . $keys . self::START . 'b' . self::END, ['[a' . self::END . $keys . self::START . 'b]', 'eof']];
    yield 'paste cut short' => [self::START . "a\nb", ["[a\nb]", 'eof']];
  }

  public static function dataProviderReadPaste(): \Iterator {
    $paste = static fn(string $text): string => self::START . $text . self::END;

    yield '2 lines' => [$paste("No nuts\nyes"), ["[No nuts\nyes]", 'eof']];
    yield 'nothing' => [$paste(''), ['[]', 'eof']];
    yield 'text that names a key' => [$paste('enter'), ['[enter]', 'eof']];
    yield 'keys around a paste' => ['a' . $paste('b') . self::KEY_DOWN . "\n", ['a', '[b]', 'down', 'enter', 'eof']];
    yield '2 pastes' => [$paste('a') . $paste('b') . 'c', ['[a]', '[b]', 'c', 'eof']];
    yield 'keys between 2 pastes' => [$paste('a') . "x\n" . $paste('b') . 'c', ['[a]', 'x', 'enter', '[b]', 'c', 'eof']];
    yield 'interrupt and escape' => [$paste("a\x03b\x1bc"), ["[a\x03b\x1bc]", 'eof']];
    yield 'start marker' => [$paste('a' . self::START . 'b'), ['[a' . self::START . 'b]', 'eof']];
    yield 'paste right after an escape' => [self::KEY_ESCAPE . $paste("a\nb"), ["[a\nb]", 'eof']];
    yield 'end marker cut short' => [$paste("a\033[201b"), ["[a\033[201b]", 'eof']];
    yield 'paste cut short' => [self::START . "a\nb", ["[a\nb]", 'eof']];
    yield 'end marker without a paste' => [self::END . 'x', ['unknown', 'x', 'eof']];
  }

  /**
   * Tests that bytes read ahead reach the reader of the next control.
   */
  public function testBytesReadAheadReachTheNextReader(): void {
    [$stream, $sender] = $this->createSockets();
    fwrite($sender, self::START . 'a' . self::END . self::KEY_UP . 'x');
    $runtime = new PromptyRuntime();
    $runtime->readFrom($stream);

    $this->assertSame('paste', (new PromptyKeyReader($runtime))->readKey());
    $this->assertSame('up', (new PromptyKeyReader($runtime))->readKey());
    $this->assertSame('x', $runtime->unread);

    $runtime->readFrom(NULL);
    $this->assertSame('', $runtime->unread, 'Another stream does not return bytes of the first one.');

    fclose($stream);
    fclose($sender);
  }

  #[DataProvider('dataProviderPasteIntoBuffer')]
  public function testPasteIntoBuffer(string $text, bool $is_default, array $expected, bool $is_inserted): void {
    $runtime = $this->promptyRuntime($this->createInstance());
    $buffer = new PromptyInputBuffer($runtime->text, $runtime->style, 'pear', '', $is_default);

    if (!$is_default) {
      $buffer->edit('left');
    }

    $this->assertSame($is_inserted, $buffer->paste($text));
    $this->assertSame($expected, [$this->getProperty($buffer, 'before'), $this->getProperty($buffer, 'after')]);
  }

  public static function dataProviderPasteIntoBuffer(): \Iterator {
    yield 'at the cursor' => ['XY', FALSE, ['peaXY', 'r'], TRUE];
    yield 'replaces an untouched default' => ['plum', TRUE, ['plum', ''], TRUE];
    yield 'newline and tab' => ["a\nb\tc", TRUE, ['a b c', ''], TRUE];
    yield 'windows newlines' => ["a\r\nb\r\n", TRUE, ['a b', ''], TRUE];
    yield 'trailing newline' => ["plum\n", TRUE, ['plum', ''], TRUE];
    yield 'trailing space' => ["plum \n", TRUE, ['plum ', ''], TRUE];
    yield 'escape sequences' => ["a\033[2Kb\033]0;Tart\007c" . self::END, TRUE, ['abc', ''], TRUE];
    yield 'control characters' => ["a\x03b\u{009B}c", TRUE, ['abc', ''], TRUE];
    yield 'multibyte characters' => ["pi\u{0105}tek", TRUE, ["pi\u{0105}tek", ''], TRUE];
    yield 'only newlines keep the default' => ["\n\r\n", TRUE, ['pear', ''], FALSE];
    yield 'nothing' => ['', FALSE, ['pea', 'r'], FALSE];
  }

  /**
   * Tests that a pasted newline neither submits nor reaches the next step.
   */
  #[Group('module:flow')]
  #[Group('module:text')]
  #[Group('module:confirm')]
  public function testPasteIntoFlow(): void {
    $this->clearEnvVars(['note', 'send']);

    $r = $this->promptyRun(static fn(): mixed => Prompty::flow()
      ->text('note', 'Kitchen note')
      ->confirm('send', 'Send order?', default: FALSE)
      ->run(), self::START . "No nuts\nyes, cream on the side\n" . self::END . self::KEY_ENTER . self::KEY_ENTER);

    $this->assertSame(['note' => 'No nuts yes, cream on the side', 'send' => FALSE], $r['result']);
  }

  #[Group('module:text')]
  public function testPasteClearsTheError(): void {
    $r = $this->promptyRun(static fn(): mixed => Prompty::text('Dish name', required: 'Name the dish.'), self::KEY_ENTER . self::START . "\n" . self::END . self::START . 'tart' . self::END . self::KEY_ENTER);

    $this->assertSame('tart', $r['result']);
    $this->assertSame(1, substr_count($r['output'], 'Name the dish.'));
  }

  #[DataProvider('dataProviderPasteIntoSuggest')]
  #[Group('module:suggest')]
  public function testPasteIntoSuggest(string $keystrokes, string $expected): void {
    $r = $this->promptyRun(static fn(): mixed => Prompty::suggest('Dish', options: ['Pear Tart', 'Plum Compote']), $keystrokes . self::KEY_ENTER);

    $this->assertSame($expected, $r['result']);
  }

  public static function dataProviderPasteIntoSuggest(): \Iterator {
    $paste = self::START . "plum\n" . self::END;

    yield 'text' => [$paste, 'plum'];
    yield 'filters the suggestions' => [$paste . self::KEY_DOWN, 'Plum Compote'];
    yield 'clears the focus' => [self::KEY_DOWN . $paste, 'plum'];
    yield 'only a newline keeps the focus' => [self::KEY_DOWN . self::START . "\n" . self::END, 'Pear Tart'];
  }

  /**
   * Tests that a widget without a text input neither changes nor redraws.
   */
  #[DataProvider('dataProviderPasteIsIgnored')]
  #[Group('module:select')]
  #[Group('module:multiselect')]
  #[Group('module:confirm')]
  #[Group('module:pause')]
  public function testPasteIsIgnored(\Closure $widget, mixed $expected): void {
    $paste = self::START . "n y\n" . self::KEY_DOWN . "\n" . self::END;

    $this->assertSame($expected, $this->promptyRun($widget, self::KEY_ENTER)['result']);
    $this->assertSame($this->promptyRun($widget, self::KEY_ENTER), $this->promptyRun($widget, $paste . self::KEY_ENTER));
    $this->assertNull($this->promptyRun($widget, $paste)['result'], 'The paste answered.');
  }

  public static function dataProviderPasteIsIgnored(): \Iterator {
    $options = ['starter' => 'Starter', 'main' => 'Main'];

    yield 'select' => [static fn(): mixed => Prompty::select('Course', options: $options), 'starter'];
    yield 'multiselect' => [static fn(): mixed => Prompty::multiselect('Course', options: $options), []];
    yield 'confirm' => [static fn(): mixed => Prompty::confirm('Send order?'), TRUE];
    yield 'pause' => [static fn(): mixed => Prompty::pause('Press any key...'), TRUE];
    yield 'pause, enter only' => [static fn(): mixed => Prompty::pause('Press Enter...', enter_only: TRUE), TRUE];
  }

  /**
   * Read keys until the stream ends.
   *
   * @param resource $stream
   *   The stream.
   *
   * @return list<string>
   *   The keys, with each paste as its text in brackets.
   */
  protected function readKeys($stream): array {
    $runtime = new PromptyRuntime();
    $runtime->readFrom($stream);
    $reader = new PromptyKeyReader($runtime);
    $keys = [];

    do {
      $key = $reader->readKey();
      $keys[] = $key === 'paste' ? '[' . $reader->pasted() . ']' : $key;
    } while ($key !== 'eof');

    return $keys;
  }

  /**
   * Create a stream that receives what is written to another one.
   *
   * @return array{resource, resource}
   *   The stream to read and the one to write.
   */
  protected function createSockets(): array {
    // Windows has no Unix domain sockets, and PHP pairs loopback sockets there.
    $sockets = stream_socket_pair(PHP_OS_FAMILY === 'Windows' ? STREAM_PF_INET : STREAM_PF_UNIX, STREAM_SOCK_STREAM, STREAM_IPPROTO_IP);
    $this->assertIsArray($sockets);
    [$stream, $sender] = $sockets;
    // A read that waits for a byte the test never sends gives up after this.
    stream_set_timeout($stream, 5);

    return [$stream, $sender];
  }

}
