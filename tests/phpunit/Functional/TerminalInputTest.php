<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty\Tests\Functional;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Functional tests for a widget reading keys from a real terminal.
 *
 * A terminal delivers each keypress when it happens, while a memory stream or
 * a pipe holds every byte from the start, so only a terminal shows how long a
 * widget waits for input.
 */
#[CoversNothing]
#[Group('functional')]
final class TerminalInputTest extends FunctionalTestCase {

  #[DataProvider('dataProviderSelectInTerminal')]
  public function testSelectInTerminal(string $keystrokes, string $expected): void {
    $r = $this->runInTerminal(self::$root . '/tests/phpunit/Fixtures/select.php', 'Course', $keystrokes);

    $this->assertSame(0, $r['exit_code'], 'Script failed: ' . $r['stderr']);
    $this->assertSame('', $r['stderr']);
    $this->assertStringContainsString('Answer: ' . $expected, $this->stripAnsi($r['stdout']));
  }

  public static function dataProviderSelectInTerminal(): \Iterator {
    yield 'escape' => [self::KEYS['ESCAPE'], 'NULL'];
    yield 'interrupt' => [self::KEYS['CTRL_C'], 'NULL'];
    yield 'cursor key' => [self::KEYS['DOWN'] . self::KEYS['ENTER'], "'main'"];
    yield 'cursor key in application mode' => [self::KEYS['DOWN_ARROW'] . self::KEYS['ENTER'], "'main'"];
    yield 'alt and a letter' => ["\x1bx" . self::KEYS['ENTER'], "'starter'"];
    yield 'unrecognised key' => [self::KEYS['DELETE'] . self::KEYS['ENTER'], "'starter'"];
  }

  #[DataProvider('dataProviderMultiselectInTerminal')]
  public function testMultiselectInTerminal(string $keystrokes, string $expected): void {
    $r = $this->runInTerminal(self::$root . '/tests/phpunit/Fixtures/multiselect.php', 'Extras', $keystrokes);

    $this->assertSame(0, $r['exit_code'], 'Script failed: ' . $r['stderr']);
    $this->assertSame('', $r['stderr']);
    $this->assertStringContainsString('Answer: ' . $expected . PHP_EOL, str_replace("\r", '', $this->stripAnsi($r['stdout'])));
  }

  public static function dataProviderMultiselectInTerminal(): \Iterator {
    // The terminal driver reprints the line on Ctrl+R in its default mode.
    yield 'ctrl-a' => ["\x01" . self::KEYS['ENTER'], 'bread,olives,herbs'];
    yield 'ctrl-r' => [self::KEYS['DOWN'] . ' ' . "\x12" . self::KEYS['ENTER'], 'bread,herbs'];
  }

  #[DataProvider('dataProviderTextInTerminal')]
  public function testTextInTerminal(string $keystrokes, string $expected): void {
    $r = $this->runInTerminal(self::$root . '/tests/phpunit/Fixtures/text.php', 'Dish name', $keystrokes);

    $this->assertSame(0, $r['exit_code'], 'Script failed: ' . $r['stderr']);
    $this->assertSame('', $r['stderr']);
    $this->assertStringContainsString('Answer: ' . $expected, $this->stripAnsi($r['stdout']));
  }

  public static function dataProviderTextInTerminal(): \Iterator {
    // The terminal driver deletes a word on Ctrl+W in its default mode.
    yield 'ctrl-w' => ["pear tart\x17loaf" . self::KEYS['ENTER'], "'pear loaf'"];
    yield 'alt and backspace' => ["pear tart\x1b\x7floaf" . self::KEYS['ENTER'], "'pear loaf'"];
    yield 'alt and left' => ["pear tart\x1b[1;3Dripe " . self::KEYS['ENTER'], "'pear ripe tart'"];
    yield 'ctrl-a and ctrl-k' => ["pear tart\x01\x0bplum" . self::KEYS['ENTER'], "'plum'"];
    yield 'escape' => ['pear' . self::KEYS['ESCAPE'], 'NULL'];
  }

  #[DataProvider('dataProviderPauseInTerminal')]
  public function testPauseInTerminal(string $keystrokes, bool $enter_only, string $expected): void {
    $r = $this->runInTerminal(self::$root . '/tests/phpunit/Fixtures/pause.php', 'Press any key', $keystrokes, $enter_only ? ['--enter-only'] : []);

    $this->assertSame(0, $r['exit_code'], 'Script failed: ' . $r['stderr']);
    $this->assertSame('', $r['stderr']);
    $this->assertStringContainsString('Answer: ' . $expected, $this->stripAnsi($r['stdout']));
  }

  public static function dataProviderPauseInTerminal(): \Iterator {
    yield 'letter without enter' => ['x', FALSE, 'true'];
    yield 'cursor key' => [self::KEYS['DOWN'], FALSE, 'true'];
    yield 'escape' => [self::KEYS['ESCAPE'], FALSE, 'NULL'];
    yield 'interrupt' => [self::KEYS['CTRL_C'], FALSE, 'NULL'];
    yield 'enter only, after a letter' => ['x' . self::KEYS['ENTER'], TRUE, 'true'];
  }

  #[DataProvider('dataProviderTimeoutInTerminal')]
  public function testTimeoutInTerminal(string $keystrokes, string $timeout, string $expected, int $frames): void {
    $r = $this->runInTerminal(self::$root . '/tests/phpunit/Fixtures/pause.php', 'Press any key', $keystrokes, ['--enter-only', '--timeout=' . $timeout]);

    $this->assertSame(0, $r['exit_code'], 'Script failed: ' . $r['stderr']);
    $this->assertSame('', $r['stderr']);
    $this->assertStringContainsString('Answer: ' . $expected, $this->stripAnsi($r['stdout']));
    $this->assertSame($frames, substr_count($r['stdout'], 'Continuing in'));
    $this->assertStringContainsString("\033[?25h", $r['stdout'], 'The cursor is shown again.');
  }

  public static function dataProviderTimeoutInTerminal(): \Iterator {
    yield 'no key' => ['', '2', 'true', 2];
    // The time limit of the run fails the test if the countdown goes on.
    yield 'key' => ['x' . self::KEYS['ENTER'], '900', 'true', 1];
    yield 'escape' => [self::KEYS['ESCAPE'], '900', 'NULL', 1];
  }

  #[DataProvider('dataProviderStepBackInTerminal')]
  public function testStepBackInTerminal(string $back_key, string $byte): void {
    $keystrokes = self::KEYS['DOWN'] . self::KEYS['ENTER'] . $byte . self::KEYS['DOWN'] . self::KEYS['ENTER'] . self::KEYS['ENTER'];

    $r = $this->runInTerminal(self::$root . '/tests/phpunit/Fixtures/flow-back.php', 'Course', $keystrokes, ['--back-key=' . $back_key]);

    $this->assertSame(0, $r['exit_code'], 'Script failed: ' . $r['stderr']);
    $this->assertSame('', $r['stderr']);
    $this->assertStringContainsString("'course' => 'dessert'", $this->stripAnsi($r['stdout']));
    $this->assertStringContainsString("'table' => '4'", $this->stripAnsi($r['stdout']));
  }

  public static function dataProviderStepBackInTerminal(): \Iterator {
    // The terminal driver claims each of these bytes in its default mode:
    // Ctrl+U kills the line, Ctrl+S and Ctrl+Q control the flow of output,
    // and Ctrl+V quotes the next byte.
    yield 'ctrl-u' => ['ctrl-u', "\x15"];
    yield 'ctrl-s' => ['ctrl-s', "\x13"];
    yield 'ctrl-q' => ['ctrl-q', "\x11"];
    yield 'ctrl-v' => ['ctrl-v', "\x16"];
  }

}
