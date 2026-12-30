<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty\Tests\Unit\Prompty;

use AlexSkrypnyk\Prompty\PromptyConfig;
use AlexSkrypnyk\Prompty\PromptyRuntime;
use AlexSkrypnyk\Prompty\PromptyStepBack;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the state that stepping back keeps, without a flow or a widget.
 */
#[CoversClass(PromptyStepBack::class)]
#[Group('unit')]
#[Group('module:flow')]
final class PromptyStepBackTest extends PromptyTestCase {

  /**
   * The bytes the output has written.
   */
  protected string $written = '';

  /**
   * Tests which earlier step is reopened.
   *
   * @param list<array{int, bool}> $steps
   *   The depth of each started step, and whether it read a key.
   * @param int|null $expected
   *   The index of the step to reopen.
   */
  #[DataProvider('dataProviderTarget')]
  public function testTarget(array $steps, ?int $expected): void {
    $step_back = $this->createStepBack($this->createRuntime());

    foreach ($steps as $index => [$depth, $was_asked]) {
      $step_back->startStep('step' . $index, $depth);

      if ($was_asked) {
        $step_back->markAsked();
      }
    }

    $this->assertSame($expected, $this->callProtected($step_back, 'target'));
    $this->assertSame($expected !== NULL, $step_back->canStepBack());
    $this->assertSame($expected !== NULL, $step_back->request('ctrl-u'));
  }

  public static function dataProviderTarget(): \Iterator {
    yield 'no step' => [[], NULL];

    yield 'first step' => [[[0, TRUE]], NULL];

    yield 'previous sibling' => [[[0, TRUE], [0, TRUE], [0, TRUE]], 1];

    yield 'sibling that asked nothing' => [[[0, TRUE], [0, FALSE], [0, TRUE]], 0];

    yield 'nothing asked before' => [[[0, FALSE], [0, TRUE]], NULL];

    yield 'parent of a first child' => [[[0, TRUE], [0, TRUE], [1, TRUE]], 1];

    yield 'sibling over its children' => [[[0, TRUE], [1, TRUE], [0, TRUE]], 0];

    yield 'latest child of a parent that asked nothing' => [[[0, FALSE], [1, TRUE], [1, TRUE], [0, TRUE]], 2];
  }

  /**
   * Tests that only the configured key steps back.
   */
  #[DataProvider('dataProviderRequest')]
  public function testRequest(string $back_key, string $key, bool $expected): void {
    $step_back = $this->createStepBack($this->createRuntime($back_key));
    $step_back->startStep('dish', 0);
    $step_back->markAsked();
    $step_back->startStep('course', 0);

    $this->assertSame($back_key !== '', $step_back->canStepBack());
    $this->assertSame($expected, $step_back->request($key));
    $this->assertSame($expected, $step_back->reopen(['dish' => 'tart']));
  }

  public static function dataProviderRequest(): \Iterator {
    yield 'back key' => ['ctrl-u', 'ctrl-u', TRUE];

    yield 'other key' => ['ctrl-u', 'u', FALSE];

    yield 'configured key' => ['ctrl-b', 'ctrl-b', TRUE];

    yield 'default key under a configured one' => ['ctrl-b', 'ctrl-u', FALSE];

    yield 'turned off' => ['', 'ctrl-u', FALSE];

    yield 'turned off, empty key' => ['', '', FALSE];
  }

  public function testReopenErasesTheRowsAndReplays(): void {
    $runtime = $this->createRuntime();
    $step_back = $this->createStepBack($runtime);

    $this->drawStep($runtime, $step_back, 'dish', ['Dish', 'tart']);
    $this->drawStep($runtime, $step_back, 'course', ['Course', 'main', '']);
    $this->drawStep($runtime, $step_back, 'table', ['Table']);
    $this->written = '';

    $this->assertFalse($step_back->isReplaying());
    $this->assertTrue($step_back->request('ctrl-u'));
    $this->assertTrue($step_back->reopen(['dish' => 'tart', 'course' => 'main', 'sauce' => NULL]));

    $this->assertSame("\033[4A\r\033[J", $this->written);
    $this->assertSame(2, $runtime->output->rows());
    $this->assertTrue($step_back->isReplaying());
    $this->assertFalse($step_back->reopen([]), 'A request is used once.');

    $this->assertSame('tart', $step_back->startStep('dish', 0));
    $this->assertSame(0, $runtime->output->printLines(['Dish']), 'A replayed step is not drawn.');

    $this->assertNull($step_back->startStep('course', 0), 'The reopened step runs.');
    $this->assertFalse($step_back->isReplaying());
    $this->assertSame(1, $runtime->output->printLines(['Course']));

    $this->assertSame(0, $this->callProtected($step_back, 'target'), 'The journal keeps the steps before the reopened one.');
  }

  public function testStepWithNoPreviousAnswerEndsTheReplay(): void {
    $runtime = $this->createRuntime();
    $step_back = $this->createStepBack($runtime);

    $this->drawStep($runtime, $step_back, 'dish', ['Dish']);
    $this->drawStep($runtime, $step_back, 'course', ['Course']);
    $this->drawStep($runtime, $step_back, 'table', ['Table']);
    $step_back->request('ctrl-u');
    $step_back->reopen(['dish' => 'tart', 'sauce' => NULL, 'course' => 'main']);

    $this->assertSame('tart', $step_back->startStep('dish', 0));
    $this->assertNull($step_back->startStep('sauce', 0));
    $this->assertFalse($step_back->isReplaying());
    $this->assertNull($step_back->startStep('course', 0));
  }

  public function testSkippedStepKeepsItsEarlierAnswer(): void {
    $runtime = $this->createRuntime();
    $step_back = $this->createStepBack($runtime);

    foreach (['main', NULL] as $sauce) {
      foreach (['dish', 'sauce', 'table'] as $key) {
        $this->drawStep($runtime, $step_back, $key, [$key]);
      }

      $step_back->request('ctrl-u');
      $step_back->reopen(['dish' => 'tart', 'sauce' => $sauce]);
      $step_back->startStep('dish', 0);
      $step_back->startStep('sauce', 0);
    }

    $step_back->startStep('table', 0);
    $step_back->markAsked();
    $step_back->startStep('note', 0);
    $step_back->request('ctrl-u');
    $step_back->reopen([]);

    $this->assertSame('main', $step_back->startStep('sauce', 0));
  }

  public function testInputs(): void {
    $step_back = $this->createStepBack($this->createRuntime());

    $this->assertNull($step_back->keptInput('dish'));

    $step_back->keepInput('dish', 'pear');
    $step_back->keepInput('dish', 'tart');
    $step_back->keepInput('send', FALSE);

    $this->assertSame('tart', $step_back->keptInput('dish'));
    $this->assertFalse($step_back->keptInput('send'));
    $this->assertNull($step_back->keptInput('course'));
  }

  public function testEndReplay(): void {
    $runtime = $this->createRuntime();
    $step_back = $this->createStepBack($runtime);

    $this->drawStep($runtime, $step_back, 'dish', ['Dish']);
    $this->drawStep($runtime, $step_back, 'course', ['Course']);
    $this->drawStep($runtime, $step_back, 'table', ['Table']);
    $step_back->request('ctrl-u');
    $step_back->reopen(['dish' => 'tart', 'course' => 'main']);

    $step_back->endReplay();

    $this->assertFalse($step_back->isReplaying());
    $this->assertNull($step_back->startStep('dish', 0));
    $this->assertSame(1, $runtime->output->printLines(['Dish']), 'The output is not muted.');
  }

  /**
   * Start a step that reads a key, and draw it.
   *
   * @param \AlexSkrypnyk\Prompty\PromptyRuntime $runtime
   *   The runtime to draw with.
   * @param \AlexSkrypnyk\Prompty\PromptyStepBack $step_back
   *   The state to start the step in.
   * @param string $key
   *   The step key.
   * @param array<int, string> $lines
   *   The lines of the step.
   */
  protected function drawStep(PromptyRuntime $runtime, PromptyStepBack $step_back, string $key, array $lines): void {
    $step_back->startStep($key, 0);
    $step_back->markAsked();
    $runtime->output->printLines($lines);
  }

  /**
   * Create a runtime whose output is collected in $written.
   */
  protected function createRuntime(string $back_key = 'ctrl-u'): PromptyRuntime {
    $this->written = '';

    return new PromptyRuntime(new PromptyConfig(output: function (string $chunk): void {
      $this->written .= $chunk;
    }, width: 40, back_key: $back_key));
  }

  /**
   * Create the state of a flow that has started no step.
   */
  protected function createStepBack(PromptyRuntime $runtime): PromptyStepBack {
    return new PromptyStepBack($runtime->settings, $runtime->output);
  }

}
