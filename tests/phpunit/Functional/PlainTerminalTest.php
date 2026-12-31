<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty\Tests\Functional;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Functional tests for plain mode on a terminal that edits and shows lines.
 */
#[CoversNothing]
#[Group('functional')]
final class PlainTerminalTest extends FunctionalTestCase {

  /**
   * Tests the whole screen, so what the terminal shows of the input counts.
   *
   * @param string $widget
   *   The widget.
   * @param array<string, string> $keystrokes
   *   Keystrokes, keyed by the text to wait for.
   * @param string $expected
   *   What the terminal shows, up to the settings.
   */
  #[DataProvider('dataProviderPlainOnTerminal')]
  public function testPlainOnTerminal(string $widget, array $keystrokes, string $expected): void {
    $r = $this->runOnTerminal(self::$root . '/tests/phpunit/Fixtures/plain.php', $keystrokes, [$widget]);

    $this->assertSame('', $r['stderr']);
    $this->assertStringNotContainsString("\033", $r['stdout']);
    // Some terminals show Ctrl+D as '^D' and 2 backspaces.
    $this->assertSame($expected . "Terminal: same\nEXITED\n", str_replace(["\r\n", "^D\x08\x08"], ["\n", ''], $r['stdout']));
  }

  public static function dataProviderPlainOnTerminal(): \Iterator {
    yield 'text' => ['text', [': ' => "soup\n"], "Dish name\nContinuing in 900 s.\nEnter text: soup\n\nAnswer: \"soup\"\n"];
    yield 'text, end of the input' => ['text', [': ' => "\x04"], "Dish name\nContinuing in 900 s.\nEnter text: \n(cancelled)\n\nAnswer: null\n"];
    yield 'textarea, asked again after the end of the input' => ['textarea', [': ' => "No nuts.\n\x04", '(.): ' => "Cream.\n.\n"], "Kitchen note\nEnter lines of text, then a line with only a period (.): No nuts.\n\nError: Say more.\nEnter lines of text, then a line with only a period (.): Cream.\n.\n\nAnswer: \"Cream.\"\n"];
    yield 'password' => ['password', ['hidden: ' => "quince73\n"], "Pantry code\nEnter text, which stays hidden: \n\nAnswer: \"quince73\"\n"];
    yield 'password, interrupted' => ['password', ['hidden: ' => "quin\x03"], "Pantry code\nEnter text, which stays hidden: \n(cancelled)\n\nAnswer: null\n"];
  }

  /**
   * Tests that input from before a question never answers it.
   */
  #[DataProvider('dataProviderPendingInputIsDropped')]
  public function testPendingInputIsDropped(string $widget, array $keystrokes, string $expected): void {
    $r = $this->runOnTerminal(self::$root . '/tests/phpunit/Fixtures/plain.php', $keystrokes, [$widget]);

    $this->assertSame('', $r['stderr']);
    $this->assertStringContainsString($expected . "\r\nTerminal: same\r\n", $r['stdout']);
  }

  public static function dataProviderPendingInputIsDropped(): \Iterator {
    yield 'rest of a paste' => ['pair', ['text: ' => "soup\nyes\nye", '[No]: ' => "\n"], 'Answer: ["soup",false]'];
    yield 'unfinished password' => ['timeout', ['hidden: ' => 'quin', 'Enter text: ' => "soup\n"], 'Answer: ["","soup"]'];
  }

  /**
   * Tests that the environment turns the mode on in an unchanged script.
   */
  public function testEnvironmentVariable(): void {
    $r = $this->runWithKeystrokes('php ' . escapeshellarg(self::$root . '/tests/phpunit/Fixtures/select.php'), "2\n", ['PLAIN_PROMPTS' => '1']);

    $this->assertSame(['', 0], [$r['stderr'], $r['exit_code']]);
    $this->assertStringNotContainsString("\033", $r['stdout']);
    $this->assertStringContainsString('  2. Main' . PHP_EOL, $r['stdout']);
    $this->assertStringContainsString("Answer: 'main'", $r['stdout']);
  }

}
