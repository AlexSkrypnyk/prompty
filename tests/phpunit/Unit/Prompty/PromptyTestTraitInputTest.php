<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty\Tests\Unit\Prompty;

use AlexSkrypnyk\Prompty\Prompty;
use AlexSkrypnyk\Prompty\PromptyControl;
use AlexSkrypnyk\Prompty\PromptyInputBuffer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversClassesThatExtendClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests 'promptyInput()', which feeds keystrokes to the configured instance.
 */
#[CoversClass(Prompty::class)]
#[CoversClass(PromptyControl::class)]
#[CoversClass(PromptyInputBuffer::class)]
#[CoversClassesThatExtendClass(PromptyControl::class)]
#[Group('unit')]
#[Group('module:base')]
final class PromptyTestTraitInputTest extends PromptyTestCase {

  protected const array COURSES = ['starter' => 'Starter', 'main' => 'Main', 'dessert' => 'Dessert'];

  /**
   * Tests the configured instance and its settings survive the call.
   *
   * @param \Closure $configure
   *   Configures Prompty as the code under test would.
   */
  #[DataProvider('dataProviderKeepsConfiguredInstance')]
  public function testKeepsConfiguredInstance(\Closure $configure): void {
    $configure();
    $instance = $this->currentInstance();
    $configured = Prompty::config();

    $this->promptyInput('pear tart' . self::KEY_ENTER);

    $this->assertSame($instance, $this->currentInstance());
    $this->assertSame($configured, Prompty::config());
  }

  public static function dataProviderKeepsConfiguredInstance(): \Iterator {
    $output = static function (): void {
      Prompty::configure(output: static function (string $chunk): void {});
    };
    $non_interactive = static function (): void {
      Prompty::configure(interactive: FALSE);
    };
    $truthy = static function (): void {
      Prompty::configure(truthy: ['oui']);
    };
    $scroll = static function (): void {
      Prompty::configure(scroll: 2);
    };
    $display = static function (): void {
      Prompty::configure(unicode: TRUE, ansi: FALSE, width: 60);
    };

    yield 'output callable' => [$output];
    yield 'non-interactive' => [$non_interactive];
    yield 'truthy values' => [$truthy];
    yield 'scroll' => [$scroll];
    yield 'display' => [$display];
  }

  public function testKeepsCollectedResults(): void {
    Prompty::configure(unicode: FALSE);
    $this->setProperty($this->currentInstance(), 'results', ['course' => 'main']);

    $this->promptyInput(self::KEY_ENTER);

    $this->assertSame(['course' => 'main'], Prompty::results());
  }

  #[Group('module:text')]
  #[Group('module:select')]
  public function testWidgetReadsKeystrokes(): void {
    Prompty::configure(unicode: FALSE, ansi: FALSE, width: 80);
    $this->promptyInput($this->promptyKeys('pear tart', self::KEY_ENTER, self::KEY_DOWN, self::KEY_ENTER));

    $dish = NULL;
    $course = NULL;
    $this->captureOutput(function () use (&$dish, &$course): void {
      $dish = Prompty::text('Dish name');
      $course = Prompty::select('Course', options: self::COURSES);
    });

    $this->assertSame('pear tart', $dish);
    $this->assertSame('main', $course);
  }

  #[Group('module:confirm')]
  public function testConfiguredSettingAppliesToWidget(): void {
    Prompty::configure(unicode: FALSE, truthy: ['oui']);
    $this->promptyInput(self::KEY_ENTER);

    $send = NULL;
    $this->captureOutput(function () use (&$send): void {
      $send = Prompty::confirm('Send order?', discovered: 'oui');
    });

    $this->assertTrue($send);
  }

  #[Group('module:text')]
  public function testNonInteractiveInstanceReadsNoKeystrokes(): void {
    Prompty::configure(unicode: FALSE, interactive: FALSE);
    $this->promptyInput('onion soup' . self::KEY_ENTER);

    $dish = NULL;
    $this->captureOutput(function () use (&$dish): void {
      $dish = Prompty::text('Dish name', default: 'pear tart');
    });

    $this->assertSame('pear tart', $dish);
    $this->assertSame(0, ftell($this->inputStream()));
  }

  #[Group('module:text')]
  public function testOutputReachesConfiguredTarget(): void {
    $buffer = '';
    Prompty::configure(unicode: FALSE, ansi: FALSE, output: function (string $chunk) use (&$buffer): void {
      $buffer .= $chunk;
    }, width: 80);
    $this->promptyInput('pear tart' . self::KEY_ENTER);

    $dish = NULL;
    $echoed = $this->captureOutput(function () use (&$dish): void {
      $dish = Prompty::text('Dish name');
    });

    $this->assertSame('pear tart', $dish);
    $this->assertSame('', $echoed);
    $this->assertStringContainsString("+  Dish name\n|  pear tart\n", $this->promptyNormalizeOutput($buffer));
  }

  #[Group('module:text')]
  public function testReadingPastLastKeystrokeCancels(): void {
    Prompty::configure(unicode: FALSE);
    $this->promptyInput('pear');

    $dish = 'unset';
    $output = $this->captureOutput(function () use (&$dish): void {
      $dish = Prompty::text('Dish name');
    });

    $this->assertNull($dish);
    $this->assertStringContainsString('(cancelled)', $output);
  }

  public function testCreatesInstanceWhenThereIsNone(): void {
    $this->assertNull($this->getStaticProperty('instance'));

    $this->promptyInput('pear tart' . self::KEY_ENTER);
    $instance = $this->getStaticProperty('instance');

    $this->assertInstanceOf(Prompty::class, $instance);
    $this->assertFalse(Prompty::config()['unicode']);
    $this->assertSame(80, Prompty::config()['width']);

    Prompty::configure(truthy: ['oui']);

    $this->assertSame($instance, $this->getStaticProperty('instance'));
    $this->assertSame(['oui'], Prompty::config()['truthy']);
    $this->assertIsResource($this->promptyRuntime($instance)->input());
  }

  #[Group('module:text')]
  public function testLaterCallReplacesKeystrokes(): void {
    Prompty::configure(unicode: FALSE);
    $this->promptyInput('pear tart' . self::KEY_ENTER);
    $first = $this->inputStream();

    $this->promptyInput('onion soup' . self::KEY_ENTER);

    $this->assertFalse(is_resource($first));

    $dish = NULL;
    $this->captureOutput(function () use (&$dish): void {
      $dish = Prompty::text('Dish name');
    });

    $this->assertSame('onion soup', $dish);
  }

  public function testTearDownClosesStreamAndResetsInstance(): void {
    Prompty::configure(unicode: FALSE);
    $this->promptyInput('pear tart' . self::KEY_ENTER);
    $stream = $this->inputStream();

    $this->promptyTearDown();

    $this->assertFalse(is_resource($stream));
    $this->assertNull($this->getStaticProperty('instance'));
  }

  public function testTearDownAfterStreamWasClosed(): void {
    Prompty::configure(unicode: FALSE);
    $this->promptyInput('pear tart' . self::KEY_ENTER);
    fclose($this->inputStream());

    $this->promptyTearDown();

    $this->assertNull($this->getStaticProperty('instance'));
  }

  #[Group('module:text')]
  public function testRunStillBuildsFreshInstance(): void {
    Prompty::configure(width: 40);
    $this->promptyInput(self::KEY_ENTER);
    $configured = $this->getStaticProperty('instance');

    $running = NULL;
    $width = NULL;
    $r = $this->promptyRun(function () use (&$running, &$width): mixed {
      $running = $this->getStaticProperty('instance');
      $width = Prompty::config()['width'];

      return Prompty::text('Dish name', default: 'pear tart', ctx: $this->defaultCtx());
    }, self::KEY_ENTER);

    $this->assertSame('pear tart', $r['result']);
    $this->assertSame(80, $width);
    $this->assertInstanceOf(Prompty::class, $running);
    $this->assertNotSame($configured, $running);
  }

  #[Group('module:text')]
  public function testWidgetAfterRunScriptCancels(): void {
    $this->promptyRunScript(function (): void {
      Prompty::text('Dish name');
    }, $this->promptyKeys('pear tart', self::KEY_ENTER, 'onion soup', self::KEY_ENTER));

    $dish = 'unset';
    $output = $this->captureOutput(function () use (&$dish): void {
      $dish = Prompty::text('Dish name');
    });

    $this->assertNull($dish);
    $this->assertStringContainsString('(cancelled)', $output);
  }

  #[Group('module:text')]
  public function testWidgetAfterRunScriptReplacedInputCancels(): void {
    $this->promptyRunScript(function (): void {
      $this->promptyInput($this->promptyKeys('pear tart', self::KEY_ENTER, 'onion soup', self::KEY_ENTER));
      Prompty::text('Dish name');
    }, 'unread' . self::KEY_ENTER);

    $dish = 'unset';
    $output = $this->captureOutput(function () use (&$dish): void {
      $dish = Prompty::text('Dish name');
    });

    $this->assertNull($dish);
    $this->assertStringContainsString('(cancelled)', $output);
  }

  #[Group('module:text')]
  public function testTearDownClosesRunScriptStream(): void {
    $this->promptyRunScript(function (): void {
      Prompty::text('Dish name');
    }, 'pear tart' . self::KEY_ENTER);
    $stream = $this->inputStream();

    $this->promptyTearDown();

    $this->assertFalse(is_resource($stream));
  }

  /**
   * Returns the input stream of the current instance.
   *
   * @return resource
   *   The stream promptyInput() installed.
   */
  protected function inputStream() {
    $stream = $this->promptyRuntime($this->currentInstance())->input();
    $this->assertIsResource($stream);

    return $stream;
  }

  /**
   * Returns the current Prompty singleton.
   *
   * @return \AlexSkrypnyk\Prompty\Prompty
   *   The instance the widgets run on.
   */
  protected function currentInstance(): Prompty {
    $instance = $this->getStaticProperty('instance');

    if (!$instance instanceof Prompty) {
      $this->fail('No Prompty instance is installed.');
    }

    return $instance;
  }

}
