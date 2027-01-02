<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty\Tests\Unit\Prompty;

use AlexSkrypnyk\Prompty\Prompty;
use AlexSkrypnyk\Prompty\PromptyCapture;
use AlexSkrypnyk\Prompty\PromptyConfig;
use AlexSkrypnyk\Prompty\PromptyControl;
use AlexSkrypnyk\Prompty\PromptyInputBuffer;
use AlexSkrypnyk\Prompty\PromptyOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversClassesThatExtendClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests for the output target set through configure() and flow().
 *
 * Every write must reach the configured stream or callable byte for byte as
 * it would have been echoed, and nothing may reach the output buffer.
 */
#[CoversClass(Prompty::class)]
#[CoversClass(PromptyConfig::class)]
#[CoversClass(PromptyControl::class)]
#[CoversClass(PromptyInputBuffer::class)]
#[CoversClass(PromptyOutput::class)]
#[CoversClassesThatExtendClass(PromptyControl::class)]
#[Group('unit')]
#[Group('module:base')]
final class PromptyOutputTest extends PromptyTestCase {

  public function testDefaultTargetIsEcho(): void {
    $this->createAndSetInstance();

    $this->assertNull(Prompty::config()['output']);
    $this->assertStringContainsString('Kitchen order', $this->captureOutput(fn() => Prompty::intro('Kitchen order')));
  }

  public function testOutputWithoutLinesPrintsNothing(): void {
    $this->createAndSetInstance();

    $count = NULL;
    $output = $this->captureOutput(function () use (&$count): void {
      $count = Prompty::output([]);
    });

    $this->assertSame('', $output);
    $this->assertSame(0, $count);
  }

  /**
   * Tests a stream target receives exactly what echo would have printed.
   *
   * @param \Closure $call
   *   The Prompty call that writes output.
   * @param string $keystrokes
   *   Raw keystroke bytes fed to an interactive widget.
   * @param string $expected
   *   Text the output must contain once ANSI codes are stripped.
   */
  #[DataProvider('dataProviderStreamTarget')]
  #[Group('module:text')]
  #[Group('module:select')]
  #[Group('module:flow')]
  public function testStreamTarget(\Closure $call, string $keystrokes, string $expected): void {
    $echoed = $this->render($call, $keystrokes);

    $stream = fopen('php://memory', 'w+');
    $this->assertIsResource($stream);

    $buffer = $this->render($call, $keystrokes, $stream);

    rewind($stream);
    $written = stream_get_contents($stream);
    fclose($stream);

    $this->assertSame('', $buffer);
    $this->assertSame($echoed, $written);
    $this->assertStringContainsString($expected, $this->stripAnsi($echoed));
  }

  /**
   * Tests a callable target receives exactly what echo would have printed.
   *
   * @param \Closure $call
   *   The Prompty call that writes output.
   * @param string $keystrokes
   *   Raw keystroke bytes fed to an interactive widget.
   * @param string $expected
   *   Text the output must contain once ANSI codes are stripped.
   */
  #[DataProvider('dataProviderCallableTarget')]
  #[Group('module:text')]
  #[Group('module:select')]
  #[Group('module:flow')]
  public function testCallableTarget(\Closure $call, string $keystrokes, string $expected): void {
    $echoed = $this->render($call, $keystrokes);

    $chunks = [];
    $buffer = $this->render($call, $keystrokes, function (string $chunk) use (&$chunks): void {
      $chunks[] = $chunk;
    });

    $this->assertSame('', $buffer);
    $this->assertNotEmpty($chunks);
    $this->assertSame($echoed, implode('', $chunks));
    $this->assertStringContainsString($expected, $this->stripAnsi($echoed));
  }

  public static function dataProviderCallableTarget(): \Iterator {
    return self::dataProviderStreamTarget();
  }

  public static function dataProviderStreamTarget(): \Iterator {
    yield 'intro' => [
      static function (): void {
        Prompty::intro('Kitchen order');
      },
      '',
      'Kitchen order',
    ];

    yield 'outro' => [
      static function (): void {
        Prompty::outro('Order sent to the kitchen!');
      },
      '',
      'Order sent to the kitchen!',
    ];

    yield 'output' => [fn(): mixed => Prompty::output(['Table 4', 'Seat 2']), '', 'Table 4' . PHP_EOL . 'Seat 2'];

    yield 'text widget redraws' => [fn(): mixed => Prompty::text('Dish name'), 'Pear' . self::KEY_ENTER, 'Pear'];

    yield 'select widget redraws' => [
      fn(): mixed => Prompty::select('Course', options: ['starter' => 'Starter', 'main' => 'Main', 'dessert' => 'Dessert']),
      self::KEY_DOWN . self::KEY_ENTER,
      'Main',
    ];

    yield 'flow banners and steps' => [
      fn(): mixed => Prompty::flow()->text('dish', 'Dish name')->run(intro: 'Kitchen order', outro: 'Order sent to the kitchen!'),
      'Onion Soup' . self::KEY_ENTER,
      'Onion Soup',
    ];

    yield 'flow cancellation' => [
      fn(): mixed => Prompty::flow()->text('dish', 'Dish name')->run(cancelled: 'Order cancelled.'),
      self::KEY_CTRL_C,
      'Order cancelled.',
    ];
  }

  #[Group('module:text')]
  public function testRedrawSequenceReachesTarget(): void {
    $chunks = [];
    $this->render(fn(): mixed => Prompty::text('Dish name'), 'P' . self::KEY_ENTER, function (string $chunk) use (&$chunks): void {
      $chunks[] = $chunk;
    });

    $redraws = array_filter($chunks, fn(string $chunk): bool => preg_match('/^\033\[\d+A\r\033\[J$/', $chunk) === 1);
    $this->assertNotEmpty($redraws);
  }

  /**
   * Tests every callable form is stored as a closure and receives output.
   *
   * @param \Closure $make
   *   Builds the callable and returns it with a reader for what it collected.
   */
  #[DataProvider('dataProviderCallableForms')]
  public function testCallableForms(\Closure $make): void {
    $this->createAndSetInstance();
    [$callable, $read] = $make();

    Prompty::configure(output: $callable);

    $this->assertInstanceOf(\Closure::class, Prompty::config()['output']);
    $this->assertSame('', $this->captureOutput(fn(): int => Prompty::output(['Table 7'])));
    $this->assertSame('Table 7' . PHP_EOL, $read());
  }

  public static function dataProviderCallableForms(): \Iterator {
    yield 'invokable object' => [
      static function (): array {
        $collector = new class() {

          /**
           * Chunks received so far.
           */
          public string $written = '';

          public function __invoke(string $chunk): void {
            $this->written .= $chunk;
          }

        };

        return [
          $collector,
          fn(): string => $collector->written,
        ];
      },
    ];

    yield 'array callable' => [
      static function (): array {
        $collector = new class() {

          /**
           * Chunks received so far.
           */
          public string $written = '';

          public function collect(string $chunk): void {
            $this->written .= $chunk;
          }

        };

        // A literal method name would be rewritten to a first-class callable,
        // which is already a closure.
        $method = 'collect';

        return [
          [$collector, $method],
          fn(): string => $collector->written,
        ];
      },
    ];
  }

  public function testConfigureReplacesTarget(): void {
    $this->createAndSetInstance();

    $first = '';
    $second = '';
    Prompty::configure(output: function (string $chunk) use (&$first): void {
      $first .= $chunk;
    });
    Prompty::output(['Table 4']);

    Prompty::configure(output: function (string $chunk) use (&$second): void {
      $second .= $chunk;
    });
    Prompty::output(['Table 12']);

    $this->assertSame('Table 4' . PHP_EOL, $first);
    $this->assertSame('Table 12' . PHP_EOL, $second);
  }

  public function testConfigureNullKeepsTarget(): void {
    $this->createAndSetInstance();

    $written = '';
    Prompty::configure(output: function (string $chunk) use (&$written): void {
      $written .= $chunk;
    });
    Prompty::configure();
    Prompty::output(['Table 4']);

    $this->assertSame('Table 4' . PHP_EOL, $written);
  }

  /**
   * Tests configure() rejects a target that cannot receive output.
   *
   * @param \Closure $make
   *   Builds the rejected value.
   * @param string $message
   *   The expected exception message.
   */
  #[DataProvider('dataProviderRejectsInvalidTarget')]
  public function testRejectsInvalidTarget(\Closure $make, string $message): void {
    $this->createAndSetInstance();

    $this->expectException(\InvalidArgumentException::class);
    $this->expectExceptionMessage($message);

    Prompty::configure(output: $make());
  }

  public static function dataProviderRejectsInvalidTarget(): \Iterator {
    $invalid = 'Output target of type "%s" for "output" is not valid. Provide a writable stream or a callable that receives each chunk.';

    yield 'string that is not a function' => [fn(): string => 'php://stderr', sprintf($invalid, 'string')];

    yield 'integer' => [fn(): int => 2, sprintf($invalid, 'int')];

    yield 'array that is not a callable' => [fn(): array => ['Table 4'], sprintf($invalid, 'array')];

    yield 'boolean' => [fn(): bool => FALSE, sprintf($invalid, 'bool')];

    yield 'closed stream' => [
      static function () {
        $stream = fopen('php://memory', 'w+');

        if ($stream !== FALSE) {
          fclose($stream);
        }

        return $stream;
      },
      sprintf($invalid, 'resource (closed)'),
    ];

    yield 'stream context' => [stream_context_create(...), sprintf($invalid, 'resource (stream-context)')];

    yield 'read-only stream' => [fn() => fopen(__FILE__, 'r'), 'Output stream for "output" is opened in read-only mode "r". Provide a writable stream.'];

    yield 'read-only binary stream' => [fn() => fopen(__FILE__, 'rb'), 'Output stream for "output" is opened in read-only mode "rb". Provide a writable stream.'];
  }

  /**
   * Tests configure() accepts streams in every writable mode.
   *
   * @param string $mode
   *   The fopen() mode.
   */
  #[DataProvider('dataProviderAcceptsWritableStream')]
  public function testAcceptsWritableStream(string $mode): void {
    $this->createAndSetInstance();
    $stream = fopen('php://memory', $mode);
    $this->assertIsResource($stream);

    Prompty::configure(output: $stream);

    $this->assertSame($stream, Prompty::config()['output']);
    fclose($stream);
  }

  public static function dataProviderAcceptsWritableStream(): \Iterator {
    yield 'write' => ['w'];
    yield 'append' => ['a'];
    yield 'write and read' => ['w+'];
    yield 'read and write' => ['r+'];
    yield 'binary write' => ['wb'];
  }

  public function testRejectionLeavesConfigAlone(): void {
    $this->createAndSetInstance();
    $before = Prompty::config();

    try {
      Prompty::configure(labels: ['yes' => 'Aye'], env_prefix: 'KITCHEN_', output: 2);
    }
    catch (\InvalidArgumentException) {
      // The message is asserted elsewhere; this checks nothing was applied.
    }

    $after = Prompty::config();
    $this->assertSame($before['labels'], $after['labels']);
    $this->assertSame($before['env_prefix'], $after['env_prefix']);
    $this->assertNull($after['output']);
  }

  #[Group('module:text')]
  #[Group('module:flow')]
  public function testFlowTargetIsScoped(): void {
    $this->createAndSetInstance();
    $this->setEnvVars(['dish' => 'Plum Compote']);

    $written = '';
    $buffer = $this->captureOutput(function () use (&$written): void {
      Prompty::flow()->text('dish', 'Dish name')->run(output: function (string $chunk) use (&$written): void {
        $written .= $chunk;
      });
    });

    $this->assertSame('', $buffer);
    $this->assertStringContainsString('Plum Compote', $written);
    $this->assertNull(Prompty::config()['output']);
    $this->assertStringContainsString('Kitchen order', $this->captureOutput(fn() => Prompty::intro('Kitchen order')));
  }

  #[Group('module:text')]
  #[Group('module:flow')]
  public function testFlowTargetMergesOverGlobalTarget(): void {
    $this->createAndSetInstance();
    $this->setEnvVars(['dish' => 'Plum Compote']);

    $global = '';
    $scoped = '';
    Prompty::configure(output: function (string $chunk) use (&$global): void {
      $global .= $chunk;
    });

    Prompty::flow()->text('dish', 'Dish name')->run(output: function (string $chunk) use (&$scoped): void {
      $scoped .= $chunk;
    });
    Prompty::outro('Order sent to the kitchen!');

    $this->assertStringContainsString('Plum Compote', $scoped);
    $this->assertStringNotContainsString('Plum Compote', $global);
    $this->assertStringContainsString('Order sent to the kitchen!', $global);
  }

  #[Group('module:text')]
  #[Group('module:flow')]
  public function testFlowTargetIsRestoredAfterThrow(): void {
    $this->createAndSetInstance();

    $written = '';
    $thrown = NULL;

    try {
      Prompty::flow()->text('dish', function (): string {
        Prompty::output(['Table 4']);

        throw new \RuntimeException('Kitchen closed.');
      })->run(output: function (string $chunk) use (&$written): void {
        $written .= $chunk;
      });
    }
    catch (\RuntimeException $exception) {
      $thrown = $exception->getMessage();
    }

    $this->assertSame('Kitchen closed.', $thrown);
    $this->assertSame(implode(PHP_EOL, ['Table 4', "\033[90m#\033[0m  \033[31mFailed\033[0m", '']) . PHP_EOL, $written);
    $this->assertNull(Prompty::config()['output']);
  }

  #[Group('module:text')]
  #[Group('module:flow')]
  public function testFlowRejectsInvalidTarget(): void {
    $this->createAndSetInstance();

    $output = $this->captureOutputThrows(\InvalidArgumentException::class, 'Output target of type "int" for "output" is not valid. Provide a writable stream or a callable that receives each chunk.', function (): void {
      Prompty::flow()->text('dish', 'Dish name')->run(intro: 'Kitchen order', output: 2);
    });

    $this->assertSame('', $output);
    $this->assertNull(Prompty::config()['output']);
    $this->assertTerminalReleased();
  }

  #[Group('module:flow')]
  public function testMutedOutputDropsLinesOnly(): void {
    $output = $this->createOutput($written);
    $output->printLines(['Soup', 'Salad']);
    $written = '';

    $output->mute(TRUE);

    $this->assertSame(0, $output->printLines(['Tart']));
    $this->assertSame('', $written);
    $this->assertSame(2, $output->rows());

    $output->clearRows(1);

    $this->assertSame("\033[1A\r\033[J", $written);
    $this->assertSame(1, $output->rows());

    $output->mute(FALSE);
    $written = '';

    $this->assertSame(1, $output->printLines(['Tart']));
    $this->assertSame('Tart' . PHP_EOL, $written);
    $this->assertSame(2, $output->rows());
  }

  #[Group('module:tasks')]
  public function testNestedDrawToPinsTheInnermostTarget(): void {
    $output = $this->createOutput($configured);
    $outer = '';
    $inner = '';

    $output->drawTo($this->collect($outer), function () use ($output, &$inner): void {
      $output->write('outer 1,');
      $output->drawTo($this->collect($inner), fn() => $output->write('inner'));

      try {
        $output->drawTo($this->collect($inner), fn(): never => throw new \RuntimeException('Printer is out of paper'));
      }
      catch (\RuntimeException) {
        // The write below shows that the target is unpinned.
      }

      $output->write('outer 2');
    });
    $output->write('configured');

    $this->assertSame('outer 1,outer 2', $outer);
    $this->assertSame('inner', $inner);
    $this->assertSame('configured', $configured);
  }

  #[Group('module:tasks')]
  public function testDrawToEchoesWithNullTarget(): void {
    $output = $this->createOutput($configured);

    $echoed = $this->captureOutput(fn() => $output->drawTo(NULL, fn() => $output->write('Soup')));

    $this->assertSame('Soup', $echoed);
    $this->assertSame('', $configured);
  }

  #[Group('module:tasks')]
  public function testCapturedRowsAreNotCounted(): void {
    $output = $this->createOutput($written);
    $capture = new class() extends PromptyCapture {

      /**
       * Whether output is captured.
       */
      public bool $isCapturing = FALSE;

      /**
       * The chunks captured.
       */
      public string $captured = '';

      /**
       * Receives the chunks that are not captured.
       */
      public ?\Closure $target = NULL;

      #[\Override]
      public function target(): ?\Closure {
        return $this->target;
      }

      #[\Override]
      public function capture(string $chunk): bool {
        $this->captured .= $this->isCapturing ? $chunk : '';

        return $this->isCapturing;
      }

      #[\Override]
      public function isCapturing(): bool {
        return $this->isCapturing;
      }

    };
    $target = '';
    $capture->target = $this->collect($target);
    $output->captureWith($capture);
    $output->printLines(['Soup']);

    $capture->isCapturing = TRUE;
    $this->assertSame(2, $output->printLines(['Salad', 'Tart']), 'The rows drawn are returned, to erase them later.');
    $output->clearRows(1);

    $this->assertSame(1, $output->rows());
    $this->assertSame('Soup' . PHP_EOL, $target);
    $this->assertSame('Salad' . PHP_EOL . 'Tart' . PHP_EOL . "\033[1A\r\033[J", $capture->captured);

    $capture->isCapturing = FALSE;
    $output->printLines(['Pie']);
    $this->assertSame(2, $output->rows());
    $this->assertSame('', $written, 'The capture names the target while it is attached.');

    $output->captureWith(NULL);
    $output->printLines(['Bread']);
    $this->assertSame(3, $output->rows());
    $this->assertSame('Bread' . PHP_EOL, $written);
  }

  /**
   * Create an output that writes to a string.
   *
   * @param string|null $written
   *   Receives the bytes written.
   *
   * @param-out string $written
   */
  protected function createOutput(?string &$written): PromptyOutput {
    $written = '';
    $p = $this->createInstance(['width' => 40]);
    $this->configureInstance($p, output: $this->collect($written));

    return $this->promptyRuntime($p)->output;
  }

  /**
   * Create an output target that appends to a string.
   */
  protected function collect(string &$written): \Closure {
    return function (string $chunk) use (&$written): void {
      $written .= $chunk;
    };
  }

  /**
   * Runs a Prompty call on a fresh singleton and returns the output buffer.
   *
   * @param \Closure $call
   *   The Prompty call.
   * @param string $keystrokes
   *   Raw keystroke bytes fed to an interactive widget.
   * @param mixed $target
   *   The output target to configure, or NULL to keep echo.
   *
   * @return string
   *   Raw bytes that reached the output buffer.
   */
  protected function render(\Closure $call, string $keystrokes, mixed $target = NULL): string {
    $stream = $this->installKeystrokes($keystrokes, FALSE);

    if ($target !== NULL) {
      Prompty::configure(output: $target);
    }

    ob_start();

    try {
      $call();
    }
    finally {
      $buffer = ob_get_clean();
      fclose($stream);
    }

    return $buffer ?: '';
  }

}
