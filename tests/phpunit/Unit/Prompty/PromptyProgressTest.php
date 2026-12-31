<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty\Tests\Unit\Prompty;

use AlexSkrypnyk\Prompty\Prompty;
use AlexSkrypnyk\Prompty\PromptyFlow;
use AlexSkrypnyk\Prompty\PromptyProgress;
use AlexSkrypnyk\Prompty\PromptyTask;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests for Prompty::progress(), which runs an action for each item.
 */
#[CoversClass(Prompty::class)]
#[CoversClass(PromptyFlow::class)]
#[CoversClass(PromptyProgress::class)]
#[CoversClass(PromptyTask::class)]
#[Group('unit')]
#[Group('module:tasks')]
final class PromptyProgressTest extends PromptyTestCase {

  #[DataProvider('dataProviderLive')]
  public function testLive(array $config, array $items, string $expected): void {
    $p = $this->createAndSetInstance($config);
    $this->setProperty($this->runningTasks($p), 'isTerminal', TRUE);

    $output = $this->captureRaw(fn(): mixed => Prompty::progress('Plating the orders', items: $items, action: strtoupper(...), success: 'All orders plated'));

    $this->assertSame("\033[?25l" . $expected . "\033[?25h", str_replace(PHP_EOL, "\n", $this->stripColors($output)));
  }

  public static function dataProviderLive(): \Iterator {
    yield 'ASCII' => [
      [],
      ['soup', 'stew'],
      "o  Plating the orders\n|  --------------------  0/2\n"
      . "\033[2A\r\033[Jo  Plating the orders\n|  ##########----------  1/2\n"
      . "\033[2A\r\033[Jo  Plating the orders\n|  ####################  2/2\n"
      . "\033[2A\r\033[J+  Plating the orders\n|  + All orders plated\n|\n",
    ];

    yield 'Unicode' => [
      ['unicode' => TRUE],
      ['soup'],
      "◇  Plating the orders\n│  ░░░░░░░░░░░░░░░░░░░░  0/1\n"
      . "\033[2A\r\033[J◇  Plating the orders\n│  ████████████████████  1/1\n"
      . "\033[2A\r\033[J◆  Plating the orders\n│  ✓ All orders plated\n│\n",
    ];

    yield 'no items draw no bar' => [
      [],
      [],
      "o  Plating the orders\n\033[1A\r\033[J+  Plating the orders\n|  + All orders plated\n|\n",
    ];
  }

  #[DataProvider('dataProviderBar')]
  public function testBar(array $config, array $options, int $total, int $done, string $expected): void {
    $p = $this->createAndSetInstance($config);
    $this->configureInstance($p, ...$options);
    $this->setProperty($this->runningTasks($p), 'isTerminal', TRUE);
    $output = '';

    $this->captureOutput(function () use ($total, $done, &$output): void {
      Prompty::progress('Plating', items: range(1, $total), action: function (int $order) use ($done, &$output): void {
        // The frame on screen before the next order counts the ones done.
        if ($order === $done + 1) {
          $output = (string) ob_get_contents();
        }
      });
    });

    $rows = explode("\n", rtrim($this->promptyNormalizeOutput($output), "\n"));
    $this->assertSame($expected, $rows[count($rows) - 1]);
  }

  public static function dataProviderBar(): \Iterator {
    yield 'share of the total' => [[], [], 20, 12, '|  ############--------  12/20'];
    yield 'rounded down' => [[], [], 3, 2, '|  #############-------  2/3'];
    yield 'full only when every item is done' => [[], [], 1000, 999, '|  ###################-  999/1000'];
    yield 'narrow terminal' => [['width' => 20], [], 20, 12, '|  ######----  12/20'];
    yield 'width reserved for the last count' => [['width' => 20], [], 20, 0, '|  ----------  0/20'];
    yield 'room for 1 cell' => [['width' => 11], [], 20, 12, '|  -  12/20'];
    yield 'no room for the bar' => [['width' => 10], [], 20, 12, '|  12/20'];
    yield 'custom symbols' => [[], ['symbols_ascii' => ['progress_filled' => '=', 'progress_empty' => '.']], 4, 1, '|  =====...............  1/4'];
    yield 'wide symbols' => [['width' => 20], ['symbols_ascii' => ['progress_filled' => '🍐', 'progress_empty' => '🍋']], 4, 2, '|  🍐🍐🍐🍋🍋🍋  2/4'];
    yield 'symbols of 2 widths' => [['width' => 20], ['symbols_ascii' => ['progress_filled' => '🍐', 'progress_empty' => '.']], 4, 2, '|  🍐🍐🍐...  2/4'];
    yield 'empty symbols' => [[], ['symbols_ascii' => ['progress_filled' => '', 'progress_empty' => '']], 4, 2, '|    2/4'];
    yield 'wide spacing' => [['width' => 20], ['spacing' => ['indent' => '    ']], 4, 2, '|    ####----    2/4'];
  }

  /**
   * Tests that every frame fits the terminal at any width.
   */
  public function testBarFitsTerminal(): void {
    foreach (range(12, 40) as $width) {
      $p = $this->createAndSetInstance(['width' => $width]);
      $this->setProperty($this->runningTasks($p), 'isTerminal', TRUE);
      $output = $this->captureOutput(fn(): mixed => Prompty::progress('Plating', items: range(1, 120), action: fn(): null => NULL));

      $this->assertLessThanOrEqual($width, max(array_map(strlen(...), explode("\n", $output))), 'Width ' . $width);
    }
  }

  public function testLiveColors(): void {
    $p = $this->createAndSetInstance();
    $this->setProperty($this->runningTasks($p), 'isTerminal', TRUE);

    $output = $this->captureRaw(fn(): mixed => Prompty::progress('Plating', items: ['soup', 'stew'], action: strtoupper(...)));

    $this->assertStringContainsString("\033[36m##########\033[0m\033[90m----------\033[0m  \033[2m1/2\033[0m", $output);
  }

  #[DataProvider('dataProviderPrinted')]
  public function testPrinted(\Closure $run, string $expected): void {
    $this->createAndSetInstance(['unicode' => TRUE, 'interactive' => FALSE]);

    $output = $this->captureRaw($run);

    // Colors are the only sequences left, so nothing was redrawn.
    $this->assertSame($expected, str_replace(PHP_EOL, "\n", $this->stripColors($output)));
  }

  public static function dataProviderPrinted(): \Iterator {
    yield 'success' => [
      fn(): mixed => Prompty::progress('Plating the orders', items: ['soup', 'stew'], action: strtoupper(...), success: 'All orders plated'),
      "◆  Plating the orders\n│  ✓ All orders plated\n│\n",
    ];

    yield 'default success line' => [
      fn(): mixed => Prompty::progress('Plating the orders', items: ['soup'], action: strtoupper(...)),
      "◆  Plating the orders\n│  ✓ Done\n│\n",
    ];

    yield 'callables receive the results' => [
      fn(): mixed => Prompty::progress('Plating the orders',
        items: ['soup', 'stew'],
        action: strtoupper(...),
        hint: fn(array $plates): string => 'Last: ' . $plates[1],
        success: fn(array $plates): string => sprintf('%d orders plated', count($plates)),
      ),
      "◆  Plating the orders\n│  Last: STEW\n│  ✓ 2 orders plated\n│\n",
    ];

    yield 'FALSE is a result' => [
      fn(): mixed => Prompty::progress('Plating the orders', items: ['soup'], action: fn(): bool => FALSE),
      "◆  Plating the orders\n│  ✓ Done\n│\n",
    ];

    yield 'no items' => [
      fn(): mixed => Prompty::progress('Plating the orders', items: [], action: strtoupper(...), success: fn(array $plates): string => count($plates) . ' orders plated'),
      "◆  Plating the orders\n│  ✓ 0 orders plated\n│\n",
    ];
  }

  #[DataProvider('dataProviderResults')]
  public function testResults(array $items, callable $action, array $expected): void {
    $this->createAndSetInstance(['interactive' => FALSE]);
    $results = NULL;

    $this->captureOutput(function () use ($items, $action, &$results): void {
      $results = Prompty::progress('Plating the orders', items: $items, action: $action);
    });

    $this->assertSame($expected, $results);
  }

  public static function dataProviderResults(): \Iterator {
    yield 'list in order' => [['soup', 'stew', 'tart'], strtoupper(...), ['SOUP', 'STEW', 'TART']];
    yield 'keys of the items' => [['main' => 'stew', 'dessert' => 'tart'], strtoupper(...), ['main' => 'STEW', 'dessert' => 'TART']];
    yield 'name of a function' => [[' soup '], 'trim', ['soup']];
    yield 'FALSE and NULL' => [[0, 1], fn(int $order): ?bool => $order === 0 ? FALSE : NULL, [FALSE, NULL]];
    yield 'no items' => [[], fn(): never => throw new \LogicException('Called without an item.'), []];
  }

  /**
   * Tests that an exception stops the work, and is drawn and rethrown.
   *
   * @param bool $is_live
   *   Whether the output is a terminal.
   * @param string|\Closure $failure
   *   The result line on failure.
   * @param non-empty-string $expected
   *   The end of the output.
   */
  #[DataProvider('dataProviderException')]
  public function testException(bool $is_live, string|\Closure $failure, string $expected): void {
    $p = $this->createAndSetInstance(['interactive' => $is_live]);
    $this->setProperty($this->runningTasks($p), 'isTerminal', $is_live);
    $calls = new \ArrayObject();

    $action = function (string $dish) use ($calls): string {
      $calls->append($dish);

      return $dish === 'stew' ? throw new \RuntimeException('The stew is cold.') : $dish;
    };

    $output = $this->captureOutputThrows(\RuntimeException::class, 'The stew is cold.', fn(): mixed => Prompty::progress('Plating', items: ['soup', 'stew', 'tart'], action: $action, failure: $failure), TRUE);

    $this->assertSame(['soup', 'stew'], $calls->getArrayCopy());
    $this->assertStringEndsWith($expected, $output);
    $this->assertSame($is_live, str_contains($output, '1/3'));
    $this->assertStringNotContainsString('2/3', $output);
  }

  public static function dataProviderException(): \Iterator {
    foreach (['live' => TRUE, 'printed' => FALSE] as $name => $is_live) {
      yield $name . ', message' => [$is_live, '', "o  Plating\n|  ! The stew is cold.\n|\n"];
      yield $name . ', failure text' => [$is_live, 'Order held', "o  Plating\n|  ! Order held\n|\n"];
      yield $name . ', failure callable' => [$is_live, fn(\Throwable $throwable): string => 'Held: ' . $throwable->getMessage(), "o  Plating\n|  ! Held: The stew is cold.\n|\n"];
    }
  }

  /**
   * Tests that a bar inside a streamed task adds only whole lines to it.
   */
  #[DataProvider('dataProviderInStreamedTask')]
  public function testInStreamedTask(bool $is_callable): void {
    $p = $this->createAndSetInstance();
    $this->setProperty($this->runningTasks($p), 'isTerminal', FALSE);
    $written = '';

    if ($is_callable) {
      $this->configureInstance($p, output: function (string $chunk) use (&$written): void {
        $written .= $chunk;
      });
    }

    $output = $this->captureRaw(fn(): mixed => Prompty::task('Serving', action: function (): bool {
      echo "Orders in\n";
      Prompty::progress('Plating', items: ['soup', 'stew'], action: function (string $dish): string {
        echo 'Plated ' . $dish . "\n";

        return $dish;
      }, success: 'Plated');
      echo "Orders out\n";

      return TRUE;
    }, stream: TRUE));

    $expected = "o  Serving\n|    Orders in\n|    o  Plating\n|    Plated soup\n|    Plated stew\n|    |  + Plated\n|    |\n|    Orders out\n|\n|  + Done\n|\n";
    $this->assertSame($expected, str_replace(PHP_EOL, "\n", $this->stripColors($output . $written)));
  }

  public static function dataProviderInStreamedTask(): \Iterator {
    yield 'echoed output' => [FALSE];
    yield 'callable target' => [TRUE];
  }

  public function testInLiveStreamedTask(): void {
    $p = $this->createAndSetInstance();
    $this->setProperty($this->runningTasks($p), 'isTerminal', TRUE);

    $output = $this->captureOutput(fn(): mixed => Prompty::task('Serving', action: function (): bool {
      Prompty::progress('Plating', items: ['soup', 'stew'], action: strtoupper(...));

      return TRUE;
    }, stream: TRUE));

    $this->assertStringNotContainsString('1/2', $output);
    $this->assertStringEndsWith("+  Serving\n|  + Done (3 lines)\n|\n", $output);
  }

  #[Group('module:flow')]
  #[Group('module:text')]
  #[Group('module:confirm')]
  public function testInFlow(): void {
    $seen = new \ArrayObject();
    $result = NULL;

    $output = $this->captureOutput(function () use ($seen, &$result): void {
      $result = Prompty::flow()
        ->text('dish', 'Dish name', default: 'soup')
        ->progress('plates', 'Plating',
          items: fn(array $answers): array => [$answers['dish'], 'stew'],
          action: function (string $dish, array $answers) use ($seen): bool {
            $seen->append([$dish, $answers]);

            return FALSE;
          },
          success: fn(array $plates): string => count($plates) . ' plated',
        )
        ->confirm('send', 'Send order?')
          ->when(fn(array $answers): bool => $answers['plates'] === TRUE)
        ->run(unicode: FALSE, interactive: FALSE);
    });

    $this->assertSame([['soup', ['dish' => 'soup']], ['stew', ['dish' => 'soup']]], $seen->getArrayCopy());
    $this->assertSame(['dish' => 'soup', 'plates' => TRUE, 'send' => TRUE], $result);
    $this->assertSame("+  Dish name\n|  soup\n|\n+  Plating\n|  + 2 plated\n|\n+  Send order?\n|  Yes\n|\n", $output);
  }

  #[Group('module:flow')]
  #[Group('module:text')]
  public function testLiveInFlowIsNestedAndNumbered(): void {
    $p = $this->createAndSetInstance();
    $this->setProperty($this->runningTasks($p), 'isTerminal', TRUE);

    $output = $this->captureOutput(fn(): mixed => Prompty::flow()
      ->text('dish', 'Dish name', discovered: 'soup')
        ->children()
          ->progress('plates', 'Plating', items: ['soup', 'stew'], action: fn(string $dish): string => $dish)
          ->text('note', 'Kitchen note', discovered: 'no onions')
        ->end()
      ->run(numbering: TRUE));

    $this->assertStringContainsString("|  o  Plating (1.1)\n|  |  ##########----------  1/2\n", $output);
    $this->assertStringContainsString("|  +  Plating (1.1)\n|  |  + Done\n", $output);
  }

  #[Group('module:flow')]
  public function testExceptionInFlow(): void {
    $flow = Prompty::flow()->progress('plates', 'Plating', items: ['soup'], action: fn(): never => throw new \RuntimeException('The soup is cold.'));

    $output = $this->captureOutputThrows(\RuntimeException::class, 'The soup is cold.', fn(): mixed => $flow->run(failed: 'Order held.', unicode: FALSE, interactive: FALSE), TRUE);

    $this->assertStringStartsWith("o  Plating\n|  ! The soup is cold.\n|\n", $output);
    $this->assertStringContainsString('Order held.', $output);
  }

}
