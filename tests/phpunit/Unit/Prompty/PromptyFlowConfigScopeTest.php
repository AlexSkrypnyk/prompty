<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty\Tests\Unit\Prompty;

use AlexSkrypnyk\Prompty\Prompty;
use AlexSkrypnyk\Prompty\PromptyControl;
use AlexSkrypnyk\Prompty\PromptyFlow;
use AlexSkrypnyk\Prompty\PromptyInputBuffer;
use AlexSkrypnyk\Prompty\PromptySettings;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversClassesThatExtendClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests that a flow's configuration arguments last only as long as the flow.
 */
#[CoversClass(Prompty::class)]
#[CoversClass(PromptyControl::class)]
#[CoversClass(PromptyInputBuffer::class)]
#[CoversClass(PromptySettings::class)]
#[CoversClassesThatExtendClass(PromptyControl::class)]
#[Group('unit')]
#[Group('module:text')]
#[Group('module:flow')]
final class PromptyFlowConfigScopeTest extends PromptyTestCase {

  protected function setUp(): void {
    parent::setUp();
    $this->createAndSetInstance(['unicode' => TRUE, 'ansi' => TRUE]);
  }

  /**
   * The steps every flow in this test runs.
   *
   * @return \Closure
   *   A callable returning a flow of 1 text step that resolves from the
   *   environment.
   */
  protected static function steps(): \Closure {
    return static fn(): PromptyFlow => Prompty::flow()->text('dish', 'Dish name');
  }

  #[DataProvider('dataProviderConfigIsRestored')]
  public function testConfigIsRestored(\Closure $run, string $key): void {
    $this->setEnvVars(['dish' => 'plum compote']);
    $before = Prompty::config();

    $this->captureOutput($run);

    $this->assertSame($before[$key], Prompty::config()[$key]);
  }

  public static function dataProviderConfigIsRestored(): \Iterator {
    $steps = self::steps();

    yield 'unicode' => [
      static function () use ($steps): void {
        $steps()->run(unicode: FALSE);
      },
      'unicode',
    ];

    yield 'ansi' => [
      static function () use ($steps): void {
        $steps()->run(ansi: FALSE);
      },
      'ansi',
    ];

    yield 'env prefix' => [
      static function () use ($steps): void {
        $steps()->run(env_prefix: 'OTHER_');
      },
      'env_prefix',
    ];

    yield 'labels' => [
      static function () use ($steps): void {
        $steps()->run(labels: ['yes' => 'Aye']);
      },
      'labels',
    ];

    yield 'truthy' => [
      static function () use ($steps): void {
        $steps()->run(truthy: ['aye']);
      },
      'truthy',
    ];

    yield 'falsy' => [
      static function () use ($steps): void {
        $steps()->run(falsy: ['nay']);
      },
      'falsy',
    ];

    yield 'spacing' => [
      static function () use ($steps): void {
        $steps()->run(spacing: ['indent' => '....']);
      },
      'spacing',
    ];

    yield 'unicode symbols' => [
      static function () use ($steps): void {
        $steps()->run(symbols_unicode: ['bar' => '!']);
      },
      'symbols_unicode',
    ];

    yield 'ascii symbols' => [
      static function () use ($steps): void {
        $steps()->run(symbols_ascii: ['bar' => '!']);
      },
      'symbols_ascii',
    ];

    yield 'colors' => [
      static function () use ($steps): void {
        $steps()->run(colors: ['cyan' => '']);
      },
      'colors',
    ];

    yield 'interactive' => [
      static function () use ($steps): void {
        $steps()->run(interactive: FALSE);
      },
      'interactive',
    ];

    yield 'scroll' => [
      static function () use ($steps): void {
        $steps()->run(scroll: 5);
      },
      'scroll',
    ];

    yield 'width' => [
      static function () use ($steps): void {
        $steps()->run(width: 40);
      },
      'width',
    ];

    yield 'legend' => [
      static function () use ($steps): void {
        $steps()->run(legend: TRUE);
      },
      'legend',
    ];

    yield 'output' => [
      static function () use ($steps): void {
        $steps()->run(output: static function (string $chunk): void {});
      },
      'output',
    ];

    yield 'back key' => [
      static function () use ($steps): void {
        $steps()->run(back_key: 'ctrl-b');
      },
      'back_key',
    ];
  }

  public function testSecondFlowSeesTheGlobalConfiguration(): void {
    $this->setEnvVars(['dish' => 'plum compote']);
    $steps = self::steps();

    $first = $this->captureOutput(function () use ($steps): void {
      $steps()->run(spacing: ['indent' => '....'], unicode: FALSE);
    });

    $second = $this->captureOutput(function () use ($steps): void {
      $steps()->run();
    });

    $this->assertStringContainsString('....', $first);
    $this->assertStringNotContainsString('....', $second);
    $this->assertStringContainsString('│', $second);
  }

  public function testConfigIsRestoredAfterCancellation(): void {
    $this->clearEnvVars(['dish']);
    $before = Prompty::config();
    $steps = self::steps();

    $r = $this->promptyRun(fn(): mixed => $steps()->run(unicode: FALSE, env_prefix: 'OTHER_'), self::KEY_CTRL_C);

    $this->assertNull($r['result']);
    $this->assertSame($before['env_prefix'], Prompty::config()['env_prefix']);
  }

  public function testConfigIsRestoredAfterThrow(): void {
    $before = Prompty::config();

    $thrown = NULL;

    try {
      $this->captureOutput(function (): void {
        Prompty::flow()
          ->text('dish', static function (): string {
            throw new \RuntimeException('Kitchen closed.');
          })
          ->run(unicode: FALSE, env_prefix: 'OTHER_');
      });
    }
    catch (\RuntimeException $exception) {
      $thrown = $exception->getMessage();
    }

    $this->assertSame('Kitchen closed.', $thrown);
    $this->assertSame($before['env_prefix'], Prompty::config()['env_prefix']);
    $this->assertSame($before['unicode'], Prompty::config()['unicode']);
  }

  public function testConfigIsUntouchedWhenFlowArgumentIsRejected(): void {
    $before = Prompty::config();

    $thrown = NULL;

    try {
      $this->captureOutput(function (): void {
        self::steps()()->run(env_prefix: 'OTHER_', truthy: []);
      });
    }
    catch (\InvalidArgumentException $exception) {
      $thrown = $exception->getMessage();
    }

    $this->assertSame('No values declared for "truthy". Provide at least one value.', $thrown);
    $this->assertSame($before['env_prefix'], Prompty::config()['env_prefix']);
    $this->assertSame($before['truthy'], Prompty::config()['truthy']);
    $this->assertFalse($this->getStaticProperty('isInFlow'));
  }

  /**
   * Tests how long a setting changed while a flow runs lasts.
   *
   * @param \Closure $run
   *   Runs a flow. Receives a label that calls configure().
   * @param bool $is_kept
   *   Whether the setting outlasts the flow.
   */
  #[DataProvider('dataProviderConfigureInsideFlow')]
  public function testConfigureInsideFlow(\Closure $run, bool $is_kept): void {
    $this->setEnvVars(['dish' => 'plum compote', 'course' => 'main']);
    $label = static function (): string {
      Prompty::configure(labels: ['yes' => 'Aye'], scroll: 7);

      return 'Dish name';
    };

    $scroll = NULL;
    $this->captureOutput(static function () use ($run, $label, &$scroll): void {
      $run($label, static function () use (&$scroll): void {
        $scroll = Prompty::config()['scroll'];
      });
    });

    $this->assertSame(7, $scroll);
    $this->assertSame($is_kept ? 7 : 0, Prompty::config()['scroll']);

    $labels = Prompty::config()['labels'];
    $this->assertIsArray($labels);
    $this->assertSame($is_kept ? 'Aye' : 'Yes', $labels['yes']);
  }

  public static function dataProviderConfigureInsideFlow(): \Iterator {
    yield 'flow without overrides' => [
      static function (\Closure $label, \Closure $check): void {
        Prompty::flow()->text('dish', $label)->run(outro: self::outro($check));
      },
      TRUE,
    ];

    yield 'flow with only NULL overrides' => [
      static function (\Closure $label, \Closure $check): void {
        Prompty::flow()->text('dish', $label)->run(outro: self::outro($check), unicode: NULL, width: NULL);
      },
      TRUE,
    ];

    yield 'flow with an override' => [
      static function (\Closure $label, \Closure $check): void {
        Prompty::flow()->text('dish', $label)->run(outro: self::outro($check), width: 60);
      },
      FALSE,
    ];

    yield 'flow with an override of the same option' => [
      static function (\Closure $label, \Closure $check): void {
        Prompty::flow()->text('dish', $label)->run(outro: self::outro($check), scroll: 3);
      },
      FALSE,
    ];
  }

  /**
   * Returns an outro that runs a check when it is drawn.
   */
  protected static function outro(\Closure $check): \Closure {
    return static function () use ($check): string {
      $check();

      return 'Order placed';
    };
  }

  public function testNestedFlowKeepsOverridesOfOuterFlow(): void {
    $this->setEnvVars(['dish' => 'plum compote', 'course' => 'main']);
    $widths = [];

    $this->captureOutput(static function () use (&$widths): void {
      $label = static function () use (&$widths): string {
        Prompty::flow()->text('course', 'Course')->run();
        $widths[] = Prompty::config()['width'];

        return 'Dish name';
      };

      Prompty::flow()->text('dish', $label)->run(width: 60);
      $widths[] = Prompty::config()['width'];
    });

    $this->assertSame([60, 80], $widths);
  }

  public function testGlobalConfigureStillPersists(): void {
    Prompty::configure(env_prefix: 'KITCHEN_');
    $this->setEnvVars(['dish' => 'plum compote'], 'KITCHEN_');

    $result = NULL;
    $this->captureOutput(function () use (&$result): void {
      $result = self::steps()()->run(unicode: FALSE);
    });

    $this->assertSame(['dish' => 'plum compote'], $result);
    $this->assertSame('KITCHEN_', Prompty::config()['env_prefix']);
  }

}
