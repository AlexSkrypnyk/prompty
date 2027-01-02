<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty\Tests\Unit\Prompty;

use AlexSkrypnyk\Prompty\Prompty;
use AlexSkrypnyk\Prompty\PromptyConfirmControl;
use AlexSkrypnyk\Prompty\PromptyControl;
use AlexSkrypnyk\Prompty\PromptyInputBuffer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversClassesThatExtendClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests widgets that resolve without touching the TTY.
 *
 * A value arrives through the `discovered` argument, the context of a step,
 * or an environment variable read by a flow. The widget then skips its
 * interactive loop and returns immediately.
 *
 * Covers where the value comes from, how it is normalised, what a blank one
 * means, and what is rejected.
 *
 * Grouped as resolved values per widget (text, select, multiselect,
 * confirm), resolved values across widgets, blank and empty answers, and
 * the multiselect list forms.
 */
#[CoversClass(Prompty::class)]
#[CoversClass(PromptyControl::class)]
#[CoversClass(PromptyInputBuffer::class)]
#[CoversClassesThatExtendClass(PromptyControl::class)]
#[Group('unit')]
#[Group('module:base')]
final class PromptyWidgetResolvedTest extends PromptyTestCase {

  protected const array COURSES = ['starter' => 'Starter', 'main' => 'Main'];

  protected const array EXTRAS_PAIR = ['bread' => 'Bread', 'olives' => 'Olives'];

  protected const array EXTRAS_TRIO = ['bread' => 'Bread', 'olives' => 'Olives', 'herbs' => 'Herbs'];

  protected function setUp(): void {
    parent::setUp();
    $this->createAndSetInstance();
  }

  /**
   * Run a widget call against the singleton and capture its output.
   *
   * @param callable $call
   *   The widget call under test.
   *
   * @return array{result: mixed, output: string}
   *   The widget return value and captured output.
   */
  protected function runWidget(callable $call): array {
    $result = NULL;
    $output = $this->captureOutput(function () use ($call, &$result): void {
      $result = $call();
    });

    return ['result' => $result, 'output' => $output];
  }

  /**
   * Run the text widget over a discovered value.
   *
   * @param mixed $discovered
   *   The discovered argument, or NULL to leave it unset.
   * @param string $default
   *   Value seeded into the input buffer.
   * @param string $placeholder
   *   Placeholder shown while the buffer is empty.
   * @param string|null $environment
   *   The environment value carried by the context, or NULL for none.
   *
   * @return array{result: mixed, output: string}
   *   The widget return value and captured output.
   */
  protected function runTextWidget(mixed $discovered = NULL, string $default = '', string $placeholder = '', ?string $environment = NULL): array {
    return $this->promptyRun(fn(): mixed => self::askStep(['discovered' => $environment], 'text', 'Dish name',
      default: $default,
      placeholder: $placeholder,
      discovered: $discovered,
    ));
  }

  /**
   * Run the multiselect widget over a discovered value.
   *
   * @param mixed $discovered
   *   The discovered argument, or NULL to leave it unset.
   * @param string|null $environment
   *   The environment value carried by the context, or NULL for none.
   * @param array<int|string, string> $options
   *   Map of option key to display label.
   *
   * @return array{result: mixed, output: string}
   *   The widget return value and captured output.
   */
  protected function runMultiselectWidget(mixed $discovered = NULL, ?string $environment = NULL, array $options = self::EXTRAS_TRIO): array {
    return $this->promptyRun(fn(): mixed => self::askStep(['discovered' => $environment], 'multiselect', 'Extras',
      options: $options,
      discovered: $discovered,
    ));
  }

  #[DataProvider('dataProviderTextResolved')]
  #[Group('module:text')]
  public function testTextResolved(?string $discovered, ?string $environment, string $expected): void {
    $r = $this->runWidget(fn(): mixed => self::askStep(['discovered' => $environment], 'text', 'Project name', discovered: $discovered));

    $this->assertSame($expected, $r['result']);
  }

  public static function dataProviderTextResolved(): \Iterator {
    yield 'simple value' => ['my-app', NULL, 'my-app'];
    yield 'value with spaces' => ['my cool app', NULL, 'my cool app'];
    yield 'empty string' => ['', NULL, ''];
    yield 'env value' => [NULL, 'env-app', 'env-app'];
    yield 'argument wins over env' => ['direct', 'from-env', 'direct'];
  }

  #[DataProvider('dataProviderTextDefaultPrecedence')]
  #[Group('module:text')]
  public function testTextDefaultPrecedence(?string $discovered, ?string $environment, string $expected): void {
    $r = $this->runWidget(fn(): mixed => self::askStep(['discovered' => $environment], 'text', 'Name', default: 'seed', discovered: $discovered));

    $this->assertSame($expected, $r['result']);
  }

  public static function dataProviderTextDefaultPrecedence(): \Iterator {
    yield 'discovered wins over default' => ['disc', NULL, 'disc'];
    yield 'env wins over default' => [NULL, 'env-val', 'env-val'];
  }

  #[DataProvider('dataProviderSelectResolved')]
  #[Group('module:select')]
  public function testSelectResolved(?string $discovered, ?string $environment, array $options, string $expected): void {
    $r = $this->runWidget(fn(): mixed => self::askStep(['discovered' => $environment], 'select', 'Framework',
      options: $options,
      discovered: $discovered,
    ));

    $this->assertSame($expected, $r['result']);
  }

  public static function dataProviderSelectResolved(): \Iterator {
    $options = ['react' => 'React', 'vue' => 'Vue', 'svelte' => 'Svelte'];

    yield 'first option' => ['react', NULL, $options, 'react'];
    yield 'middle option' => ['vue', NULL, $options, 'vue'];
    yield 'last option' => ['svelte', NULL, $options, 'svelte'];
    yield 'env value' => [NULL, 'vue', ['react' => 'React', 'vue' => 'Vue'], 'vue'];
  }

  #[DataProvider('dataProviderSelectRendersResolvedValue')]
  #[Group('module:select')]
  public function testSelectRendersResolvedValue(string $label, array $options, string $discovered, string $expected, array $expected_output): void {
    $r = $this->runWidget(fn(): mixed => Prompty::select($label, options: $options, discovered: $discovered));

    $this->assertSame($expected, $r['result']);

    foreach ($expected_output as $needle) {
      $this->assertStringContainsString($needle, $r['output']);
    }
  }

  public static function dataProviderSelectRendersResolvedValue(): \Iterator {
    yield 'label and completed option label' => ['Framework', ['react' => 'React', 'vue' => 'Vue'], 'vue', 'vue', ['Framework', 'Vue']];
    yield 'option label rather than key' => ['Pick', ['a' => 'Alpha'], 'a', 'a', ['Alpha']];
    yield 'empty option label keeps the prompt label' => ['Pick', ['a' => ''], 'a', 'a', ['Pick']];
  }

  #[DataProvider('dataProviderSelectDefaultPrecedence')]
  #[Group('module:select')]
  public function testSelectDefaultPrecedence(?string $discovered, ?string $environment, string $expected): void {
    $r = $this->runWidget(fn(): mixed => self::askStep(['discovered' => $environment], 'select', 'Framework',
      options: ['react' => 'React', 'vue' => 'Vue'],
      default: 'vue',
      discovered: $discovered,
    ));

    $this->assertSame($expected, $r['result']);
  }

  public static function dataProviderSelectDefaultPrecedence(): \Iterator {
    yield 'discovered wins over default' => ['react', NULL, 'react'];
    yield 'env wins over default' => [NULL, 'react', 'react'];
  }

  #[Group('module:select')]
  public function testSelectTrimsDiscoveredValue(): void {
    $r = $this->runWidget(fn(): mixed => self::askStep(['discovered' => '  a  '], 'select', 'Pick', options: ['a' => 'Alpha']));

    $this->assertSame('a', $r['result']);
  }

  #[DataProvider('dataProviderSelectOutOfDomainThrows')]
  #[Group('module:select')]
  public function testSelectOutOfDomainThrows(?string $discovered, ?string $environment, array $options, string $message): void {
    $this->assertWidgetRejects(fn(): mixed => self::askStep(['discovered' => $environment], 'select', 'Pick',
      options: $options,
      discovered: $discovered,
    ), $message);
  }

  public static function dataProviderSelectOutOfDomainThrows(): \Iterator {
    $options = ['a' => 'Alpha', 'b' => 'Beta'];

    yield 'discovered argument' => ['unknown', NULL, $options, 'Discovered value "unknown" for "Pick" is not a valid option. Available options: a, b.'];
    yield 'env value' => [NULL, 'nope', $options, 'Discovered value "nope" for "Pick" is not a valid option. Available options: a, b.'];
    yield 'empty env value' => [NULL, '', $options, 'Discovered value "" for "Pick" is not a valid option. Available options: a, b.'];
    yield 'option label is not a key' => ['Alpha', NULL, $options, 'Discovered value "Alpha" for "Pick" is not a valid option. Available options: a, b.'];
    yield 'control characters are removed' => ["pe\033[2Jar\u{009B}2K\x07", NULL, $options, 'Discovered value "pear2K" for "Pick" is not a valid option. Available options: a, b.'];
  }

  #[DataProvider('dataProviderMultiselectResolved')]
  #[Group('module:multiselect')]
  public function testMultiselectResolved(string $environment, array $expected): void {
    $r = $this->runWidget(fn(): mixed => self::askStep(['discovered' => $environment], 'multiselect', 'Features',
      options: ['ts' => 'TypeScript', 'eslint' => 'ESLint', 'prettier' => 'Prettier'],
    ));

    $this->assertSame($expected, $r['result']);
  }

  public static function dataProviderMultiselectResolved(): \Iterator {
    yield 'single value' => ['ts', ['ts']];
    yield 'multiple values' => ['ts,eslint', ['ts', 'eslint']];
    yield 'all values' => ['ts,eslint,prettier', ['ts', 'eslint', 'prettier']];
    yield 'with spaces' => ['ts, eslint, prettier', ['ts', 'eslint', 'prettier']];
  }

  #[DataProvider('dataProviderMultiselectDefaultPrecedence')]
  #[Group('module:multiselect')]
  public function testMultiselectDefaultPrecedence(?array $discovered, ?string $environment, array $expected): void {
    $r = $this->runWidget(fn(): mixed => self::askStep(['discovered' => $environment], 'multiselect', 'Features',
      options: ['ts' => 'TypeScript', 'eslint' => 'ESLint'],
      default: ['ts'],
      discovered: $discovered,
    ));

    $this->assertSame($expected, $r['result']);
  }

  public static function dataProviderMultiselectDefaultPrecedence(): \Iterator {
    yield 'discovered wins over default' => [['eslint'], NULL, ['eslint']];
    yield 'env wins over default' => [NULL, 'eslint', ['eslint']];
  }

  #[DataProvider('dataProviderMultiselectNormalizesDiscovered')]
  #[Group('module:multiselect')]
  public function testMultiselectNormalizesDiscovered(mixed $discovered, ?string $environment, array $expected): void {
    $r = $this->runWidget(fn(): mixed => self::askStep(['discovered' => $environment], 'multiselect', 'Pick',
      options: ['a' => 'Alpha', 'b' => 'Beta', 'c' => 'Gamma'],
      discovered: $discovered,
    ));

    $this->assertSame($expected, $r['result']);
  }

  public static function dataProviderMultiselectNormalizesDiscovered(): \Iterator {
    yield 'argument reordered to option order' => [['c', 'a'], NULL, ['a', 'c']];
    yield 'argument duplicates removed' => [['b', 'a', 'b'], NULL, ['a', 'b']];
    yield 'env reordered to option order' => [NULL, 'c,a', ['a', 'c']];
    yield 'env duplicates removed' => [NULL, 'b,a,b', ['a', 'b']];
    yield 'env entries trimmed' => [NULL, ' a , b ', ['a', 'b']];
    yield 'empty env means none' => [NULL, '', []];
    yield 'trailing comma ignored' => [NULL, 'a,', ['a']];
    yield 'doubled comma ignored' => [NULL, 'a,,b', ['a', 'b']];
    yield 'whitespace-only entry ignored' => [NULL, 'a, ,b', ['a', 'b']];
    yield 'empty argument list' => [[], NULL, []];
  }

  #[Group('module:multiselect')]
  public function testMultiselectEmptyRendersNone(): void {
    $r = $this->runWidget(fn(): mixed => Prompty::multiselect('Features', options: ['ts' => 'TypeScript'], discovered: []));

    $this->assertSame([], $r['result']);
    $this->assertStringContainsString('None', $r['output']);
  }

  #[DataProvider('dataProviderMultiselectOutOfDomainThrows')]
  #[Group('module:multiselect')]
  public function testMultiselectOutOfDomainThrows(?array $discovered, ?string $environment, string $message): void {
    $this->assertWidgetRejects(fn(): mixed => self::askStep(['discovered' => $environment], 'multiselect', 'Pick',
      options: ['a' => 'Alpha', 'b' => 'Beta'],
      discovered: $discovered,
    ), $message);
  }

  public static function dataProviderMultiselectOutOfDomainThrows(): \Iterator {
    yield 'sole entry unknown' => [['nope'], NULL, 'Discovered value "nope" for "Pick" is not a valid option. Available options: a, b.'];
    yield 'one entry of several unknown' => [['a', 'zz'], NULL, 'Discovered value "zz" for "Pick" is not a valid option. Available options: a, b.'];
    yield 'env entry unknown' => [NULL, 'a,zz', 'Discovered value "zz" for "Pick" is not a valid option. Available options: a, b.'];
    yield 'option label is not a key' => [['Alpha'], NULL, 'Discovered value "Alpha" for "Pick" is not a valid option. Available options: a, b.'];
    yield 'control characters are removed' => [NULL, "a,z\033]0;title\x07z", 'Discovered value "zz" for "Pick" is not a valid option. Available options: a, b.'];
  }

  #[DataProvider('dataProviderConfirmResolved')]
  #[Group('module:confirm')]
  public function testConfirmResolved(string $environment, bool $expected): void {
    $r = $this->runWidget(fn(): mixed => self::askStep(['discovered' => $environment], 'confirm', 'Install?'));

    $this->assertSame($expected, $r['result']);
  }

  public static function dataProviderConfirmResolved(): \Iterator {
    yield 'truthy 1' => ['1', TRUE];
    yield 'truthy true' => ['true', TRUE];
    yield 'truthy yes' => ['yes', TRUE];
    yield 'truthy YES (case)' => ['YES', TRUE];
    yield 'falsy 0' => ['0', FALSE];
    yield 'falsy false' => ['false', FALSE];
    yield 'falsy no' => ['no', FALSE];
    yield 'falsy NO (case)' => ['NO', FALSE];
  }

  #[DataProvider('dataProviderConfirmCoercesDiscoveredArgument')]
  #[Group('module:confirm')]
  public function testConfirmCoercesDiscoveredArgument(mixed $discovered, bool $expected): void {
    $r = $this->runWidget(fn(): mixed => Prompty::confirm('Install?', discovered: $discovered));

    $this->assertSame($expected, $r['result']);
  }

  public static function dataProviderConfirmCoercesDiscoveredArgument(): \Iterator {
    yield 'bool TRUE' => [TRUE, TRUE];
    yield 'bool FALSE' => [FALSE, FALSE];
    yield 'string yes' => ['yes', TRUE];
    yield 'string no' => ['no', FALSE];
    yield 'string NO (case)' => ['NO', FALSE];
    yield 'string true' => ['true', TRUE];
    yield 'string false' => ['false', FALSE];
    yield 'string padded' => [' no ', FALSE];
    yield 'int 1' => [1, TRUE];
    yield 'int 0' => [0, FALSE];
  }

  #[Group('module:confirm')]
  public function testConfirmRendersYesNo(): void {
    $yes = $this->runWidget(fn(): mixed => Prompty::confirm('Install?', discovered: TRUE));
    $no = $this->runWidget(fn(): mixed => Prompty::confirm('Install?', discovered: FALSE));

    $this->assertStringContainsString('Yes', $yes['output']);
    $this->assertStringContainsString('No', $no['output']);
  }

  #[DataProvider('dataProviderConfirmOutOfDomainThrows')]
  #[Group('module:confirm')]
  public function testConfirmOutOfDomainThrows(mixed $discovered, ?string $environment, string $message): void {
    $this->assertWidgetRejects(fn(): mixed => self::askStep(['discovered' => $environment], 'confirm', 'Install?', discovered: $discovered), $message);
  }

  public static function dataProviderConfirmOutOfDomainThrows(): \Iterator {
    $accepted = 'Accepted values: 1, true, yes, 0, false, no.';

    yield 'discovered argument' => ['maybe', NULL, 'Discovered value "maybe" for "Install?" is not a valid answer. ' . $accepted];
    yield 'env value' => [NULL, 'maybe', 'Discovered value "maybe" for "Install?" is not a valid answer. ' . $accepted];
    yield 'empty env value' => [NULL, '', 'Discovered value "" for "Install?" is not a valid answer. ' . $accepted];
    yield 'out of range int' => [2, NULL, 'Discovered value "2" for "Install?" is not a valid answer. ' . $accepted];
    yield 'control characters are removed' => ["ma\033[1Ay\nbe", NULL, 'Discovered value "may be" for "Install?" is not a valid answer. ' . $accepted];
  }

  #[DataProvider('dataProviderConfirmHonorsCustomTruthyFalsy')]
  #[Group('module:confirm')]
  public function testConfirmHonorsCustomTruthyFalsy(?string $discovered, ?string $environment, bool $expected): void {
    $this->createAndSetInstance(['truthy' => ['on'], 'falsy' => ['off']]);

    $r = $this->runWidget(fn(): mixed => self::askStep(['discovered' => $environment], 'confirm', 'Install?', discovered: $discovered));

    $this->assertSame($expected, $r['result']);
  }

  public static function dataProviderConfirmHonorsCustomTruthyFalsy(): \Iterator {
    yield 'custom truthy via argument' => ['on', NULL, TRUE];
    yield 'custom falsy via argument' => ['off', NULL, FALSE];
    yield 'custom truthy via env' => [NULL, 'on', TRUE];
    yield 'custom falsy via env' => [NULL, 'off', FALSE];
  }

  #[DataProvider('dataProviderConfirmMatchesListsCaseInsensitively')]
  #[Group('module:confirm')]
  public function testConfirmMatchesListsCaseInsensitively(string $discovered, bool $expected): void {
    $this->createAndSetInstance(['truthy' => ['YES', ' On '], 'falsy' => ['NO', ' Off ']]);

    $r = $this->runWidget(fn(): mixed => Prompty::confirm('Install?', discovered: $discovered));

    $this->assertSame($expected, $r['result']);
  }

  public static function dataProviderConfirmMatchesListsCaseInsensitively(): \Iterator {
    yield 'lowercase value against uppercase token' => ['yes', TRUE];
    yield 'uppercase value against uppercase token' => ['YES', TRUE];
    yield 'lowercase falsy against uppercase token' => ['no', FALSE];
    yield 'value against padded truthy token' => ['on', TRUE];
    yield 'value against padded falsy token' => ['off', FALSE];
  }

  #[Group('module:confirm')]
  public function testConfirmRejectsDefaultListValueWhenListsAreCustom(): void {
    $confirm = static function (): mixed {
      Prompty::configure(truthy: ['on'], falsy: ['off']);

      return Prompty::confirm('Install?', discovered: 'yes');
    };

    $this->assertWidgetRejects($confirm, 'Discovered value "yes" for "Install?" is not a valid answer. Accepted values: on, off.');
  }

  #[Group('module:confirm')]
  public function testConfirmStandaloneUsesConfiguredTruthyFalsy(): void {
    $this->createAndSetInstance(['truthy' => ['on'], 'falsy' => ['off']]);

    $r = $this->runWidget(fn(): mixed => Prompty::confirm('OK?', discovered: 'off'));

    $this->assertFalse($r['result']);
  }

  #[Group('module:confirm')]
  public function testConfirmStandaloneUsesTruthyFalsyOfItsInstance(): void {
    $this->createAndSetInstance();
    $p = $this->createInstance();
    $this->configureInstance($p, truthy: ['aye'], falsy: ['nay']);
    $runtime = $this->promptyRuntime($p);

    $r = $this->runWidget(fn(): mixed => (new PromptyConfirmControl($runtime, new PromptyStepContextStub($runtime->text, []), 'OK?', discovered: 'nay'))->ask());

    $this->assertFalse($r['result']);
  }

  #[Group('module:confirm')]
  public function testConfirmStandaloneRejectsValueOutsideConfiguredLists(): void {
    $this->createAndSetInstance(['truthy' => ['on'], 'falsy' => ['off']]);

    $this->captureOutputThrows(
      \InvalidArgumentException::class,
      'Discovered value "yes" for "OK?" is not a valid answer. Accepted values: on, off.',
      function (): void {
        Prompty::confirm('OK?', discovered: 'yes');
      },
    );
  }

  #[DataProvider('dataProviderWidgetResolvedAtDepth')]
  #[Group('module:text')]
  #[Group('module:multiselect')]
  #[Group('module:confirm')]
  #[Group('module:select')]
  public function testWidgetResolvedAtDepth(\Closure $call, mixed $expected, array $expected_output): void {
    $r = $this->runWidget(fn(): mixed => $call($this));

    $this->assertSame($expected, $r['result']);

    foreach ($expected_output as $needle) {
      $this->assertStringContainsString($needle, $r['output']);
    }
  }

  public static function dataProviderWidgetResolvedAtDepth(): \Iterator {
    yield 'text' => [
      static fn(self $test): mixed => self::askStep(['depth' => 1, 'open' => [1 => TRUE]], 'text', 'Child name',
        discovered: 'child-val',
      ),
      'child-val',
      ['+  Child name', 'child-val'],
    ];
    yield 'select' => [
      static fn(self $test): mixed => self::askStep(['depth' => 1, 'open' => []], 'select', 'Framework',
        options: ['react' => 'React', 'vue' => 'Vue'],
        discovered: 'react',
      ),
      'react',
      ['React'],
    ];
    yield 'multiselect' => [
      static fn(self $test): mixed => self::askStep(['depth' => 2, 'open' => [1 => TRUE, 2 => TRUE], 'discovered' => 'ts,eslint'], 'multiselect', 'Features',
        options: ['ts' => 'TypeScript', 'eslint' => 'ESLint'],
      ),
      ['ts', 'eslint'],
      ['TypeScript, ESLint'],
    ];
    yield 'confirm' => [
      static fn(self $test): mixed => self::askStep(['depth' => 1, 'open' => []], 'confirm', 'Enable?', discovered: TRUE),
      TRUE,
      ['Yes'],
    ];
  }

  #[DataProvider('dataProviderWidgetStandaloneWithDiscovered')]
  #[Group('module:text')]
  #[Group('module:multiselect')]
  #[Group('module:confirm')]
  #[Group('module:select')]
  public function testWidgetStandaloneWithDiscovered(\Closure $call, mixed $expected, string $expected_output): void {
    $this->createAndSetInstance();

    $r = $this->runWidget(fn(): mixed => $call());

    $this->assertSame($expected, $r['result']);
    $this->assertStringContainsString($expected_output, $r['output']);
  }

  public static function dataProviderWidgetStandaloneWithDiscovered(): \Iterator {
    yield 'text' => [static fn(): mixed => Prompty::text('Name', discovered: 'standalone-val'), 'standalone-val', 'standalone-val'];
    yield 'select' => [static fn(): mixed => Prompty::select('Pick', options: ['a' => 'Alpha', 'b' => 'Beta'], discovered: 'b'), 'b', 'Beta'];
    yield 'multiselect' => [
      static fn(): mixed => Prompty::multiselect('Pick', options: ['a' => 'Alpha', 'b' => 'Beta'], discovered: ['a', 'b']),
      ['a', 'b'],
      'Alpha, Beta',
    ];
    yield 'confirm' => [static fn(): mixed => Prompty::confirm('OK?', discovered: FALSE), FALSE, 'No'];
  }

  #[DataProvider('dataProviderWidgetWithDescription')]
  #[Group('module:text')]
  #[Group('module:multiselect')]
  #[Group('module:confirm')]
  #[Group('module:select')]
  public function testWidgetWithDescription(\Closure $call, mixed $expected, string $expected_output): void {
    $r = $this->runWidget(fn(): mixed => $call($this));

    $this->assertSame($expected, $r['result']);
    $this->assertStringContainsString($expected_output, $r['output']);
  }

  public static function dataProviderWidgetWithDescription(): \Iterator {
    yield 'text' => [
      static fn(self $test): mixed => Prompty::text('Project name', description: 'Used as the directory name.', discovered: 'my-app'),
      'my-app',
      'my-app',
    ];
    yield 'select' => [
      static fn(self $test): mixed => Prompty::select('Framework',
        options: ['react' => 'React'],
        description: 'Pick your framework.',
        discovered: 'react',
      ),
      'react',
      'React',
    ];
    yield 'multiselect' => [
      static fn(self $test): mixed => Prompty::multiselect('Features',
        options: ['ts' => 'TypeScript'],
        description: "Select features.\nSpace to toggle.",
        discovered: ['ts'],
      ),
      ['ts'],
      'TypeScript',
    ];
    yield 'confirm' => [
      static fn(self $test): mixed => Prompty::confirm('Install?', description: 'Runs npm install.', discovered: TRUE),
      TRUE,
      'Yes',
    ];
  }

  #[DataProvider('dataProviderWidgetWithHelpDrawsNoHelp')]
  #[Group('module:text')]
  #[Group('module:multiselect')]
  #[Group('module:confirm')]
  #[Group('module:select')]
  public function testWidgetWithHelpDrawsNoHelp(\Closure $call, mixed $expected, string $expected_output): void {
    $r = $this->runWidget(fn(): mixed => $call($this));

    $this->assertSame($expected, $r['result']);
    $this->assertStringContainsString($expected_output, $r['output']);
    $this->assertStringNotContainsString('Ask the kitchen first.', $r['output']);
  }

  public static function dataProviderWidgetWithHelpDrawsNoHelp(): \Iterator {
    yield 'text' => [
      static fn(self $test): mixed => Prompty::text('Dish name', help: 'Ask the kitchen first.', discovered: 'pear tart'),
      'pear tart',
      'pear tart',
    ];
    yield 'select' => [
      static fn(self $test): mixed => Prompty::select('Course', options: self::COURSES, help: 'Ask the kitchen first.', discovered: 'main'),
      'main',
      'Main',
    ];
    yield 'multiselect' => [
      static fn(self $test): mixed => Prompty::multiselect('Extras', options: self::EXTRAS_PAIR, help: 'Ask the kitchen first.', discovered: ['bread']),
      ['bread'],
      'Bread',
    ];
    yield 'confirm' => [
      static fn(self $test): mixed => Prompty::confirm('Send order?', help: 'Ask the kitchen first.', discovered: TRUE),
      TRUE,
      'Yes',
    ];
  }

  #[Group('module:text')]
  #[Group('module:flow')]
  public function testWidgetsWithNumbering(): void {
    $r = $this->runWidget(fn(): mixed => self::askStep(['number' => '2.1'], 'text', 'Name', discovered: 'val'));

    $this->assertStringContainsString('(2.1)', $r['output']);
  }

  #[DataProvider('dataProviderTextBlankTakesFallback')]
  #[Group('module:text')]
  public function testTextBlankTakesFallback(string $discovered, string $default, string $placeholder, string $expected): void {
    $r = $this->runTextWidget($discovered, $default, $placeholder);

    $this->assertSame($expected, $r['result']);
  }

  public static function dataProviderTextBlankTakesFallback(): \Iterator {
    yield 'placeholder is not an answer' => ['', '', 'pear tart', ''];
    yield 'default only' => ['', 'plum compote', '', 'plum compote'];
    yield 'default wins over placeholder' => ['', 'plum compote', 'pear tart', 'plum compote'];
    yield 'neither stays empty' => ['', '', '', ''];
    yield 'whitespace only' => ['   ', 'pear tart', '', 'pear tart'];
    yield 'tab and newline only' => ["\t\n", 'pear tart', '', 'pear tart'];
    yield 'blank takes default over placeholder' => [' ', 'plum compote', 'pear tart', 'plum compote'];
    yield 'blank with nothing to fall back to' => ['  ', '', '', ''];
  }

  #[DataProvider('dataProviderTextDiscoveredValueIsTrimmed')]
  #[Group('module:text')]
  public function testTextDiscoveredValueIsTrimmed(string $discovered, string $expected): void {
    $r = $this->runTextWidget($discovered, '', 'pear tart');

    $this->assertSame($expected, $r['result']);
  }

  public static function dataProviderTextDiscoveredValueIsTrimmed(): \Iterator {
    yield 'leading space' => ['  onion soup', 'onion soup'];
    yield 'trailing space' => ['onion soup  ', 'onion soup'];
    yield 'both ends' => ['  onion soup  ', 'onion soup'];
    yield 'inner spacing kept' => ['  onion  soup  ', 'onion  soup'];
    yield 'trailing newline' => ["onion soup\n", 'onion soup'];
  }

  #[Group('module:text')]
  public function testTextTrimmedValueIsRendered(): void {
    $r = $this->runTextWidget('  onion soup  ', '', 'pear tart');

    $this->assertStringContainsString('onion soup', $r['output']);
    $this->assertStringNotContainsString('  onion soup  ', $r['output']);
  }

  #[Group('module:text')]
  public function testTextEmptyDiscoveredRendersTheDefault(): void {
    $r = $this->runTextWidget('', 'pear tart', 'e.g. onion soup');

    $this->assertStringContainsString('pear tart', $r['output']);
  }

  #[DataProvider('dataProviderTextBothPathsAgreeOnEmptyAnswer')]
  #[Group('module:text')]
  public function testTextBothPathsAgreeOnEmptyAnswer(string $default, string $placeholder): void {
    $interactive = $this->promptyRun(fn(): mixed => Prompty::text('Dish name',
      default: $default,
      placeholder: $placeholder,
    ), self::KEY_ENTER);

    $discovered = $this->runTextWidget('', $default, $placeholder);

    $this->assertSame($interactive['result'], $discovered['result']);
  }

  public static function dataProviderTextBothPathsAgreeOnEmptyAnswer(): \Iterator {
    yield 'placeholder only' => ['', 'pear tart'];
    yield 'default only' => ['plum compote', ''];
    yield 'default and placeholder' => ['plum compote', 'pear tart'];
    yield 'neither' => ['', ''];
  }

  #[Group('module:text')]
  public function testTextEmptyEnvValueTakesTheDefault(): void {
    $r = $this->runTextWidget(NULL, 'pear tart', 'e.g. onion soup', '');

    $this->assertSame('pear tart', $r['result']);
  }

  #[Group('module:text')]
  public function testTextEnvValueIsTrimmed(): void {
    $r = $this->runTextWidget(NULL, '', 'pear tart', '  walnut loaf  ');

    $this->assertSame('walnut loaf', $r['result']);
  }

  #[Group('module:text')]
  public function testTextNonStringDiscoveredValueSurvives(): void {
    $r = $this->runTextWidget(42, '', 'pear tart');

    $this->assertSame('42', $r['result']);
  }

  #[Group('module:text')]
  public function testTextStringableDiscoveredValue(): void {
    $dish = new class() implements \Stringable {

      public function __toString(): string {
        return 'Pear tart';
      }

    };

    $this->assertSame('Pear tart', $this->runTextWidget($dish)['result']);
  }

  #[DataProvider('dataProviderTextWidgetsRejectDiscoveredArray')]
  #[Group('module:text')]
  public function testTextWidgetsRejectDiscoveredArray(\Closure $call): void {
    $this->expectException(\InvalidArgumentException::class);
    $this->expectExceptionMessage('Discovered value "array" for "Dish name" is not valid. Use text.');

    $this->runWidget($call);
  }

  public static function dataProviderTextWidgetsRejectDiscoveredArray(): \Iterator {
    yield 'text' => [static fn(): mixed => Prompty::text('Dish name', discovered: ['Pear tart'])];

    if (Prompty::has('textarea')) {
      yield 'textarea' => [static fn(): mixed => Prompty::textarea('Dish name', discovered: ['Pear tart'])];
    }

    if (Prompty::has('password')) {
      yield 'password' => [static fn(): mixed => Prompty::password('Dish name', discovered: ['Pear tart'])];
    }

    if (Prompty::has('suggest')) {
      yield 'suggest' => [static fn(): mixed => Prompty::suggest('Dish name', options: ['Pear tart'], discovered: ['Pear tart'])];
    }

    if (Prompty::has('path')) {
      yield 'path' => [static fn(): mixed => Prompty::path('Dish name', discovered: ['Pear tart'])];
    }
  }

  #[DataProvider('dataProviderMultiselectBlankSelectsNothing')]
  #[Group('module:multiselect')]
  public function testMultiselectBlankSelectsNothing(mixed $discovered): void {
    $r = $this->runMultiselectWidget($discovered, NULL, self::EXTRAS_PAIR);

    $this->assertSame([], $r['result']);
  }

  public static function dataProviderMultiselectBlankSelectsNothing(): \Iterator {
    yield 'empty string' => [''];
    yield 'blank string' => ['   '];
    yield 'empty list' => [[]];
    yield 'list of blanks' => [['', ' ']];
  }

  #[DataProvider('dataProviderSelectRejectsBlank')]
  #[Group('module:select')]
  public function testSelectRejectsBlank(string $discovered): void {
    $this->captureOutputThrows(
      \InvalidArgumentException::class,
      'Discovered value "" for "Course" is not a valid option. Available options: starter, main.',
      function () use ($discovered): void {
        Prompty::select('Course', options: self::COURSES, discovered: $discovered);
      },
    );
  }

  public static function dataProviderSelectRejectsBlank(): \Iterator {
    yield 'empty string' => [''];
    yield 'blank string' => ['   '];
  }

  #[DataProvider('dataProviderConfirmRejectsBlank')]
  #[Group('module:confirm')]
  public function testConfirmRejectsBlank(string $discovered): void {
    $this->captureOutputThrows(
      \InvalidArgumentException::class,
      'Discovered value "" for "Send order?" is not a valid answer. Accepted values: 1, true, yes, 0, false, no.',
      function () use ($discovered): void {
        Prompty::confirm('Send order?', discovered: $discovered);
      },
    );
  }

  public static function dataProviderConfirmRejectsBlank(): \Iterator {
    yield 'empty string' => [''];
    yield 'blank string' => ['   '];
    yield 'tab and newline' => ["\t\n"];
  }

  #[Group('module:confirm')]
  public function testConfirmReportsTheTrimmedValue(): void {
    $this->captureOutputThrows(
      \InvalidArgumentException::class,
      'Discovered value "maybe" for "Send order?" is not a valid answer. Accepted values: 1, true, yes, 0, false, no.',
      function (): void {
        Prompty::confirm('Send order?', discovered: '  maybe  ');
      },
    );
  }

  #[Group('module:text')]
  #[Group('module:multiselect')]
  #[Group('module:flow')]
  public function testBlankEnvValueTakesTheSameFallback(): void {
    $this->setEnvVars(['dish' => '', 'extras' => '']);

    $result = NULL;
    $this->captureOutput(function () use (&$result): void {
      $result = Prompty::flow()
        ->text('dish', 'Dish name', default: 'pear tart')
        ->multiselect('extras', 'Extras', options: self::EXTRAS_PAIR)
        ->run(unicode: FALSE);
    });

    $this->assertSame(['dish' => 'pear tart', 'extras' => []], $result);
  }

  #[Group('module:select')]
  #[Group('module:flow')]
  public function testBlankEnvValueIsRejectedWhereNothingMeansNoAnswer(): void {
    $this->setEnvVars(['course' => '']);

    $this->captureOutputThrows(
      \InvalidArgumentException::class,
      'Discovered value "" for "Course" is not a valid option. Available options: starter, main.',
      function (): void {
        Prompty::flow()->select('course', 'Course', options: self::COURSES)->run(unicode: FALSE);
      },
    );
  }

  #[Group('module:select')]
  #[Group('module:flow')]
  public function testUnsetEnvValueIsNotAnAnswerAtAll(): void {
    $this->clearEnvVars(['course']);

    $r = $this->promptyRun(fn(): mixed => Prompty::flow()
      ->select('course', 'Course', options: self::COURSES)
      ->run(unicode: FALSE), self::KEY_ENTER);

    $this->assertSame(['course' => 'starter'], $r['result']);
  }

  #[DataProvider('dataProviderMultiselectDiscoveredArgumentAcceptsCommaSeparatedKeys')]
  #[Group('module:multiselect')]
  public function testMultiselectDiscoveredArgumentAcceptsCommaSeparatedKeys(string $discovered, array $expected): void {
    $r = $this->runMultiselectWidget($discovered);

    $this->assertSame($expected, $r['result']);
  }

  public static function dataProviderMultiselectDiscoveredArgumentAcceptsCommaSeparatedKeys(): \Iterator {
    yield 'single key' => ['bread', ['bread']];
    yield 'two keys' => ['bread,olives', ['bread', 'olives']];
    yield 'every key' => ['bread,olives,herbs', ['bread', 'olives', 'herbs']];
    yield 'spaces around keys' => ['bread, olives', ['bread', 'olives']];
    yield 'reordered to option order' => ['herbs,bread', ['bread', 'herbs']];
    yield 'duplicates removed' => ['olives,bread,olives', ['bread', 'olives']];
    yield 'trailing comma ignored' => ['bread,', ['bread']];
    yield 'doubled comma ignored' => ['bread,,olives', ['bread', 'olives']];
    yield 'empty string means none' => ['', []];
  }

  #[DataProvider('dataProviderMultiselectBothSourcesAgree')]
  #[Group('module:multiselect')]
  public function testMultiselectBothSourcesAgree(string $value): void {
    $argument = $this->runMultiselectWidget($value);
    $env = $this->runMultiselectWidget(NULL, $value);

    $this->assertSame($env['result'], $argument['result']);
  }

  public static function dataProviderMultiselectBothSourcesAgree(): \Iterator {
    yield 'single key' => ['bread'];
    yield 'two keys' => ['bread,olives'];
    yield 'spaces around keys' => ['bread, olives'];
    yield 'trailing comma' => ['bread,'];
    yield 'empty value' => [''];
  }

  #[Group('module:multiselect')]
  public function testMultiselectDiscoveredArgumentRejectsUnknownKeyInList(): void {
    $this->assertWidgetRejects(fn(): mixed => Prompty::multiselect('Extras',
      options: self::EXTRAS_TRIO,
      discovered: 'bread,pickles',
    ), 'Discovered value "pickles" for "Extras" is not a valid option. Available options: bread, olives, herbs.');
  }

  #[Group('module:multiselect')]
  public function testMultiselectListArgumentStillTakesEntriesLiterally(): void {
    $r = $this->runMultiselectWidget(['bread', 'herbs']);

    $this->assertSame(['bread', 'herbs'], $r['result']);
  }

  #[Group('module:multiselect')]
  public function testMultiselectListArgumentReachesOptionKeyHoldingComma(): void {
    $r = $this->runMultiselectWidget(['salt,pepper'], NULL, ['salt,pepper' => 'Salt and pepper', 'herbs' => 'Herbs']);

    $this->assertSame(['salt,pepper'], $r['result']);
  }

  #[Group('module:multiselect')]
  public function testMultiselectCommaFormCannotReachOptionKeyHoldingComma(): void {
    $this->assertWidgetRejects(fn(): mixed => Prompty::multiselect('Extras',
      options: ['salt,pepper' => 'Salt and pepper', 'herbs' => 'Herbs'],
      discovered: 'salt,pepper',
    ), 'Discovered value "salt" for "Extras" is not a valid option. Available options: salt,pepper, herbs.');
  }

  #[Group('module:multiselect')]
  #[Group('module:flow')]
  public function testMultiselectFlowEnvValueStillSplits(): void {
    $this->setEnvVars(['extras' => 'bread,herbs']);
    $result = NULL;

    $this->captureOutput(function () use (&$result): void {
      $result = Prompty::flow()
        ->multiselect('extras', 'Extras', options: self::EXTRAS_TRIO)
        ->run(unicode: FALSE);
    });

    $this->assertNotNull($result);
    $this->assertSame(['bread', 'herbs'], $result['extras']);
  }

}
