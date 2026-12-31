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
 * Tests the key legend an active widget draws under its input.
 */
#[CoversClass(Prompty::class)]
#[CoversClass(PromptyControl::class)]
#[CoversClass(PromptyInputBuffer::class)]
#[CoversClassesThatExtendClass(PromptyControl::class)]
#[Group('unit')]
#[Group('module:base')]
final class PromptyLegendTest extends PromptyTestCase {

  protected const array COURSES = ['starter' => 'Starter', 'main' => 'Main', 'dessert' => 'Dessert'];

  protected const array EXTRAS = ['bread' => 'Bread', 'olives' => 'Olives', 'herbs' => 'Herbs'];

  protected const array DISHES = ['Pear Tart', 'Onion Soup'];

  /**
   * Context of a nested widget with a following sibling.
   */
  protected const array STEP_AT_DEPTH = ['depth' => 1, 'open' => [1 => TRUE]];

  #[DataProvider('dataProviderLegendLines')]
  #[Group('module:text')]
  #[Group('module:textarea')]
  #[Group('module:password')]
  #[Group('module:number')]
  #[Group('module:multiselect')]
  #[Group('module:suggest')]
  #[Group('module:path')]
  #[Group('module:confirm')]
  #[Group('module:pause')]
  #[Group('module:select')]
  public function testLegendLines(string $widget, bool $unicode, array $configure, int $depth, array $open, array $expected): void {
    $this->createAndSetInstance(['unicode' => $unicode, 'ansi' => FALSE, 'legend' => TRUE]);

    if ($configure !== []) {
      Prompty::configure(...$configure);
    }

    $this->assertSame($expected, $this->legendLines($widget, ['depth' => $depth, 'open' => $open]));
  }

  public static function dataProviderLegendLines(): \Iterator {
    yield 'text ascii' => ['text', FALSE, [], 0, [], ['|', '|  enter confirm']];
    yield 'textarea ascii' => ['textarea', FALSE, [], 0, [], ['|', '|  enter new line - ctrl+d submit']];
    yield 'password ascii' => ['password', FALSE, [], 0, [], ['|', '|  enter confirm']];
    yield 'number ascii' => ['number', FALSE, [], 0, [], ['|', '|  up/down change - enter confirm']];
    yield 'select ascii' => ['select', FALSE, [], 0, [], ['|', '|  up/down move - enter confirm']];
    yield 'multiselect ascii' => ['multiselect', FALSE, [], 0, [], ['|', '|  up/down move - space toggle - ctrl+a all - ctrl+r invert - enter confirm']];
    yield 'suggest ascii' => ['suggest', FALSE, [], 0, [], ['|', '|  type to filter - up/down move - enter confirm']];
    yield 'path ascii' => ['path', FALSE, [], 0, [], ['|', '|  type to filter - up/down move - tab complete - enter confirm']];
    yield 'confirm ascii' => ['confirm', FALSE, [], 0, [], ['|', '|  left/right toggle - y/n choose - enter confirm']];
    yield 'pause ascii' => ['pause', FALSE, [], 0, [], ['|', '|  any key continue']];
    yield 'pause enter only ascii' => ['pause_enter', FALSE, [], 0, [], ['|', '|  enter continue']];
    yield 'text unicode' => ['text', TRUE, [], 0, [], ['│', '│  enter confirm']];
    yield 'select unicode' => ['select', TRUE, [], 0, [], ['│', '│  ↑↓ move · enter confirm']];
    yield 'multiselect unicode' => ['multiselect', TRUE, [], 0, [], ['│', '│  ↑↓ move · space toggle · ctrl+a all · ctrl+r invert · enter confirm']];
    yield 'suggest unicode' => ['suggest', TRUE, [], 0, [], ['│', '│  type to filter · ↑↓ move · enter confirm']];
    yield 'confirm unicode' => ['confirm', TRUE, [], 0, [], ['│', '│  ←→ toggle · y/n choose · enter confirm']];
    yield 'nested' => ['select', FALSE, [], 2, [1 => TRUE], ['|  |     ', '|  |     up/down move - enter confirm']];
    yield 'off' => ['select', FALSE, ['legend' => FALSE], 0, [], []];
    yield 'labels reword' => ['select', FALSE, ['labels' => ['legend_move' => 'go', 'legend_enter' => 'return to pick']], 0, [], ['|', '|  up/down go - return to pick']];
    yield 'blank label drops its segment' => ['suggest', FALSE, ['labels' => ['legend_type' => '']], 0, [], ['|', '|  up/down move - enter confirm']];
    yield 'blank move label drops the arrows' => ['select', FALSE, ['labels' => ['legend_move' => '']], 0, [], ['|', '|  enter confirm']];
    yield 'blank toggle label drops the arrows' => ['confirm', FALSE, ['labels' => ['legend_toggle' => '']], 0, [], ['|', '|  y/n choose - enter confirm']];
    yield 'whitespace label drops its segment' => ['multiselect', FALSE, ['labels' => ['legend_space' => '  ']], 0, [], ['|', '|  up/down move - ctrl+a all - ctrl+r invert - enter confirm']];
    yield 'multiselect labels reword' => ['multiselect', FALSE, ['labels' => ['legend_all' => 'ctrl+a everything', 'legend_invert' => 'ctrl+r swap']], 0, [], ['|', '|  up/down move - space toggle - ctrl+a everything - ctrl+r swap - enter confirm']];
    yield 'blank all and invert labels drop their segments' => ['multiselect', FALSE, ['labels' => ['legend_all' => '', 'legend_invert' => '']], 0, [], ['|', '|  up/down move - space toggle - enter confirm']];
    yield 'back key replaces all' => ['multiselect', FALSE, ['back_key' => 'ctrl-a'], 0, [], ['|', '|  up/down move - space toggle - ctrl+r invert - enter confirm']];
    yield 'back key replaces invert' => ['multiselect', FALSE, ['back_key' => 'ctrl-r'], 0, [], ['|', '|  up/down move - space toggle - ctrl+a all - enter confirm']];
    yield 'back key turned off' => ['multiselect', FALSE, ['back_key' => ''], 0, [], ['|', '|  up/down move - space toggle - ctrl+a all - ctrl+r invert - enter confirm']];
    yield 'every label blank draws nothing' => ['text', FALSE, ['labels' => ['legend_enter' => '']], 0, [], []];
    yield 'symbols override' => ['select', FALSE, ['symbols_ascii' => ['legend_vertical' => 'j/k', 'legend_separator' => '/']], 0, [], ['|', '|  j/k move / enter confirm']];
    yield 'control characters are neutralized' => ['text', FALSE, ['labels' => ['legend_enter' => "enter\033[31m\tconfirm"]], 0, [], ['|', '|  enter confirm']];
    yield 'wraps to the width' => ['multiselect', FALSE, ['width' => 24], 0, [], ['|', '|  up/down move - space', '|  toggle - ctrl+a all -', '|  ctrl+r invert - enter', '|  confirm']];
  }

  /**
   * Render the legend of a control.
   *
   * @param string $widget
   *   The widget method, or 'pause_enter' for a pause that takes only Enter.
   * @param array{depth?: int, open?: array<int, bool>} $step
   *   What the context of the step returns.
   *
   * @return string[]
   *   The lines.
   */
  protected function legendLines(string $widget, array $step = []): array {
    $arguments = match ($widget) {
      'select', 'multiselect', 'suggest' => ['options' => self::COURSES],
      'pause_enter' => ['enter_only' => TRUE],
      default => [],
    };

    return $this->callProtectedLines(self::createControl($step, explode('_', $widget)[0], 'Course', ...$arguments), 'legendLines');
  }

  #[Group('module:text')]
  public function testLegendIsDim(): void {
    $this->createAndSetInstance(['unicode' => FALSE, 'ansi' => TRUE, 'legend' => TRUE]);

    $lines = $this->legendLines('text');

    $this->assertCount(2, $lines);
    $this->assertStringContainsString("\033[2menter confirm\033[0m", $lines[1]);
  }

  #[DataProvider('dataProviderWidgetDrawsLegend')]
  #[Group('module:text')]
  #[Group('module:multiselect')]
  #[Group('module:suggest')]
  #[Group('module:confirm')]
  #[Group('module:pause')]
  #[Group('module:select')]
  public function testWidgetDrawsLegend(\Closure $widget, array $step, string $expected): void {
    $r = $this->promptyRun(fn(): mixed => $widget($step), self::KEY_ESCAPE, ['legend' => TRUE]);

    $this->assertNull($r['result']);
    $this->assertSame(1, substr_count($r['output'], $expected));
  }

  public static function dataProviderWidgetDrawsLegend(): \Iterator {
    $text = static fn(array $step): mixed => self::askStep($step, 'text', 'Dish name', placeholder: 'pear tart');
    $select = static fn(array $step): mixed => self::askStep($step, 'select', 'Course', options: self::COURSES);
    $multiselect = static fn(array $step): mixed => self::askStep($step, 'multiselect', 'Extras', options: self::EXTRAS);
    $suggest = static fn(array $step): mixed => self::askStep($step, 'suggest', 'Dish', options: self::DISHES);
    $confirm = static fn(array $step): mixed => self::askStep($step, 'confirm', 'Send order?');
    $pause = static fn(array $step): mixed => self::askStep($step, 'pause', 'Press any key to start the order...');
    $pause_enter = static fn(array $step): mixed => self::askStep($step, 'pause', 'Press Enter to send the order to the kitchen', enter_only: TRUE);

    yield 'text' => [$text, [], "|  pear tart█\n|\n|  enter confirm\n|\n"];
    yield 'text nested' => [$text, self::STEP_AT_DEPTH, "|  |  pear tart█\n|  |  \n|  |  enter confirm\n|  |  \n"];
    yield 'select' => [$select, [], "|  ( ) Dessert\n|\n|  up/down move - enter confirm\n|\n"];
    yield 'select nested' => [$select, self::STEP_AT_DEPTH, "|  |    ( ) Dessert\n|  |  \n|  |  up/down move - enter confirm\n|  |  \n"];
    yield 'multiselect' => [$multiselect, [], "|  [ ] Herbs\n|\n|  up/down move - space toggle - ctrl+a all - ctrl+r invert - enter confirm\n|\n"];
    yield 'multiselect nested' => [$multiselect, self::STEP_AT_DEPTH, "|  |    [ ] Herbs\n|  |  \n|  |  up/down move - space toggle - ctrl+a all - ctrl+r invert - enter confirm\n|  |  \n"];
    yield 'suggest' => [$suggest, [], "|  Onion Soup\n|\n|  type to filter - up/down move - enter confirm\n|\n"];
    yield 'suggest nested' => [$suggest, self::STEP_AT_DEPTH, "|  |    Onion Soup\n|  |  \n|  |  type to filter - up/down move - enter confirm\n|  |  \n"];
    yield 'confirm' => [$confirm, [], "|  (*) Yes / ( ) No\n|\n|  left/right toggle - y/n choose - enter confirm\n|\n"];
    yield 'confirm nested' => [$confirm, self::STEP_AT_DEPTH, "|  |  (*) Yes / ( ) No\n|  |  \n|  |  left/right toggle - y/n choose - enter confirm\n|  |  \n"];
    yield 'pause' => [$pause, [], "o  Press any key to start the order...\n|\n|  any key continue\n|\n"];
    yield 'pause nested' => [$pause, self::STEP_AT_DEPTH, "|  o  Press any key to start the order...\n|  |  \n|  |  any key continue\n|  |  \n"];
    yield 'pause enter only' => [$pause_enter, [], "o  Press Enter to send the order to the kitchen\n|\n|  enter continue\n|\n"];
  }

  #[DataProvider('dataProviderWidgetDrawsNoLegendByDefault')]
  #[Group('module:text')]
  #[Group('module:multiselect')]
  #[Group('module:suggest')]
  #[Group('module:confirm')]
  #[Group('module:pause')]
  #[Group('module:select')]
  public function testWidgetDrawsNoLegendByDefault(\Closure $widget): void {
    $r = $this->promptyRun(fn(): mixed => $widget(), self::KEY_ESCAPE);

    $this->assertStringNotContainsString('enter confirm', $r['output']);
    $this->assertStringNotContainsString('continue', $r['output']);
  }

  public static function dataProviderWidgetDrawsNoLegendByDefault(): \Iterator {
    yield 'text' => [static fn(): mixed => Prompty::text('Dish name')];
    yield 'select' => [static fn(): mixed => Prompty::select('Course', options: self::COURSES)];
    yield 'multiselect' => [static fn(): mixed => Prompty::multiselect('Extras', options: self::EXTRAS)];
    yield 'suggest' => [static fn(): mixed => Prompty::suggest('Dish', options: self::DISHES)];
    yield 'confirm' => [static fn(): mixed => Prompty::confirm('Send order?')];
    yield 'pause' => [static fn(): mixed => Prompty::pause('Press any key to start the order...')];
  }

  #[Group('module:select')]
  public function testLegendSitsAfterHelp(): void {
    $r = $this->promptyRun(fn(): mixed => Prompty::select('Course', options: self::COURSES, help: 'Where the dish sits in the meal.'), self::KEY_ESCAPE, ['legend' => TRUE]);

    $this->assertStringContainsString("|  ( ) Dessert\n|\n|  Where the dish sits in the meal.\n|\n|  up/down move - enter confirm\n|\n", $r['output']);
  }

  #[Group('module:text')]
  public function testLegendSitsAfterError(): void {
    $r = $this->promptyRun(fn(): mixed => Prompty::text('Dish name', required: TRUE), self::KEY_ENTER . self::KEY_ESCAPE, ['legend' => TRUE]);

    $this->assertStringContainsString("|  █\n|  ! Required.\n|\n|  enter confirm\n|\n", $r['output']);
  }

  #[Group('module:text')]
  public function testCompletedLineDrawsNoLegend(): void {
    $r = $this->promptyRun(fn(): mixed => Prompty::text('Dish name'), 'pear tart' . self::KEY_ENTER, ['legend' => TRUE]);

    $this->assertSame('pear tart', $r['result']);
    $completed_at = strrpos($r['output'], "+  Dish name\n");
    $this->assertNotFalse($completed_at);
    $this->assertSame("+  Dish name\n|  pear tart\n|\n", substr($r['output'], $completed_at));
  }

  #[Group('module:text')]
  public function testCancelledLineDrawsNoLegend(): void {
    $r = $this->promptyRun(fn(): mixed => Prompty::text('Dish name'), 'pear' . self::KEY_ESCAPE, ['legend' => TRUE]);

    $this->assertNull($r['result']);
    $cancelled_at = strrpos($r['output'], "o  Dish name\n");
    $this->assertNotFalse($cancelled_at);
    $this->assertStringNotContainsString('enter confirm', substr($r['output'], $cancelled_at));
  }

  #[Group('module:text')]
  public function testDiscoveredAnswerDrawsNoLegend(): void {
    $r = $this->promptyRun(fn(): mixed => Prompty::text('Dish name', discovered: 'pear tart'), '', ['legend' => TRUE]);

    $this->assertSame('pear tart', $r['result']);
    $this->assertStringNotContainsString('enter confirm', $r['output']);
  }

  #[Group('module:confirm')]
  public function testConfigureTurnsLegendOn(): void {
    Prompty::configure(unicode: FALSE, legend: TRUE);
    $this->promptyInput(self::KEY_ESCAPE);

    $output = $this->captureOutput(function (): void {
      Prompty::confirm('Send order?');
    });

    $this->assertStringContainsString('left/right toggle - y/n choose - enter confirm', $output);
  }

  #[Group('module:text')]
  #[Group('module:flow')]
  public function testFlowTurnsLegendOnForItsSteps(): void {
    $this->createAndSetInstance(['unicode' => FALSE]);
    $this->promptyInput('pear tart' . self::KEY_ENTER . self::KEY_ESCAPE);

    $flow = $this->captureOutput(function (): void {
      Prompty::flow()->text('dish', 'Dish name')->run(legend: TRUE);
    });

    $after = $this->captureOutput(function (): void {
      Prompty::text('Guest name');
    });

    $this->assertStringContainsString('enter confirm', $flow);
    $this->assertStringNotContainsString('enter confirm', $after);
    $this->assertFalse(Prompty::config()['legend']);
  }

}
