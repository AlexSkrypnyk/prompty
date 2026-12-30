<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty\Tests\Unit\Prompty;

use AlexSkrypnyk\Prompty\PromptyConfig;
use AlexSkrypnyk\Prompty\PromptyFlowTree;
use AlexSkrypnyk\Prompty\PromptyRuntime;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the tree of a flow, without a flow or a widget.
 */
#[CoversClass(PromptyFlowTree::class)]
#[Group('unit')]
#[Group('module:flow')]
final class PromptyFlowTreeTest extends PromptyTestCase {

  /**
   * Tests that the first step that is due ends the check.
   *
   * @param list<bool> $conditions
   *   What the condition of each step returns.
   * @param bool $expected
   *   Whether any step is due.
   * @param list<string> $expected_calls
   *   The answers each condition that ran was given.
   */
  #[DataProvider('dataProviderIsAnyDue')]
  public function testIsAnyDue(array $conditions, bool $expected, array $expected_calls): void {
    $calls = [];
    $steps = [];

    foreach ($conditions as $index => $is_due) {
      $steps[] = $this->step('step' . $index, static function (array $r) use ($is_due, &$calls): bool {
        $calls[] = implode(',', array_keys($r));

        return $is_due;
      }, [$this->step('child' . $index)]);
    }

    $this->assertSame($expected, $this->createTree()->isAnyDue($steps, ['dish' => 'tart']));
    $this->assertSame($expected_calls, $calls);
  }

  public static function dataProviderIsAnyDue(): \Iterator {
    yield 'no step' => [[], FALSE, []];

    yield 'first' => [[TRUE, TRUE], TRUE, ['dish']];

    yield 'second' => [[FALSE, TRUE], TRUE, ['dish', 'dish,step0,child0']];

    yield 'none' => [[FALSE, FALSE], FALSE, ['dish', 'dish,step0,child0']];
  }

  public function testWithSkipped(): void {
    $steps = [
      ['__section' => 'Extras'],
      $this->step('sauce', NULL, [['__note' => 'Oven is hot', '__type' => 'info'], $this->step('side')]),
      $this->step('7'),
    ];

    $this->assertSame(['dish' => 'tart', 'sauce' => NULL, 'side' => NULL, '7' => NULL], $this->createTree()->withSkipped(['dish' => 'tart', 'sauce' => 'cream'], $steps));
  }

  /**
   * Tests the number and the total of a step.
   *
   * @param int $depth
   *   The depth of the step.
   * @param bool|string $numbering
   *   The numbering of the flow.
   * @param string $prefix
   *   The number of the parent.
   * @param bool $is_numbered
   *   Whether the step takes a number.
   * @param array{number: string|null, total: int|null} $expected
   *   The number and the total.
   */
  #[DataProvider('dataProviderPlace')]
  public function testPlace(int $depth, bool|string $numbering, string $prefix, bool $is_numbered, array $expected): void {
    $rest = [
      $this->step('due', static fn(array $r): bool => $r['dish'] === 'tart'),
      $this->step('not due', static fn(array $r): bool => $r['dish'] === 'soup'),
      $this->step('reads a missing key', static fn(array $r): bool => $r['course'] === NULL),
      $this->step('throws', static fn(array $r): never => throw new \RuntimeException('Oven is cold.')),
      ['__note' => 'Oven is hot', '__type' => 'info'],
      ['__section' => 'Extras'],
      ['__numbered' => FALSE] + $this->step('unnumbered'),
      $this->step('no condition'),
    ];

    $place = $this->createTree()->place(['__numbered' => $is_numbered] + $this->step('course'), $rest, $depth, $numbering, $prefix, 1, ['dish' => 'tart']);

    $this->assertSame($expected, $place);
  }

  public static function dataProviderPlace(): \Iterator {
    yield 'off' => [0, FALSE, '', TRUE, ['number' => NULL, 'total' => NULL]];

    yield 'number' => [0, TRUE, '', TRUE, ['number' => '2', 'total' => NULL]];

    yield 'nested' => [1, TRUE, '3', TRUE, ['number' => '3.2', 'total' => NULL]];

    yield 'total' => [0, 'total', '', TRUE, ['number' => '2', 'total' => 4]];

    yield 'nested total' => [1, 'total', '3', TRUE, ['number' => '3.2', 'total' => NULL]];

    yield 'unnumbered step' => [0, 'total', '', FALSE, ['number' => NULL, 'total' => NULL]];
  }

  #[DataProvider('dataProviderNumbered')]
  public function testNumbered(?string $number, ?int $total, string $expected): void {
    $this->assertSame($expected, $this->createTree()->numbered('Dish', $number, $total));
  }

  public static function dataProviderNumbered(): \Iterator {
    yield 'none' => [NULL, NULL, 'Dish'];

    yield 'number' => ['2.1', NULL, 'Dish (2.1)'];

    yield 'total' => ['2', 4, 'Dish (2/4)'];
  }

  public function testNumberIsDim(): void {
    $this->assertSame("Dish \033[2m(1)\033[0m", $this->createTree(TRUE)->numbered('Dish', '1', NULL));
  }

  public function testConnectorsOpenAndSettle(): void {
    $tree = $this->createTree();
    $rest = [$this->step('note', static fn(array $r): bool => $r['dish'] === 'tart')];
    $step = $this->step('dish');

    $tree->place($step, $rest, 0, FALSE, '', 0, []);
    $this->assertSame([], $tree->open(), 'The top level has no connector.');

    $tree->place($step, $rest, 1, FALSE, '', 0, []);
    $this->assertSame([1 => TRUE], $tree->open(), 'A step that is not decided counts as one to come.');
    $this->assertSame('|  |  |', $tree->branch(1));

    $this->assertSame([], $tree->settle($step, $rest, 1, 'soup', []));
    $this->assertSame('|     |', $tree->branch(1));
    $this->assertSame([1 => TRUE], $tree->settle($step, $rest, 1, 'tart', []));

    $tree->place($step, [], 2, FALSE, '', 0, []);
    $this->assertSame([1 => TRUE], $tree->open());

    $tree->reset();
    $this->assertSame([], $tree->open());
  }

  /**
   * Tests a later sibling whose condition can fail before a child is answered.
   *
   * @param \Closure $condition
   *   The condition of the later sibling.
   * @param array<int, bool> $expected
   *   The open connectors.
   */
  #[DataProvider('dataProviderSettleBeforeChildren')]
  public function testSettleBeforeChildren(\Closure $condition, array $expected): void {
    $tree = $this->createTree();
    $step = $this->step('course', NULL, [$this->step('extras')]);
    $handler = set_error_handler(static fn(): bool => FALSE);
    restore_error_handler();

    $this->assertSame($expected, $tree->settle($step, [$this->step('note', $condition)], 1, 'dessert', ['dish' => 'tart']));

    $this->assertSame($handler, set_error_handler(static fn(): bool => FALSE), 'The error handler is back.');
    restore_error_handler();
  }

  public static function dataProviderSettleBeforeChildren(): \Iterator {
    yield 'due' => [static fn(array $r): bool => $r['course'] === 'dessert', [1 => TRUE]];

    yield 'not due' => [static fn(array $r): bool => $r['course'] === 'soup', []];

    yield 'not due without the child' => [static fn(array $r): bool => $r['extras'] !== NULL, []];

    yield 'type error' => [static fn(array $r): bool => count($r['extras']) > 1, [1 => TRUE]];

    yield 'exception' => [static fn(array $r): bool => $r['extras'] !== NULL ? FALSE : throw new \RuntimeException('Oven is cold.'), [1 => TRUE]];

    yield 'warning' => [static function (array $r): bool {
      foreach ($r['extras'] as $extra) {
        return $extra === 'cream';
      }

      return FALSE;
    }, [1 => TRUE]];
  }

  /**
   * Tests that a step without children settles on the exact answers.
   */
  public function testSettleWithoutChildrenRaisesError(): void {
    $this->expectException(\RuntimeException::class);
    $this->expectExceptionMessage('Oven is cold.');

    $this->createTree()->settle($this->step('dish'), [$this->step('note', static fn(array $r): never => throw new \RuntimeException('Oven is cold.'))], 1, 'tart', []);
  }

  /**
   * Tests the rows of a section or a note, and when it is left out.
   *
   * @param array<string, mixed> $entry
   *   The section or the note.
   * @param list<bool> $rest
   *   Whether each step after it is due.
   * @param bool $is_first
   *   Whether nothing has been drawn above it.
   * @param bool $is_replaying
   *   Whether it is on screen.
   * @param array<int, string>|null $expected
   *   The rows, or NULL when it is left out.
   */
  #[DataProvider('dataProviderEntryLines')]
  public function testEntryLines(array $entry, array $rest, bool $is_first, bool $is_replaying, ?array $expected): void {
    $steps = array_map(fn(bool $is_due): array => $this->step('step', static fn(array $r): bool => $is_due), $rest);

    $this->assertSame($expected, $this->createTree()->entryLines($entry, $steps, isset($entry['__note']) ? 1 : 0, ['dish' => 'tart'], $is_first, $is_replaying));
  }

  public static function dataProviderEntryLines(): \Iterator {
    $note = ['__note' => 'Hot', '__type' => 'info'];
    $never = static fn(array $r): bool => $r['dish'] === 'soup';

    yield 'section' => [['__section' => "Extras\nCold", '__description' => 'Optional'], [TRUE], FALSE, FALSE, ['#  Extras', '|  Cold', '|  Optional', '|']];

    yield 'first section' => [['__section' => 'Extras'], [FALSE, TRUE], TRUE, FALSE, ['', '#  Extras', '|']];

    yield 'section with no step due' => [['__section' => 'Extras'], [FALSE], FALSE, FALSE, NULL];

    yield 'section with a condition' => [['__section' => 'Extras', '__condition' => $never], [TRUE], FALSE, FALSE, NULL];

    yield 'note' => [$note, [TRUE], FALSE, FALSE, ['|  *  Hot', '|  |  ']];

    yield 'last note' => [$note, [FALSE], FALSE, FALSE, ['|  *  Hot', '|     ']];

    yield 'note from closures' => [['__note' => static fn(array $r): string => 'A ' . $r['dish'], '__type' => static fn(array $r): string => 'info'], [], FALSE, FALSE, ['|  *  A tart', '|     ']];

    yield 'replayed note' => [['__note' => static fn(array $r): never => throw new \LogicException('The closure ran.')] + $note, [], FALSE, TRUE, []];

    yield 'note with a condition' => [$note + ['__condition' => $never], [], FALSE, FALSE, NULL];
  }

  #[DataProvider('dataProviderNoteClosureReturnsNoString')]
  public function testNoteClosureReturnsNoString(array $entry, string $message): void {
    $this->expectException(\UnexpectedValueException::class);
    $this->expectExceptionMessage($message);

    $this->createTree()->entryLines($entry, [], 0, [], FALSE, FALSE);
  }

  public static function dataProviderNoteClosureReturnsNoString(): \Iterator {
    yield 'message' => [['__note' => static fn(array $r): int => 7, '__type' => 'info'], 'The message closure of a note returned int. It must return the text to draw.'];

    yield 'type' => [['__note' => 'Hot', '__type' => static fn(array $r): null => NULL], 'The type closure of a note returned null. It must return 1 of: '];
  }

  public function testSectionEndsAtTheNextOne(): void {
    $rest = [$this->step('sauce', static fn(array $r): bool => FALSE), ['__section' => 'Table'], $this->step('table')];

    $this->assertNull($this->createTree()->entryLines(['__section' => 'Extras'], $rest, 0, [], FALSE, FALSE));
  }

  #[DataProvider('dataProviderAssertNote')]
  public function testAssertNote(array $entry, ?string $message): void {
    if ($message === NULL) {
      $this->expectNotToPerformAssertions();
    }
    else {
      $this->expectException(\InvalidArgumentException::class);
      $this->expectExceptionMessage($message);
    }

    $this->createTree()->assertNote($entry);
  }

  public static function dataProviderAssertNote(): \Iterator {
    yield 'section' => [['__section' => 'Extras'], NULL];

    yield 'known type' => [['__note' => 'Hot', '__type' => 'warning'], NULL];

    yield 'closure type' => [['__note' => 'Hot', '__type' => static fn(array $r): string => 'soup'], NULL];

    yield 'unknown type' => [['__note' => 'Hot', '__type' => 'soup'], 'Note type "soup" is not valid.'];
  }

  /**
   * Create a step array as the builder does.
   *
   * @param string $key
   *   The step key.
   * @param \Closure|null $condition
   *   The condition.
   * @param list<array<string, mixed>> $children
   *   The children.
   *
   * @return array<string, mixed>
   *   The step array.
   */
  protected function step(string $key, ?\Closure $condition = NULL, array $children = []): array {
    return ['__key' => $key, '__children' => $children, '__condition' => $condition];
  }

  /**
   * Create a tree that draws in ASCII.
   */
  protected function createTree(bool $use_ansi = FALSE): PromptyFlowTree {
    $runtime = new PromptyRuntime(new PromptyConfig(unicode: FALSE, ansi: $use_ansi, width: 40));

    return new PromptyFlowTree($runtime->settings, $runtime->text, $runtime->style, $runtime->layout, $runtime->note);
  }

}
