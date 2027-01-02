<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty\Tests\Unit\Prompty;

use AlexSkrypnyk\Prompty\PromptyOutput;
use AlexSkrypnyk\Prompty\PromptyTaskStreams;
use AlexSkrypnyk\Prompty\PromptyTerminal;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests for the streams that capture the output of tasks.
 */
#[CoversClass(PromptyOutput::class)]
#[CoversClass(PromptyTaskStreams::class)]
#[Group('unit')]
#[Group('module:tasks')]
final class PromptyTaskStreamsTest extends PromptyTestCase {

  #[DataProvider('dataProviderPartial')]
  public function testPartial(array $chunks, string $expected): void {
    $streams = new PromptyTaskStreams($this->createOutput());
    $partial = NULL;

    $this->captureOutput(function () use ($streams, $chunks, &$partial, &$drawn): void {
      $index = $streams->startStream(NULL, TRUE, function (int $index) use ($streams, &$partial): void {
        $partial = $streams->stream($index)['partial'];
      });

      foreach ($chunks as $chunk) {
        echo $chunk;
      }

      $drawn = $partial;
      $streams->endStream($index);
    });

    $this->assertSame($expected, $drawn);
    $this->assertSame('', $partial, 'The end of the stream completes the line.');
  }

  public static function dataProviderPartial(): \Iterator {
    yield 'no carriage return' => [['Rising', ' 20%'], 'Rising 20%'];
    yield 'text after a trailing carriage return' => [["Rising 20%\r", 'Rising'], 'Rising'];
    yield 'frames in 1 write' => [["Rising 20%\rRising 70%\rRising"], 'Rising'];
    yield 'frames across writes' => [["Rising 20%\r", "Rising 70%\r", 'Rising 100%'], 'Rising 100%'];
    yield 'trailing carriage return is kept' => [["Rising 20%\rRising 70%\r"], "Rising 70%\r"];
    yield 'trailing carriage returns are kept' => [["Rising 20%\r\r"], "Rising 20%\r\r"];
    yield 'meter of many frames' => [array_fill(0, 500, "Rising 20%\r"), "Rising 20%\r"];
    yield 'text after the last newline' => [["Oven at 180°C\nRising 20%\rRising"], 'Rising'];
  }

  /**
   * Tests that output is captured only while a stream is open and not drawing.
   */
  public function testIsCapturing(): void {
    $output = $this->createOutput();
    $streams = new PromptyTaskStreams($output);
    $capturing = [$streams->isCapturing()];
    $draw = function (string $line) use ($streams, &$capturing): void {
      $capturing[] = $line . ' ' . ($streams->isCapturing() ? 'captured' : 'drawn');
    };

    $this->captureOutput(function () use ($streams, $draw, &$capturing): void {
      $outer = $streams->startStream(NULL, FALSE, $draw);
      echo "outer\n";
      $inner = $streams->startStream(NULL, FALSE, $draw);
      echo "inner\n";
      $streams->endStream($inner);
      $capturing[] = $streams->isCapturing();
      $streams->endStream($outer);
      $capturing[] = $streams->isCapturing();
    });

    $this->assertSame([FALSE, 'outer drawn', 'inner captured', TRUE, FALSE], $capturing);
    $this->assertNull($this->getProperty($output, 'capture'));
  }

  /**
   * Tests that showing and hiding the cursor adds nothing to a stream.
   *
   * @param bool $is_echo
   *   Whether the output is echoed, or written to a callable target.
   */
  #[DataProvider('dataProviderCursorIsNotStreamed')]
  public function testCursorIsNotStreamed(bool $is_echo): void {
    $runtime = $this->promptyRuntime($this->createInstance());
    $streams = new PromptyTaskStreams($runtime->output);
    $lines = [];
    $written = '';

    $this->captureOutput(function () use ($runtime, $streams, $is_echo, &$lines, &$written): void {
      $index = $streams->startStream($is_echo ? NULL : static fn(string $chunk): null => NULL, FALSE, static fn(string $line): null => NULL);
      $runtime->terminal->hideCursor();
      $runtime->output->write("Butter rubbed in\n");
      $runtime->terminal->showCursor();
      $lines = $streams->endStream($index);
      $runtime->output->drawTo(static function (string $chunk) use (&$written): void {
        $written .= $chunk;
      }, $runtime->terminal->showCursor(...));
    });

    $this->assertSame(['Butter rubbed in'], $lines);
    $this->assertSame("\033[?25h", $written, 'The cursor is shown once no stream is open.');
  }

  /**
   * Tests that the paste mode adds nothing to a stream of echoed output.
   *
   * The mode goes to STDOUT, which this process can't capture, so
   * NestedSessionTest checks that it reaches the terminal.
   */
  public function testPasteModeIsNotStreamedFromEcho(): void {
    $runtime = $this->promptyRuntime($this->createInstance());
    $streams = new PromptyTaskStreams($runtime->output);
    $lines = [];

    $this->captureOutput(static function () use ($runtime, $streams, &$lines): void {
      $index = $streams->startStream(NULL, FALSE, static fn(string $line): null => NULL);
      $runtime->output->write(PromptyTerminal::PASTE_ON);
      $runtime->output->write("Butter rubbed in\n");
      $runtime->output->write(PromptyTerminal::PASTE_OFF);
      $lines = $streams->endStream($index);
    });

    $this->assertSame(['Butter rubbed in'], $lines);
  }

  /**
   * Tests that the paste mode reaches the target and not the stream.
   */
  public function testPasteModeIsNotStreamed(): void {
    $runtime = $this->promptyRuntime($this->createInstance());
    $streams = new PromptyTaskStreams($runtime->output);
    $written = [];

    $index = $streams->startStream(static function (string $chunk) use (&$written): void {
      $written[] = $chunk;
    }, FALSE, static fn(string $line): null => NULL);
    $runtime->output->write(PromptyTerminal::PASTE_ON);
    $runtime->output->write("Butter rubbed in\n");
    $runtime->output->write(PromptyTerminal::PASTE_OFF);

    $this->assertSame(['Butter rubbed in'], $streams->endStream($index));
    $this->assertSame([PromptyTerminal::PASTE_ON, PromptyTerminal::PASTE_OFF], $written);
  }

  public static function dataProviderCursorIsNotStreamed(): \Iterator {
    yield 'echo' => [TRUE];
    yield 'callable' => [FALSE];
  }

  /**
   * Tests that the handler of a stream that has ended draws nothing.
   */
  public function testHandlerWithoutStream(): void {
    $streams = new PromptyTaskStreams($this->createOutput());

    $this->assertSame('', $this->callProtected($streams, 'captureStream', 0, "Oven at 180°C\n"));
    $this->assertFalse($streams->isCapturing());
  }

  /**
   * Tests that output is not lost after an exception in the buffer handler.
   */
  public function testExceptionInHandlerReleasesBuffer(): void {
    $output = $this->createOutput();
    $streams = new PromptyTaskStreams($output);
    $thrown = NULL;

    $drawn = $this->captureOutput(function () use ($output, $streams, &$thrown): void {
      $index = $streams->startStream(NULL, FALSE, function (string $line) use ($output): void {
        if ($line === 'Butter too warm') {
          throw new \RuntimeException('The ticket printer jammed.');
        }

        $output->write('| ' . $line . "\n");
      });

      try {
        $this->echoLine('Butter too warm');
      }
      catch (\RuntimeException $exception) {
        $thrown = $exception->getMessage();
      }

      $this->assertNull($this->getProperty($streams, 'buffer'));
      $this->assertNull($this->getProperty($streams, 'drawing'));
      $output->write("Butter rubbed in\n");
      $streams->endStream($index);
    });

    $this->assertSame('The ticket printer jammed.', $thrown);
    // PHP stops calling a handler that threw, so the output is not split into
    // lines any more, but none is lost.
    $this->assertSame("Butter too warm\nButter rubbed in\n", $drawn);
  }

  /**
   * Tests that ending every stream draws what is unfinished, innermost first.
   *
   * @param bool $is_echo
   *   Whether the output is echoed, or written to a callable target.
   */
  #[DataProvider('dataProviderEndStreams')]
  public function testEndStreams(bool $is_echo): void {
    $output = $this->createOutput();
    $streams = new PromptyTaskStreams($output);
    $written = '';
    $target = $is_echo ? NULL : function (string $chunk) use (&$written): void {
      $written .= $chunk;
    };
    $draw = fn(string $name): \Closure => fn(string $line) => $output->write($name . ' ' . $line . "\n");

    $echoed = $this->captureOutput(function () use ($streams, $target, $draw): void {
      $level = ob_get_level();
      $streams->startStream($target, FALSE, $draw('1'));
      $streams->startStream($target, FALSE, $draw('2'));
      echo 'Rolled';
      $streams->startStream($target, FALSE, $draw('3'));
      echo "Wrapped\nChil";
      // A buffer that the action left open.
      ob_start();
      echo 'led';

      $streams->endStreams();

      $this->assertSame($level, ob_get_level());
    });

    $expected = "1 2 Rolled3 Wrapped\n1 2 3 Chilled\n";
    $this->assertSame($is_echo ? [$expected, ''] : ['', $expected], [$echoed, $written]);
    $this->assertFalse($streams->isCapturing());
    $this->assertNull($this->getProperty($output, 'capture'));
  }

  public static function dataProviderEndStreams(): \Iterator {
    yield 'echo' => [TRUE];
    yield 'callable' => [FALSE];
  }

  /**
   * Echo a line, which throws when a buffer handler does.
   */
  protected function echoLine(string $line): void {
    echo $line . "\n";
  }

  protected function createOutput(): PromptyOutput {
    return $this->promptyRuntime($this->createInstance())->output;
  }

}
