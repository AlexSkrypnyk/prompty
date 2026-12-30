<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty\Tests\Unit\Prompty;

use AlexSkrypnyk\Prompty\Prompty;
use AlexSkrypnyk\Prompty\PromptyBanner;
use AlexSkrypnyk\Prompty\PromptyControl;
use AlexSkrypnyk\Prompty\PromptyInputBuffer;
use AlexSkrypnyk\Prompty\PromptyLayout;
use AlexSkrypnyk\Prompty\PromptyNote;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversClassesThatExtendClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests for the configured 'indent' spacing at every nesting depth.
 */
#[CoversClass(Prompty::class)]
#[CoversClass(PromptyBanner::class)]
#[CoversClass(PromptyControl::class)]
#[CoversClass(PromptyInputBuffer::class)]
#[CoversClass(PromptyLayout::class)]
#[CoversClass(PromptyNote::class)]
#[CoversClassesThatExtendClass(PromptyControl::class)]
#[Group('unit')]
#[Group('module:base')]
final class PromptyIndentTest extends PromptyTestCase {

  /**
   * Context of a nested widget with a following sibling.
   */
  protected const array STEP_NESTED = ['depth' => 1, 'open' => [1 => TRUE]];

  /**
   * Spacing with an indent wider than the default 2 spaces.
   */
  protected const array SPACING = ['indent' => '    ', 'hint_indent' => '    ', 'hint_cont' => '      '];

  #[DataProvider('dataProviderPrefixes')]
  public function testPrefixes(string $indent, int $depth, array $open, string $label, string $body): void {
    $p = $this->createInstance(['ansi' => FALSE, 'spacing' => ['indent' => $indent] + self::SPACING]);

    $layout = $this->promptyRuntime($p)->layout;

    $this->assertSame(['|' . $label . 'o' . $indent . 'Dish'], $layout->label('Dish', 'active', 'cyan', $depth, $open));
    $this->assertSame('|' . $body, $layout->gutter($depth, $open));
  }

  public static function dataProviderPrefixes(): \Iterator {
    yield 'wide, depth 1, open' => ['    ', 1, [1 => TRUE], '    ', '    |    '];
    yield 'wide, depth 1, last' => ['    ', 1, [], '    ', '         '];
    yield 'wide, depth 2, open' => ['    ', 2, [1 => TRUE, 2 => TRUE], '    |    ', '    |    |    '];
    yield 'wide, depth 2, open at 2 only' => ['    ', 2, [2 => TRUE], '         ', '         |    '];
    yield 'narrow, depth 2, open at 1 only' => [' ', 2, [1 => TRUE], ' | ', ' |   '];
    yield 'none, depth 2, open' => ['', 2, [1 => TRUE, 2 => TRUE], '|', '||'];
    yield 'visible characters, depth 1, open' => ['..', 1, [1 => TRUE], '..', '..|..'];
  }

  /**
   * Tests a wrapped label and the body below it start at the same column.
   */
  #[DataProvider('dataProviderLabelAlignsWithBody')]
  public function testLabelAlignsWithBody(string $indent, int $depth, array $expected): void {
    $p = $this->createInstance(['ansi' => FALSE, 'width' => 29, 'spacing' => ['indent' => $indent] + self::SPACING]);

    $this->assertSame($expected, $this->promptyRuntime($p)->layout->completed('Dish for the second table', 'Pear tart', $depth, []));
  }

  public static function dataProviderLabelAlignsWithBody(): \Iterator {
    yield 'narrow, depth 0' => [' ', 0, ['+ Dish for the second table', '| Pear tart', '|']];
    yield 'wide, depth 0' => ['    ', 0, ['+    Dish for the second', '|    table', '|    Pear tart', '|']];
    yield 'narrow, depth 1' => [' ', 1, ['| + Dish for the second table', '|   Pear tart', '|   ']];
    yield 'wide, depth 1' => ['    ', 1, ['|    +    Dish for the second', '|         table', '|         Pear tart', '|         ']];
    yield 'wide, depth 2' => ['    ', 2, ['|         +    Dish for the', '|              second table', '|              Pear tart', '|              ']];
  }

  #[Group('module:text')]
  public function testNestedText(): void {
    $this->assertNestedOutput([
      '|    o    Dish name',
      '|    |    Written on the ticket.',
      '|    |    ',
      '|    |    pear tart█',
      '|    |    ',
      '|    |    Press enter.',
      '|    |    ',
      '|    o    Dish name',
      '|    |    Written on the ticket.',
      '|    |    ',
      '|    |    pear tart█',
      '|    |    ! Ask the kitchen first.',
      '|    |    ',
      '|    |    Press enter.',
      '|    |    ',
      '|    o    Dish name',
      '|    |    pear tart (cancelled)',
      '|    |    ',
    ], static fn(): mixed => self::askStep(self::STEP_NESTED, 'text', 'Dish name', default: 'pear tart', description: 'Written on the ticket.', help: 'Press enter.', validate: static fn(): string => 'Ask the kitchen first.'), self::KEY_ENTER . self::KEY_ESCAPE);
  }

  #[Group('module:select')]
  public function testNestedSelect(): void {
    $this->assertNestedOutput([
      '|    o    Course',
      '|    |    ',
      '|    |    > (*) Starter',
      '|    |        --> Comes out first.',
      '|    |          Served warm.',
      '|    |      ( ) Main',
      '|    |    ',
      '|    +    Course',
      '|    |    Starter',
      '|    |    ',
    ], static fn(): mixed => self::askStep(self::STEP_NESTED, 'select', 'Course', options: ['starter' => 'Starter', 'main' => 'Main'], hints: ['starter' => "Comes out first.\nServed warm."]), self::KEY_ENTER);
  }

  #[Group('module:multiselect')]
  public function testNestedMultiselect(): void {
    $this->assertNestedOutput([
      '|    o    Extras',
      '|    |    ',
      '|    |    ',
      '|    |    > [x] Bread',
      '|    |        --> Cut at the table.',
      '|    |      v 1 more',
      '|    |    ',
      '|    +    Extras',
      '|    |    Bread',
      '|    |    ',
    ], static fn(): mixed => self::askStep(self::STEP_NESTED, 'multiselect', 'Extras', options: ['bread' => 'Bread', 'olives' => 'Olives'], default: ['bread'], hints: ['bread' => 'Cut at the table.'], scroll: 1), self::KEY_ENTER);
  }

  #[Group('module:suggest')]
  public function testNestedSuggest(): void {
    $this->assertNestedOutput([
      '|    o    Dish name',
      '|    |    ',
      '|    |    p█',
      '|    |      Pear tart',
      '|    |      Plum compote',
      '|    |    ',
      '|    +    Dish name',
      '|    |    p',
      '|    |    ',
    ], static fn(): mixed => self::askStep(self::STEP_NESTED, 'suggest', 'Dish name', options: ['Pear tart', 'Plum compote', 'Bread'], default: 'p'), self::KEY_ENTER);
  }

  #[Group('module:confirm')]
  public function testNestedConfirm(): void {
    $this->assertNestedOutput([
      '|    o    Send the order?',
      '|    |    ',
      '|    |    (*) Yes / ( ) No',
      '|    |    ',
      '|    +    Send the order?',
      '|    |    Yes',
      '|    |    ',
    ], static fn(): mixed => self::askStep(self::STEP_NESTED, 'confirm', 'Send the order?'), self::KEY_ENTER);
  }

  #[Group('module:pause')]
  public function testNestedPause(): void {
    $this->assertNestedOutput([
      '|    o    Press any key',
      '|    |    The kitchen is closed.',
      '|    |    ',
      '|    +    Press any key',
      '|    |    ',
    ], static fn(): mixed => self::askStep(self::STEP_NESTED, 'pause', 'Press any key', description: 'The kitchen is closed.'), self::KEY_ENTER);
  }

  #[Group('module:tasks')]
  public function testNestedTask(): void {
    $this->assertNestedOutput([
      '|    +    Ring the bell',
      '|    |    + Rung',
      '|    |    ',
    ], function (): void {
      $p = $this->getStaticProperty('instance');
      $this->assertInstanceOf(Prompty::class, $p);
      $this->createTask($p, 1, [1 => TRUE], success: 'Rung')->run();
    });
  }

  /**
   * Tests a flow draws its connectors with the indent at each depth.
   */
  #[Group('module:flow')]
  #[Group('module:confirm')]
  public function testNestedFlow(): void {
    $this->assertNestedOutput([
      '+    Extras',
      '|    Yes',
      '|',
      '|    |',
      '|    +    Bread',
      '|    |    Yes',
      '|    |    ',
      '|    |    |',
      '|    |    +    Toasted',
      '|    |         Yes',
      '|    |         ',
      '|    *    Olives are off.',
      '|         ',
      '+    Send',
      '|    Yes',
      '|',
    ], static fn(): mixed => Prompty::flow()
      ->confirm('extras', 'Extras')
        ->children()
          ->confirm('bread', 'Bread')
            ->children()
              ->confirm('toasted', 'Toasted')
            ->end()
          ->note('Olives are off.')
        ->end()
      ->confirm('send', 'Send')
      ->run(interactive: FALSE));
  }

  /**
   * Assert the output drawn with an indent of 4 spaces.
   *
   * @param list<string> $expected
   *   The expected rows of every frame.
   * @param \Closure $run
   *   The call that draws.
   * @param string $keystrokes
   *   Raw keystroke bytes to feed.
   */
  protected function assertNestedOutput(array $expected, \Closure $run, string $keystrokes = ''): void {
    $r = $this->promptyRun($run, $keystrokes, ['spacing' => self::SPACING]);

    $this->assertSame(implode("\n", $expected) . "\n", str_replace("\r", '', $r['output']));
  }

}
