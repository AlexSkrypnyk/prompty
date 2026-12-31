<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty\Tests\Unit\Prompty;

use AlexSkrypnyk\Prompty\Prompty;
use AlexSkrypnyk\Prompty\PromptyConfig;
use AlexSkrypnyk\Prompty\PromptyFlow;
use AlexSkrypnyk\Prompty\PromptyRuntime;
use AlexSkrypnyk\Prompty\PromptySettings;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the configuration object, the settings that hold it and the runtime.
 */
#[CoversClass(Prompty::class)]
#[CoversClass(PromptyConfig::class)]
#[CoversClass(PromptySettings::class)]
#[CoversClass(PromptyRuntime::class)]
#[Group('unit')]
#[Group('module:base')]
final class PromptySettingsTest extends PromptyTestCase {

  /**
   * The keys of config(), in order.
   */
  protected const array KEYS = ['symbols_unicode', 'symbols_ascii', 'symbols', 'colors', 'spacing', 'labels', 'unicode', 'ansi', 'env_prefix', 'truthy', 'falsy', 'output', 'interactive', 'scroll', 'width', 'legend', 'back_key', 'timeout', 'plain'];

  public function testConfigKeysAndDefaults(): void {
    $this->createAndSetInstance(['unicode' => TRUE, 'width' => 0]);

    $config = Prompty::config();

    $this->assertSame(self::KEYS, array_keys($config));
    $this->assertSame($config['symbols_unicode'], $config['symbols']);
    $this->assertSame([
      'spacing' => ['indent' => '  ', 'hint_indent' => '    ', 'hint_cont' => '      '],
      'unicode' => TRUE,
      'ansi' => TRUE,
      'env_prefix' => 'PROMPTY_',
      'truthy' => ['1', 'true', 'yes'],
      'falsy' => ['0', 'false', 'no'],
      'output' => NULL,
      'interactive' => TRUE,
      'scroll' => 0,
      'width' => 0,
      'legend' => FALSE,
      'back_key' => 'ctrl-u',
      'timeout' => 0,
      'plain' => FALSE,
    ], array_diff_key($config, array_flip(['symbols_unicode', 'symbols_ascii', 'symbols', 'colors', 'labels'])));
  }

  /**
   * Tests that with() changes 1 option in a new object and keeps the rest.
   *
   * @param string $option
   *   The option.
   * @param mixed $value
   *   The value to change it to.
   * @param array<string, mixed> $expected
   *   The entries of toArray() that change.
   */
  #[DataProvider('dataProviderWith')]
  public function testWith(string $option, mixed $value, array $expected): void {
    $config = new PromptyConfig(unicode: FALSE, ansi: TRUE, plain: FALSE);
    $before = $config->toArray();

    $settings = new PromptySettings($config);
    $settings->apply([$option => $value], NULL);

    $changed = $settings->current();
    $this->assertNotSame($config, $changed);
    $this->assertSame($before, $config->toArray());

    foreach ($expected as $key => $entry) {
      $this->assertSame(is_array($entry) && is_array($before[$key]) && !array_is_list($entry) ? array_replace($before[$key], $entry) : $entry, $changed->toArray()[$key], $key);
    }

    $this->assertSame(array_diff_key($before, $expected), array_diff_key($changed->toArray(), $expected));
  }

  public static function dataProviderWith(): \Iterator {
    $output = static function (string $chunk): void {};

    yield 'symbols_unicode' => ['symbols_unicode', ['bar' => '┃'], ['symbols_unicode' => ['bar' => '┃']]];

    yield 'symbols_ascii' => ['symbols_ascii', ['bar' => '!'], ['symbols_ascii' => ['bar' => '!'], 'symbols' => ['bar' => '!']]];

    yield 'colors' => ['colors', ['cyan' => "\033[96m"], ['colors' => ['cyan' => "\033[96m"]]];

    yield 'spacing' => ['spacing', ['indent' => '    '], ['spacing' => ['indent' => '    ']]];

    yield 'labels' => ['labels', ['yes' => 'Aye'], ['labels' => ['yes' => 'Aye']]];

    yield 'unicode' => ['unicode', TRUE, ['unicode' => TRUE, 'symbols' => (new PromptyConfig(unicode: TRUE))->symbols]];

    yield 'ansi' => ['ansi', FALSE, ['ansi' => FALSE, 'colors' => (new PromptyConfig(ansi: FALSE))->colors]];

    yield 'env_prefix' => ['env_prefix', 'KITCHEN_', ['env_prefix' => 'KITCHEN_']];

    yield 'truthy' => ['truthy', ['aye'], ['truthy' => ['aye']]];

    yield 'falsy' => ['falsy', ['nay'], ['falsy' => ['nay']]];

    yield 'output' => ['output', $output, ['output' => $output]];

    yield 'interactive' => ['interactive', FALSE, ['interactive' => FALSE]];

    yield 'scroll' => ['scroll', 5, ['scroll' => 5]];

    yield 'width' => ['width', 40, ['width' => 40]];

    yield 'legend' => ['legend', TRUE, ['legend' => TRUE]];

    yield 'back_key' => ['back_key', 'ctrl-b', ['back_key' => 'ctrl-b']];

    yield 'back_key off' => ['back_key', '', ['back_key' => '']];

    yield 'timeout' => ['timeout', 30, ['timeout' => 30]];

    $plain = new PromptyConfig(plain: TRUE);

    yield 'plain' => ['plain', TRUE, ['plain' => TRUE, 'ansi' => FALSE, 'symbols' => $plain->symbols, 'colors' => $plain->colors, 'spacing' => $plain->spacing]];
  }

  public function testEveryOptionIsTested(): void {
    $this->assertSame([], array_diff(self::KEYS, ['symbols'], array_column(iterator_to_array(self::dataProviderWith()), 0)));
  }

  /**
   * Tests that a rejected value leaves the configuration in force.
   *
   * @param array<string, mixed> $options
   *   The options, at least 1 of them not valid.
   */
  #[DataProvider('dataProviderRejectedValueChangesNothing')]
  public function testRejectedValueChangesNothing(array $options): void {
    $settings = new PromptySettings(new PromptyConfig());
    $config = $settings->current();
    $before = $config->toArray();
    $options += ['labels' => ['yes' => 'Aye'], 'env_prefix' => 'KITCHEN_', 'width' => 40];

    foreach (['apply', 'override'] as $method) {
      $thrown = NULL;

      try {
        $method === 'apply' ? $settings->apply($options, NULL) : $settings->override($options, NULL);
      }
      catch (\InvalidArgumentException $exception) {
        $thrown = $exception;
      }

      $this->assertInstanceOf(\InvalidArgumentException::class, $thrown);
      $this->assertSame($config, $settings->current());
      $this->assertSame($before, $settings->current()->toArray());
    }
  }

  public static function dataProviderRejectedValueChangesNothing(): \Iterator {
    foreach (['symbols_unicode', 'symbols_ascii', 'colors', 'spacing', 'labels'] as $option) {
      yield $option => [[$option => ['bogus' => 'X']]];
    }

    yield 'step total' => [['labels' => ['step_total' => '%d%d%d']]];

    yield 'truthy' => [['truthy' => []]];

    yield 'falsy' => [['falsy' => [' ']]];

    yield 'output' => [['output' => 'soup']];

    yield 'closed output' => [['output' => self::closedStream()]];

    yield 'interactive' => [['interactive' => 'always']];

    yield 'scroll' => [['scroll' => -1]];

    yield 'width' => [['width' => -1]];

    yield 'plain confirm' => [['labels' => ['plain_confirm' => '%s%s%s']]];

    yield 'back_key' => [['back_key' => 'ctrl-c']];

    yield 'timeout' => [['timeout' => -1]];
  }

  /**
   * Tests that a value in force is not checked again.
   */
  public function testChangeKeepsClosedOutput(): void {
    $stream = fopen('php://memory', 'w+');
    $this->assertIsResource($stream);
    $config = (new PromptyConfig())->with(output: $stream);
    fclose($stream);

    $this->assertSame(5, $config->with(scroll: 5)->scroll);
  }

  public function testOverrideAndRestore(): void {
    $settings = new PromptySettings(new PromptyConfig(width: 80));
    $config = $settings->current();

    $outer = $settings->override(['width' => 60], NULL);
    $this->assertSame($config, $outer);

    $inner = $settings->override([NULL, NULL], NULL);
    $this->assertNull($inner);

    $settings->restore($inner);
    $this->assertSame(60, $settings->current()->width);

    $settings->restore($outer);
    $this->assertSame($config, $settings->current());
  }

  public function testDisplayIsDetectedOnce(): void {
    $this->setRawEnvironment(['LANG' => 'en_AU.UTF-8', 'NO_COLOR' => FALSE, 'TERM' => 'xterm'], function (): void {
      Prompty::config();
      $this->setRawEnvironment(['LANG' => 'C', 'NO_COLOR' => '1', 'TERM' => 'dumb'], function (): void {
        Prompty::configure(scroll: 3);

        $this->assertTrue(Prompty::config()['unicode']);
        $this->assertTrue(Prompty::config()['ansi']);
      });
    });
  }

  public function testAutoInteractiveIsDecidedWhenPassed(): void {
    $p = $this->createAndSetInstance(['interactive' => FALSE]);
    $stream = fopen('php://memory', 'r');
    $this->assertIsResource($stream);
    $this->promptyRuntime($p)->readFrom($stream);

    Prompty::configure(interactive: 'auto');
    $this->assertTrue(Prompty::config()['interactive']);

    $this->promptyRuntime($p)->readFrom(NULL);
    Prompty::configure(scroll: 3);
    $this->assertTrue(Prompty::config()['interactive']);

    Prompty::configure(interactive: 'auto');
    $this->assertSame(stream_isatty(STDIN), Prompty::config()['interactive']);
  }

  public function testColorSetWhileAnsiIsOff(): void {
    $this->createAndSetInstance(['ansi' => FALSE]);

    Prompty::configure(colors: ['cyan' => "\033[96m"]);
    $this->assertSame('Soup', Prompty::style('Soup', 'cyan'));

    Prompty::configure(ansi: TRUE);
    $this->assertSame("\033[96mSoup\033[0m", Prompty::style('Soup', 'cyan'));
  }

  /**
   * Tests that the values of the other mode return with plain mode off.
   */
  public function testPlainKeepsTheOtherValues(): void {
    $config = new PromptyConfig(unicode: FALSE, ansi: TRUE, plain: FALSE);

    $plain = $config->with(spacing: ['indent' => '    '], plain: TRUE);
    $this->assertSame('', $plain->spacing['indent']);
    $this->assertSame('', $plain->colors['cyan']);
    $this->assertSame('', $plain->symbols['bar']);
    $this->assertSame('Error:', $plain->symbols['error']);

    $restored = $plain->with(plain: FALSE);
    $this->assertSame('    ', $restored->spacing['indent']);
    $this->assertSame(['cyan' => "\033[36m", 'bar' => '|', 'ansi' => TRUE], ['cyan' => $restored->colors['cyan'], 'bar' => $restored->symbols['bar'], 'ansi' => $restored->useAnsi]);
  }

  #[DataProvider('dataProviderPlainEnvironment')]
  public function testPlainEnvironment(string|false $value, ?bool $plain, bool $expected): void {
    $this->setRawEnvironment(['PLAIN_PROMPTS' => $value], function () use ($plain, $expected): void {
      $this->assertSame($expected, (new PromptyConfig(plain: $plain))->isPlain);
      $this->assertSame($expected, (new PromptyConfig())->with(plain: $plain)->isPlain);
    });
  }

  public static function dataProviderPlainEnvironment(): \Iterator {
    yield 'not set' => [FALSE, NULL, FALSE];
    yield 'empty' => ['', NULL, FALSE];
    yield 'one' => ['1', NULL, TRUE];
    yield 'word' => ['yes', NULL, TRUE];
    yield 'zero' => ['0', NULL, FALSE];
    yield 'off, forced on' => ['0', TRUE, TRUE];
    yield 'on, forced off' => ['1', FALSE, FALSE];
  }

  /**
   * Tests that each list of options has the same names, types and order.
   *
   * Prompty::configure() and PromptyFlow::run() pass their options to
   * PromptyConfig::with() by position.
   */
  #[Group('module:flow')]
  public function testSignaturesMatch(): void {
    $signature = static fn(string $class, string $method): array => array_map(static fn(\ReflectionParameter $parameter): string => $parameter->getType() . ' $' . $parameter->getName(), (new \ReflectionMethod($class, $method))->getParameters());
    $names = static fn(array $parameters): array => array_map(static fn(string $parameter): string => explode(' $', $parameter)[1], $parameters);

    $configure = $signature(Prompty::class, 'configure');

    $this->assertSame([...$configure, 'mixed $input'], $signature(PromptyConfig::class, 'with'));
    $this->assertSame(['intro', 'outro', 'cancelled', 'failed', 'numbering'], $names(array_slice($signature(PromptyFlow::class, 'run'), 0, 5)));
    $this->assertSame($configure, array_slice($signature(PromptyFlow::class, 'run'), 5));
    $this->assertSame($names($configure), $names($signature(PromptyConfig::class, '__construct')));
    $this->assertSame(array_values(array_diff(self::KEYS, ['symbols'])), $names($configure));
  }

  public function testInvalidHandlerOutlivesRuntime(): void {
    $reported = [];
    PromptyRuntime::onInvalid(static function (string $label, mixed $answer, string $error) use (&$reported): void {
      $reported[] = [$label, $answer, $error];
    });

    (new PromptyRuntime())->reportInvalid('Dish name', 'pear', 'Name the whole dish.');
    PromptyRuntime::onInvalid(NULL);
    (new PromptyRuntime())->reportInvalid('Dish name', 'plum', 'Name the whole dish.');

    $this->assertSame([['Dish name', 'pear', 'Name the whole dish.']], $reported);
  }

  /**
   * Tests what the configuration of promptyRun() does with each kind of value.
   *
   * @param array<string, mixed> $config
   *   The configuration.
   * @param string $key
   *   The key of config() to check.
   * @param mixed $expected
   *   Its value.
   */
  #[DataProvider('dataProviderRunConfiguration')]
  public function testRunConfiguration(array $config, string $key, mixed $expected): void {
    $r = $this->promptyRun(static fn(): mixed => Prompty::config()[$key], '', $config);

    $this->assertSame($expected, $r['result']);
  }

  public static function dataProviderRunConfiguration(): \Iterator {
    $output = static function (string $chunk): void {};

    yield 'default unicode' => [[], 'unicode', FALSE];

    yield 'default width' => [[], 'width', 80];

    yield 'map replaces the default one' => [['labels' => ['yes' => 'Aye']], 'labels', ['yes' => 'Aye']];

    yield 'scalar of another type' => [['scroll' => '5'], 'scroll', 5];

    yield 'legend' => [['legend' => TRUE], 'legend', TRUE];

    yield 'back key' => [['back_key' => 'ctrl-b'], 'back_key', 'ctrl-b'];

    yield 'output' => [['output' => $output], 'output', $output];

    yield 'unknown option' => [['soup' => TRUE], 'env_prefix', 'PROMPTY_'];
  }

  public function testRunLeavesNoStateWhenCallbackThrows(): void {
    $level = ob_get_level();
    $thrown = NULL;
    $stream = NULL;

    try {
      $this->promptyRun(function () use (&$stream): never {
        $instance = $this->getStaticProperty('instance');
        $this->assertInstanceOf(Prompty::class, $instance);
        $stream = $this->promptyRuntime($instance)->input();
        Prompty::configure(env_prefix: 'KITCHEN_', width: 40);

        throw new \RuntimeException('Kitchen closed.');
      }, self::KEY_ENTER);
    }
    catch (\RuntimeException $exception) {
      $thrown = $exception->getMessage();
    }

    $this->assertSame('Kitchen closed.', $thrown);
    $this->assertSame($level, ob_get_level());
    $this->assertSame('resource (closed)', gettype($stream));
    $this->assertNull($this->getStaticProperty('instance'));
    $this->assertSame('PROMPTY_', Prompty::config()['env_prefix']);
    $this->assertSame(0, Prompty::config()['width']);
  }

  /**
   * Open a stream and close it.
   *
   * @return mixed
   *   The closed stream.
   */
  protected static function closedStream(): mixed {
    $stream = fopen('php://memory', 'w+');

    if ($stream !== FALSE) {
      fclose($stream);
    }

    return $stream;
  }

  /**
   * Run a callback with environment variables set, then put them back.
   *
   * @param array<string, string|false> $variables
   *   The variables, with FALSE to unset one.
   * @param \Closure $callback
   *   The callback.
   */
  protected function setRawEnvironment(array $variables, \Closure $callback): void {
    $set = static function (array $values): void {
      foreach ($values as $name => $value) {
        putenv($value === FALSE ? $name : $name . '=' . $value);
      }
    };
    $previous = [];

    foreach (array_keys($variables) as $name) {
      $previous[$name] = getenv($name);
    }

    $set($variables);

    try {
      $callback();
    }
    finally {
      $set($previous);
    }
  }

}
