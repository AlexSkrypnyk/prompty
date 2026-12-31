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
   * What the script writes once the terminal is in raw mode after an editor.
   */
  protected const string EDITOR_CLOSED = "\033[?25l\r\033[J";

  /**
   * The editor of the environment, restored after each test.
   */
  protected string|false $visual = FALSE;

  protected function setUp(): void {
    parent::setUp();
    $this->visual = getenv('VISUAL');
  }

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
  public function testEndsEarly(string $scenario, string $keystrokes, string $expected, int $exit_code): void {
    $r = $this->runScenario($scenario, [$keystrokes], $exit_code);

    $this->assertStringContainsString($expected, $r['screen']);
    $this->assertStringContainsString("Restored: yes\n", $r['screen']);
    $this->assertGreaterThan(strrpos($r['stdout'], "\033[?25l"), strrpos($r['stdout'], "\033[?25h"), 'The cursor is still hidden.');
  }

  public static function dataProviderEndsEarly(): \Iterator {
    $keystrokes = 'tart' . self::KEYS['ENTER'];

    yield 'cancellation' => ['paste', self::KEYS['CTRL_C'], "Answers: null\n", 0];
    yield 'exception' => ['exception', $keystrokes, "Failed\n", 0];
    yield 'exit' => ['exit', $keystrokes, "Answers: null\n", 0];
    yield 'fatal error' => ['fatal', $keystrokes, "Answers: null\n", 255];
  }

  /**
   * Tests that a pasted newline neither submits nor reaches the next step.
   */
  #[DataProvider('dataProviderPaste')]
  public function testPaste(string $pasted, string $note): void {
    $enter = self::KEYS['ENTER'];
    $r = $this->runScenario('paste', ["\033[200~" . $pasted . "\033[201~" . $enter, $enter]);

    $this->assertStringContainsString('Answers: ' . json_encode(['note' => $note, 'send' => FALSE]) . "\n", $r['screen']);
    $this->assertStringContainsString("Restored: yes\n", $r['screen']);
  }

  public static function dataProviderPaste(): \Iterator {
    $note = 'No nuts yes, cream on the side';

    yield '2 lines' => ["No nuts\nyes, cream on the side\n", $note];
    yield 'end marker in the text' => ["No nuts\033[201~\nyes, cream on the side\n", $note];
    yield 'end and start markers in the text' => ["No nuts\033[201~\nyes,\033[200~ cream on the side\n", $note];
    yield 'more text than 1 read returns' => [str_repeat("plum\n", 4000), rtrim(str_repeat('plum ', 4000))];
  }

  /**
   * Tests that a textarea takes newlines, and that Ctrl+D submits it.
   */
  #[DataProvider('dataProviderTextarea')]
  public function testTextarea(string $keystrokes, string $note): void {
    $r = $this->runScenario('textarea', [$keystrokes . "\x04", self::KEYS['ENTER']]);

    $this->assertStringContainsString('Answers: ' . json_encode(['note' => $note, 'send' => FALSE]) . "\n", $r['screen']);
    $this->assertStringContainsString("Restored: yes\n", $r['screen']);
  }

  public static function dataProviderTextarea(): \Iterator {
    $enter = self::KEYS['ENTER'];

    yield 'typed' => ['No nuts' . $enter . 'Cream on the side', "No nuts\nCream on the side"];
    yield 'pasted' => ["\033[200~No nuts\r\nCream on the side\033[201~", "No nuts\nCream on the side"];
    yield 'pasted end marker' => ["\033[200~No nuts\033[201~\nCream on the side\033[201~", "No nuts\nCream on the side"];
  }

  /**
   * Tests that an editor gets a normal terminal, and a private file.
   */
  public function testEditor(): void {
    $this->useEditor('report');
    $r = $this->runScenario('editor', ['Question 1.' => "No nuts\x07", self::EDITOR_CLOSED => "\x04", 'Question 2.' => self::KEYS['ENTER']]);

    $line = (string) strtok((string) strstr($r['screen'], 'Answers: '), "\n");
    /** @var array{note: string, send: bool} $answers */
    $answers = json_decode(substr($line, strlen('Answers: ')), TRUE, 512, JSON_THROW_ON_ERROR);
    /** @var array{contents: string, mode: string, path: string, raw: bool} $report */
    $report = json_decode($answers['note'], TRUE, 512, JSON_THROW_ON_ERROR);

    $this->assertSame("No nuts\n", $report['contents']);
    $this->assertSame('600', $report['mode']);
    $this->assertFalse($report['raw'], 'The editor ran in raw mode.');
    $this->assertFileDoesNotExist($report['path']);
    $this->assertStringContainsString("Restored: yes\n", $r['screen']);
  }

  /**
   * Tests that the widget is drawn whole wherever the editor leaves the cursor.
   */
  public function testEditorScreen(): void {
    $this->useEditor('draw', "Cream\n");
    $r = $this->runScenario('editor', ['Question 1.' => "No nuts\x07", self::EDITOR_CLOSED => "\x04", 'Question 2.' => self::KEYS['ENTER']]);

    $this->assertStringStartsWith("Order book\nPage 1\n+  Kitchen note\n|  Cream\n|\n", $r['screen']);
    $this->assertStringContainsString("Restored: yes\n", $r['screen']);
  }

  /**
   * Tests that text pasted without markers never opens the editor.
   *
   * The editor would read the rest of the text as its commands.
   */
  public function testEditorPaste(): void {
    $this->useEditor('save', 'Opened');
    $r = $this->runScenario('editor', ["No\x07 nuts\x04", self::KEYS['ENTER']]);

    $this->assertStringContainsString('Answers: {"note":"No nuts","send":false}' . "\n", $r['screen']);
  }

  /**
   * Tests that a fatal error after the editor exits removes the file.
   */
  public function testEditorFatalError(): void {
    $this->useEditor('flood', self::$tmp . '/path');
    $r = $this->runScenario('editor-fatal', ['tart' . self::KEYS['ENTER'], "\x07"], 255);

    $path = (string) file_get_contents(self::$tmp . '/path');
    $this->assertNotSame('', $path);
    $this->assertFileDoesNotExist($path);
    $this->assertStringContainsString("Restored: yes\n", $r['screen']);
  }

  /**
   * Set the fixture as the editor of the scripts that the test runs.
   */
  protected function useEditor(string $action, string ...$values): void {
    putenv('VISUAL=' . implode(' ', array_map(escapeshellarg(...), [PHP_BINARY, self::$root . '/tests/phpunit/Fixtures/editor.php', $action, ...$values])));
  }

  protected function tearDown(): void {
    putenv($this->visual === FALSE ? 'VISUAL' : 'VISUAL=' . $this->visual);
    parent::tearDown();
  }

  /**
   * Run a flow of the fixture on a terminal.
   *
   * @param string $scenario
   *   The flow to run.
   * @param array<int|string, string> $keystrokes
   *   The keys for each question, in the order the questions are asked, or the
   *   keys after each text that the script prints.
   * @param int $exit_code
   *   The exit code to expect. A fatal error ends the script with 255.
   *
   * @return array{stdout: string, screen: string}
   *   The raw output, and the rows left on the screen.
   */
  protected function runScenario(string $scenario, array $keystrokes, int $exit_code = 0): array {
    $ready = array_map(static fn(int|string $index): string => is_int($index) ? 'Question ' . ($index + 1) . '.' : $index, array_keys($keystrokes));
    $r = $this->runOnTerminal(self::$root . self::FIXTURE, array_combine($ready, $keystrokes), ['--scenario=' . $scenario]);

    $this->assertSame($exit_code, $r['exit_code'], 'Script failed: ' . $r['stderr']);
    $this->assertPasteModeOff($r['stdout']);

    if ($exit_code === 255) {
      $this->assertStringContainsString('Allowed memory size', $r['stderr']);
    }
    else {
      $this->assertSame('', $r['stderr']);
    }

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
