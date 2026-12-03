<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty\Tests\Functional;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Group;

/**
 * Functional tests for a flow that detects whether STDIN is a terminal.
 */
#[CoversNothing]
#[Group('functional')]
final class InteractiveAutoTest extends FunctionalTestCase {

  protected const string DEFAULTS = 'Answers: {"course":"main","extras":["bread"],"note":"no nuts"}';

  public function testAnswersFromDefaultsWithoutInput(): void {
    $output = $this->runScriptWithoutInput(self::$root . '/tests/phpunit/Fixtures/interactive-auto.php');

    $this->assertStringContainsString(self::DEFAULTS, $output);
    $this->assertStringNotContainsString('cancelled', $output);
  }

  public function testIgnoresKeystrokesFromPipe(): void {
    $output = $this->runScript(self::$root . '/tests/phpunit/Fixtures/interactive-auto.php', $this->keys(self::KEYS['DOWN'], self::KEYS['ENTER']));

    $this->assertStringContainsString(self::DEFAULTS, $output);
  }

  public function testReadsKeystrokesInTerminal(): void {
    $keystrokes = $this->keys(
      self::KEYS['DOWN'], self::KEYS['ENTER'],
      self::KEYS['DOWN'], self::KEYS['SPACE'], self::KEYS['ENTER'],
      self::KEYS['ENTER'],
    );

    $r = $this->runInTerminal(self::$root . '/tests/phpunit/Fixtures/interactive-auto.php', 'Course', $keystrokes);

    $this->assertSame(0, $r['exit_code'], 'Script failed: ' . $r['stderr']);
    $this->assertSame('', $r['stderr']);
    $this->assertStringContainsString('Answers: {"course":"dessert","extras":["bread","olives"],"note":"no nuts"}', $this->stripAnsi($r['stdout']));
  }

}
