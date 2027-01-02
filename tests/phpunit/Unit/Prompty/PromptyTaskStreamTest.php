<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty\Tests\Unit\Prompty;

use AlexSkrypnyk\Prompty\Prompty;
use AlexSkrypnyk\Prompty\PromptyControl;
use AlexSkrypnyk\Prompty\PromptyInputBuffer;
use AlexSkrypnyk\Prompty\PromptyStyle;
use AlexSkrypnyk\Prompty\PromptyTask;
use AlexSkrypnyk\Prompty\PromptyTaskStreams;
use AlexSkrypnyk\Prompty\PromptyText;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversClassesThatExtendClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests for Prompty::task() with 'stream', which draws the action's output.
 */
#[CoversClass(Prompty::class)]
#[CoversClass(PromptyControl::class)]
#[CoversClass(PromptyInputBuffer::class)]
#[CoversClass(PromptyStyle::class)]
#[CoversClass(PromptyTask::class)]
#[CoversClass(PromptyTaskStreams::class)]
#[CoversClass(PromptyText::class)]
#[CoversClassesThatExtendClass(PromptyControl::class)]
#[Group('unit')]
#[Group('module:base')]
final class PromptyTaskStreamTest extends PromptyTestCase {

  #[DataProvider('dataProviderStreamPrinted')]
  #[Group('module:tasks')]
  public function testStreamPrinted(\Closure $action, string $expected): void {
    $this->createAndSetInstance(['interactive' => FALSE]);

    $output = $this->captureOutput(fn(): mixed => Prompty::task('Baking the tart', action: $action, success: 'Tart baked', failure: 'Tart burnt', stream: TRUE));

    $this->assertSame($expected, $output);
  }

  public static function dataProviderStreamPrinted(): \Iterator {
    yield 'echo and print' => [
      function (): bool {
        echo "Oven at 180°C\n";
        print "Pears fanned over the frangipane\n";

        return TRUE;
      },
      "o  Baking the tart\n|    Oven at 180°C\n|    Pears fanned over the frangipane\n|\n|  + Tart baked\n|\n",
    ];

    yield 'several lines in 1 write' => [
      function (): bool {
        echo "Tray 1 in\nTray 2 in\n";

        return TRUE;
      },
      "o  Baking the tart\n|    Tray 1 in\n|    Tray 2 in\n|\n|  + Tart baked\n|\n",
    ];

    yield '1 line across writes' => [
      function (): bool {
        echo 'Tray ';
        echo "1 in\n";

        return TRUE;
      },
      "o  Baking the tart\n|    Tray 1 in\n|\n|  + Tart baked\n|\n",
    ];

    yield 'last line without a newline' => [
      function (): bool {
        echo "Oven at 180°C\nResting on the rack";

        return TRUE;
      },
      "o  Baking the tart\n|    Oven at 180°C\n|    Resting on the rack\n|\n|  + Tart baked\n|\n",
    ];

    yield 'carriage returns keep the last frame' => [
      function (): bool {
        echo "Rising 20%\rRising 70%\rRising 100%\n";

        return TRUE;
      },
      "o  Baking the tart\n|    Rising 100%\n|\n|  + Tart baked\n|\n",
    ];

    yield 'carriage returns across writes keep the last frame' => [
      function (): bool {
        echo "Rising 20%\r";
        echo "Rising 70%\r";
        echo 'Rising 100%';
        echo "\r";
        echo "\n";
        echo "Tray 1 in\r";
        echo "\n";

        return TRUE;
      },
      "o  Baking the tart\n|    Rising 100%\n|    Tray 1 in\n|\n|  + Tart baked\n|\n",
    ];

    yield 'CRLF line endings' => [
      function (): bool {
        echo "Tray 1 in\r\nTray 2 in\r\n";

        return TRUE;
      },
      "o  Baking the tart\n|    Tray 1 in\n|    Tray 2 in\n|\n|  + Tart baked\n|\n",
    ];

    yield 'blank lines are kept' => [
      function (): bool {
        echo "Tray 1 in\n\nTray 2 in\n";

        return TRUE;
      },
      "o  Baking the tart\n|    Tray 1 in\n|    \n|    Tray 2 in\n|\n|  + Tart baked\n|\n",
    ];

    yield 'control characters are removed' => [
      function (): bool {
        echo "Tray\t1\x07 in\033[2J\n";

        return TRUE;
      },
      "o  Baking the tart\n|    Tray 1 in\n|\n|  + Tart baked\n|\n",
    ];

    yield 'long line wraps with the indent kept' => [
      function (): bool {
        echo str_repeat('Pastry rolled thin ', 5) . "and lined into the tin with the overhang left on\n";

        return TRUE;
      },
      "o  Baking the tart\n|    Pastry rolled thin Pastry rolled thin Pastry rolled thin Pastry rolled thin\n|    Pastry rolled thin and lined into the tin with the overhang left on\n|\n|  + Tart baked\n|\n",
    ];

    yield 'no output' => [
      fn(): bool => TRUE,
      "o  Baking the tart\n|  + Tart baked\n|\n",
    ];

    yield 'failure' => [
      function (): bool {
        echo "Crust too dark\n";

        return FALSE;
      },
      "o  Baking the tart\n|    Crust too dark\n|\n|  ! Tart burnt\n|\n",
    ];

    yield 'details after the output' => [
      function (): array {
        echo "Oven at 180°C\n";

        return [
          'Tray 1',
          'Tray 2',
        ];
      },
      "o  Baking the tart\n|    Oven at 180°C\n|\n|    Tray 1\n|    Tray 2\n|  + Tart baked\n|\n",
    ];
  }

  #[Group('module:tasks')]
  public function testStreamChildProcess(): void {
    $this->createAndSetInstance(['interactive' => FALSE]);

    // escapeshellarg() blanks double quotes on Windows, so the code uses
    // single quotes.
    $command = escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg("echo 'Tray 1 in', PHP_EOL; fwrite(STDERR, 'Fan cycling' . PHP_EOL); echo 'Tray 2 in', PHP_EOL;") . ' 2>&1';

    $output = $this->captureOutput(fn(): mixed => Prompty::task('Baking the tart', action: function () use ($command): bool {
      passthru($command);

      return TRUE;
    }, stream: TRUE));

    $this->assertStringContainsString("|    Tray 1 in\n", $output);
    $this->assertStringContainsString("|    Fan cycling\n", $output);
    $this->assertStringContainsString("|    Tray 2 in\n", $output);
  }

  #[Group('module:tasks')]
  public function testStreamKeepsSgr(): void {
    $this->createAndSetInstance(['interactive' => FALSE]);

    ob_start();
    Prompty::task('Baking the tart', action: function (): bool {
      echo "Crust \033[33mgolden\033[0m at the edges\n";

      return TRUE;
    }, stream: TRUE);
    $output = (string) ob_get_clean();

    $this->assertStringContainsString("    \033[2mCrust \033[33mgolden\033[0m\033[2m at the edges\033[0m", $output);
  }

  #[Group('module:tasks')]
  public function testStreamPromptyOutputToEcho(): void {
    $this->createAndSetInstance(['interactive' => FALSE]);

    $output = $this->captureOutput(fn(): mixed => Prompty::task('Baking the tart', action: function (): bool {
      Prompty::output(['Oven at 180°C']);

      return TRUE;
    }, stream: TRUE));

    $this->assertSame("o  Baking the tart\n|    Oven at 180°C\n|\n|  + Done\n|\n", $output);
  }

  #[DataProvider('dataProviderStreamToTarget')]
  #[Group('module:tasks')]
  public function testStreamToTarget(bool $is_callable): void {
    $p = $this->createAndSetInstance(['interactive' => FALSE]);
    $stream = fopen('php://memory', 'w+');
    $this->assertIsResource($stream);
    $written = '';
    $this->configureInstance($p, output: $is_callable ? function (string $chunk) use (&$written): void {
      $written .= $chunk;
    } : $stream);

    $echoed = $this->captureOutput(fn(): mixed => Prompty::task('Baking the tart', action: function (): bool {
      Prompty::output(['Oven at 180°C']);
      echo "Tray 1 in\n";

      return TRUE;
    }, stream: TRUE));

    if (!$is_callable) {
      rewind($stream);
      $written = (string) stream_get_contents($stream);
    }

    $this->assertSame('', $echoed);
    $this->assertSame("o  Baking the tart\n|    Oven at 180°C\n|    Tray 1 in\n|\n|  + Done\n|\n", $this->promptyNormalizeOutput($written));
  }

  public static function dataProviderStreamToTarget(): \Iterator {
    yield 'stream' => [FALSE];
    yield 'callable' => [TRUE];
  }

  #[Group('module:tasks')]
  public function testStreamReturnsActionValue(): void {
    $this->createAndSetInstance(['interactive' => FALSE]);

    $result = NULL;
    $this->captureOutput(function () use (&$result): void {
      $result = Prompty::task('Baking the tart', action: function (): string {
        echo "Oven at 180°C\n";

        return '40 minutes';
      }, success: fn(string $time): string => 'Baked in ' . $time, stream: TRUE);
    });

    $this->assertSame('40 minutes', $result);
  }

  #[Group('module:tasks')]
  public function testStreamPrintedExceptionKeepsOutput(): void {
    $p = $this->createAndSetInstance(['interactive' => FALSE]);

    $output = $this->captureOutputThrows(\RuntimeException::class, 'The oven door is open.', fn(): mixed => Prompty::task('Baking the tart', action: function (): never {
      echo "Oven at 180°C\nDoor";

      throw new \RuntimeException('The oven door is open.');
    }, stream: TRUE), TRUE);

    $this->assertSame("o  Baking the tart\n|    Oven at 180°C\n|    Door\n|\n|  ! The oven door is open.\n|\n", $output);
    $this->assertNoStreams($p);
  }

  #[DataProvider('dataProviderStreamBufferLevel')]
  #[Group('module:tasks')]
  public function testStreamBufferLevel(\Closure $action, string $expected): void {
    $this->createAndSetInstance(['interactive' => FALSE]);

    $before = 0;
    $after = 0;
    $output = $this->captureOutput(function () use ($action, &$before, &$after): void {
      $before = ob_get_level();
      Prompty::task('Baking the tart', action: $action, stream: TRUE);
      $after = ob_get_level();
    });

    $this->assertSame($before, $after);
    $this->assertSame($expected, $output);
  }

  public static function dataProviderStreamBufferLevel(): \Iterator {
    yield 'buffer left open' => [
      function (): bool {
        ob_start();
        echo "Oven at 180°C\n";

        return TRUE;
      },
      "o  Baking the tart\n|    Oven at 180°C\n|\n|  + Done\n|\n",
    ];

    yield 'stream buffer closed' => [
      function (): bool {
        echo "Oven at 180°C\n";
        ob_end_flush();

        return TRUE;
      },
      "o  Baking the tart\n|    Oven at 180°C\n|\n|  + Done\n|\n",
    ];
  }

  #[Group('module:select')]
  #[Group('module:confirm')]
  #[Group('module:flow')]
  #[Group('module:tasks')]
  public function testStreamInFlow(): void {
    $result = NULL;
    $output = $this->captureOutput(function () use (&$result): void {
      $result = Prompty::flow()
        ->select('course', 'Course', options: ['main' => 'Main', 'dessert' => 'Dessert'], default: 'dessert')
          ->children()
            ->task('bake', 'Baking the tart', action: function (array $results): bool {
              echo 'Oven at 180°C for ' . $results['course'] . "\n";

              return TRUE;
            }, success: 'Tart baked', stream: TRUE)
            ->confirm('warm', 'Serve warm?')
          ->end()
        ->run(numbering: TRUE, unicode: TRUE, interactive: FALSE);
    });

    $this->assertSame(['course' => 'dessert', 'bake' => TRUE, 'warm' => TRUE], $result);
    $this->assertSame("◆  Course (1)\n│  Dessert\n│\n│  │\n│  ◇  Baking the tart (1.1)\n│  │    Oven at 180°C for dessert\n│  │  \n│  │  ✓ Tart baked\n│  │  \n│  ◆  Serve warm? (1.2)\n│     Yes\n│     \n", $output);
  }

  #[DataProvider('dataProviderStreamLive')]
  #[Group('module:tasks')]
  public function testStreamLive(\Closure $action, array $frames): void {
    $p = $this->createAndSetInstance();
    $this->setProperty($this->runningTasks($p), 'isTerminal', TRUE);

    $output = $this->captureRaw(fn(): mixed => Prompty::task('Baking the tart', action: $action, success: 'Tart baked', failure: 'Tart burnt', stream: TRUE));

    $this->assertSame("\033[?25l" . implode('', $frames) . "\033[?25h", str_replace(PHP_EOL, "\n", $this->stripColors($output)));
  }

  public static function dataProviderStreamLive(): \Iterator {
    yield 'success collapses' => [
      function (): bool {
        echo "Oven at 180°C\nPears fanned\n";

        return TRUE;
      },
      [
        "o  Baking the tart\n",
        "\033[1A\r\033[Jo  Baking the tart\n|    Oven at 180°C\n|    Pears fanned\n",
        "\033[3A\r\033[J+  Baking the tart\n|  + Tart baked (2 lines)\n|\n",
      ],
    ];

    yield '1 line' => [
      function (): bool {
        echo "Oven at 180°C\n";

        return TRUE;
      },
      [
        "o  Baking the tart\n",
        "\033[1A\r\033[Jo  Baking the tart\n|    Oven at 180°C\n",
        "\033[2A\r\033[J+  Baking the tart\n|  + Tart baked (1 line)\n|\n",
      ],
    ];

    yield 'no output' => [
      fn(): bool => TRUE,
      [
        "o  Baking the tart\n",
        "\033[1A\r\033[J+  Baking the tart\n|  + Tart baked\n|\n",
      ],
    ];

    yield 'failure expands' => [
      function (): bool {
        echo "Oven at 180°C\nCrust too dark\n";

        return FALSE;
      },
      [
        "o  Baking the tart\n",
        "\033[1A\r\033[Jo  Baking the tart\n|    Oven at 180°C\n|    Crust too dark\n",
        "\033[3A\r\033[Jo  Baking the tart\n|    Oven at 180°C\n|    Crust too dark\n|\n|  ! Tart burnt\n|\n",
      ],
    ];

    yield 'failure without output' => [
      fn(): bool => FALSE,
      [
        "o  Baking the tart\n",
        "\033[1A\r\033[Jo  Baking the tart\n|  ! Tart burnt\n|\n",
      ],
    ];

    yield 'line being written is shown' => [
      function (): bool {
        echo 'Rising 20%';
        echo "\rRising 100%\n";

        return TRUE;
      },
      [
        "o  Baking the tart\n",
        "\033[1A\r\033[Jo  Baking the tart\n|    Rising 20%\n",
        "\033[2A\r\033[Jo  Baking the tart\n|    Rising 100%\n",
        "\033[2A\r\033[J+  Baking the tart\n|  + Tart baked (1 line)\n|\n",
      ],
    ];

    yield 'last line without a newline' => [
      function (): bool {
        echo 'Resting on the rack';

        return TRUE;
      },
      [
        "o  Baking the tart\n",
        "\033[1A\r\033[Jo  Baking the tart\n|    Resting on the rack\n",
        "\033[2A\r\033[Jo  Baking the tart\n|    Resting on the rack\n",
        "\033[2A\r\033[J+  Baking the tart\n|  + Tart baked (1 line)\n|\n",
      ],
    ];
  }

  #[Group('module:tasks')]
  public function testStreamLiveWindow(): void {
    $p = $this->createAndSetInstance();
    $this->setProperty($this->runningTasks($p), 'isTerminal', TRUE);

    $output = $this->captureOutput(fn(): mixed => Prompty::task('Baking the tart', action: function (): bool {
      echo "Tray 1 in\nTray 2 in\nTray 3 in\nTray 4 in\nTray 5 in\nTray 6 in\nTray 7 in\n";

      return TRUE;
    }, stream: TRUE));

    $this->assertStringContainsString("o  Baking the tart\n|  ^ 2 more\n|    Tray 3 in\n|    Tray 4 in\n|    Tray 5 in\n|    Tray 6 in\n|    Tray 7 in\n", $output);
    $this->assertStringEndsWith("+  Baking the tart\n|  + Done (7 lines)\n|\n", $output);
  }

  #[Group('module:tasks')]
  public function testStreamLiveCutsLongLines(): void {
    $p = $this->createAndSetInstance();
    $this->setProperty($this->runningTasks($p), 'isTerminal', TRUE);

    $output = $this->captureOutput(fn(): mixed => Prompty::task('Baking the tart', action: function (): bool {
      echo str_repeat('Pastry rolled thin ', 5) . "and lined into the tin\n";

      return FALSE;
    }, stream: TRUE));

    $this->assertStringContainsString("o  Baking the tart\n|    Pastry rolled thin Pastry rolled thin Pastry rolled thin Pastry rolled...\n", $output);
    // The full output on failure wraps the line instead of cutting it.
    $this->assertStringContainsString("|    Pastry rolled thin Pastry rolled thin Pastry rolled thin Pastry rolled thin\n|    Pastry rolled thin and lined into the tin\n", $output);
  }

  /**
   * Tests that a line written without a newline is drawn in time and memory.
   */
  #[Group('module:tasks')]
  public function testStreamLiveLongLine(): void {
    $output = '';
    $p = $this->createAndSetInstance(['output' => static function (string $chunk) use (&$output): void {
      $output = $chunk;
    }]);
    $this->setProperty($this->runningTasks($p), 'isTerminal', TRUE);
    memory_reset_peak_usage();
    $memory = memory_get_usage();
    $start = hrtime(TRUE);

    Prompty::task('Baking the tart', action: function (): bool {
      for ($i = 0; $i < 100; $i++) {
        echo str_repeat('Pastry ', 3000);
      }

      return TRUE;
    }, stream: TRUE);

    $this->assertLessThan(10, (hrtime(TRUE) - $start) / 1e9);
    $this->assertLessThan(50 * 1024 * 1024, memory_get_peak_usage() - $memory);
    $this->assertNotSame('', $output);
  }

  /**
   * Tests that a line rendered in parts keeps its text.
   */
  #[Group('module:tasks')]
  public function testStreamLongLineKeepsItsText(): void {
    $this->createAndSetInstance(['interactive' => FALSE]);
    $line = str_repeat('crème', 5000);

    $output = $this->captureOutput(fn(): mixed => Prompty::task('Baking the tart', action: function () use ($line): bool {
      echo $line . "\n";

      return TRUE;
    }, stream: TRUE));

    $this->assertStringContainsString($line, str_replace(["\n|    ", "\n"], '', $output));
  }

  #[DataProvider('dataProviderHead')]
  #[Group('module:tasks')]
  public function testHead(string $text, string $expected): void {
    $this->assertSame($expected, $this->promptyRuntime($this->createInstance())->text->head($text, 128));
  }

  public static function dataProviderHead(): \Iterator {
    $text = str_repeat('a', 126);

    yield 'short text' => ['Pear tart', 'Pear tart'];
    yield 'text that fits exactly' => [$text . 'é', $text . 'é'];
    yield 'long text' => [$text . 'bcd', $text . 'bc'];
    yield 'cut inside a character' => [$text . '梨', $text];
    yield 'cut inside a sequence' => [$text . "\033[31mb", $text];
  }

  #[Group('module:tasks')]
  public function testStreamLiveExceptionExpandsOutput(): void {
    $p = $this->createAndSetInstance();
    $this->setProperty($this->runningTasks($p), 'isTerminal', TRUE);

    ob_start();

    try {
      Prompty::task('Baking the tart', action: function (): never {
        echo "Oven at 180°C\n";

        throw new \RuntimeException('The oven door is open.');
      }, stream: TRUE);
      $this->fail('The exception was not rethrown.');
    }
    catch (\RuntimeException $runtime_exception) {
      $this->assertSame('The oven door is open.', $runtime_exception->getMessage());
      $this->assertTrue(Prompty::isDrawn($runtime_exception));
    }

    $output = (string) ob_get_clean();

    $this->assertStringEndsWith("\033[2A\r\033[Jo  Baking the tart\n|    Oven at 180°C\n|\n|  ! The oven door is open.\n|\n\033[?25h", str_replace(PHP_EOL, "\n", $this->stripColors($output)));
    $this->assertStringContainsString("\033[31mo\033[0m  Baking the tart", $output);
  }

  #[Group('module:tasks')]
  public function testStreamLiveTextCallableException(): void {
    $p = $this->createAndSetInstance();
    $this->setProperty($this->runningTasks($p), 'isTerminal', TRUE);

    $output = $this->captureOutputThrows(\UnexpectedValueException::class, 'The success callable for task "Baking the tart" returned int. It must return the text to draw.', fn(): mixed => Prompty::task('Baking the tart', action: function (): bool {
      echo "Oven at 180°C\n";

      return TRUE;
    }, success: fn(): int => 1, stream: TRUE), FALSE);

    $this->assertSame("o  Baking the tart\n\ro  Baking the tart\n|    Oven at 180°C\n\ro  Baking the tart\n|    Oven at 180°C\n", $output);
    $this->assertNoStreams($p);
  }

  #[Group('module:tasks')]
  public function testStreamStateClearedAfterTask(): void {
    $p = $this->createAndSetInstance(['interactive' => FALSE]);

    $this->captureOutput(fn(): mixed => Prompty::task('Baking the tart', action: function (): bool {
      echo "Oven at 180°C\nResting";

      return TRUE;
    }, stream: TRUE));

    $this->assertNoStreams($p);
  }

  #[Group('module:tasks')]
  public function testOutputAfterStreamIsNotStreamed(): void {
    $p = $this->createAndSetInstance(['interactive' => FALSE]);
    $stream = fopen('php://memory', 'w+');
    $this->assertIsResource($stream);
    $this->configureInstance($p, output: $stream);

    Prompty::task('Baking the tart', action: fn(): bool => TRUE, stream: TRUE);
    Prompty::output(['Oven off']);

    rewind($stream);
    $this->assertSame("o  Baking the tart\n|  + Done\n|\nOven off\n", $this->promptyNormalizeOutput((string) stream_get_contents($stream)));
  }

  #[DataProvider('dataProviderStreamNested')]
  #[Group('module:tasks')]
  public function testStreamNested(\Closure $action, string $expected): void {
    $p = $this->createAndSetInstance(['interactive' => FALSE]);

    $output = $this->captureOutput(fn(): mixed => Prompty::task('Baking the tart', action: $action, success: 'Tart baked', stream: TRUE));

    $this->assertSame($expected, $output);
    $this->assertNoStreams($p);
    $this->assertSame(substr_count($output, "\n"), $this->promptyRuntime($p)->output->rows());
  }

  public static function dataProviderStreamNested(): \Iterator {
    yield '2 levels' => [
      function (): bool {
        echo "Oven at 180°C\n";
        Prompty::task('Making the pastry', action: function (): bool {
          echo "Butter rubbed in\n";

          return TRUE;
        }, success: 'Pastry made', stream: TRUE);
        echo "Tart in the oven\n";

        return TRUE;
      },
      "o  Baking the tart\n|    Oven at 180°C\n|    o  Making the pastry\n|    |    Butter rubbed in\n|    |\n|    |  + Pastry made\n|    |\n|    Tart in the oven\n|\n|  + Tart baked\n|\n",
    ];

    yield '3 levels' => [
      function (): bool {
        echo "Oven at 180°C\n";
        Prompty::task('Making the pastry', action: function (): bool {
          echo "Butter rubbed in\n";
          Prompty::task('Resting the dough', action: function (): bool {
            echo "Wrapped and chilled\n";

            return TRUE;
          }, success: 'Dough rested', stream: TRUE);
          echo "Rolled thin\n";

          return TRUE;
        }, success: 'Pastry made', stream: TRUE);
        echo "Tart in the oven\n";

        return TRUE;
      },
      "o  Baking the tart\n|    Oven at 180°C\n|    o  Making the pastry\n|    |    Butter rubbed in\n|    |    o  Resting the dough\n|    |    |    Wrapped and chilled\n|    |    |\n|    |    |  + Dough rested\n|    |    |\n|    |    Rolled thin\n|    |\n|    |  + Pastry made\n|    |\n|    Tart in the oven\n|\n|  + Tart baked\n|\n",
    ];

    yield 'siblings' => [
      function (): bool {
        Prompty::task('Making the pastry', action: function (): bool {
          echo "Butter rubbed in\n";

          return TRUE;
        }, success: 'Pastry made', stream: TRUE);
        Prompty::task('Slicing the pears', action: function (): bool {
          echo "Pears fanned\n";

          return TRUE;
        }, success: 'Pears sliced', stream: TRUE);

        return TRUE;
      },
      "o  Baking the tart\n|    o  Making the pastry\n|    |    Butter rubbed in\n|    |\n|    |  + Pastry made\n|    |\n|    o  Slicing the pears\n|    |    Pears fanned\n|    |\n|    |  + Pears sliced\n|    |\n|\n|  + Tart baked\n|\n",
    ];

    yield 'inner failure' => [
      function (): bool {
        Prompty::task('Making the pastry', action: function (): bool {
          echo "Butter too warm\n";

          return FALSE;
        }, failure: 'Pastry cracked', stream: TRUE);
        echo "Tart in the oven\n";

        return TRUE;
      },
      "o  Baking the tart\n|    o  Making the pastry\n|    |    Butter too warm\n|    |\n|    |  ! Pastry cracked\n|    |\n|    Tart in the oven\n|\n|  + Tart baked\n|\n",
    ];

    yield 'inner last line without a newline' => [
      function (): bool {
        Prompty::task('Making the pastry', action: function (): bool {
          echo 'Butter rubbed in';

          return TRUE;
        }, success: 'Pastry made', stream: TRUE);
        echo "Tart in the oven\n";

        return TRUE;
      },
      "o  Baking the tart\n|    o  Making the pastry\n|    |    Butter rubbed in\n|    |\n|    |  + Pastry made\n|    |\n|    Tart in the oven\n|\n|  + Tart baked\n|\n",
    ];

    yield 'spinner inside a nested stream' => [
      function (): bool {
        Prompty::task('Making the pastry', action: function (): bool {
          Prompty::task('Weighing the flour', action: fn(): bool => TRUE, success: 'Flour weighed');

          return TRUE;
        }, success: 'Pastry made', stream: TRUE);

        return TRUE;
      },
      "o  Baking the tart\n|    o  Making the pastry\n|    |    o  Weighing the flour\n|    |    |  + Flour weighed\n|    |    |\n|    |\n|    |  + Pastry made\n|    |\n|\n|  + Tart baked\n|\n",
    ];
  }

  #[DataProvider('dataProviderStreamNestedToTarget')]
  #[Group('module:tasks')]
  public function testStreamNestedToTarget(bool $is_callable): void {
    $p = $this->createAndSetInstance(['interactive' => FALSE]);
    $stream = fopen('php://memory', 'w+');
    $this->assertIsResource($stream);
    $written = '';
    $this->configureInstance($p, output: $is_callable ? function (string $chunk) use (&$written): void {
      $written .= $chunk;
    } : $stream);

    $echoed = $this->captureOutput(fn(): mixed => Prompty::task('Baking the tart', action: function (): bool {
      Prompty::output(['Oven at 180°C']);
      Prompty::task('Making the pastry', action: function (): bool {
        Prompty::output(['Butter rubbed in']);
        echo "Rolled thin\n";

        return TRUE;
      }, success: 'Pastry made', stream: TRUE);
      echo "Tart in the oven\n";

      return TRUE;
    }, stream: TRUE));

    if (!$is_callable) {
      rewind($stream);
      $written = (string) stream_get_contents($stream);
    }

    $this->assertSame('', $echoed);
    $this->assertSame("o  Baking the tart\n|    Oven at 180°C\n|    o  Making the pastry\n|    |    Butter rubbed in\n|    |    Rolled thin\n|    |\n|    |  + Pastry made\n|    |\n|    Tart in the oven\n|\n|  + Done\n|\n", $this->promptyNormalizeOutput($written));
    $this->assertNoStreams($p);
  }

  public static function dataProviderStreamNestedToTarget(): \Iterator {
    yield 'stream' => [FALSE];
    yield 'callable' => [TRUE];
  }

  #[Group('module:tasks')]
  public function testStreamNestedException(): void {
    $p = $this->createAndSetInstance(['interactive' => FALSE]);

    $output = $this->captureOutput(fn(): mixed => Prompty::task('Baking the tart', action: function (): bool {
      try {
        Prompty::task('Making the pastry', action: function (): never {
          echo "Butter too warm\n";

          throw new \RuntimeException('The butter melted.');
        }, stream: TRUE);
      }
      catch (\RuntimeException) {
        echo "Pastry made again\n";
      }

      return TRUE;
    }, success: 'Tart baked', stream: TRUE));

    $this->assertSame("o  Baking the tart\n|    o  Making the pastry\n|    |    Butter too warm\n|    |\n|    |  ! The butter melted.\n|    |\n|    Pastry made again\n|\n|  + Tart baked\n|\n", $output);
    $this->assertNoStreams($p);
  }

  #[Group('module:tasks')]
  public function testStreamTargetExceptionRestoresDrawing(): void {
    $p = $this->createAndSetInstance(['interactive' => FALSE]);
    $written = '';
    $this->configureInstance($p, output: function (string $chunk) use (&$written): void {
      if (str_contains($chunk, 'Butter too warm')) {
        throw new \RuntimeException('The ticket printer jammed.');
      }

      $written .= $chunk;
    });

    $drawing = [];
    Prompty::task('Baking the tart', action: function () use ($p, &$drawing): bool {
      Prompty::task('Making the pastry', action: function () use ($p, &$drawing): bool {
        try {
          Prompty::output(['Butter too warm']);
        }
        catch (\RuntimeException) {
          $drawing[] = $this->getProperty($this->streams($p), 'drawing');
        }

        Prompty::output(['Butter rubbed in']);

        return TRUE;
      }, success: 'Pastry made', stream: TRUE);

      return TRUE;
    }, success: 'Tart baked', stream: TRUE);

    $this->assertSame([NULL], $drawing);
    $this->assertSame("o  Baking the tart\n|    o  Making the pastry\n|    |    Butter rubbed in\n|    |\n|    |  + Pastry made\n|    |\n|\n|  + Tart baked\n|\n", $this->promptyNormalizeOutput($written));
    $this->assertNoStreams($p);
  }

  #[DataProvider('dataProviderStreamEndException')]
  #[Group('module:tasks')]
  public function testStreamEndException(\Closure $action): void {
    $p = $this->createAndSetInstance(['interactive' => FALSE]);
    $written = '';
    $this->configureInstance($p, output: function (string $chunk) use (&$written): void {
      if (str_contains($chunk, 'Butter too warm')) {
        throw new \RuntimeException('The ticket printer jammed.');
      }

      $written .= $chunk;
    });

    // PHP passes a chunk through unprocessed when its handler throws.
    ob_start();
    $before = ob_get_level();

    try {
      Prompty::task('Baking the tart', action: $action, stream: TRUE);
      $this->fail('The exception was not rethrown.');
    }
    catch (\RuntimeException $runtime_exception) {
      $this->assertSame('The ticket printer jammed.', $runtime_exception->getMessage());
      $this->assertFalse(Prompty::isDrawn($runtime_exception));
    }

    $after = ob_get_level();
    ob_end_clean();

    Prompty::output(['Oven off']);

    $this->assertSame($before, $after);
    $this->assertNoStreams($p);
    $this->assertSame("o  Baking the tart\nOven off\n", $this->promptyNormalizeOutput($written));
  }

  public static function dataProviderStreamEndException(): \Iterator {
    yield 'last line drawn at the end' => [
      function (): bool {
        echo 'Butter too warm';

        return TRUE;
      },
    ];

    yield 'buffer left open' => [
      function (): bool {
        ob_start();
        echo "Butter too warm\n";

        return TRUE;
      },
    ];
  }

  #[DataProvider('dataProviderStreamNestedLive')]
  #[Group('module:tasks')]
  public function testStreamNestedLive(bool $has_succeeded, string $last_frame): void {
    $p = $this->createAndSetInstance();
    $this->setProperty($this->runningTasks($p), 'isTerminal', TRUE);

    $output = $this->captureRaw(fn(): mixed => Prompty::task('Baking the tart', action: function () use ($has_succeeded): bool {
      Prompty::task('Making the pastry', action: function (): bool {
        echo "Butter rubbed in\n";
        Prompty::task('Weighing the flour', action: fn(): bool => TRUE, success: 'Flour weighed');

        return TRUE;
      }, success: 'Pastry made', stream: TRUE);

      return $has_succeeded;
    }, success: 'Tart baked', failure: 'Tart burnt', stream: TRUE));

    // Only the outer window is redrawn: the nested tasks print each line once
    // into it, with no cursor movement of their own.
    $frames = [
      "o  Baking the tart\n",
      "\033[1A\r\033[Jo  Baking the tart\n|    o  Making the pastry\n",
      "\033[2A\r\033[Jo  Baking the tart\n|    o  Making the pastry\n|    |    Butter rubbed in\n",
      "\033[3A\r\033[Jo  Baking the tart\n|    o  Making the pastry\n|    |    Butter rubbed in\n|    |    o  Weighing the flour\n",
      "\033[4A\r\033[Jo  Baking the tart\n|    o  Making the pastry\n|    |    Butter rubbed in\n|    |    o  Weighing the flour\n|    |    |  + Flour weighed\n|    |    |\n",
      "\033[6A\r\033[Jo  Baking the tart\n|  ^ 3 more\n|    |    |  + Flour weighed\n|    |    |\n|    |\n|    |  + Pastry made\n|    |\n",
      $last_frame,
    ];

    $this->assertSame("\033[?25l" . implode('', $frames) . "\033[?25h", str_replace(PHP_EOL, "\n", $this->stripColors($output)));
    $this->assertNoStreams($p);
  }

  public static function dataProviderStreamNestedLive(): \Iterator {
    yield 'success collapses' => [TRUE, "\033[7A\r\033[J+  Baking the tart\n|  + Tart baked (8 lines)\n|\n"];
    yield 'failure expands' => [FALSE, "\033[7A\r\033[Jo  Baking the tart\n|    o  Making the pastry\n|    |    Butter rubbed in\n|    |    o  Weighing the flour\n|    |    |  + Flour weighed\n|    |    |\n|    |\n|    |  + Pastry made\n|    |\n|\n|  ! Tart burnt\n|\n"];
  }

  #[DataProvider('dataProviderFitRow')]
  #[Group('module:tasks')]
  public function testFitRow(string $gutter, string $content, int $width, string $expected): void {
    $p = $this->createInstance(['ansi' => FALSE, 'width' => $width]);

    $this->assertSame($expected, $this->promptyRuntime($p)->text->fitRow($gutter, $content, $this->promptyRuntime($p)->style->symbol('ellipsis')));
    $this->assertSame($width, $this->promptyRuntime($p)->settings->current()->width);
  }

  public static function dataProviderFitRow(): \Iterator {
    yield 'fits' => ['|    ', 'Oven at 180', 20, '|    Oven at 180'];
    yield 'cut at a word' => ['|    ', 'Oven at 180 with the fan on', 20, '|    Oven at 180...'];
    yield 'cut inside a long word' => ['|    ', str_repeat('a', 30), 20, '|    ' . str_repeat('a', 12) . '...'];
    yield 'gutter wider than the row' => [str_repeat('|', 25), 'Oven', 20, str_repeat('|', 17) . '...'];
    yield 'gutter as wide as the row' => [str_repeat('|', 20), 'Oven', 20, str_repeat('|', 17) . '...'];
    yield 'gutter leaving no room beside the ellipsis' => [str_repeat('|', 17), 'Oven', 20, str_repeat('|', 17) . '...'];
    yield 'gutter leaving 1 column beside the ellipsis' => [str_repeat('|', 16), 'Oven at', 20, str_repeat('|', 16) . 'O...'];
    yield 'gutter with spaces wider than the row' => ['|  |  |  |  |  |  |  ', 'Oven', 12, '|  |  |...'];
    yield 'row too narrow for the ellipsis' => ['|    ', 'Oven', 2, '|'];
  }

  #[DataProvider('dataProviderFitRowFitsTheTerminal')]
  #[Group('module:tasks')]
  public function testFitRowFitsTheTerminal(string $gutter, string $content, int $width, bool $unicode): void {
    $p = $this->createInstance(['width' => $width, 'unicode' => $unicode]);

    $row = $this->promptyRuntime($p)->text->fitRow($gutter, $content, $this->promptyRuntime($p)->style->symbol('ellipsis'));

    $this->assertLessThanOrEqual($width, $this->promptyRuntime($p)->text->displayWidth($row));
  }

  public static function dataProviderFitRowFitsTheTerminal(): \Iterator {
    yield 'styled content' => ['|    ', "\033[2mOven at 180 with the fan on\033[0m", 20, FALSE];
    yield 'styled gutter wider than the row' => ["\033[2m|  |  |  |  |  |  |  \033[0m", "\033[2mOven\033[0m", 12, FALSE];
    yield 'unicode ellipsis' => [str_repeat('|', 30), 'Oven', 20, TRUE];
    yield 'unicode ellipsis on a 1 column row' => [str_repeat('|', 30), 'Oven', 1, TRUE];
    yield 'wide gutter on a 1 column row' => ['界界', 'Oven', 1, TRUE];
    yield 'wide content wider than the room beside the ellipsis' => ['', '界界界', 2, TRUE];
  }

  /**
   * Return the streams that an instance draws its tasks with.
   */
  protected function streams(Prompty $p): PromptyTaskStreams {
    return $this->runningTasks($p)->streams;
  }

  /**
   * Assert that no stream is open or captures output.
   */
  protected function assertNoStreams(Prompty $p): void {
    $streams = $this->streams($p);
    $this->assertSame([], $this->getProperty($streams, 'streams'));
    $this->assertNull($this->getProperty($streams, 'drawing'));
    $this->assertNull($this->getProperty($streams, 'buffer'));
    $this->assertNull($this->getProperty($this->promptyRuntime($p)->output, 'capture'));
  }

}
