<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty\Tests\Unit\Prompty;

use AlexSkrypnyk\Prompty\Prompty;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\DoesNotPerformAssertions;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests for Prompty rendering, styling and output.
 */
#[CoversClass(Prompty::class)]
#[Group('unit')]
#[Group('module:base')]
final class PromptyRenderTest extends PromptyTestCase {

  #[DataProvider('dataProviderRenderIntro')]
  public function testRenderIntro(string $message, string $expected): void {
    $p = $this->createInstance();

    $lines = $this->callProtectedLines($p, 'renderIntro', $message);

    $actual = $this->stripAnsi(implode("\n", $lines));

    $this->assertSame($expected, $actual);
  }

  public static function dataProviderRenderIntro(): \Iterator {
    yield 'simple intro' => [
      'Create your project',
      <<<'EXPECTED'

#  Create your project
|
EXPECTED,
    ];

    yield 'short intro' => [
      'Setup',
      <<<'EXPECTED'

#  Setup
|
EXPECTED,
    ];
  }

  #[DataProvider('dataProviderRenderOutro')]
  public function testRenderOutro(string $message, bool $is_first, string $expected): void {
    $p = $this->createInstance();

    $lines = $this->callProtectedLines($p, 'renderOutro', $message, $is_first);

    $actual = $this->stripAnsi(implode("\n", $lines));

    $this->assertSame($expected, $actual);
  }

  public static function dataProviderRenderOutro(): \Iterator {
    yield 'simple outro' => [
      "You're all set!",
      TRUE,
      <<<'EXPECTED'
|
#  You're all set!

EXPECTED,
    ];

    yield 'cancelled outro' => [
      'Cancelled.',
      TRUE,
      <<<'EXPECTED'
|
#  Cancelled.

EXPECTED,
    ];

    yield 'outro after a drawn entry' => [
      "You're all set!",
      FALSE,
      <<<'EXPECTED'
#  You're all set!

EXPECTED,
    ];
  }

  #[DataProvider('dataProviderRenderDescription')]
  public function testRenderDescription(string $description, int $depth, array $open, string $expected): void {
    $p = $this->createInstance();

    $lines = $this->callProtectedLines($p, 'renderDescription', $description, $depth, $open);

    $actual = $this->stripAnsi(implode("\n", $lines));

    $this->assertSame($expected, $actual);
  }

  public static function dataProviderRenderDescription(): \Iterator {
    yield 'single line, depth 0' => [
      'Used as the directory name.',
      0,
      [],
      <<<'EXPECTED'
|  Used as the directory name.
|
EXPECTED,
    ];

    yield 'multi-line, depth 0' => [
      "Used as the directory name and the \"name\" field\nin package.json.",
      0,
      [],
      <<<'EXPECTED'
|  Used as the directory name and the "name" field
|  in package.json.
|
EXPECTED,
    ];

    yield 'single line, depth 1, open' => [
      'Server-side rendering framework.',
      1,
      [1 => TRUE],
      // bodyPrefix(1, [1=>TRUE]) = '  |  ', so the last line ends in spaces.
      "|  |  Server-side rendering framework.\n|  |  ",
    ];

    yield 'single line, depth 1, last' => [
      'Static site generator.',
      1,
      [],
      // bodyPrefix(1, []) = '     ', so the last line ends in spaces.
      "|     Static site generator.\n|     ",
    ];

    yield 'multi-line, depth 2, open' => [
      "How pages are rendered.\nChoose carefully.",
      2,
      [1 => TRUE, 2 => TRUE],
      // bodyPrefix(2, [1=>TRUE, 2=>TRUE]) = '  |  |  '.
      "|  |  |  How pages are rendered.\n|  |  |  Choose carefully.\n|  |  |  ",
    ];

    yield 'styled, depth 0' => [
      "Served \033[1mwarm\033[22m at the table.\n\033[4mBaked fresh\033[0m every morning.",
      0,
      [],
      <<<'EXPECTED'
|  Served warm at the table.
|  Baked fresh every morning.
|
EXPECTED,
    ];

    yield 'styled, depth 1, open' => [
      "Served \033[1mwarm\033[22m.",
      1,
      [1 => TRUE],
      "|  |  Served warm.\n|  |  ",
    ];
  }

  #[DataProvider('dataProviderRenderDescriptionStyled')]
  public function testRenderDescriptionStyled(string $description, bool $ansi, array $expected): void {
    $p = $this->createInstance(['ansi' => $ansi]);

    $lines = $this->callProtectedLines($p, 'renderDescription', $description);

    $this->assertSame($expected, $lines);
  }

  public static function dataProviderRenderDescriptionStyled(): \Iterator {
    $bar = "\033[90m|\033[0m";
    $base = "\033[2;3m";
    $reset = "\033[0m";

    yield 'plain text' => [
      'Served warm.',
      TRUE,
      [$bar . '  ' . $base . 'Served warm.' . $reset, $bar],
    ];

    yield 'bold closed by intensity off' => [
      "Served \033[1mwarm\033[22m today.",
      TRUE,
      [$bar . '  ' . $base . "Served \033[1mwarm\033[22m" . $base . ' today.' . $reset, $bar],
    ];

    yield 'underline closed by full reset' => [
      "\033[4mBaked fresh\033[0m every morning.",
      TRUE,
      [$bar . '  ' . $base . "\033[4mBaked fresh\033[0m" . $base . ' every morning.' . $reset, $bar],
    ];

    yield 'reset without parameters' => [
      "\033[4mfresh\033[m bread",
      TRUE,
      [$bar . '  ' . $base . "\033[4mfresh\033[m" . $base . ' bread' . $reset, $bar],
    ];

    yield 'italic off' => [
      "\033[23mupright\033[3m again",
      TRUE,
      [$bar . '  ' . $base . "\033[23m" . $base . "upright\033[3m again" . $reset, $bar],
    ];

    yield 'colour left open' => [
      "Served \033[31mhot",
      TRUE,
      [$bar . '  ' . $base . "Served \033[31mhot" . $reset, $bar],
    ];

    yield 'colour closed by default foreground' => [
      "\033[31mhot\033[39m plate",
      TRUE,
      [$bar . '  ' . $base . "\033[31mhot\033[39m" . $base . ' plate' . $reset, $bar],
    ];

    yield 'off parameter among others' => [
      "\033[1;4mwarm\033[1;24m bread",
      TRUE,
      [$bar . '  ' . $base . "\033[1;4mwarm\033[1;24m" . $base . ' bread' . $reset, $bar],
    ];

    yield 'colon sub-parameters are not an off parameter' => [
      "\033[38:5:22mgreen herbs",
      TRUE,
      [$bar . '  ' . $base . "\033[38:5:22mgreen herbs" . $reset, $bar],
    ];

    yield '256-colour argument is not an off parameter' => [
      "\033[38;5;22mgreen herbs",
      TRUE,
      [$bar . '  ' . $base . "\033[38;5;22mgreen herbs" . $reset, $bar],
    ];

    yield 'truecolour arguments are not an off parameter' => [
      "\033[48;2;10;22;0mgreen herbs",
      TRUE,
      [$bar . '  ' . $base . "\033[48;2;10;22;0mgreen herbs" . $reset, $bar],
    ];

    yield 'off parameter after colour arguments' => [
      "\033[58;5;22;24mgreen herbs",
      TRUE,
      [$bar . '  ' . $base . "\033[58;5;22;24m" . $base . 'green herbs' . $reset, $bar],
    ];

    yield 'extended colour without arguments' => [
      "\033[38;0mgreen herbs",
      TRUE,
      [$bar . '  ' . $base . "\033[38;0m" . $base . 'green herbs' . $reset, $bar],
    ];

    yield 'cursor and erase sequences removed beside styling' => [
      "pear\033[2K \033[1mtart\033[22m\033[2A",
      TRUE,
      [$bar . '  ' . $base . "pear \033[1mtart\033[22m" . $base . $reset, $bar],
    ];

    yield 'private sequence removed' => [
      "\033[?25lpear tart",
      TRUE,
      [$bar . '  ' . $base . 'pear tart' . $reset, $bar],
    ];

    yield 'lone escape removed' => [
      "\033pear tart",
      TRUE,
      [$bar . '  ' . $base . 'pear tart' . $reset, $bar],
    ];

    yield 'tab becomes a space' => [
      "pear\t\033[1mtart\033[22m",
      TRUE,
      [$bar . '  ' . $base . "pear \033[1mtart\033[22m" . $base . $reset, $bar],
    ];

    yield 'each line styled on its own' => [
      "Served \033[1mwarm\033[22m.\nBaked \033[4mfresh\033[0m.",
      TRUE,
      [
        $bar . '  ' . $base . "Served \033[1mwarm\033[22m" . $base . '.' . $reset,
        $bar . '  ' . $base . "Baked \033[4mfresh\033[0m" . $base . '.' . $reset,
        $bar,
      ],
    ];

    yield 'ansi off removes styling' => [
      "Served \033[1mwarm\033[22m \033[38:5:22mtoday\033[0m.",
      FALSE,
      ['|  Served warm today.', '|'],
    ];
  }

  #[DataProvider('dataProviderStyledColouredBase')]
  public function testStyledColouredBase(string $text, string $expected): void {
    $p = $this->createInstance();

    $this->assertSame($expected, $this->callProtected($p, 'styled', $text, 'gray'));
  }

  public static function dataProviderStyledColouredBase(): \Iterator {
    yield 'extended colour kept over the base colour' => [
      "\033[38;5;22mgreen herbs",
      "\033[90m\033[38;5;22mgreen herbs\033[0m",
    ];

    yield 'base colour back after default foreground' => [
      "\033[31mhot\033[39m plate",
      "\033[90m\033[31mhot\033[39m\033[90m plate\033[0m",
    ];
  }

  #[DataProvider('dataProviderRenderHint')]
  public function testRenderHint(string $hint, int $depth, array $open, string $expected): void {
    $p = $this->createInstance();

    $lines = $this->callProtectedLines($p, 'renderHint', $hint, $depth, $open);

    $actual = $this->stripAnsi(implode("\n", $lines));

    $this->assertSame($expected, $actual);
  }

  public static function dataProviderRenderHint(): \Iterator {
    yield 'single line, depth 0' => [
      'Component-based library by Meta.',
      0,
      [],
      <<<'EXPECTED'
|    --> Component-based library by Meta.
EXPECTED,
    ];

    yield 'multi-line, depth 0' => [
      "Compile-time framework.\nSmaller bundles.",
      0,
      [],
      <<<'EXPECTED'
|    --> Compile-time framework.
|      Smaller bundles.
EXPECTED,
    ];

    yield 'single line, depth 1, open' => [
      'Helps debug your library.',
      1,
      [1 => TRUE],
      <<<'EXPECTED'
|  |      --> Helps debug your library.
EXPECTED,
    ];
  }

  #[DataProvider('dataProviderRenderHelp')]
  public function testRenderHelp(string $help, int $depth, array $open, string $expected): void {
    $p = $this->createInstance();

    $lines = $this->callProtectedLines($p, 'renderHelp', $help, $depth, $open);

    $actual = $this->stripAnsi(implode("\n", $lines));

    $this->assertSame($expected, $actual);
  }

  public static function dataProviderRenderHelp(): \Iterator {
    yield 'empty draws nothing' => ['', 0, [], ''];

    yield 'single line, depth 0' => [
      'Space to toggle, enter to confirm.',
      0,
      [],
      <<<'EXPECTED'
|
|  Space to toggle, enter to confirm.
EXPECTED,
    ];

    yield 'multi-line, depth 0' => [
      "Leave blank for takeaway.\nThe ticket shows the table instead.",
      0,
      [],
      <<<'EXPECTED'
|
|  Leave blank for takeaway.
|  The ticket shows the table instead.
EXPECTED,
    ];

    yield 'control characters, depth 0' => [
      "Leave\tblank \033[31mfor\033[0m takeaway.",
      0,
      [],
      <<<'EXPECTED'
|
|  Leave blank for takeaway.
EXPECTED,
    ];

    yield 'single line, depth 1, open' => [
      'Make sure the table is ready.',
      1,
      [1 => TRUE],
      // bodyPrefix(1, [1=>TRUE]) = '  |  ', so the first line ends in spaces.
      "|  |  \n|  |  Make sure the table is ready.",
    ];

    yield 'single line, depth 1, last' => [
      'Make sure the table is ready.',
      1,
      [],
      // bodyPrefix(1, []) = '     ', so the first line ends in spaces.
      "|     \n|     Make sure the table is ready.",
    ];
  }

  public function testRenderHelpIsDim(): void {
    $p = $this->createInstance(['ansi' => TRUE]);

    $lines = $this->callProtectedLines($p, 'renderHelp', 'Leave blank for takeaway.');

    $this->assertStringContainsString("\033[2mLeave blank for takeaway.\033[0m", $lines[1]);
  }

  #[DataProvider('dataProviderRenderCompleted')]
  public function testRenderCompleted(string $label, string $value, int $depth, array $open, string $expected): void {
    $p = $this->createInstance();

    $lines = $this->callProtectedLines($p, 'renderCompleted', $label, $value, $depth, $open);

    $actual = $this->stripAnsi(implode("\n", $lines));

    $this->assertSame($expected, $actual);
  }

  public static function dataProviderRenderCompleted(): \Iterator {
    yield 'depth 0, simple' => [
      'Project name',
      'my-app',
      0,
      [],
      <<<'EXPECTED'
+  Project name
|  my-app
|
EXPECTED,
    ];

    yield 'depth 0, boolean value' => [
      'Install dependencies?',
      'Yes',
      0,
      [],
      <<<'EXPECTED'
+  Install dependencies?
|  Yes
|
EXPECTED,
    ];

    yield 'depth 1, has next sibling' => [
      'App framework',
      'Next.js',
      1,
      [1 => TRUE],
      // labelPrefix(1, ...) = '  ', bodyPrefix(1, [1=>TRUE]) = '  |  '.
      "|  +  App framework\n|  |  Next.js\n|  |  ",
    ];

    yield 'depth 1, is last' => [
      'API routes',
      'Yes',
      1,
      [],
      // labelPrefix(1, ...) = '  ', bodyPrefix(1, []) = '     '.
      "|  +  API routes\n|     Yes\n|     ",
    ];

    yield 'depth 2, open at 1 and 2' => [
      'SSR mode',
      'Hybrid',
      2,
      [1 => TRUE, 2 => TRUE],
      // labelPrefix(2) = '  |  ', bodyPrefix(2, [1,2=>TRUE]) = '  |  |  '.
      "|  |  +  SSR mode\n|  |  |  Hybrid\n|  |  |  ",
    ];
  }

  #[DataProvider('dataProviderRenderCancelled')]
  public function testRenderCancelled(string $label, string $value, int $depth, array $open, string $expected): void {
    $p = $this->createInstance();

    $lines = $this->callProtectedLines($p, 'renderCancelled', $label, $value, $depth, $open);

    $actual = $this->stripAnsi(implode("\n", $lines));

    $this->assertSame($expected, $actual);
  }

  public static function dataProviderRenderCancelled(): \Iterator {
    yield 'depth 0, empty value' => [
      'Project name',
      '',
      0,
      [],
      <<<'EXPECTED'
o  Project name
|  (cancelled)
|
EXPECTED,
    ];

    yield 'depth 0, with partial value' => [
      'Project name',
      'my-a',
      0,
      [],
      <<<'EXPECTED'
o  Project name
|  my-a (cancelled)
|
EXPECTED,
    ];

    yield 'depth 1, has next sibling' => [
      'Framework',
      'React',
      1,
      [1 => TRUE],
      // labelPrefix(1, ...) = '  ', bodyPrefix(1, [1=>TRUE]) = '  |  '.
      "|  o  Framework\n|  |  React (cancelled)\n|  |  ",
    ];

    yield 'depth 1, is last' => [
      'Framework',
      '',
      1,
      [],
      // labelPrefix(1, ...) = '  ', bodyPrefix(1, []) = '     '.
      "|  o  Framework\n|     (cancelled)\n|     ",
    ];
  }

  #[DataProvider('dataProviderLabelPrefix')]
  public function testLabelPrefix(int $depth, array $open, string $expected): void {
    $p = $this->createInstance();

    $result = $this->callProtected($p, 'labelPrefix', $depth, $open);

    $this->assertIsString($result);
    $this->assertSame($expected, $this->stripAnsi($result));
  }

  public static function dataProviderLabelPrefix(): \Iterator {
    // labelPrefix loops from level=1 to level<depth, so at depth=1 the loop
    // does not run and only the initial '  ' remains.
    yield 'depth 1, no open' => [1, [], '  '];
    yield 'depth 1, open at 1' => [1, [1 => TRUE], '  '];

    yield 'depth 2, open at 1' => [2, [1 => TRUE], '  |  '];
    yield 'depth 2, nothing open' => [2, [], '     '];

    yield 'depth 3, open at 1 and 2' => [3, [1 => TRUE, 2 => TRUE], '  |  |  '];
    yield 'depth 3, open at 1 only' => [3, [1 => TRUE], '  |     '];
    yield 'depth 3, open at 2 only' => [3, [2 => TRUE], '     |  '];
    yield 'depth 3, nothing open' => [3, [], '        '];
  }

  #[DataProvider('dataProviderBodyPrefix')]
  public function testBodyPrefix(int $depth, array $open, string $expected): void {
    $p = $this->createInstance();

    $result = $this->callProtected($p, 'bodyPrefix', $depth, $open);

    $this->assertIsString($result);
    $this->assertSame($expected, $this->stripAnsi($result));
  }

  public static function dataProviderBodyPrefix(): \Iterator {
    yield 'depth 1, open at 1' => [1, [1 => TRUE], '  |  '];
    yield 'depth 1, nothing open' => [1, [], '     '];

    yield 'depth 2, open at 1 and 2' => [2, [1 => TRUE, 2 => TRUE], '  |  |  '];
    yield 'depth 2, open at 1 only' => [2, [1 => TRUE], '  |     '];
    yield 'depth 2, nothing open' => [2, [], '        '];

    yield 'depth 3, all open' => [3, [1 => TRUE, 2 => TRUE, 3 => TRUE], '  |  |  |  '];
    yield 'depth 3, open at 1 and 3' => [3, [1 => TRUE, 3 => TRUE], '  |     |  '];
    yield 'depth 3, nothing open' => [3, [], '           '];
  }

  #[DataProvider('dataProviderColor')]
  public function testColor(array $config, string $text, string $color_name, string $expected): void {
    $p = $this->createInstance($config);

    $result = $this->callProtected($p, 'color', $text, $color_name);

    $this->assertSame($expected, $result);
  }

  public static function dataProviderColor(): \Iterator {
    yield 'dim' => [[], 'hello', 'dim', "\033[2mhello\033[0m"];
    yield 'dim_italic' => [[], 'hello', 'dim_italic', "\033[2;3mhello\033[0m"];
    yield 'cyan' => [[], 'hello', 'cyan', "\033[36mhello\033[0m"];
    yield 'green' => [[], 'hello', 'green', "\033[32mhello\033[0m"];
    yield 'red' => [[], 'hello', 'red', "\033[31mhello\033[0m"];
    yield 'gray' => [[], 'hello', 'gray', "\033[90mhello\033[0m"];
    yield 'bold' => [[], 'hello', 'bold', "\033[1mhello\033[0m"];
    yield 'white' => [[], 'hello', 'white', "\033[37mhello\033[0m"];
    yield 'unknown color' => [[], 'hello', 'nonexistent', 'hello'];
    yield 'empty text' => [[], '', 'cyan', "\033[36m\033[0m"];
    yield 'ansi disabled' => [['ansi' => FALSE], 'hello', 'cyan', 'hello'];
  }

  #[DataProvider('dataProviderBar')]
  public function testBar(bool $unicode, string $expected): void {
    $p = $this->createInstance(['unicode' => $unicode]);

    $result = $this->callProtected($p, 'bar');

    $this->assertIsString($result);
    $this->assertSame($expected, $this->stripAnsi($result));
  }

  public static function dataProviderBar(): \Iterator {
    yield 'ascii bar' => [FALSE, '|'];
    yield 'unicode bar' => [TRUE, '│'];
  }

  public function testBarHasGrayColor(): void {
    $p = $this->createInstance();

    $result = $this->callProtected($p, 'bar');

    $this->assertIsString($result);
    $this->assertStringStartsWith("\033[90m", $result);
    $this->assertStringEndsWith("\033[0m", $result);
  }

  #[DataProvider('dataProviderNumberLabel')]
  #[Group('module:flow')]
  public function testNumberLabel(string $label, array $ctx, string $expected): void {
    $p = $this->createInstance();

    $result = $this->callProtected($p, 'numberLabel', $label, $ctx);

    $this->assertIsString($result);
    $this->assertSame($expected, $this->stripAnsi($result));
  }

  public static function dataProviderNumberLabel(): \Iterator {
    if (Prompty::has('flow-tree')) {
      yield 'simple number' => ['Project name', ['number' => '1'], 'Project name (1)'];

      yield 'nested number' => ['Framework', ['number' => '1.2'], 'Framework (1.2)'];

      yield 'deeply nested number' => ['SSR mode', ['number' => '1.1.3'], 'SSR mode (1.1.3)'];
    }

    yield 'no number in ctx' => ['Project name', [], 'Project name'];

    yield 'null number in ctx' => ['Project name', ['number' => NULL], 'Project name'];
  }

  #[Group('module:flow')]
  #[Group('module:flow-tree')]
  public function testNumberLabelHasDimColor(): void {
    $p = $this->createInstance();

    $result = $this->callProtected($p, 'numberLabel', 'Label', ['number' => '1']);

    $this->assertIsString($result);
    $this->assertStringContainsString("\033[2m(1)\033[0m", $result);
  }

  #[DataProvider('dataProviderStripAnsi')]
  public function testStripAnsi(string $text, string $expected): void {
    $this->assertSame($expected, $this->stripAnsi($text));
  }

  public static function dataProviderStripAnsi(): \Iterator {
    yield 'plain text' => ['hello', 'hello'];
    yield 'reset' => ["\033[0mhello", 'hello'];
    yield 'color' => ["\033[36mhello\033[0m", 'hello'];
    yield 'multi parameter' => ["\033[2;3mhello\033[0m", 'hello'];
    yield 'cursor up' => ["\033[2Ahello", 'hello'];
    yield 'hide cursor' => ["\033[?25lhello", 'hello'];
    yield 'show cursor' => ["\033[?25hhello", 'hello'];
    yield 'cursor pair around text' => ["\033[?25lhello\033[?25h", 'hello'];
    yield 'mixed private and standard' => ["\033[?25l\033[36mhello\033[0m\033[?25h", 'hello'];
    yield 'colon sub-parameters' => ["\033[38:5:22mhello\033[0m", 'hello'];
    yield 'no escapes to strip' => ['[?25l', '[?25l'];
  }

  public function testStripAnsiRemovesCursorSequencesPromptyEmits(): void {
    $p = $this->createInstance();

    ob_start();
    $this->callProtected($p, 'hideCursor');
    $this->callProtected($p, 'showCursor');
    $raw = ob_get_clean();

    $this->assertIsString($raw);
    $this->assertNotSame('', $raw);
    $this->assertSame('', $this->stripAnsi($raw));
  }

  #[DataProvider('dataProviderIntroAndOutro')]
  public function testIntroAndOutro(\Closure $call, string $expected): void {
    $this->createAndSetInstance();

    $output = $this->captureOutput($call);

    $this->assertStringContainsString($expected, $output);
  }

  public static function dataProviderIntroAndOutro(): \Iterator {
    yield 'intro' => [
      static function (): void {
        Prompty::intro('Welcome');
      },
      '#  Welcome',
    ];

    yield 'outro' => [
      static function (): void {
        Prompty::outro('Goodbye');
      },
      '#  Goodbye',
    ];
  }

  public function testOutput(): void {
    $this->createAndSetInstance();

    $output = $this->captureOutput(function (): void {
      $count = Prompty::output(['line 1', 'line 2', 'line 3']);
      $this->assertSame(3, $count);
    });

    $this->assertStringContainsString('line 1', $output);
    $this->assertStringContainsString('line 2', $output);
    $this->assertStringContainsString('line 3', $output);
  }

  #[DataProvider('dataProviderRedraw')]
  public function testRedraw(array $initial_lines, array $new_lines, string $expected): void {
    $p = $this->createInstance();

    // Asserts on the raw clear sequence, which captureOutput() strips.
    ob_start();

    try {
      if ($initial_lines !== []) {
        $count = $this->callProtected($p, 'printLines', $initial_lines);
        $this->assertSame(count($initial_lines), $count);
      }

      $new_count = $this->callProtected($p, 'redraw', count($initial_lines), $new_lines);
      $this->assertSame(count($new_lines), $new_count);
    }
    finally {
      $output = ob_get_clean();
    }

    $this->assertSame(str_replace("\n", PHP_EOL, $expected), $output);
  }

  public static function dataProviderRedraw(): \Iterator {
    yield 'clears previous lines' => [['old line 1', 'old line 2'], ['new line 1', 'new line 2', 'new line 3'], "old line 1\nold line 2\n\033[2A\r\033[Jnew line 1\nnew line 2\nnew line 3\n"];
    yield 'zero previous lines' => [[], ['line 1'], "line 1\n"];
  }

  #[DataProvider('dataProviderCursorVisibility')]
  public function testCursorVisibility(string $method, string $expected): void {
    $p = $this->createInstance();

    // Asserts on the raw escape sequence, so the base captureOutput(), which
    // strips ANSI, cannot be used here.
    ob_start();
    $this->callProtected($p, $method);
    $output = ob_get_clean();

    $this->assertSame($expected, $output);
  }

  public static function dataProviderCursorVisibility(): \Iterator {
    yield 'show cursor' => ['showCursor', "\033[?25h"];
    yield 'hide cursor' => ['hideCursor', "\033[?25l"];
  }

  #[DoesNotPerformAssertions]
  public function testRestoreTty(): void {
    $p = $this->createInstance();

    // restoreTty() shells out to stty. Without a TTY the command fails
    // silently, so a dummy value only has to not throw.
    $this->callProtected($p, 'restoreTty', 'dummy-settings');
  }

  #[Group('module:input')]
  public function testSetupTty(): void {
    $p = $this->createInstance();
    // The 'stty -g' command reads the settings of STDIN and prints nothing
    // when STDIN is not a terminal. Windows has no stty.
    $is_tty = PHP_OS_FAMILY !== 'Windows' && stream_isatty(STDIN);
    $prev = NULL;

    try {
      $this->captureOutput(fn(): mixed => $this->callProtected($p, 'setupTty'));
      $prev = $this->getProperty($p, 'prevTty');
    }
    finally {
      $this->captureOutput(fn(): mixed => $this->callProtected($p, 'teardownTty'));
    }

    if (!$is_tty) {
      $this->assertNull($prev);

      return;
    }

    $this->assertIsString($prev);
    $this->assertNotSame('', $prev);
    $this->assertSame(trim($prev), $prev);
  }

  #[DataProvider('dataProviderTeardownTty')]
  #[Group('module:input')]
  public function testTeardownTty(?string $prev_tty, string $expected): void {
    $p = $this->createInstance();
    $this->setProperty($p, 'prevTty', $prev_tty);

    ob_start();
    $this->callProtected($p, 'teardownTty');
    $output = ob_get_clean();

    $this->assertSame($expected, $output);
    $this->assertNull($this->getProperty($p, 'prevTty'));
  }

  public static function dataProviderTeardownTty(): \Iterator {
    // A set prevTty restores the TTY through shell_exec(), which prints
    // nothing, so only the show-cursor escape reaches stdout.
    yield 'previous tty unset' => [NULL, ''];
    yield 'previous tty set' => ['dummy-tty-settings', "\033[?25h"];
  }

}
