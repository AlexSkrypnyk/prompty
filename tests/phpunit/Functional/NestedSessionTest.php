<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty\Tests\Functional;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Functional tests for raw mode inside the action of a flow's task.
 *
 * Only a terminal holds a key back until Enter, echoes it, and reports the
 * settings that are left behind.
 */
#[CoversNothing]
#[Group('functional')]
final class NestedSessionTest extends FunctionalTestCase {

  /**
   * A key that no label holds, so its echo stands out in the output.
   */
  protected const string KEY = 'Z';

  #[DataProvider('dataProviderNestedSession')]
  public function testNestedSession(string $scenario, array $ready, string $modes, string $error): void {
    $r = $this->runOnTerminal(self::$root . '/tests/phpunit/Fixtures/nested-session.php', array_fill_keys($ready, self::KEY), ['--scenario=' . $scenario]);

    $this->assertSame(0, $r['exit_code'], 'Script failed: ' . $r['stderr']);
    $this->assertSame('', $r['stderr']);
    $this->assertStringNotContainsString(self::KEY, $r['stdout'], 'The terminal echoed the key.');

    $plain = str_replace("\r\n", "\n", $this->stripAnsi($r['stdout']));
    $this->assertStringContainsString('Modes: ' . $modes . "\n", $plain);
    $this->assertStringContainsString('Error: ' . $error . "\n", $plain);
    $this->assertStringContainsString("Restored: yes\n", $plain);
    $this->assertGreaterThan(strrpos($r['stdout'], "\033[?25l"), strrpos($r['stdout'], "\033[?25h"), 'The cursor is still hidden.');
    $this->assertPasteModeOff($r['stdout']);
  }

  /**
   * Tests that a flow in a streamed action turns the paste mode on and off.
   */
  public function testStreamedActionPassesThePasteMode(): void {
    $r = $this->runOnTerminal(self::$root . '/tests/phpunit/Fixtures/nested-session.php', ['Press any key to start' => self::KEY, 'Press any key to send' => self::KEY], ['--scenario=flow', '--stream']);

    $this->assertSame(0, $r['exit_code'], 'Script failed: ' . $r['stderr']);
    $this->assertSame('', $r['stderr']);

    preg_match_all('/\033\[\?2004([hl])/', $r['stdout'], $matches);
    $this->assertSame('hlhlhl', implode('', $matches[1]));
  }

  public static function dataProviderNestedSession(): \Iterator {
    $start = 'Press any key to start';
    $send = 'Press any key to send';
    $resumed = 'before=cooked after=cooked flow=raw end=cooked';

    yield 'flow' => ['flow', [$start, $send], $resumed, 'none'];
    yield 'standalone widget' => ['widget', [$start, $send], $resumed, 'none'];
    yield 'task' => ['task', [$send], 'before=cooked inner=cooked after=cooked flow=raw end=cooked', 'none'];
    yield 'exception after a flow' => ['failed-flow', [$start], 'before=cooked end=cooked', 'The gas supply is off.'];
    yield 'exception inside a flow' => ['failed-inner-flow', [$start], 'before=cooked end=cooked', 'The gas supply is off.'];
    yield 'exception the action catches' => ['caught', [$send], $resumed, 'none'];
    yield 'exit with changed settings' => ['exit', [], 'before=cooked end=cooked', 'none'];
  }

}
