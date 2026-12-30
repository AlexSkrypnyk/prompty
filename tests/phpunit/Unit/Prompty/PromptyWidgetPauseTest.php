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
 * Tests for Prompty::pause(), which waits for a key.
 */
#[CoversClass(Prompty::class)]
#[CoversClass(PromptyControl::class)]
#[CoversClass(PromptyInputBuffer::class)]
#[CoversClass(PromptyKeyReader::class)]
#[CoversClassesThatExtendClass(PromptyControl::class)]
#[Group('unit')]
#[Group('module:base')]
final class PromptyWidgetPauseTest extends PromptyTestCase {

  #[DataProvider('dataProviderPauseContinues')]
  #[Group('module:pause')]
  public function testPauseContinues(string $keystrokes, bool $enter_only): void {
    $stream = $this->installKeystrokes($keystrokes);

    $result = NULL;
    $this->captureOutput(function () use (&$result, $enter_only): void {
      $result = Prompty::pause('Press any key to start the order...', enter_only: $enter_only, ctx: $this->defaultCtx());
    });

    $this->assertTrue($result);
    $this->assertSame(strlen($keystrokes), ftell($stream), 'Every byte of the key is read, and nothing after it.');

    fclose($stream);
  }

  public static function dataProviderPauseContinues(): \Iterator {
    yield 'letter' => ['x', FALSE];
    yield 'enter' => [self::KEY_ENTER, FALSE];
    yield 'space' => [self::KEY_SPACE, FALSE];
    yield 'cursor key' => [self::KEY_DOWN, FALSE];
    yield '2-byte character' => ['é', FALSE];
    yield '3-byte character' => ['€', FALSE];
    yield '4-byte character' => ['🍐', FALSE];
    yield 'enter only, enter' => [self::KEY_ENTER, TRUE];
    yield 'enter only, other keys first' => ['xy' . self::KEY_DOWN . self::KEY_SPACE . self::KEY_ENTER, TRUE];
  }

  #[Group('module:pause')]
  public function testPauseLeavesLaterKeys(): void {
    $stream = $this->installKeystrokes('éx');

    $this->captureOutput(fn(): mixed => Prompty::pause('Press any key to start the order...', ctx: $this->defaultCtx()));

    $this->assertSame('x', fread($stream, 1));

    fclose($stream);
  }

  #[DataProvider('dataProviderPauseCancels')]
  #[Group('module:pause')]
  public function testPauseCancels(string $keystrokes, bool $enter_only): void {
    $r = $this->promptyRun(fn(): mixed => Prompty::pause('Press any key to start the order...', enter_only: $enter_only, ctx: $this->defaultCtx()), $keystrokes);

    $this->assertNull($r['result']);
    $this->assertStringEndsWith("o  Press any key to start the order...\n|  (cancelled)\n|\n", $r['output']);
  }

  public static function dataProviderPauseCancels(): \Iterator {
    yield 'escape' => [self::KEY_ESCAPE, FALSE];
    yield 'ctrl-c' => [self::KEY_CTRL_C, FALSE];
    yield 'end of input' => ['', FALSE];
    yield 'enter only, escape after a letter' => ['x' . self::KEY_ESCAPE, TRUE];
    yield 'enter only, end of input' => ['xy', TRUE];
  }

  #[DataProvider('dataProviderPauseRenders')]
  #[Group('module:pause')]
  public function testPauseRenders(array $arguments, string $expected): void {
    $r = $this->promptyRun(fn(): mixed => Prompty::pause('Press any key to start the order...', ...$arguments, ctx: $this->defaultCtx()), 'x');

    $this->assertSame($expected, $r['output']);
  }

  public static function dataProviderPauseRenders(): \Iterator {
    yield 'message' => [
      [],
      "o  Press any key to start the order...\n|\n\r+  Press any key to start the order...\n|\n",
    ];

    yield 'description' => [
      ['description' => "The kitchen opens at noon.\nTables are set by then."],
      "o  Press any key to start the order...\n|  The kitchen opens at noon.\n|  Tables are set by then.\n|\n\r+  Press any key to start the order...\n|\n",
    ];

    yield 'help' => [
      ['help' => 'Escape to leave.'],
      "o  Press any key to start the order...\n|\n|  Escape to leave.\n|\n\r+  Press any key to start the order...\n|\n",
    ];

    yield 'description and help' => [
      ['description' => 'The kitchen opens at noon.', 'help' => 'Escape to leave.'],
      "o  Press any key to start the order...\n|  The kitchen opens at noon.\n|\n|  Escape to leave.\n|\n\r+  Press any key to start the order...\n|\n",
    ];

    yield 'erased' => [
      ['erase' => TRUE],
      "o  Press any key to start the order...\n|\n\r",
    ];
  }

  #[Group('module:pause')]
  public function testPauseErasesRows(): void {
    $this->installKeystrokes('x');

    ob_start();
    Prompty::pause('Press any key to start the order...', description: 'The kitchen opens at noon.', erase: TRUE, ctx: $this->defaultCtx());
    $output = (string) ob_get_clean();

    $this->assertStringEndsWith("\033[3A\r\033[J", $output);
  }

  #[Group('module:pause')]
  public function testPauseColors(): void {
    $p = $this->createInstance(['ansi' => TRUE]);
    $this->setStaticProperty('instance', $p);
    $stream = fopen('php://memory', 'r+');
    $this->assertIsResource($stream);
    fwrite($stream, self::KEY_ESCAPE);
    rewind($stream);
    $this->promptyRuntime($p)->readFrom($stream);

    ob_start();
    Prompty::pause('Press any key to start the order...');
    $output = (string) ob_get_clean();

    $this->assertStringContainsString("\033[36mo\033[0m  Press any key to start the order...", $output);
    $this->assertStringContainsString("\033[31mo\033[0m  Press any key to start the order...", $output);
    $this->assertStringContainsString("  \033[31m(cancelled)\033[0m", $output);

    fclose($stream);
  }

  #[DataProvider('dataProviderPauseNonInteractive')]
  #[Group('module:pause')]
  public function testPauseNonInteractive(bool $erase, string $expected): void {
    $stream = $this->installKeystrokes('x', FALSE);
    $p = $this->getStaticProperty('instance');
    $this->assertInstanceOf(Prompty::class, $p);
    $this->configureInstance($p, interactive: FALSE);

    $result = NULL;
    $output = $this->captureOutput(function () use (&$result, $erase): void {
      $result = Prompty::pause('Press any key to start the order...', erase: $erase);
    });

    $this->assertTrue($result);
    $this->assertSame($expected, $output);
    $this->assertSame(0, ftell($stream), 'No input is read.');

    fclose($stream);
  }

  public static function dataProviderPauseNonInteractive(): \Iterator {
    yield 'completed line' => [FALSE, "+  Press any key to start the order...\n|\n"];
    yield 'erased' => [TRUE, ''];
  }

  #[Group('module:pause')]
  public function testPauseStandalone(): void {
    $this->installKeystrokes(self::KEY_ENTER, FALSE);

    $result = NULL;
    $output = $this->captureOutput(function () use (&$result): void {
      $result = Prompty::pause('Press Enter to send the order', enter_only: TRUE);
    });

    $this->assertTrue($result);
    $this->assertSame("o  Press Enter to send the order\n|\n\r+  Press Enter to send the order\n|\n", $output);
  }

  #[Group('module:text')]
  #[Group('module:pause')]
  #[Group('module:flow')]
  public function testPauseInFlow(): void {
    $r = $this->promptyRun(fn(): mixed => Prompty::flow()
      ->pause('welcome', 'Press any key to start the order...')
      ->text('dish', 'Dish name', default: 'pear tart')
      ->pause('ready', 'Press Enter to send the order', enter_only: TRUE, erase: TRUE)
      ->run(intro: 'Compose an order'), 'x' . self::KEY_ENTER . 'y' . self::KEY_ENTER);

    $this->assertSame(['welcome' => TRUE, 'dish' => 'pear tart', 'ready' => TRUE], $r['result']);
    $this->assertStringContainsString("+  Press any key to start the order...\n|\n", $r['output']);
  }

  #[Group('module:text')]
  #[Group('module:pause')]
  #[Group('module:flow')]
  public function testPauseInFlowCancels(): void {
    $r = $this->promptyRun(fn(): mixed => Prompty::flow()
      ->pause('welcome', 'Press any key to start the order...')
      ->text('dish', 'Dish name', placeholder: 'pear tart')
      ->run(cancelled: 'Order cancelled.'), self::KEY_ESCAPE);

    $this->assertNull($r['result']);
    $this->assertStringEndsWith("#  Order cancelled.\n\n", $r['output']);
  }

  #[Group('module:select')]
  #[Group('module:confirm')]
  #[Group('module:pause')]
  #[Group('module:flow')]
  public function testPauseInFlowNestedAndNumbered(): void {
    $r = $this->promptyRun(fn(): mixed => Prompty::flow()
      ->select('course', 'Course', options: ['main' => 'Main', 'dessert' => 'Dessert'])
        ->children()
          ->pause('welcome', 'Press any key to fire the mains...', description: 'The kitchen starts at once.')
          ->confirm('warm', 'Serve warm?')
        ->end()
      ->run(numbering: TRUE), self::KEY_ENTER . 'x' . self::KEY_ENTER);

    $this->assertSame(['course' => 'main', 'welcome' => TRUE, 'warm' => TRUE], $r['result']);
    $this->assertStringContainsString("|  +  Press any key to fire the mains... (1.1)\n|  |  \n", $r['output']);
  }

  #[DataProvider('dataProviderReadCharacterRest')]
  #[Group('module:input')]
  public function testReadCharacterRest(string $key, int $expected): void {
    $stream = $this->installKeystrokes('abcd');
    $p = $this->getStaticProperty('instance');
    $this->assertInstanceOf(Prompty::class, $p);

    (new PromptyKeyReader($this->promptyRuntime($p)))->readCharacterRest($key);

    $this->assertSame($expected, ftell($stream));

    fclose($stream);
  }

  public static function dataProviderReadCharacterRest(): \Iterator {
    yield 'ASCII' => ['x', 0];
    yield 'key name' => ['enter', 0];
    yield 'continuation byte' => ["\x80", 0];
    yield '2-byte lead' => ["\xC3", 1];
    yield '3-byte lead' => ["\xE2", 2];
    yield '4-byte lead' => ["\xF0", 3];
    yield 'highest 4-byte lead' => ["\xF4", 3];
    yield 'overlong 2-byte lead' => ["\xC0", 0];
    yield 'highest overlong 2-byte lead' => ["\xC1", 0];
    yield 'lead beyond the unicode range' => ["\xF5", 0];
    yield 'highest lead beyond the unicode range' => ["\xF7", 0];
    yield 'invalid lead' => ["\xF8", 0];
    yield 'highest byte' => ["\xFF", 0];
  }

  /**
   * Read the rest of a character from a live stream.
   *
   * @param string $key
   *   The first byte of the character, already read.
   * @param string $sent
   *   The bytes the stream holds after the first.
   * @param string $expected
   *   The bytes left unread.
   */
  #[DataProvider('dataProviderReadCharacterRestFromLiveStream')]
  #[Group('module:input')]
  public function testReadCharacterRestFromLiveStream(string $key, string $sent, string $expected): void {
    // Windows has no Unix domain sockets, and PHP pairs loopback sockets there.
    $sockets = stream_socket_pair(PHP_OS_FAMILY === 'Windows' ? STREAM_PF_INET : STREAM_PF_UNIX, STREAM_SOCK_STREAM, STREAM_IPPROTO_IP);
    $this->assertIsArray($sockets);
    [$input, $sender] = $sockets;
    // A read that waits for a byte the test never sends gives up after this,
    // so a regression fails the test instead of holding the suite.
    stream_set_timeout($input, 5);

    $runtime = new PromptyRuntime();
    $runtime->readFrom($input);

    if ($sent !== '') {
      fwrite($sender, $sent);
    }

    $started = microtime(TRUE);
    (new PromptyKeyReader($runtime))->readCharacterRest($key);

    $this->assertLessThan(1, microtime(TRUE) - $started, 'readCharacterRest() waited for bytes that had not been sent.');

    fwrite($sender, '.');
    stream_set_blocking($input, FALSE);
    $this->assertSame($expected . '.', (string) stream_get_contents($input));

    fclose($input);
    fclose($sender);
  }

  public static function dataProviderReadCharacterRestFromLiveStream(): \Iterator {
    yield '2-byte character' => ["\xC4", "\x85x", 'x'];
    yield '3-byte character' => ["\xE2", "\x82\xACx", 'x'];
    yield 'latin-1 letter alone' => ["\xE9", '', ''];
  }

}
