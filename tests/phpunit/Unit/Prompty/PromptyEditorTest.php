<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty\Tests\Unit\Prompty;

use AlexSkrypnyk\Prompty\Prompty;
use AlexSkrypnyk\Prompty\PromptyControl;
use AlexSkrypnyk\Prompty\PromptyEditor;
use AlexSkrypnyk\Prompty\PromptyFlow;
use AlexSkrypnyk\Prompty\PromptyInputBuffer;
use AlexSkrypnyk\Prompty\PromptyKeyReader;
use AlexSkrypnyk\Prompty\PromptyTextareaBuffer;
use AlexSkrypnyk\Prompty\PromptyTextareaControl;
use AlexSkrypnyk\Prompty\PromptyTextControl;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests opening the input in the editor that the environment names.
 */
#[CoversClass(Prompty::class)]
#[CoversClass(PromptyControl::class)]
#[CoversClass(PromptyEditor::class)]
#[CoversClass(PromptyFlow::class)]
#[CoversClass(PromptyInputBuffer::class)]
#[CoversClass(PromptyKeyReader::class)]
#[CoversClass(PromptyTextareaBuffer::class)]
#[CoversClass(PromptyTextareaControl::class)]
#[CoversClass(PromptyTextControl::class)]
#[Group('unit')]
#[Group('module:text')]
final class PromptyEditorTest extends PromptyTestCase {

  /**
   * The editor variables of the environment, restored after each test.
   *
   * @var array<string, string|false>
   */
  protected array $editors = [];

  protected function setUp(): void {
    parent::setUp();

    foreach (['VISUAL', 'EDITOR'] as $name) {
      $this->editors[$name] = getenv($name);
      putenv($name);
    }
  }

  protected function tearDown(): void {
    foreach ($this->editors as $name => $value) {
      putenv($value === FALSE ? $name : $name . '=' . $value);
    }

    parent::tearDown();
  }

  /**
   * Return a command that runs the fixture.
   */
  protected static function editor(string $action, string ...$values): string {
    return implode(' ', array_map(escapeshellarg(...), [PHP_BINARY, dirname(__DIR__, 2) . '/Fixtures/editor.php', $action, ...$values]));
  }

  #[DataProvider('dataProviderText')]
  public function testText(string $command, string $keystrokes, string $expected, array $arguments = []): void {
    putenv('VISUAL=' . $command);

    $r = $this->promptyRun(static fn(): mixed => Prompty::text('Kitchen note', ...$arguments, editor: TRUE), $keystrokes . self::KEY_ENTER);

    $this->assertSame($expected, $r['result']);
  }

  public static function dataProviderText(): \Iterator {
    $open = self::KEY_CTRL_G;

    yield 'saved text' => [self::editor('save', 'no nuts'), $open, 'no nuts'];
    yield 'replaces the typed text' => [self::editor('save', 'no nuts'), 'cream' . $open, 'no nuts'];
    yield 'typing continues at the end' => [self::editor('save', 'no nuts'), 'cream' . self::KEY_HOME . $open . '!', 'no nuts!'];
    yield 'trailing newline' => [self::editor('save', 'no nuts\n'), $open . '!', 'no nuts!'];
    yield 'several trailing newlines' => [self::editor('save', 'no nuts\r\n\n'), $open . '!', 'no nuts!'];
    yield 'other newlines' => [self::editor('save', 'no nuts\ncream\n'), $open, 'no nuts cream'];
    yield 'control characters' => [self::editor('save', '\033[2Jno\033]0;x\007 nuts\007'), $open, 'no nuts'];
    yield 'empty file' => [self::editor('save', ''), 'cream' . $open, ''];
    yield 'nothing changed' => [self::editor('quit'), 'cream' . $open . '!', 'cream!'];
    yield 'a default that was opened is edited' => [self::editor('quit'), $open . '!', 'soup!', ['default' => 'soup']];
    yield 'a new file in place of the old one' => [self::editor('replace', 'no nuts'), $open, 'no nuts'];
    yield 'opened twice' => [self::editor('save', 'no nuts'), $open . 'x' . $open, 'no nuts'];
    yield 'failed editor' => [self::editor('fail', 'no nuts'), 'cream' . $open . '!', 'cream!'];
    yield 'failed editor keeps a default' => [self::editor('fail', 'no nuts'), $open . 'x', 'x', ['default' => 'soup']];
    yield 'deleted file' => [self::editor('delete'), 'cream' . $open . '!', 'cream!'];
    yield 'unknown command' => ['exit 127;', 'cream' . $open . '!', 'cream!'];
    yield 'editor within the timeout' => [self::editor('save', 'no nuts'), $open, 'no nuts', ['timeout' => 5]];
    yield 'transform' => [self::editor('save', 'no nuts'), $open, 'NO NUTS', ['transform' => strtoupper(...)]];
  }

  #[DataProvider('dataProviderTextarea')]
  #[Group('module:textarea')]
  public function testTextarea(string $command, string $keystrokes, string $expected): void {
    putenv('VISUAL=' . $command);

    $r = $this->promptyRun(static fn(): mixed => Prompty::textarea('Kitchen note', editor: TRUE), $keystrokes . self::KEY_CTRL_D);

    $this->assertSame($expected, $r['result']);
  }

  public static function dataProviderTextarea(): \Iterator {
    $open = self::KEY_CTRL_G;

    yield 'newlines are kept' => [self::editor('save', 'no nuts\n\ncream\n'), $open, "no nuts\n\ncream"];
    yield 'only 1 trailing newline is dropped' => [self::editor('save', 'no nuts\n\n'), $open, "no nuts\n"];
    yield 'windows newlines' => [self::editor('save', 'no nuts\r\ncream\r\n'), $open, "no nuts\ncream"];
    yield 'control characters' => [self::editor('save', 'no\tnuts\033[2J\n\007cream'), $open, "no nuts\ncream"];
    yield 'nothing changed' => [self::editor('quit'), "no nuts\n" . $open, "no nuts\n"];
    yield 'failed editor' => [self::editor('fail', 'x'), "no nuts\ncream" . $open, "no nuts\ncream"];
    yield 'ends the column' => [self::editor('save', 'abcd\nef'), "abcd\n\nx" . self::KEY_UP . $open . self::KEY_UP . 'y', "abycd\nef"];
  }

  /**
   * Tests the file the editor gets, and that it is gone afterwards.
   */
  #[Group('module:textarea')]
  public function testFile(): void {
    putenv('VISUAL=' . self::editor('report', 'two words', "it's"));

    $r = $this->promptyRun(static fn(): mixed => Prompty::textarea('Kitchen note', editor: TRUE), "no nuts\ncream" . self::KEY_CTRL_G . self::KEY_CTRL_D);

    $this->assertIsString($r['result']);
    $report = json_decode($r['result'], TRUE);
    $this->assertIsArray($report);
    $this->assertSame(3, $report['arguments']);
    $this->assertSame("no nuts\ncream\n", $report['contents']);
    // Windows has no file modes, so PHP reports the same one for every file.
    $this->assertSame(PHP_OS_FAMILY === 'Windows' ? '666' : '600', $report['mode']);
    $this->assertIsString($report['path']);
    $this->assertFileDoesNotExist($report['path']);
  }

  #[DataProvider('dataProviderCommand')]
  public function testCommand(?string $visual, ?string $editor, string $expected, bool $is_listed): void {
    putenv($visual === NULL ? 'VISUAL' : 'VISUAL=' . $visual);
    putenv($editor === NULL ? 'EDITOR' : 'EDITOR=' . $editor);

    $r = $this->promptyRun(static fn(): mixed => Prompty::text('Kitchen note', editor: TRUE), 'cream' . self::KEY_CTRL_G . self::KEY_ENTER, ['legend' => TRUE]);

    $this->assertSame($expected, $r['result']);
    $this->assertStringContainsString($is_listed ? "|  enter confirm - ctrl+g editor\n" : "|  enter confirm\n", $r['output']);
  }

  public static function dataProviderCommand(): \Iterator {
    $visual = self::editor('save', 'visual');
    $editor = self::editor('save', 'editor');

    yield 'both' => [$visual, $editor, 'visual', TRUE];
    yield 'only VISUAL' => [$visual, NULL, 'visual', TRUE];
    yield 'only EDITOR' => [NULL, $editor, 'editor', TRUE];
    yield 'blank VISUAL' => [' ', $editor, 'editor', TRUE];
    yield 'neither' => [NULL, NULL, 'cream', FALSE];
    yield 'both blank' => ['', ' ', 'cream', FALSE];
  }

  #[Group('module:textarea')]
  public function testOffByDefault(): void {
    putenv('VISUAL=' . self::editor('save', 'no nuts'));

    $text = $this->promptyRun(static fn(): mixed => Prompty::text('Kitchen note'), 'cream' . self::KEY_CTRL_G . self::KEY_ENTER, ['legend' => TRUE]);
    $textarea = $this->promptyRun(static fn(): mixed => Prompty::textarea('Kitchen note'), 'cream' . self::KEY_CTRL_G . self::KEY_CTRL_D, ['legend' => TRUE]);

    $this->assertSame('cream', $text['result']);
    $this->assertSame('cream', $textarea['result']);
    $this->assertStringNotContainsString('editor', $text['output'] . $textarea['output']);
  }

  #[Group('module:textarea')]
  public function testLegend(): void {
    putenv('VISUAL=' . self::editor('quit'));

    $textarea = $this->promptyRun(static fn(): mixed => Prompty::textarea('Kitchen note', editor: TRUE), self::KEY_CTRL_D, ['legend' => TRUE]);
    $off = $this->promptyRun(static fn(): mixed => Prompty::textarea('Kitchen note', editor: TRUE), self::KEY_CTRL_D);

    $this->assertStringContainsString("|  enter new line - ctrl+d submit - ctrl+g editor\n", $textarea['output']);
    $this->assertStringNotContainsString('editor', $off['output']);
  }

  /**
   * Tests that the back key of the flow wins over the key of the editor.
   */
  #[Group('module:flow')]
  public function testBackKey(): void {
    putenv('VISUAL=' . self::editor('save', 'no nuts'));

    $r = $this->promptyRun(static fn(): mixed => Prompty::flow()
      ->text('dish', 'Dish', editor: TRUE)
      ->text('note', 'Kitchen note', editor: static fn(array $results): bool => TRUE)
      ->run(legend: TRUE, back_key: 'ctrl-g'), self::KEY_CTRL_G . 'tart' . self::KEY_ENTER . self::KEY_CTRL_G . 's' . self::KEY_ENTER . 'cream' . self::KEY_ENTER);

    $this->assertSame(['dish' => 'tarts', 'note' => 'cream'], $r['result']);
    $this->assertStringContainsString('enter confirm - ctrl+g back', $r['output']);
    $this->assertStringNotContainsString('editor', $r['output']);
  }

  /**
   * Tests that a step opens the editor, before and after a step back.
   */
  #[Group('module:flow')]
  #[Group('module:textarea')]
  public function testFlow(): void {
    putenv('VISUAL=' . self::editor('save', 'no nuts'));

    $r = $this->promptyRun(static fn(): mixed => Prompty::flow()
      ->text('note', 'Kitchen note', editor: static fn(array $results): bool => TRUE)
      ->textarea('extra', 'Extra note', editor: TRUE)
      ->run(legend: TRUE), self::KEY_CTRL_G . self::KEY_ENTER . self::KEY_CTRL_U . '!' . self::KEY_ENTER . self::KEY_CTRL_G . self::KEY_CTRL_D);

    $this->assertSame(['note' => 'no nuts!', 'extra' => 'no nuts'], $r['result']);
    $this->assertStringContainsString('ctrl+d submit - ctrl+g editor - ctrl+u back', $r['output']);
  }

  /**
   * Tests that the widget is erased, and drawn anew after the editor exits.
   */
  public function testRedraw(): void {
    putenv('VISUAL=' . self::editor('save', 'no nuts'));

    $output = '';
    $this->promptyRun(static fn(): mixed => Prompty::text('Kitchen note', editor: TRUE), self::KEY_CTRL_G . self::KEY_ENTER, [
      'ansi' => FALSE,
      'output' => static function (string $chunk) use (&$output): void {
        $output .= str_replace(PHP_EOL, "\n", $chunk);
      },
    ]);

    $this->assertSame("o  Kitchen note\n|\n|  █\n|\n\033[4A\r\033[J\r\033[Jo  Kitchen note\n|\n|  no nuts█\n|\n\033[4A\r\033[J+  Kitchen note\n|  no nuts\n|\n", $output);
  }

  #[DataProvider('dataProviderError')]
  public function testError(string $command, bool $is_kept): void {
    putenv('VISUAL=' . $command);

    $r = $this->promptyRun(static fn(): mixed => Prompty::text('Kitchen note', editor: TRUE, required: TRUE), self::KEY_ENTER . self::KEY_CTRL_G . self::KEY_ESCAPE);

    $this->assertSame($is_kept ? 2 : 1, substr_count($r['output'], '! Required.'));
  }

  public static function dataProviderError(): \Iterator {
    yield 'changed text' => [self::editor('save', 'no nuts'), FALSE];
    yield 'same text' => [self::editor('quit'), TRUE];
    yield 'failed editor' => [self::editor('fail', 'no nuts'), TRUE];
  }

  /**
   * Tests that the key opens nothing while more input is waiting.
   */
  public function testPendingInput(): void {
    putenv('VISUAL=' . self::editor('save', 'no nuts'));
    $this->installKeystrokes(self::KEY_ENTER);
    $p = $this->getStaticProperty('instance');
    $this->assertInstanceOf(Prompty::class, $p);
    $this->promptyRuntime($p)->unread = self::KEY_CTRL_G . 'cream';
    $result = NULL;

    $this->captureOutput(static function () use (&$result): void {
      $result = Prompty::text('Kitchen note', editor: TRUE);
    });

    $this->assertSame('cream', $result);
  }

  /**
   * Tests that Ctrl+C ends the editor alone, and keeps the script's handler.
   */
  public function testInterrupt(): void {
    if (!function_exists('pcntl_signal') || !function_exists('posix_kill')) {
      $this->markTestSkipped('This PHP build cannot handle signals.');
    }

    putenv('VISUAL=' . self::editor('interrupt', (string) getmypid()));
    $count = 0;
    $handler = static function () use (&$count): void {
      $count++;
    };
    $previous = pcntl_signal_get_handler(SIGINT);
    pcntl_signal(SIGINT, $handler);

    try {
      $r = $this->promptyRun(static fn(): mixed => Prompty::text('Kitchen note', editor: TRUE), 'cream' . self::KEY_CTRL_G . self::KEY_ENTER);
      pcntl_signal_dispatch();

      $this->assertSame('cream', $r['result']);
      $this->assertSame($handler, pcntl_signal_get_handler(SIGINT));
      $this->assertSame(0, $count);
    }
    finally {
      pcntl_signal(SIGINT, $previous);
    }
  }

  /**
   * Tests that the editor runs outside raw mode with the cursor shown.
   */
  public function testTerminal(): void {
    putenv('VISUAL=' . self::editor('save', 'no nuts'));
    $output = '';
    $p = $this->createAndSetInstance(['output' => static function (string $chunk) use (&$output): void {
      $output .= $chunk;
    }]);
    $runtime = $this->promptyRuntime($p);
    $this->setProperty($runtime->terminal, 'saved', '');

    try {
      $this->assertSame('no nuts', (new PromptyEditor($runtime))->open('cream'));
      $this->assertSame("\033[?2004l\033[?25h\033[?2004h\033[?25l\r\033[J", $output);
    }
    finally {
      $this->setProperty($runtime->terminal, 'saved', NULL);
    }
  }

}
