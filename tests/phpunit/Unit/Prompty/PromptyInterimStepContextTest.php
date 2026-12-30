<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty\Tests\Unit\Prompty;

use AlexSkrypnyk\Prompty\Prompty;
use AlexSkrypnyk\Prompty\PromptyFlow;
use AlexSkrypnyk\Prompty\PromptyInterimStepContext;
use AlexSkrypnyk\Prompty\PromptyRuntime;
use AlexSkrypnyk\Prompty\PromptyStepContext;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests what a flow tells a control or a task about its step.
 *
 * Each step is a closure, so the module runs without a widget.
 */
#[CoversClass(Prompty::class)]
#[CoversClass(PromptyFlow::class)]
#[CoversClass(PromptyInterimStepContext::class)]
#[Group('unit')]
#[Group('module:flow')]
final class PromptyInterimStepContextTest extends PromptyTestCase {

  protected function setUp(): void {
    parent::setUp();
    $this->createAndSetInstance(['unicode' => FALSE]);
  }

  public function testContextDescribesStep(): void {
    $this->setEnvVars(['garnish' => ' mint ']);
    $seen = [];

    $flow = Prompty::flow();
    $this->addStep($flow, 'dish', static fn(PromptyStepContext $context): string => 'soup');
    $flow->children();
    $this->addStep($flow, 'garnish', function (PromptyInterimStepContext $context) use (&$seen): string {
      $seen = [
        'ctx' => $context->ctx()['depth'],
        'standalone' => $context->isStandalone(),
        'depth' => $context->depth(),
        'open' => $context->open(),
        'results' => $context->results(),
        'discovered' => $context->discovered(),
        'label' => $this->stripAnsi($context->label("Gar\x07nish")),
      ];

      return 'mint';
    });
    $this->addStep($flow, 'sauce', static fn(PromptyStepContext $context): string => 'plum');
    $flow->end();
    $this->runFlow($flow);

    $this->assertSame([
      'ctx' => 1,
      'standalone' => FALSE,
      'depth' => 1,
      'open' => [1 => TRUE],
      'results' => ['dish' => 'soup'],
      'discovered' => ' mint ',
      'label' => 'Garnish (1.1)',
    ], $seen);
  }

  public function testSettleDecidesFromAnswer(): void {
    $seen = [];

    $flow = Prompty::flow();
    $this->addStep($flow, 'dish', static fn(PromptyStepContext $context): string => 'soup');
    $flow->children();
    $this->addStep($flow, 'garnish', static function (PromptyStepContext $context) use (&$seen): string {
      $seen = [$context->open(), $context->settle('none'), $context->open(), $context->settle('mint'), $context->open()];

      return 'none';
    });
    $this->addStep($flow, 'sauce', static fn(PromptyStepContext $context): string => 'plum');
    $flow->when(static fn(array $results): bool => $results['garnish'] === 'mint');
    $flow->end();
    $this->runFlow($flow);

    $this->assertSame([[1 => TRUE], [], [], [1 => TRUE], [1 => TRUE]], $seen);
  }

  public function testStepsBack(): void {
    $seen = [];
    $is_text = is_string(...);

    $flow = Prompty::flow();
    $this->addStep($flow, 'dish', static function (PromptyStepContext $context) use (&$seen, $is_text): string {
      $seen[] = [$context->canStepBack(), $context->requestBack('ctrl-u'), $context->hasPrevious($is_text), $context->hasPrevious(is_bool(...)), $context->previous('salad', $is_text), $context->previous('salad', is_bool(...))];
      $context->recordAsked();
      $context->recordInput('soup');

      return 'SOUP';
    });
    $this->addStep($flow, 'course', static function (PromptyStepContext $context) use (&$seen): ?string {
      $seen[] = [$context->canStepBack(), $context->requestBack('enter')];

      // The first visit steps back, and the second one answers.
      return count($seen) === 2 && $context->requestBack('ctrl-u') ? NULL : 'main';
    });
    $results = $this->runFlow($flow);

    $this->assertSame(['dish' => 'SOUP', 'course' => 'main'], $results);
    $this->assertSame([
      [FALSE, FALSE, FALSE, FALSE, 'salad', 'salad'],
      [TRUE, FALSE],
      [FALSE, FALSE, TRUE, FALSE, 'soup', 'salad'],
      [TRUE, FALSE],
    ], $seen);
  }

  public function testBackKeyTurnedOff(): void {
    Prompty::configure(back_key: '');
    $seen = [];

    $flow = Prompty::flow();
    $this->addStep($flow, 'dish', static function (PromptyStepContext $context): string {
      $context->recordAsked();

      return 'soup';
    });
    $this->addStep($flow, 'course', static function (PromptyStepContext $context) use (&$seen): string {
      $seen = [$context->canStepBack(), $context->requestBack('ctrl-u')];

      return 'main';
    });
    $this->runFlow($flow);

    $this->assertSame([FALSE, FALSE], $seen);
  }

  /**
   * Add a step that a closure answers.
   *
   * @param \AlexSkrypnyk\Prompty\PromptyFlow $flow
   *   The flow.
   * @param string $key
   *   The step key.
   * @param \Closure $answer
   *   Receives the context and returns the answer.
   */
  protected function addStep(PromptyFlow $flow, string $key, \Closure $answer): void {
    $this->callProtected($flow, 'addStep', $key, static fn(PromptyRuntime $runtime, PromptyStepContext $context): mixed => $answer($context));
  }

  /**
   * Run a numbered flow without its output.
   *
   * @return array<string, mixed>|null
   *   The answers.
   */
  protected function runFlow(PromptyFlow $flow): ?array {
    $results = NULL;

    $this->captureOutput(static function () use ($flow, &$results): void {
      $results = $flow->run(numbering: TRUE);
    });

    return $results;
  }

}
