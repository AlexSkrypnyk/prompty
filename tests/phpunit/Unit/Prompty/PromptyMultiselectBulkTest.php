<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty\Tests\Unit\Prompty;

use AlexSkrypnyk\Prompty\Prompty;
use AlexSkrypnyk\Prompty\PromptyControl;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversClassesThatExtendClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the keys that check every option of a multiselect or invert them.
 */
#[CoversClass(Prompty::class)]
#[CoversClass(PromptyControl::class)]
#[CoversClassesThatExtendClass(PromptyControl::class)]
#[Group('unit')]
#[Group('module:multiselect')]
final class PromptyMultiselectBulkTest extends PromptyTestCase {

  protected const array EXTRAS = ['bread' => 'Bread', 'olives' => 'Olives', 'herbs' => 'Herbs', 'butter' => 'Butter'];

  /**
   * Tests the answer after the keys, in each order.
   *
   * @param string $keystrokes
   *   The keys to press before Enter.
   * @param list<string> $default
   *   The option keys checked first.
   * @param string|\Closure $order
   *   The order of the answer.
   * @param list<string> $expected
   *   The answer.
   */
  #[DataProvider('dataProviderBulkKeys')]
  public function testBulkKeys(string $keystrokes, array $default, string|\Closure $order, array $expected): void {
    $r = $this->promptyRun(fn(): mixed => Prompty::multiselect('Extras', options: self::EXTRAS, default: $default, order: $order), $keystrokes . self::KEY_ENTER);

    $this->assertSame($expected, $r['result']);
  }

  public static function dataProviderBulkKeys(): \Iterator {
    $all = ['bread', 'olives', 'herbs', 'butter'];
    $some = ['herbs', 'bread'];
    $a = self::KEY_CTRL_A;
    $r = self::KEY_CTRL_R;

    yield 'all, none checked' => [$a, [], 'options', $all];
    yield 'all, some checked' => [$a, $some, 'options', $all];
    yield 'all, every option checked' => [$a, $all, 'options', []];
    yield 'all, every option checked in another order' => [$a, array_reverse($all), 'selection', []];
    yield 'all twice, some checked' => [$a . $a, $some, 'options', []];
    yield 'all 3 times' => [$a . $a . $a, $some, 'options', $all];
    yield 'all, then 1 unchecked' => [$a . self::KEY_SPACE, [], 'options', ['olives', 'herbs', 'butter']];
    yield 'all keeps the focus' => [self::KEY_DOWN . $a . self::KEY_SPACE, [], 'options', ['bread', 'herbs', 'butter']];

    yield 'all, default order' => [$a, $some, 'default', ['herbs', 'bread', 'olives', 'butter']];
    yield 'all, selection order' => [$a, $some, 'selection', ['herbs', 'bread', 'olives', 'butter']];
    yield 'all twice and again, selection order' => [$a . $a . $a, $some, 'selection', $all];
    yield 'all, comparator' => [$a, $some, strcmp(...), ['bread', 'butter', 'herbs', 'olives']];

    yield 'invert, none checked' => [$r, [], 'options', $all];
    yield 'invert, some checked' => [$r, $some, 'options', ['olives', 'butter']];
    yield 'invert, every option checked' => [$r, $all, 'options', []];
    yield 'invert, default order' => [$r, $some, 'default', ['olives', 'butter']];
    yield 'invert, selection order' => [$r, ['butter', 'bread'], 'selection', ['olives', 'herbs']];
    yield 'invert twice, options order' => [$r . $r, $some, 'options', ['bread', 'herbs']];
    yield 'invert twice, default order' => [$r . $r, $some, 'default', $some];
    yield 'invert twice, selection order' => [$r . $r, $some, 'selection', ['bread', 'herbs']];
    yield 'invert, comparator' => [$r, $some, strcmp(...), ['butter', 'olives']];
    yield 'invert, then all' => [$r . $a, $some, 'selection', ['olives', 'butter', 'bread', 'herbs']];
  }

  /**
   * Tests that the keys leave a disabled option unchecked.
   *
   * @param string $keystrokes
   *   The keys to press before Enter.
   * @param list<string> $default
   *   The option keys checked first.
   * @param list<string> $expected
   *   The answer.
   */
  #[DataProvider('dataProviderBulkKeysSkipDisabledOptions')]
  public function testBulkKeysSkipDisabledOptions(string $keystrokes, array $default, array $expected): void {
    $r = $this->promptyRun(fn(): mixed => Prompty::multiselect('Extras', options: self::EXTRAS, default: $default, disabled: ['olives' => 'Sold out']), $keystrokes . self::KEY_ENTER);

    $this->assertSame($expected, $r['result']);
  }

  public static function dataProviderBulkKeysSkipDisabledOptions(): \Iterator {
    yield 'all' => [self::KEY_CTRL_A, [], ['bread', 'herbs', 'butter']];
    yield 'all, every enabled option checked' => [self::KEY_CTRL_A, ['bread', 'herbs', 'butter'], []];
    yield 'invert' => [self::KEY_CTRL_R, ['herbs'], ['bread', 'butter']];
  }

  public function testBulkKeysWithNumericOptionKeys(): void {
    $r = $this->promptyRun(fn(): mixed => Prompty::multiselect('Seats', options: [4 => 'Seat 4', 7 => 'Seat 7', 12 => 'Seat 12'], default: [7]), self::KEY_CTRL_R . self::KEY_ENTER);

    $this->assertSame(['4', '12'], $r['result']);
  }

  public function testBulkKeysReachOptionsOutsideTheWindow(): void {
    $r = $this->promptyRun(fn(): mixed => Prompty::multiselect('Extras', options: self::EXTRAS, scroll: 2), self::KEY_CTRL_A . self::KEY_ENTER);

    $this->assertSame(array_keys(self::EXTRAS), $r['result']);
  }

  #[DataProvider('dataProviderBackKeyWinsOutsideFlow')]
  public function testBackKeyWinsOutsideFlow(string $back_key, string $keystrokes, array $expected): void {
    $r = $this->promptyRun(fn(): mixed => Prompty::multiselect('Extras', options: self::EXTRAS, default: ['bread']), $keystrokes . self::KEY_ENTER, ['back_key' => $back_key]);

    $this->assertSame($expected, $r['result']);
  }

  public static function dataProviderBackKeyWinsOutsideFlow(): \Iterator {
    yield 'all' => ['ctrl-a', self::KEY_CTRL_A, ['bread']];
    yield 'invert' => ['ctrl-r', self::KEY_CTRL_R, ['bread']];
    yield 'all under the other key' => ['ctrl-r', self::KEY_CTRL_A, ['bread', 'olives', 'herbs', 'butter']];
    yield 'invert under the other key' => ['ctrl-a', self::KEY_CTRL_R, ['olives', 'herbs', 'butter']];
  }

  #[DataProvider('dataProviderBackKeyWinsInFlow')]
  #[Group('module:flow')]
  public function testBackKeyWinsInFlow(string $back_key, string $byte): void {
    $r = $this->promptyRun(fn(): mixed => Prompty::flow()
      ->multiselect('extras', 'Extras', options: self::EXTRAS)
      ->multiselect('sides', 'Sides', options: self::EXTRAS)
      ->run(unicode: FALSE, back_key: $back_key),
      // On the first step the key does nothing. On the second it reopens the
      // first.
      $byte . self::KEY_ENTER . $byte . self::KEY_SPACE . self::KEY_ENTER . self::KEY_ENTER);

    $this->assertSame(['extras' => ['bread'], 'sides' => []], $r['result']);
  }

  public static function dataProviderBackKeyWinsInFlow(): \Iterator {
    yield 'all' => ['ctrl-a', self::KEY_CTRL_A];
    yield 'invert' => ['ctrl-r', self::KEY_CTRL_R];
  }

}
