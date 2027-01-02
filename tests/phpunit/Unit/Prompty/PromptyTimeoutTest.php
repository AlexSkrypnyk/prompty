<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty\Tests\Unit\Prompty;

use AlexSkrypnyk\Prompty\Prompty;
use AlexSkrypnyk\Prompty\PromptyConfig;
use AlexSkrypnyk\Prompty\PromptyControl;
use AlexSkrypnyk\Prompty\PromptyFlow;
use AlexSkrypnyk\Prompty\PromptyKeyReader;
use AlexSkrypnyk\Prompty\PromptyRuntime;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversClassesThatExtendClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;

/**
 * Tests a widget that answers from its default when its time is up.
 */
#[CoversClass(Prompty::class)]
#[CoversClass(PromptyConfig::class)]
#[CoversClass(PromptyControl::class)]
#[CoversClass(PromptyFlow::class)]
#[CoversClass(PromptyKeyReader::class)]
#[CoversClassesThatExtendClass(PromptyControl::class)]
#[Group('unit')]
#[Group('module:input')]
final class PromptyTimeoutTest extends PromptyTestCase {

  protected const array COURSES = ['starter' => 'Starter', 'main' => 'Main', 'dessert' => 'Dessert'];

  #[DataProvider('dataProviderWidgetTakesDefault')]
  #[Group('module:text')]
  public function testWidgetTakesDefault(string $widget, array $arguments, mixed $expected): void {
    /** @var callable $call */
    $call = [Prompty::class, $widget];
    $r = $this->promptyRun(static fn(): mixed => $call('Course', ...$arguments, timeout: 2), self::KEY_TIMEOUT);
    $without_input = $this->promptyRun(static fn(): mixed => $call('Course', ...$arguments), '', ['interactive' => FALSE]);

    $this->assertSame($expected, $r['result']);
    $this->assertSame($expected, $without_input['result']);
    $this->assertSame(1, substr_count($r['output'], "|\n|  Continuing in 2 s.\n"));
    $this->assertSame(1, substr_count($r['output'], "|\n|  Continuing in 1 s.\n"));
    $this->assertSame($without_input['output'], substr($r['output'], -strlen($without_input['output'])));
  }

  #[DataProvider('dataProviderStepTakesDefault')]
  #[Group('module:text')]
  #[Group('module:flow')]
  public function testStepTakesDefault(string $widget, array $arguments, mixed $expected): void {
    $this->clearEnvVars(['course']);
    $flow = static function (int|\Closure|null $timeout, ?int $configured) use ($widget, $arguments): mixed {
      /** @var callable $add */
      $add = [Prompty::flow(), $widget];
      $flow = $add('course', 'Course', ...$arguments, timeout: $timeout);
      self::assertInstanceOf(PromptyFlow::class, $flow);

      return $flow->run(timeout: $configured);
    };

    $this->assertSame(['course' => $expected], $this->promptyRun(static fn(): mixed => $flow(3, NULL), self::KEY_TIMEOUT)['result']);
    $this->assertSame(['course' => $expected], $this->promptyRun(static fn(): mixed => $flow(static fn(array $r): int => 3, NULL), self::KEY_TIMEOUT)['result']);
    $this->assertSame(['course' => $expected], $this->promptyRun(static fn(): mixed => $flow(NULL, 3), self::KEY_TIMEOUT)['result']);
  }

  public static function dataProviderStepTakesDefault(): \Iterator {
    yield from self::dataProviderWidgetTakesDefault();
  }

  public static function dataProviderWidgetTakesDefault(): \Iterator {
    yield 'text' => ['text', ['default' => 'main'], 'main'];
    yield 'text, transformed' => ['text', ['default' => 'main', 'transform' => strtoupper(...)], 'MAIN'];
    yield 'text, no default' => ['text', [], ''];

    if (Prompty::has('textarea')) {
      yield 'textarea' => ['textarea', ['default' => "No nuts\nNo cream"], "No nuts\nNo cream"];
    }

    if (Prompty::has('password')) {
      yield 'password' => ['password', [], ''];
    }

    if (Prompty::has('number')) {
      yield 'number' => ['number', ['default' => 4], 4];
    }

    if (Prompty::has('select')) {
      yield 'select' => ['select', ['options' => self::COURSES, 'default' => 'main'], 'main'];
    }

    if (Prompty::has('multiselect')) {
      yield 'multiselect' => ['multiselect', ['options' => self::COURSES, 'default' => ['dessert', 'starter']], ['starter', 'dessert']];
    }

    if (Prompty::has('suggest')) {
      yield 'suggest' => ['suggest', ['options' => self::COURSES, 'default' => 'Main'], 'Main'];
    }

    if (Prompty::has('path')) {
      yield 'path' => ['path', ['default' => './menus/'], './menus/'];
      yield 'path, home directory' => ['path', ['default' => '~'], getenv('HOME') ?: getenv('USERPROFILE') ?: '~'];
    }

    if (Prompty::has('confirm')) {
      yield 'confirm' => ['confirm', ['default' => FALSE], FALSE];
    }

    if (Prompty::has('pause')) {
      yield 'pause' => ['pause', [], TRUE];
      yield 'pause, enter only' => ['pause', ['enter_only' => TRUE], TRUE];
    }
  }

  /**
   * Tests that the first key stops the countdown and still counts.
   */
  #[DataProvider('dataProviderKeyStopsCountdown')]
  #[Group('module:text')]
  public function testKeyStopsCountdown(string $keystrokes, ?string $expected): void {
    $r = $this->promptyRun(static fn(): mixed => Prompty::text('Dish name', default: 'soup', timeout: 5), $keystrokes);

    $this->assertSame($expected, $r['result']);
    $this->assertSame(1, substr_count($r['output'], 'Continuing in'));
    $this->assertStringContainsString('Continuing in 5 s.', $r['output']);
  }

  public static function dataProviderKeyStopsCountdown(): \Iterator {
    yield 'letters' => ['tart' . self::KEY_ENTER, 'tart'];
    yield 'enter' => [self::KEY_ENTER, 'soup'];
    yield 'multibyte character' => ["\u{0105}" . self::KEY_ENTER, "\u{0105}"];
    yield 'cursor key' => [self::KEY_LEFT . 's' . self::KEY_ENTER, 'sousp'];
    yield 'key that does nothing' => [self::KEY_UP . self::KEY_ENTER, 'soup'];
    yield 'paste' => ["\033[200~tart\033[201~" . self::KEY_ENTER, 'tart'];
    yield 'escape' => [self::KEY_ESCAPE, NULL];
    yield 'end of the input' => ['', NULL];
    yield 'a second wait' => ['tart' . self::KEY_TIMEOUT . self::KEY_ENTER, 'tart'];
  }

  /**
   * Tests that a key a control ignores also removes the countdown.
   */
  #[Group('module:pause')]
  public function testIgnoredKeyRemovesCountdown(): void {
    $r = $this->promptyRun(static fn(): mixed => Prompty::pause('Press Enter...', enter_only: TRUE, timeout: 5), 'x' . self::KEY_ENTER);

    $this->assertTrue($r['result']);
    $this->assertSame("o  Press Enter...\n|\n|  Continuing in 5 s.\n|\no  Press Enter...\n|\n+  Press Enter...\n|\n", str_replace("\r", '', $r['output']));
  }

  #[DataProvider('dataProviderTimeoutPrecedence')]
  #[Group('module:text')]
  #[Group('module:flow')]
  public function testTimeoutPrecedence(?int $configured, ?int $flow, ?int $widget, int $expected): void {
    $this->clearEnvVars(['dish']);

    $r = $this->promptyRun(static function () use ($configured, $flow, $widget): mixed {
      Prompty::configure(timeout: $configured);

      return Prompty::flow()->text('dish', 'Dish name', default: 'soup', timeout: $widget)->run(timeout: $flow);
    }, self::KEY_ENTER);

    $this->assertSame(['dish' => 'soup'], $r['result']);
    $this->assertSame($expected === 0 ? 0 : 1, substr_count($r['output'], 'Continuing in'));
    $this->assertStringContainsString($expected === 0 ? 'soup' : sprintf('Continuing in %d s.', $expected), $r['output']);
  }

  public static function dataProviderTimeoutPrecedence(): \Iterator {
    yield 'none' => [NULL, NULL, NULL, 0];
    yield 'configured' => [9, NULL, NULL, 9];
    yield 'flow over configured' => [9, 8, NULL, 8];
    yield 'widget over flow' => [9, 8, 7, 7];
    yield 'flow turns it off' => [9, 0, NULL, 0];
    yield 'widget turns it off' => [9, 8, 0, 0];
  }

  #[Group('module:text')]
  #[Group('module:flow')]
  public function testFlowTimeoutEndsWithFlow(): void {
    $this->clearEnvVars(['dish']);

    $r = $this->promptyRun(static function (): mixed {
      Prompty::flow()->text('dish', 'Dish name')->run(timeout: 3);

      return Prompty::config()['timeout'];
    }, self::KEY_TIMEOUT);

    $this->assertSame(0, $r['result']);
  }

  /**
   * Tests that a widget that reads no key counts nothing down.
   */
  #[DataProvider('dataProviderNoCountdown')]
  #[Group('module:text')]
  public function testNoCountdown(array $arguments, array $config): void {
    $r = $this->promptyRun(static fn(): mixed => Prompty::text('Dish name', ...$arguments, timeout: 3), self::KEY_TIMEOUT, $config);

    $this->assertSame('soup', $r['result']);
    $this->assertStringNotContainsString('Continuing', $r['output']);
  }

  public static function dataProviderNoCountdown(): \Iterator {
    yield 'discovered' => [['discovered' => 'soup'], []];
    yield 'non-interactive' => [['default' => 'soup'], ['interactive' => FALSE]];
  }

  #[DataProvider('dataProviderNegativeTimeout')]
  #[Group('module:text')]
  #[Group('module:flow')]
  public function testNegativeTimeout(\Closure $call, string $subject): void {
    $this->clearEnvVars(['dish']);
    $this->expectException(\InvalidArgumentException::class);
    $this->expectExceptionMessage(sprintf('Timeout -1 for "%s" is not valid. Use 0 to wait forever, or the number of seconds to wait for a key.', $subject));

    $this->promptyRun($call, self::KEY_ENTER);
  }

  public static function dataProviderNegativeTimeout(): \Iterator {
    yield 'widget' => [static fn(): mixed => Prompty::text("Dish\033[2J name", timeout: -1), 'Dish name'];
    yield 'step' => [static fn(): mixed => Prompty::flow()->text('dish', 'Dish name', timeout: -1)->run(), 'Dish name'];
    yield 'flow' => [static fn(): mixed => Prompty::flow()->text('dish', 'Dish name')->run(timeout: -1), 'timeout'];
    yield 'configure' => [static function (): void {
      Prompty::configure(timeout: -1);
    }, 'timeout'];
  }

  #[Group('module:pause')]
  public function testNegativePauseTimeout(): void {
    $this->expectException(\InvalidArgumentException::class);
    $this->expectExceptionMessage('Timeout -1 for "Press any key..." is not valid.');

    $this->promptyRun(static fn(): mixed => Prompty::pause('Press any key...', timeout: -1));
  }

  #[DataProvider('dataProviderLabel')]
  #[Group('module:text')]
  public function testLabel(string $label, string $expected): void {
    $r = $this->promptyRun(static function () use ($label): mixed {
      Prompty::configure(labels: ['timeout' => $label], legend: TRUE);

      return Prompty::text('Dish name', default: 'soup', help: 'As on the menu.', timeout: 1);
    }, self::KEY_TIMEOUT);

    $this->assertSame('soup', $r['result']);
    $this->assertStringStartsWith("o  Dish name\n|\n|  soup█\n|\n|  As on the menu.\n|\n" . $expected . "|  enter confirm\n|\n", $r['output']);
  }

  public static function dataProviderLabel(): \Iterator {
    yield 'reworded' => ['The kitchen decides in %d', "|  The kitchen decides in 1\n|\n"];
    yield 'without the seconds' => ['Hurry', "|  Hurry\n|\n"];
    yield 'control characters' => ["In %d\033[2J s", "|  In 1 s\n|\n"];
    yield 'empty' => ['', ''];
  }

  public function testLabelFormatIsChecked(): void {
    $this->expectException(\InvalidArgumentException::class);
    $this->expectExceptionMessage('Use a format that takes the seconds left, such as "Continuing in %d s.".');

    Prompty::configure(labels: ['timeout' => '%d of %d']);
  }

  /**
   * Tests that a rejected default leaves the rows and error of no input.
   */
  #[DataProvider('dataProviderRejectedDefault')]
  #[Group('module:text')]
  public function testRejectedDefault(\Closure $widget, bool $is_drawn): void {
    $outcomes = [];

    foreach ([[self::KEY_TIMEOUT, []], ['', ['interactive' => FALSE]]] as [$keystrokes, $config]) {
      $chunks = '';
      $config['output'] = static function (string $chunk) use (&$chunks): void {
        $chunks .= $chunk;
      };
      $exception = NULL;
      $was_drawn = NULL;

      $this->promptyRun(static function () use ($widget, &$exception, &$was_drawn): void {
        try {
          $widget();
        }
        catch (\InvalidArgumentException $exception) {
          $was_drawn = Prompty::isDrawn($exception);
        }
      }, $keystrokes, $config);

      $this->assertInstanceOf(\InvalidArgumentException::class, $exception);
      $this->assertSame($is_drawn, $was_drawn);
      // The last erase leaves the cursor where the first row was drawn.
      $drawn = explode("\r\033[J", $chunks);
      $outcomes[] = [$exception->getMessage(), $drawn[count($drawn) - 1]];
    }

    $this->assertSame($outcomes[1], $outcomes[0]);
  }

  public static function dataProviderRejectedDefault(): \Iterator {
    yield 'validate' => [static fn(): mixed => Prompty::text('Dish name', default: 'pear', validate: static fn(string $dish): string => 'Name the whole dish.', timeout: 2), TRUE];
    yield 'required' => [static fn(): mixed => Prompty::text('Dish name', required: TRUE, timeout: 2), TRUE];

    if (Prompty::has('multiselect')) {
      yield 'limit' => [static fn(): mixed => Prompty::multiselect('Course', options: self::COURSES, min: 1, timeout: 2), TRUE];
    }

    if (Prompty::has('number')) {
      yield 'number without a default' => [static fn(): mixed => Prompty::number('Guests', timeout: 2), FALSE];
    }
  }

  #[Group('module:text')]
  #[Group('module:flow')]
  public function testRejectedDefaultFailsFlow(): void {
    $this->clearEnvVars(['dish']);
    $output = '';

    try {
      $this->promptyRun(static fn(): mixed => Prompty::flow()
        ->text('dish', 'Dish name', required: 'Name the dish.', timeout: 1)
        ->run(failed: 'Order failed.'), self::KEY_TIMEOUT, ['output' => static function (string $chunk) use (&$output): void {
          $output .= $chunk;
        }]);
      $this->fail('The default was accepted.');
    }
    catch (\InvalidArgumentException $exception) {
      $this->assertSame('Default value "" for "Dish name" is not valid. Name the dish.', $exception->getMessage());
    }

    $this->assertSame(1, substr_count($output, 'Name the dish.'));
    $this->assertStringContainsString('Order failed.', $output);
  }

  #[Group('module:confirm')]
  public function testCancelOnNo(): void {
    $r = $this->promptyRun(static fn(): mixed => Prompty::confirm('Send order?', default: FALSE, cancel_on_no: TRUE, timeout: 1), self::KEY_TIMEOUT);

    $this->assertNull($r['result']);
    $this->assertStringEndsWith("+  Send order?\n|  No\n|\n", $r['output']);
  }

  #[Group('module:pause')]
  public function testErase(): void {
    $r = $this->promptyRun(static fn(): mixed => Prompty::pause('Press any key...', erase: TRUE, timeout: 1), self::KEY_TIMEOUT);

    $this->assertTrue($r['result']);
    $this->assertStringNotContainsString('+  Press any key...', $r['output']);
  }

  /**
   * Tests that a later step goes back to a step whose time was up.
   */
  #[Group('module:text')]
  #[Group('module:confirm')]
  #[Group('module:flow')]
  public function testStepBackToTimedOutStep(): void {
    $this->clearEnvVars(['dish', 'send']);

    $r = $this->promptyRun(static fn(): mixed => Prompty::flow()
      ->text('dish', 'Dish name', default: 'soup', timeout: 5)
      ->confirm('send', 'Send order?')
      ->run(), self::KEY_TIMEOUT . self::KEY_CTRL_U . 'tart' . self::KEY_ENTER . self::KEY_ENTER);

    $this->assertSame(['dish' => 'tart', 'send' => TRUE], $r['result']);
    $this->assertSame(2, substr_count($r['output'], 'Continuing in 5 s.'), 'The reopened step counts down again.');
  }

  /**
   * Tests that the back key works while the seconds are counted.
   */
  #[Group('module:text')]
  #[Group('module:confirm')]
  #[Group('module:flow')]
  public function testStepBackDuringCountdown(): void {
    $this->clearEnvVars(['dish', 'send']);

    $r = $this->promptyRun(static fn(): mixed => Prompty::flow()
      ->text('dish', 'Dish name', default: 'soup')
      ->confirm('send', 'Send order?', timeout: 5)
      ->run(), self::KEY_ENTER . self::KEY_CTRL_U . self::KEY_BACKSPACE . self::KEY_ENTER . self::KEY_TIMEOUT);

    $this->assertSame(['dish' => 'sou', 'send' => TRUE], $r['result']);
  }

  /**
   * Tests the wait on a stream that delivers bytes as a terminal does.
   */
  #[DataProvider('dataProviderWaitForKey')]
  public function testWaitForKey(string $sent, bool $is_closed, bool $expected, array $ticks, string $next): void {
    // Windows has no Unix domain sockets, and PHP pairs loopback sockets there.
    $sockets = stream_socket_pair(PHP_OS_FAMILY === 'Windows' ? STREAM_PF_INET : STREAM_PF_UNIX, STREAM_SOCK_STREAM, STREAM_IPPROTO_IP);
    $this->assertIsArray($sockets);
    [$stream, $sender] = $sockets;
    fwrite($sender, $sent);

    if ($is_closed) {
      fclose($sender);
    }

    $runtime = new PromptyRuntime();
    $runtime->readFrom($stream);
    $reader = new PromptyKeyReader($runtime);
    $seen = [];
    $started_at = hrtime(TRUE);

    $has_key = $reader->waitForKey(2, static function (int $seconds) use (&$seen): void {
      $seen[] = $seconds;
    });

    $waited = (hrtime(TRUE) - $started_at) / 1e9;
    $this->assertSame($expected, $has_key);
    $this->assertSame($ticks, $seen);
    $expected ? $this->assertLessThan(1, $waited) : $this->assertGreaterThan(1.9, $waited);

    if (!$is_closed) {
      fwrite($sender, 'x');
      fclose($sender);
    }

    $this->assertSame($next, $reader->readKey());
    fclose($stream);
  }

  public static function dataProviderWaitForKey(): \Iterator {
    yield 'no key' => ['', FALSE, FALSE, [2, 1], 'x'];
    yield 'key' => ['y', FALSE, TRUE, [2], 'y'];
    yield 'cursor key' => [self::KEY_DOWN, FALSE, TRUE, [2], 'down'];
    yield 'nul byte is a key' => ["\0", FALSE, TRUE, [2], "\0"];
    yield 'stream that has ended' => ['', TRUE, TRUE, [2], 'eof'];
  }

  #[RequiresPhpExtension('pcntl')]
  public function testSignalKeepsCountdown(): void {
    $sockets = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, STREAM_IPPROTO_IP);
    $this->assertIsArray($sockets);
    $runtime = new PromptyRuntime();
    $runtime->readFrom($sockets[0]);
    $reader = new PromptyKeyReader($runtime);
    $seen = [];
    $signals = 0;
    $was_async = pcntl_async_signals(TRUE);
    pcntl_signal(SIGUSR1, static function () use (&$signals): void {
      $signals++;
    });
    $process = proc_open(['sh', '-c', 'sleep 0.3; kill -USR1 ' . getmypid()], [], $pipes);
    $this->assertIsResource($process);

    try {
      $has_key = $reader->waitForKey(2, static function (int $seconds) use (&$seen): void {
        $seen[] = $seconds;
      });
    }
    finally {
      proc_close($process);
      pcntl_signal(SIGUSR1, SIG_DFL);
      pcntl_async_signals($was_async);
    }

    $this->assertSame(1, $signals);
    $this->assertFalse($has_key);
    $this->assertSame([2, 1], $seen);
  }

  public function testUnreadByteIsReady(): void {
    $sockets = stream_socket_pair(PHP_OS_FAMILY === 'Windows' ? STREAM_PF_INET : STREAM_PF_UNIX, STREAM_SOCK_STREAM, STREAM_IPPROTO_IP);
    $this->assertIsArray($sockets);
    $runtime = new PromptyRuntime();
    $runtime->readFrom($sockets[0]);
    $runtime->unread = 'yx';
    $reader = new PromptyKeyReader($runtime);

    $this->assertTrue($reader->waitForKey(2, static function (int $seconds): void {}));
    $this->assertSame(['y', 'x'], [$reader->readKey(), $reader->readKey()]);
  }

}
