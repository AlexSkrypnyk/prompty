<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty\Tests\Unit\Prompty;

use AlexSkrypnyk\Prompty\Prompty;
use AlexSkrypnyk\Prompty\PromptyConfig;
use AlexSkrypnyk\Prompty\PromptyRuntime;
use AlexSkrypnyk\Prompty\PromptySettings;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests for Prompty configuration and singleton behavior.
 *
 * Covers the defaults, what configure() accepts, what it rejects, and how a
 * rejection leaves the configuration alone.
 */
#[CoversClass(Prompty::class)]
#[CoversClass(PromptyConfig::class)]
#[CoversClass(PromptySettings::class)]
#[CoversClass(PromptyRuntime::class)]
#[Group('unit')]
#[Group('module:base')]
final class PromptyConfigTest extends PromptyTestCase {

  public function testDefaultConfig(): void {
    $this->createAndSetInstance();
    $config = Prompty::config();

    $this->assertIsArray($config['symbols_unicode']);
    $this->assertIsArray($config['symbols_ascii']);
    $this->assertIsArray($config['colors']);
    $this->assertIsArray($config['spacing']);
    $this->assertIsArray($config['labels']);
    $this->assertSame('PROMPTY_', $config['env_prefix']);
    $this->assertSame(['1', 'true', 'yes'], $config['truthy']);
    $this->assertSame(['0', 'false', 'no'], $config['falsy']);
    $this->assertTrue($config['interactive']);
    $this->assertSame(0, $config['scroll']);
    $this->assertFalse($config['legend']);
  }

  public function testDefaultConfigSymbolKeys(): void {
    $this->createAndSetInstance();

    $expected_symbol_keys = ['bar', 'completed', 'active', 'intro', 'outro', 'section', 'pointer', 'radio_on', 'radio_off', 'check_on', 'check_off', 'disabled', 'hint_arrow', 'error', 'scroll_up', 'scroll_down', 'success', 'spinner', 'progress_filled', 'progress_empty', 'ellipsis', 'box_top_left', 'box_top_right', 'box_bottom_left', 'box_bottom_right', 'box_horizontal', 'box_vertical', 'box_cross', 'box_top_tee', 'box_bottom_tee', 'box_left_tee', 'box_right_tee', 'legend_vertical', 'legend_horizontal', 'legend_separator', 'note_info', 'note_success', 'note_warning', 'note_error', 'mask'];
    /** @var array<string, string> $symbols_unicode */
    $symbols_unicode = Prompty::config()['symbols_unicode'];
    /** @var array<string, string> $symbols_ascii */
    $symbols_ascii = Prompty::config()['symbols_ascii'];
    $this->assertSame($expected_symbol_keys, array_keys($symbols_unicode));
    $this->assertSame($expected_symbol_keys, array_keys($symbols_ascii));
  }

  #[DataProvider('dataProviderConfigOverrides')]
  public function testConfigOverrides(array $overrides, string $option, mixed $expected): void {
    $this->createAndSetInstance($overrides);

    $this->assertSame($expected, Prompty::config()[$option]);
  }

  public static function dataProviderConfigOverrides(): \Iterator {
    yield 'custom env_prefix' => [['env_prefix' => 'MY_APP_'], 'env_prefix', 'MY_APP_'];

    yield 'custom truthy values' => [['truthy' => ['y', 'on', 'yep']], 'truthy', ['y', 'on', 'yep']];

    yield 'custom labels' => [
      ['labels' => ['yes' => 'Yep', 'no' => 'Nope', 'cancelled' => '(nah)', 'none' => 'Zilch', 'separator' => '|']],
      'labels',
      ['yes' => 'Yep', 'no' => 'Nope', 'cancelled' => '(nah)', 'none' => 'Zilch', 'separator' => '|'],
    ];
  }

  /**
   * Tests unicode and ansi detection from the environment.
   *
   * @param array<string, string|null> $env
   *   Environment variables to apply; a NULL value unsets the variable.
   * @param string $option
   *   The config key left as NULL so the constructor detects it.
   * @param bool $expected
   *   The detected value.
   */
  #[DataProvider('dataProviderEnvironmentDetection')]
  public function testEnvironmentDetection(array $env, string $option, bool $expected): void {
    $this->withEnv($env, function () use ($option, $expected): void {
      $this->createAndSetInstance([$option => NULL]);

      $this->assertSame($expected, Prompty::config()[$option]);
    });
  }

  public static function dataProviderEnvironmentDetection(): \Iterator {
    yield 'LANG with UTF-8' => [['LANG' => 'en_US.UTF-8', 'LC_ALL' => NULL, 'LC_CTYPE' => NULL], 'unicode', TRUE];
    yield 'LANG with utf8' => [['LANG' => 'en_AU.utf8', 'LC_ALL' => NULL, 'LC_CTYPE' => NULL], 'unicode', TRUE];
    yield 'LANG without UTF' => [['LANG' => 'C', 'LC_ALL' => NULL, 'LC_CTYPE' => NULL], 'unicode', FALSE];
    yield 'LC_ALL with UTF-8' => [['LANG' => NULL, 'LC_ALL' => 'en_US.UTF-8', 'LC_CTYPE' => NULL], 'unicode', TRUE];
    yield 'LC_CTYPE with UTF-8' => [['LANG' => NULL, 'LC_ALL' => NULL, 'LC_CTYPE' => 'en_US.UTF-8'], 'unicode', TRUE];
    yield 'LC_ALL wins over LC_CTYPE and LANG' => [['LANG' => 'en_US.UTF-8', 'LC_ALL' => 'C', 'LC_CTYPE' => 'en_US.UTF-8'], 'unicode', FALSE];
    yield 'LC_ALL with UTF-8 wins over LC_CTYPE and LANG' => [['LANG' => 'C', 'LC_ALL' => 'en_US.UTF-8', 'LC_CTYPE' => 'C'], 'unicode', TRUE];
    yield 'LC_CTYPE wins over LANG' => [['LANG' => 'en_US.UTF-8', 'LC_ALL' => NULL, 'LC_CTYPE' => 'C'], 'unicode', FALSE];
    yield 'LC_CTYPE with UTF-8 wins over LANG' => [['LANG' => 'C', 'LC_ALL' => NULL, 'LC_CTYPE' => 'en_US.UTF-8'], 'unicode', TRUE];
    yield 'empty LC_ALL is skipped' => [['LANG' => 'en_US.UTF-8', 'LC_ALL' => '', 'LC_CTYPE' => NULL], 'unicode', TRUE];
    yield 'NO_COLOR set' => [['NO_COLOR' => '1', 'TERM' => NULL], 'ansi', FALSE];
    yield 'NO_COLOR and TERM unset' => [['NO_COLOR' => NULL, 'TERM' => NULL], 'ansi', TRUE];
    yield 'TERM dumb' => [['NO_COLOR' => NULL, 'TERM' => 'dumb'], 'ansi', FALSE];
    yield 'TERM xterm' => [['NO_COLOR' => NULL, 'TERM' => 'xterm-256color'], 'ansi', TRUE];
  }

  #[DataProvider('dataProviderUnicodeForced')]
  public function testUnicodeForced(bool $unicode, string $bar, string $completed, string $active): void {
    $this->createAndSetInstance(['unicode' => $unicode]);

    $this->assertSame($unicode, Prompty::config()['unicode']);
    /** @var array<string, string> $symbols */
    $symbols = Prompty::config()['symbols'];
    $this->assertSame($bar, $symbols['bar']);
    $this->assertSame($completed, $symbols['completed']);
    $this->assertSame($active, $symbols['active']);
  }

  public static function dataProviderUnicodeForced(): \Iterator {
    yield 'forced unicode' => [TRUE, '│', '◆', '◇'];
    yield 'forced ascii' => [FALSE, '|', '+', 'o'];
  }

  #[DataProvider('dataProviderAnsiForced')]
  public function testAnsiForced(bool $ansi, string $cyan, string $reset): void {
    $this->createAndSetInstance(['ansi' => $ansi]);

    $this->assertSame($ansi, Prompty::config()['ansi']);
    /** @var array<string, string> $colors */
    $colors = Prompty::config()['colors'];
    $this->assertSame($cyan, $colors['cyan']);
    $this->assertSame($reset, $colors['reset']);
  }

  public static function dataProviderAnsiForced(): \Iterator {
    yield 'forced ansi on' => [TRUE, "\033[36m", "\033[0m"];
    yield 'forced ansi off' => [FALSE, '', ''];
  }

  #[DataProvider('dataProviderConfigure')]
  public function testConfigure(array $args, string $option, mixed $expected): void {
    $this->createAndSetInstance();

    Prompty::configure(...$args);

    $this->assertSame($expected, Prompty::config()[$option]);
  }

  public static function dataProviderConfigure(): \Iterator {
    yield 'env_prefix' => [['env_prefix' => 'MYAPP_'], 'env_prefix', 'MYAPP_'];

    yield 'truthy' => [['truthy' => ['y', 'on']], 'truthy', ['y', 'on']];

    yield 'falsy' => [['falsy' => ['n', 'off']], 'falsy', ['n', 'off']];

    yield 'unicode true' => [['unicode' => TRUE], 'unicode', TRUE];

    yield 'unicode false' => [['unicode' => FALSE], 'unicode', FALSE];

    yield 'interactive false' => [['interactive' => FALSE], 'interactive', FALSE];

    yield 'interactive true' => [['interactive' => TRUE], 'interactive', TRUE];

    yield 'scroll' => [['scroll' => 10], 'scroll', 10];

    yield 'scroll 0' => [['scroll' => 0], 'scroll', 0];

    yield 'width' => [['width' => 120], 'width', 120];

    yield 'width 0' => [['width' => 0], 'width', 0];

    yield 'legend true' => [['legend' => TRUE], 'legend', TRUE];

    yield 'legend false' => [['legend' => FALSE], 'legend', FALSE];
  }

  #[DataProvider('dataProviderConfigurePartialArrayMerge')]
  public function testConfigurePartialArrayMerge(array $args, string $option, string $key, string $value, string $kept_key, string $kept_value): void {
    $this->createAndSetInstance();

    Prompty::configure(...$args);

    /** @var array<string, string> $merged */
    $merged = Prompty::config()[$option];
    $this->assertSame($value, $merged[$key]);
    $this->assertSame($kept_value, $merged[$kept_key]);
  }

  public static function dataProviderConfigurePartialArrayMerge(): \Iterator {
    yield 'labels' => [['labels' => ['yes' => 'Yep']], 'labels', 'yes', 'Yep', 'no', 'No'];

    yield 'colors' => [['colors' => ['cyan' => "\033[96m"]], 'colors', 'cyan', "\033[96m", 'reset', "\033[0m"];

    yield 'spacing' => [['spacing' => ['indent' => '    ']], 'spacing', 'indent', '    ', 'hint_indent', '    '];
  }

  #[DataProvider('dataProviderConfigureSymbols')]
  public function testConfigureSymbols(bool $unicode, array $args, string $option, string $bar): void {
    $this->createAndSetInstance(['unicode' => $unicode]);

    Prompty::configure(...$args);

    /** @var array<string, string> $stored */
    $stored = Prompty::config()[$option];
    $this->assertSame($bar, $stored['bar']);

    /** @var array<string, string> $symbols */
    $symbols = Prompty::config()['symbols'];
    $this->assertSame($bar, $symbols['bar']);
  }

  public static function dataProviderConfigureSymbols(): \Iterator {
    yield 'unicode set' => [TRUE, ['symbols_unicode' => ['bar' => '┃']], 'symbols_unicode', '┃'];

    yield 'ascii set' => [FALSE, ['symbols_ascii' => ['bar' => '!']], 'symbols_ascii', '!'];
  }

  public function testConfigureAnsiToggle(): void {
    $this->createAndSetInstance();

    Prompty::configure(ansi: FALSE);

    /** @var array<string, string> $colors */
    $colors = Prompty::config()['colors'];
    $this->assertSame('', $colors['cyan']);
    $this->assertSame('', $colors['reset']);

    Prompty::configure(ansi: TRUE);

    /** @var array<string, string> $colors_restored */
    $colors_restored = Prompty::config()['colors'];
    $this->assertSame("\033[36m", $colors_restored['cyan']);
    $this->assertSame("\033[0m", $colors_restored['reset']);
  }

  public function testConfigureAnsiWithColorOverrides(): void {
    $this->createAndSetInstance();

    Prompty::configure(colors: ['cyan' => "\033[96m"]);
    Prompty::configure(ansi: FALSE);

    /** @var array<string, string> $colors_off */
    $colors_off = Prompty::config()['colors'];
    $this->assertSame('', $colors_off['cyan']);

    Prompty::configure(ansi: TRUE);

    /** @var array<string, string> $colors_on */
    $colors_on = Prompty::config()['colors'];
    $this->assertSame("\033[96m", $colors_on['cyan']);
  }

  public function testAnsiInConfig(): void {
    $this->createAndSetInstance(['ansi' => FALSE]);

    /** @var array<string, mixed> $cfg */
    $cfg = Prompty::config();
    $this->assertArrayHasKey('ansi', $cfg);
    $this->assertFalse($cfg['ansi']);
  }

  public function testInteractiveInConfig(): void {
    $this->createAndSetInstance(['interactive' => FALSE]);

    $this->assertFalse(Prompty::config()['interactive']);
  }

  public function testLegendInConfig(): void {
    $this->createAndSetInstance();
    $this->assertFalse(Prompty::config()['legend']);

    $this->createAndSetInstance(['legend' => TRUE]);
    $this->assertTrue(Prompty::config()['legend']);
  }

  public function testConfigureUnicodeResolvesSymbols(): void {
    $this->createAndSetInstance(['unicode' => FALSE]);

    /** @var array<string, string> $symbols_before */
    $symbols_before = Prompty::config()['symbols'];
    $this->assertSame('|', $symbols_before['bar']);

    Prompty::configure(unicode: TRUE);

    /** @var array<string, string> $symbols_after */
    $symbols_after = Prompty::config()['symbols'];
    $this->assertSame('│', $symbols_after['bar']);
  }

  public function testConfigureNullsAreIgnored(): void {
    $this->createAndSetInstance();

    $original_prefix = Prompty::config()['env_prefix'];

    Prompty::configure();

    $this->assertSame($original_prefix, Prompty::config()['env_prefix']);
    $this->assertTrue(Prompty::config()['interactive']);
  }

  /**
   * Tests configure() applies every accepted argument.
   *
   * @param array $args
   *   The configure() arguments.
   * @param array<string, array<string, string>> $expected_partial
   *   Expected entries inside map-valued configuration keys.
   * @param array<string, list<string>> $expected_full
   *   Expected whole values for list-valued configuration keys.
   */
  #[DataProvider('dataProviderConfigureAcceptsDeclaredKeys')]
  public function testConfigureAcceptsDeclaredKeys(array $args, array $expected_partial, array $expected_full): void {
    $this->createAndSetInstance();

    Prompty::configure(...$args);

    $config = Prompty::config();

    foreach ($expected_partial as $config_key => $entries) {
      $actual = $config[$config_key];
      $this->assertIsArray($actual);

      foreach ($entries as $entry_key => $value) {
        $this->assertSame($value, $actual[$entry_key]);
      }
    }

    foreach ($expected_full as $config_key => $values) {
      $this->assertSame($values, $config[$config_key]);
    }
  }

  public static function dataProviderConfigureAcceptsDeclaredKeys(): \Iterator {
    yield 'map arguments' => [
      ['symbols_ascii' => ['bar' => '!'], 'spacing' => ['indent' => '    '], 'labels' => ['yes' => 'Aye']],
      ['labels' => ['yes' => 'Aye'], 'spacing' => ['indent' => '    '], 'symbols_ascii' => ['bar' => '!']],
      [],
    ];

    yield 'map and list arguments together' => [
      ['colors' => ['cyan' => "\033[35m"], 'labels' => ['yes' => 'Aye'], 'truthy' => ['aye']],
      ['labels' => ['yes' => 'Aye'], 'colors' => ['cyan' => "\033[35m"]],
      ['truthy' => ['aye']],
    ];
  }

  #[DataProvider('dataProviderConfigureRejectsUnknownKey')]
  public function testConfigureRejectsUnknownKey(array $args, string $key, string $parameter): void {
    $this->createAndSetInstance();

    $this->expectException(\InvalidArgumentException::class);
    $this->expectExceptionMessage($this->rejectionMessage($key, $parameter));

    Prompty::configure(...$args);
  }

  public static function dataProviderConfigureRejectsUnknownKey(): \Iterator {
    yield 'unicode symbols' => [['symbols_unicode' => ['bogus' => 'X']], 'bogus', 'symbols_unicode'];
    yield 'ascii symbols' => [['symbols_ascii' => ['bogus' => 'X']], 'bogus', 'symbols_ascii'];
    yield 'colors' => [['colors' => ['bogus' => 'X']], 'bogus', 'colors'];
    yield 'spacing' => [['spacing' => ['bogus' => 'X']], 'bogus', 'spacing'];
    yield 'labels' => [['labels' => ['bogus' => 'X']], 'bogus', 'labels'];
    yield 'misspelt key' => [['symbols_unicode' => ['bar_' => '|']], 'bar_', 'symbols_unicode'];
  }

  #[DataProvider('dataProviderConfigureRejectsInvalidList')]
  public function testConfigureRejectsInvalidList(array $args, string $message): void {
    $this->createAndSetInstance();

    $this->expectException(\InvalidArgumentException::class);
    $this->expectExceptionMessage($message);

    Prompty::configure(...$args);
  }

  public static function dataProviderConfigureRejectsInvalidList(): \Iterator {
    yield 'empty truthy list' => [['truthy' => []], 'No values declared for "truthy". Provide at least one value.'];
    yield 'empty falsy list' => [['falsy' => []], 'No values declared for "falsy". Provide at least one value.'];
    yield 'empty truthy value' => [['truthy' => ['yes', '']], 'Blank value declared for "truthy". Every value must hold a non-space character.'];
    yield 'space-only truthy value' => [['truthy' => ['  ']], 'Blank value declared for "truthy". Every value must hold a non-space character.'];
    yield 'empty falsy value' => [['falsy' => ['no', '']], 'Blank value declared for "falsy". Every value must hold a non-space character.'];
    yield 'tab-only falsy value' => [['falsy' => ["\t"]], 'Blank value declared for "falsy". Every value must hold a non-space character.'];
    yield 'negative scroll' => [['scroll' => -1], 'Scroll size -1 for "scroll" is not valid. Use 0 to show every option, or the number of options to show at once.'];
    yield 'negative width' => [['width' => -1], 'Width -1 for "width" is not valid. Use 0 to detect the terminal width, or the number of columns to wrap to.'];
    yield 'unknown interactive string' => [['interactive' => 'yes'], 'Interactive "yes" for "interactive" is not valid. Use TRUE to read input, FALSE to answer without reading it, or "auto" to read input only when STDIN is a terminal.'];
    yield 'empty interactive string' => [['interactive' => ''], 'Interactive "" for "interactive" is not valid.'];
    yield 'interactive string in another case' => [['interactive' => 'AUTO'], 'Interactive "AUTO" for "interactive" is not valid.'];
  }

  /**
   * Tests a rejected configure() call applies none of its arguments.
   *
   * @param array $args
   *   The configure() arguments, at least 1 of them invalid.
   * @param list<string> $checked_keys
   *   The config() keys asserted unchanged.
   */
  #[DataProvider('dataProviderConfigureRejectionLeavesConfigAlone')]
  public function testConfigureRejectionLeavesConfigAlone(array $args, array $checked_keys): void {
    $this->createAndSetInstance();

    $before = Prompty::config();

    try {
      Prompty::configure(...$args);
    }
    catch (\InvalidArgumentException) {
      // The message is asserted elsewhere; this checks nothing was applied.
    }

    $after = Prompty::config();

    foreach ($checked_keys as $checked_key) {
      $this->assertSame($before[$checked_key], $after[$checked_key]);
    }
  }

  public static function dataProviderConfigureRejectionLeavesConfigAlone(): \Iterator {
    yield 'rejected key beside a valid key' => [['labels' => ['yes' => 'Aye', 'bogus' => 'X']], ['labels']];

    yield 'rejected argument after valid arguments' => [
      ['colors' => ['cyan' => "\033[35m"], 'labels' => ['yes' => 'Aye'], 'truthy' => []],
      ['labels', 'colors', 'truthy'],
    ];

    yield 'rejected scroll after valid arguments' => [['labels' => ['yes' => 'Aye'], 'env_prefix' => 'KITCHEN_', 'scroll' => -3], ['labels', 'env_prefix', 'scroll']];

    yield 'rejected width after valid arguments' => [['labels' => ['yes' => 'Aye'], 'scroll' => 4, 'width' => -2], ['labels', 'scroll', 'width']];

    yield 'rejected interactive beside valid arguments' => [['labels' => ['yes' => 'Aye'], 'interactive' => 'always', 'scroll' => 4], ['labels', 'interactive', 'scroll']];
  }

  public function testVersionReturnsDevelopment(): void {
    $this->assertSame('development', Prompty::version());
  }

  public function testSingletonCreation(): void {
    $this->setStaticProperty('instance', NULL);

    Prompty::config();

    $instance1 = $this->getStaticProperty('instance');
    Prompty::config();
    $instance2 = $this->getStaticProperty('instance');

    $this->assertInstanceOf(Prompty::class, $instance1);
    $this->assertSame($instance1, $instance2);
  }

  public function testConfigPublicAccess(): void {
    $this->setStaticProperty('instance', NULL);

    /** @var array<string, mixed> $cfg */
    $cfg = Prompty::config();

    $this->assertArrayHasKey('symbols', $cfg);
    $this->assertArrayHasKey('colors', $cfg);
    $this->assertArrayHasKey('env_prefix', $cfg);
  }

  /**
   * Runs a callback under a modified environment, restoring it afterwards.
   *
   * @param array<string, string|null> $env
   *   Map of variable name to value; a NULL value unsets the variable.
   * @param callable $callback
   *   The callback to run while the environment is modified.
   */
  protected function withEnv(array $env, callable $callback): void {
    $saved = [];

    foreach ($env as $var => $value) {
      $saved[$var] = getenv($var);
      $value !== NULL ? putenv($var . '=' . $value) : putenv($var);
    }

    try {
      $callback();
    }
    finally {
      foreach ($saved as $var => $original) {
        $original !== FALSE ? putenv($var . '=' . $original) : putenv($var);
      }
    }
  }

  /**
   * Builds the message configure() raises for an unknown configuration key.
   *
   * @param string $key
   *   The rejected key.
   * @param string $parameter
   *   The configure() parameter carrying the key, also the config() key that
   *   holds the valid set.
   *
   * @return string
   *   The expected exception message.
   */
  protected function rejectionMessage(string $key, string $parameter): string {
    /** @var array<string, string> $declared */
    $declared = Prompty::config()[$parameter];

    return sprintf('Configuration key "%s" for "%s" is not valid. Available keys: %s.', $key, $parameter, implode(', ', array_keys($declared)));
  }

}
