<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty\Tests\Functional;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Functional tests for flows drawn to a real terminal.
 *
 * Only a terminal redraws a streamed task in place, so only there can a wrong
 * row count leave rows behind or erase too many.
 */
#[CoversNothing]
#[Group('functional')]
final class FlowTerminalTest extends FunctionalTestCase {

  protected const string FIXTURE = '/tests/phpunit/Fixtures/flow-terminal.php';

  /**
   * Tests that stepping back leaves the screen of a run straight through.
   *
   * @param string $scenario
   *   The flow to run.
   * @param list<string> $keystrokes
   *   The keys for each question, with the back key.
   * @param list<string> $direct
   *   The keys that give the same answers without it.
   * @param string $answers
   *   The answers, as JSON.
   */
  #[DataProvider('dataProviderStepBack')]
  public function testStepBack(string $scenario, array $keystrokes, array $direct, string $answers): void {
    $r = $this->runScenario($scenario, $keystrokes);
    $expected = $this->runScenario($scenario, $direct);

    $this->assertStringContainsString('Answers: ' . $answers . "\n", $r['screen']);
    $this->assertSame($expected['screen'], $r['screen']);
    $this->assertStringContainsString("Restored: yes\n", $r['screen']);
  }

  public static function dataProviderStepBack(): \Iterator {
    $enter = self::KEYS['ENTER'];
    $back = "\x15";

    yield 'over a note and a streamed task' => [
      'nested',
      ['tart' . $enter, 'mint' . $enter, $back, 's' . $enter, 'plum' . $enter, $enter],
      ['tart' . $enter, 'mints' . $enter, 'plum' . $enter, $enter],
      '{"dish":"tart","garnish":"mints","bake":true,"sauce":"plum","send":true}',
    ];

    yield 'from the top level, over every nested step' => [
      'nested',
      ['tart' . $enter, 'mint' . $enter, 'plum' . $enter, $back, 's' . $enter, $enter, $enter, $enter],
      ['tarts' . $enter, 'mint' . $enter, 'plum' . $enter, $enter],
      '{"dish":"tarts","garnish":"mint","bake":true,"sauce":"plum","send":true}',
    ];

    yield 'over 2 levels, 1 step at a time' => [
      'nested',
      ['tart' . $enter, 'mint' . $enter, $back, $back, 's' . $enter, $enter, 'plum' . $enter, $enter],
      ['tarts' . $enter, 'mint' . $enter, 'plum' . $enter, $enter],
      '{"dish":"tarts","garnish":"mint","bake":true,"sauce":"plum","send":true}',
    ];

    // The back key does not reopen a question of the inner flow.
    yield 'over a flow inside the action of a task' => [
      'inner',
      ['tart' . $enter, 'Ann' . $enter, $back, 's' . $enter, 'Ann' . $enter, 'plum' . $enter],
      ['tarts' . $enter, 'Ann' . $enter, 'plum' . $enter],
      '{"dish":"tarts","order":true,"sauce":"plum"}',
    ];
  }

  /**
   * Tests that a flow that ends early gives the terminal back.
   */
  #[DataProvider('dataProviderEndsEarly')]
  public function testEndsEarly(string $scenario, string $expected): void {
    $r = $this->runScenario($scenario, ['tart' . self::KEYS['ENTER']]);

    $this->assertStringContainsString($expected, $r['screen']);
    $this->assertStringContainsString("Restored: yes\n", $r['screen']);
    $this->assertGreaterThan(strrpos($r['stdout'], "\033[?25l"), strrpos($r['stdout'], "\033[?25h"), 'The cursor is still hidden.');
  }

  public static function dataProviderEndsEarly(): \Iterator {
    yield 'exception' => ['exception', "Failed\n"];
    yield 'exit' => ['exit', "Answers: null\n"];
  }

  /**
   * Run a flow of the fixture on a terminal.
   *
   * @param string $scenario
   *   The flow to run.
   * @param list<string> $keystrokes
   *   The keys for each question, in the order the questions are asked.
   *
   * @return array{stdout: string, screen: string}
   *   The raw output, and the rows left on the screen.
   */
  protected function runScenario(string $scenario, array $keystrokes): array {
    $ready = array_map(static fn(int $index): string => 'Question ' . ($index + 1) . '.', array_keys($keystrokes));
    $r = $this->runOnTerminal(self::$root . self::FIXTURE, array_combine($ready, $keystrokes), ['--scenario=' . $scenario]);

    $this->assertSame(0, $r['exit_code'], 'Script failed: ' . $r['stderr']);
    $this->assertSame('', $r['stderr']);

    return ['stdout' => $r['stdout'], 'screen' => $this->screen($r['stdout'])];
  }

  /**
   * Draw raw output the way a terminal does.
   *
   * @param string $raw
   *   The bytes the script wrote.
   *
   * @return string
   *   The rows left on the screen, each with a newline.
   */
  protected function screen(string $raw): string {
    $rows = [''];
    $row = 0;
    $column = 0;

    foreach (preg_split('/(\033\[\??[\d;]*[A-Za-z]|\r|\n)/', $raw, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) ?: [] as $part) {
      if ($part === "\r") {
        $column = 0;
      }
      elseif ($part === "\n") {
        $rows[++$row] ??= '';
      }
      elseif (preg_match('/^\033\[(\d+)A$/', $part, $matches) === 1) {
        $row = max(0, $row - (int) $matches[1]);
      }
      elseif ($part === "\033[J") {
        $rows = array_slice($rows, 0, $row + 1);
        $rows[$row] = substr($rows[$row], 0, $column);
      }
      elseif (!str_starts_with($part, "\033")) {
        $rows[$row] = substr_replace(str_pad($rows[$row], $column), $part, $column, strlen($part));
        $column += strlen($part);
      }
    }

    return implode("\n", array_map(rtrim(...), $rows)) . "\n";
  }

}
