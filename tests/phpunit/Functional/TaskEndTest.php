<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty\Tests\Functional;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Functional tests for how tasks on a terminal end.
 *
 * Only a terminal makes tasks live, and only a process that ends shows what
 * exit() and a fatal error leave behind.
 */
#[CoversNothing]
#[Group('functional')]
final class TaskEndTest extends FunctionalTestCase {

  /**
   * What the child process prints when its action returns or throws.
   */
  protected const string FINISHED = "Error: %s\nBuffers: 0\n";

  /**
   * Tests that tasks leave the terminal as it was, however the action ends.
   *
   * @param string $tasks
   *   The tasks, outermost first.
   * @param string $end
   *   How the action of the innermost task ends.
   * @param list<string> $expected
   *   Text the output holds, in order.
   */
  #[DataProvider('dataProviderTaskEnd')]
  public function testTaskEnd(string $tasks, string $end, array $expected): void {
    $this->assertTaskEnd($tasks, $end, $expected);
  }

  /**
   * Tests the same when the outermost task is a step of a flow.
   *
   * @param string $tasks
   *   The tasks, outermost first.
   * @param string $end
   *   How the action of the innermost task ends.
   * @param list<string> $expected
   *   Text the output holds, in order.
   */
  #[DataProvider('dataProviderTaskEndInFlow')]
  public function testTaskEndInFlow(string $tasks, string $end, array $expected): void {
    $this->assertTaskEnd($tasks, $end, $expected, ['--flow']);
  }

  public static function dataProviderTaskEndInFlow(): \Iterator {
    return self::dataProviderTaskEnd();
  }

  public static function dataProviderTaskEnd(): \Iterator {
    $done = "+  Preparing the order\n|  + Preparing the order is done";
    $failed = "o  Preparing the order\n|  ! ";
    $none = sprintf(self::FINISHED, 'none');
    $thrown = sprintf(self::FINISHED, 'The gas supply is off.');
    $window = "o  Preparing the order\n|    Butter rubbed in\n";
    $nested = "o  Preparing the order\n|    o  Baking the tart\n";
    $deep = $nested . "|    |    o  Making the pastry\n|    |    |    Butter rubbed in\n";

    yield 'spinner, success' => ['spinner', 'success', ["/  Preparing the order\n", $done . "\n|\n" . $none]];
    yield 'spinner, failure' => ['spinner', 'failure', [$failed . "Preparing the order failed\n|\n" . $none]];
    yield 'spinner, exception' => ['spinner', 'exception', ["/  Preparing the order\n", $failed . "Preparing the order failed\n|\n", $thrown]];
    yield 'spinner, exit' => ['spinner', 'exit', ["/  Preparing the order\n"]];
    yield 'spinner, fatal error' => ['spinner', 'fatal', ["/  Preparing the order\n"]];

    yield 'stream, success' => ['stream', 'success', [$window, $done . " (1 line)\n|\n" . $none]];
    yield 'stream, failure' => ['stream', 'failure', [$window . "|\n|  ! Preparing the order failed\n|\n" . $none]];
    yield 'stream, exception' => ['stream', 'exception', [$window . "|\n|  ! Preparing the order failed\n|\n", $thrown]];
    yield 'stream, exit' => ['stream', 'exit', [$window]];
    yield 'stream, fatal error' => ['stream', 'fatal', [$window]];

    yield '3 streams, success' => ['stream,stream,stream', 'success', [$deep, $done . " (9 lines)\n|\n" . $none]];
    yield '3 streams, exception' => ['stream,stream,stream', 'exception', [$deep . "|    |    |\n|    |    |  ! Making the pastry failed\n|    |    |\n|    |\n|    |  ! Baking the tart failed\n|    |\n|\n|  ! Preparing the order failed\n|\n", $thrown]];
    yield '3 streams, exit' => ['stream,stream,stream', 'exit', [$deep]];
    yield '3 streams, fatal error' => ['stream,stream,stream', 'fatal', [$deep]];

    yield 'spinner in a stream, success' => ['stream,spinner', 'success', [$nested, $done . " (3 lines)\n|\n" . $none]];
    yield 'spinner in a stream, exception' => ['stream,spinner', 'exception', [$nested . "|    |  ! Baking the tart failed\n|    |\n|\n|  ! Preparing the order failed\n|\n", $thrown]];
    yield 'spinner in a stream, exit' => ['stream,spinner', 'exit', [$nested]];
    yield 'spinner in a stream, fatal error' => ['stream,spinner', 'fatal', [$nested]];

    // The frames of a spinner land between the rows of a live task inside it.
    yield 'stream in a spinner, success' => ['spinner,stream', 'success', ["|    Butter rubbed in\n", "|  + Baking the tart is done (1 line)\n|\n", $done . "\n|\n" . $none]];
    yield 'stream in a spinner, exception' => ['spinner,stream', 'exception', ["|    Butter rubbed in\n", "|  ! Baking the tart failed\n|\n", $failed . "Preparing the order failed\n|\n", $thrown]];
    yield 'stream in a spinner, exit' => ['spinner,stream', 'exit', ["|    Butter rubbed in\n"]];
    yield 'stream in a spinner, fatal error' => ['spinner,stream', 'fatal', ["|    Butter rubbed in\n"]];

    yield '2 spinners, success' => ['spinner,spinner', 'success', ["|  + Baking the tart is done\n", $done . "\n|\n" . $none]];
    yield '2 spinners, exit' => ['spinner,spinner', 'exit', ["/  Baking the tart\n"]];
    yield '2 spinners, fatal error' => ['spinner,spinner', 'fatal', ["/  Baking the tart\n"]];
  }

  /**
   * Tests that a process the action forks leaves the spinner running.
   */
  public function testForkedProcessKeepsSpinner(): void {
    $this->skipWithoutFork();

    // A frame comes between the message and the final label.
    $output = $this->assertTaskEnd('spinner', 'fork', ["The kitchen hand left\n", "  Preparing the order\n", "+  Preparing the order\n", sprintf(self::FINISHED, 'none')]);

    $this->assertSame(1, substr_count($output, "\033[?25h"), 'The forked process showed the cursor.');
  }

  /**
   * Run tasks on a terminal and assert what they leave behind.
   *
   * @param string $tasks
   *   The tasks, outermost first.
   * @param string $end
   *   How the action of the innermost task ends.
   * @param list<string> $expected
   *   Text the output holds, in order.
   * @param list<string> $arguments
   *   More arguments for the fixture.
   *
   * @return string
   *   The raw output.
   */
  protected function assertTaskEnd(string $tasks, string $end, array $expected, array $arguments = []): string {
    if (str_contains($tasks, 'spinner')) {
      $this->skipWithoutFork();
    }

    // A spinner inside a stream draws no frames: its output is buffered.
    $frames = array_slice(["/  Preparing the order\n", "/  Baking the tart\n"], 0, (int) array_search('stream', [...explode(',', $tasks), 'stream'], TRUE));
    $signal = self::$tmp . '/drawn';

    if ($frames !== []) {
      $arguments[] = '--signal=' . $signal;
    }

    $r = $this->runOnTerminal(self::$root . '/tests/phpunit/Fixtures/task-end.php', [], ['--tasks=' . $tasks, '--end=' . $end, ...$arguments], static function (string $plain) use ($frames, $signal): void {
      if (array_filter($frames, static fn(string $frame): bool => !str_contains($plain, $frame)) === []) {
        touch($signal);
      }

      if (str_contains((string) strstr($plain, "The kitchen hand left\n"), "  Preparing the order\n")) {
        touch($signal . '.fork');
      }
    });
    $stdout = str_replace("\r\n", "\n", $r['stdout']);

    if ($end === 'fatal') {
      $this->assertStringContainsString('Allowed memory size', $r['stderr']);
    }
    else {
      $this->assertSame('', $r['stderr']);
    }

    // Nothing is drawn between the end of the process and this report.
    $exit_code = ['exit' => 3, 'fatal' => 255][$end] ?? 0;
    $this->assertStringContainsString(sprintf("[process ended]\nExit code: %d\nRestored: yes\nEXITED\n", $exit_code), $stdout);
    $this->assertGreaterThan(strrpos($stdout, "\033[?25l"), strrpos($stdout, "\033[?25h"), 'The cursor is still hidden.');

    if (in_array('--flow', $arguments, TRUE)) {
      $this->assertPasteModeOff($stdout);
      $this->assertLessThan(strpos($stdout, 'Preparing the order'), strpos($stdout, "\033[?2004l"), 'The paste mode is on while the task runs.');
    }

    $plain = $this->stripAnsi($stdout);
    $offset = 0;

    foreach ($expected as $text) {
      $position = strpos($plain, $text, $offset);
      $this->assertIsInt($position, sprintf("The output does not hold this text in order:\n%s\nIt is:\n%s", $text, $plain));
      $offset = $position + strlen($text);
    }

    if ($exit_code > 0 && !str_contains($tasks, 'spinner')) {
      $this->assertStringContainsString("Butter rubbed in\n[process ended]", $plain, 'A row is drawn after the last line of the action.');
    }

    return $stdout;
  }

  protected function skipWithoutFork(): void {
    if (!function_exists('pcntl_fork') || !function_exists('posix_kill')) {
      $this->markTestSkipped('This PHP build cannot fork a spinner.');
    }
  }

}
