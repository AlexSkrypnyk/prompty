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
 * Tests the default as the pre-filled value and the placeholder as a hint.
 */
#[CoversClass(Prompty::class)]
#[CoversClass(PromptyControl::class)]
#[CoversClass(PromptyInputBuffer::class)]
#[CoversClassesThatExtendClass(PromptyControl::class)]
#[Group('unit')]
#[Group('module:base')]
final class PromptyDefaultTest extends PromptyTestCase {

  protected const array COURSES = ['starter' => 'Starter', 'main' => 'Main', 'dessert' => 'Dessert'];

  protected const array EXTRAS = ['bread' => 'Bread', 'olives' => 'Olives', 'herbs' => 'Herbs'];

  protected const array DISHES = ['Pear Tart', 'Plum Compote', 'Onion Soup'];

  #[DataProvider('dataProviderDefaultIsTheSameAnswerInBothModes')]
  #[Group('module:text')]
  #[Group('module:multiselect')]
  #[Group('module:suggest')]
  #[Group('module:confirm')]
  #[Group('module:select')]
  public function testDefaultIsTheSameAnswerInBothModes(\Closure $widget, mixed $expected): void {
    $interactive = $this->promptyRun(fn(): mixed => $widget($this->defaultCtx()), self::KEY_ENTER);
    $non_interactive = $this->promptyRun(fn(): mixed => $widget($this->defaultCtx()), '', ['interactive' => FALSE]);

    $this->assertSame($expected, $interactive['result']);
    $this->assertSame($expected, $non_interactive['result']);
  }

  public static function dataProviderDefaultIsTheSameAnswerInBothModes(): \Iterator {
    yield 'text' => [static fn(array $ctx): mixed => Prompty::text('Dish name', default: 'pear tart', placeholder: 'e.g. onion soup', ctx: $ctx), 'pear tart'];
    yield 'text without a default' => [static fn(array $ctx): mixed => Prompty::text('Dish name', placeholder: 'e.g. onion soup', ctx: $ctx), ''];
    yield 'suggest' => [static fn(array $ctx): mixed => Prompty::suggest('Dish', options: self::DISHES, default: 'Plum Compote', placeholder: 'e.g. Onion Soup', ctx: $ctx), 'Plum Compote'];
    yield 'suggest without a default' => [static fn(array $ctx): mixed => Prompty::suggest('Dish', options: self::DISHES, placeholder: 'e.g. Onion Soup', ctx: $ctx), ''];
    yield 'select' => [static fn(array $ctx): mixed => Prompty::select('Course', options: self::COURSES, default: 'dessert', ctx: $ctx), 'dessert'];
    yield 'select without a default' => [static fn(array $ctx): mixed => Prompty::select('Course', options: self::COURSES, ctx: $ctx), 'starter'];
    yield 'multiselect' => [static fn(array $ctx): mixed => Prompty::multiselect('Extras', options: self::EXTRAS, default: ['bread', 'herbs'], ctx: $ctx), ['bread', 'herbs']];
    yield 'multiselect without a default' => [static fn(array $ctx): mixed => Prompty::multiselect('Extras', options: self::EXTRAS, ctx: $ctx), []];
    yield 'confirm' => [static fn(array $ctx): mixed => Prompty::confirm('Send order?', default: FALSE, ctx: $ctx), FALSE];
    yield 'confirm without a default' => [static fn(array $ctx): mixed => Prompty::confirm('Send order?', ctx: $ctx), TRUE];
  }

  #[DataProvider('dataProviderBlankDiscoveredTakesTheDefault')]
  #[Group('module:text')]
  #[Group('module:suggest')]
  public function testBlankDiscoveredTakesTheDefault(\Closure $widget, bool $is_interactive, string $expected): void {
    $r = $this->promptyRun(fn(): mixed => $widget($this->defaultCtx()), '', ['interactive' => $is_interactive]);

    $this->assertSame($expected, $r['result']);
  }

  public static function dataProviderBlankDiscoveredTakesTheDefault(): \Iterator {
    $text = static fn(string $default): \Closure => static fn(array $ctx): mixed => Prompty::text('Dish name', default: $default, placeholder: 'e.g. onion soup', discovered: '  ', ctx: $ctx);
    $suggest = static fn(string $default): \Closure => static fn(array $ctx): mixed => Prompty::suggest('Dish', options: self::DISHES, default: $default, placeholder: 'e.g. Onion Soup', discovered: '', ctx: $ctx);

    yield 'text, interactive' => [$text('pear tart'), TRUE, 'pear tart'];
    yield 'text, non-interactive' => [$text('pear tart'), FALSE, 'pear tart'];
    yield 'text without a default' => [$text(''), TRUE, ''];
    yield 'suggest, interactive' => [$suggest('Plum Compote'), TRUE, 'Plum Compote'];
    yield 'suggest, non-interactive' => [$suggest('Plum Compote'), FALSE, 'Plum Compote'];
    yield 'suggest without a default' => [$suggest(''), FALSE, ''];
  }

  #[DataProvider('dataProviderPlaceholderIsDrawnAndNeverAnswers')]
  #[Group('module:text')]
  #[Group('module:suggest')]
  public function testPlaceholderIsDrawnAndNeverAnswers(\Closure $widget, string $keystrokes, string $expected): void {
    $r = $this->promptyRun(fn(): mixed => $widget($this->defaultCtx()), $keystrokes . self::KEY_ENTER);

    $this->assertSame($expected, $r['result']);
    $this->assertStringContainsString('|  e.g. onion soup█', $r['output']);
  }

  public static function dataProviderPlaceholderIsDrawnAndNeverAnswers(): \Iterator {
    $text = static fn(string $default = ''): \Closure => static fn(array $ctx): mixed => Prompty::text('Dish name', default: $default, placeholder: 'e.g. onion soup', ctx: $ctx);
    $suggest = static fn(string $default = ''): \Closure => static fn(array $ctx): mixed => Prompty::suggest('Dish', options: self::DISHES, default: $default, placeholder: 'e.g. onion soup', ctx: $ctx);

    yield 'text empty submit' => [$text(), '', ''];
    yield 'text cleared default' => [$text('tart'), str_repeat(self::KEY_BACKSPACE, 4), ''];
    yield 'suggest empty submit' => [$suggest(), '', ''];
    yield 'suggest cleared default' => [$suggest('Pear Tart'), str_repeat(self::KEY_BACKSPACE, 9), ''];
  }

  #[DataProvider('dataProviderFirstKeyOnTheDefault')]
  #[Group('module:text')]
  #[Group('module:suggest')]
  public function testFirstKeyOnTheDefault(string $keystrokes, string $expected): void {
    $text = $this->promptyRun(fn(): mixed => Prompty::text('Dish name', default: 'pear tart', ctx: $this->defaultCtx()), $keystrokes . self::KEY_ENTER);
    $suggest = $this->promptyRun(fn(): mixed => Prompty::suggest('Dish', options: self::DISHES, default: 'pear tart', ctx: $this->defaultCtx()), $keystrokes . self::KEY_ENTER);

    $this->assertSame($expected, $text['result']);
    $this->assertSame($expected, $suggest['result']);
  }

  public static function dataProviderFirstKeyOnTheDefault(): \Iterator {
    yield 'enter submits the default' => ['', 'pear tart'];
    yield 'typed text replaces the default' => ['plum', 'plum'];
    yield 'space replaces the default' => [self::KEY_SPACE . 'plum', ' plum'];
    yield 'utf8 character replaces the default' => ["\u{0105}", "\u{0105}"];
    yield 'end keeps the default to append to' => [self::KEY_END . 's', 'pear tarts'];
    yield 'right keeps the default to append to' => [self::KEY_RIGHT . 's', 'pear tarts'];
    yield 'left keeps the default to edit' => [self::KEY_LEFT . 'x', 'pear tarxt'];
    yield 'home keeps the default to edit' => [self::KEY_HOME . 'ripe ', 'ripe pear tart'];
    yield 'backspace keeps the default to edit' => [self::KEY_BACKSPACE . 's', 'pear tars'];
    yield 'delete keeps the default to append to' => [self::KEY_DELETE . 's', 'pear tarts'];
    yield 'tab leaves the default untouched' => [self::KEY_TAB . 'plum', 'plum'];
    yield 'typing after an edit inserts' => [self::KEY_BACKSPACE . 'ts', 'pear tarts'];
  }

  #[Group('module:text')]
  public function testTextUpLeavesTheDefaultUntouched(): void {
    $r = $this->promptyRun(fn(): mixed => Prompty::text('Dish name', default: 'pear tart', ctx: $this->defaultCtx()), self::KEY_UP . 'plum' . self::KEY_ENTER);

    $this->assertSame('plum', $r['result']);
  }

  #[Group('module:suggest')]
  public function testSuggestBrowsingLeavesTheDefaultUntouched(): void {
    $r = $this->promptyRun(fn(): mixed => Prompty::suggest('Dish', options: self::DISHES, default: 'Pear Tart', ctx: $this->defaultCtx()), self::KEY_DOWN . self::KEY_UP . 'Plum' . self::KEY_ENTER);

    $this->assertSame('Plum', $r['result']);
  }

  #[Group('module:suggest')]
  public function testSuggestTypingTheDefaultClearsTheFocus(): void {
    $r = $this->promptyRun(fn(): mixed => Prompty::suggest('Dish', options: self::DISHES, default: 'p', ctx: $this->defaultCtx()), self::KEY_DOWN . 'p' . self::KEY_ENTER);

    $this->assertSame('p', $r['result']);
  }

  #[DataProvider('dataProviderSteppingBackEditsTheEarlierAnswer')]
  #[Group('module:text')]
  #[Group('module:step-back')]
  #[Group('module:flow')]
  public function testSteppingBackEditsTheEarlierAnswer(string $keystrokes, string $expected): void {
    $result = NULL;
    $this->promptyRunScript(function () use (&$result): void {
      $result = Prompty::flow()
        ->text('dish', 'Dish name', default: 'pear tart')
        ->text('note', 'Kitchen note')
        ->run();
    }, $keystrokes . self::KEY_CTRL_U . 's' . self::KEY_ENTER . 'no nuts' . self::KEY_ENTER);

    $this->assertSame(['dish' => $expected, 'note' => 'no nuts'], $result);
  }

  public static function dataProviderSteppingBackEditsTheEarlierAnswer(): \Iterator {
    yield 'accepted default' => [self::KEY_ENTER, 'pear tarts'];
    yield 'typed answer' => ['plum' . self::KEY_ENTER, 'plums'];
  }

  #[DataProvider('dataProviderFlowClosureDefault')]
  #[Group('module:text')]
  #[Group('module:flow')]
  public function testFlowClosureDefault(bool $is_interactive, string $keystrokes, array $expected): void {
    $result = NULL;
    $this->promptyRunScript(function () use (&$result, $is_interactive): void {
      $result = Prompty::flow()
        ->text('dish', 'Dish name', default: 'Pear Tart')
        ->text('ticket', 'Ticket name', default: fn(array $answers): string => strtolower(str_replace(' ', '_', (string) $answers['dish'])), validate: static fn(string $answer): ?string => $answer === '' ? 'Name the ticket.' : NULL)
        ->run(interactive: $is_interactive);
    }, $keystrokes);

    $this->assertSame($expected, $result);
  }

  public static function dataProviderFlowClosureDefault(): \Iterator {
    yield 'non-interactive' => [FALSE, '', ['dish' => 'Pear Tart', 'ticket' => 'pear_tart']];
    yield 'interactive, both accepted' => [TRUE, self::KEY_ENTER . self::KEY_ENTER, ['dish' => 'Pear Tart', 'ticket' => 'pear_tart']];
    yield 'interactive, dish replaced' => [TRUE, 'Plum Compote' . self::KEY_ENTER . self::KEY_ENTER, ['dish' => 'Plum Compote', 'ticket' => 'plum_compote']];
  }

}
