<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty\Tests\Unit\Prompty;

use AlexSkrypnyk\Prompty\Prompty;
use AlexSkrypnyk\Prompty\PromptyBanner;
use AlexSkrypnyk\Prompty\PromptyControl;
use AlexSkrypnyk\Prompty\PromptyFlow;
use AlexSkrypnyk\Prompty\PromptyFlowRunner;
use AlexSkrypnyk\Prompty\PromptyFlowStep;
use AlexSkrypnyk\Prompty\PromptyInputBuffer;
use AlexSkrypnyk\Prompty\PromptyLayout;
use AlexSkrypnyk\Prompty\PromptyRuntime;
use AlexSkrypnyk\Prompty\PromptyStepContext;
use AlexSkrypnyk\Prompty\PromptyTextControl;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversClassesThatExtendClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests for walking a flow's steps.
 *
 * Covers the keys a step may use, the results a step condition receives and
 * when it runs, and how the walk traverses the step tree and settles its
 * connectors.
 */
#[CoversClass(Prompty::class)]
#[CoversClass(PromptyBanner::class)]
#[CoversClass(PromptyControl::class)]
#[CoversClass(PromptyFlowRunner::class)]
#[CoversClass(PromptyFlowStep::class)]
#[CoversClass(PromptyInputBuffer::class)]
#[CoversClass(PromptyLayout::class)]
#[CoversClassesThatExtendClass(PromptyControl::class)]
#[Group('unit')]
#[Group('module:flow')]
final class PromptyWalkFlowTest extends PromptyTestCase {

  protected function setUp(): void {
    parent::setUp();
    $this->createAndSetInstance();
  }

  // Step keys.

  /**
   * The message a rejected step produces.
   *
   * @param string $key
   *   The offending key.
   * @param string $prefix
   *   The environment prefix in force.
   *
   * @return string
   *   The expected exception message.
   */
  protected function rejection(string $key, string $prefix = 'PROMPTY_'): string {
    return sprintf('Step "%s" is looked up as the environment variable "%s", which cannot be exported. A variable name may hold only letters, digits and underscores, and may not start with a digit.', $key, $prefix . strtoupper($key));
  }

  #[DataProvider('dataProviderRejectsKey')]
  #[Group('module:text')]
  public function testRejectsKey(string $key): void {
    $output = $this->captureOutputThrows(\InvalidArgumentException::class, $this->rejection($key), function () use ($key): void {
      Prompty::flow()->text($key, 'Dish name', discovered: 'plum compote')->run(unicode: FALSE);
    });

    $this->assertSame('', $output);
  }

  public static function dataProviderRejectsKey(): \Iterator {
    yield 'hyphen' => ['dish-name'];
    yield 'dot' => ['dish.name'];
    yield 'space' => ['dish name'];
    yield 'bracket' => ['dish[name]'];
  }

  #[Group('module:text')]
  public function testRejectsEmptyKey(): void {
    $this->captureOutputThrows(\InvalidArgumentException::class, 'A step must have a key: it names the answer in the results and the variable the answer can come from.', function (): void {
      Prompty::flow()->text('', 'Dish name', discovered: 'plum compote')->run(unicode: FALSE);
    });
  }

  #[Group('module:text')]
  #[Group('module:confirm')]
  public function testRejectsChildKey(): void {
    $this->captureOutputThrows(\InvalidArgumentException::class, $this->rejection('with-dash'), function (): void {
      Prompty::flow()
        ->confirm('course', 'Send order?', discovered: TRUE)
          ->children()
            ->text('with-dash', 'Dish name', discovered: 'plum compote')
          ->end()
        ->run(unicode: FALSE);
    });
  }

  #[DataProvider('dataProviderRejectsDuplicateKey')]
  #[Group('module:text')]
  #[Group('module:confirm')]
  public function testRejectsDuplicateKey(string $key, \Closure $build): void {
    $message = sprintf('Step "%s" appears more than once in the flow. Each answer is stored under its step key, so a later step would overwrite the earlier answer in the results.', $key);

    $output = $this->captureOutputThrows(\InvalidArgumentException::class, $message, function () use ($build): void {
      $build(Prompty::flow())->run(unicode: FALSE);
    });

    $this->assertSame('', $output);
  }

  public static function dataProviderRejectsDuplicateKey(): \Iterator {
    yield 'top-level step and nested child' => ['dish', static fn(PromptyFlow $flow): PromptyFlow => $flow
      ->text('dish', 'Dish name', discovered: 'plum compote')
      ->confirm('course', 'Add dessert?', discovered: TRUE)
        ->children()
          ->text('dish', 'Dessert', discovered: 'pear tart')
        ->end(),
    ];
    yield 'children of different parents' => ['dessert', static fn(PromptyFlow $flow): PromptyFlow => $flow
      ->confirm('course', 'Add dessert?', discovered: TRUE)
        ->children()
          ->text('dessert', 'Dessert', discovered: 'pear tart')
        ->end()
      ->confirm('extras', 'Add extras?', discovered: TRUE)
        ->children()
          ->text('dessert', 'Second dessert', discovered: 'plum compote')
        ->end(),
    ];
    yield 'child and later sibling of its parent' => ['garnish', static fn(PromptyFlow $flow): PromptyFlow => $flow
      ->confirm('course', 'Add dessert?', discovered: TRUE)
        ->children()
          ->text('garnish', 'Garnish', discovered: 'mint')
        ->end()
      ->text('garnish', 'Garnish', discovered: 'basil'),
    ];
  }

  #[Group('module:text')]
  #[Group('module:confirm')]
  public function testAcceptsDistinctKeysAcrossNesting(): void {
    $result = NULL;
    $this->captureOutput(function () use (&$result): void {
      $result = Prompty::flow()
        ->text('dish', 'Dish name', discovered: 'plum compote')
        ->confirm('course', 'Add dessert?', discovered: TRUE)
          ->children()
            ->text('dessert', 'Dessert', discovered: 'pear tart')
          ->end()
        ->run(unicode: FALSE);
    });

    $this->assertSame(['dish' => 'plum compote', 'course' => TRUE, 'dessert' => 'pear tart'], $result);
  }

  #[DataProvider('dataProviderAcceptsKey')]
  #[Group('module:text')]
  public function testAcceptsKey(string $key): void {
    $this->setEnvVars([$key => 'plum compote']);

    $result = NULL;
    $this->captureOutput(function () use ($key, &$result): void {
      $result = Prompty::flow()->text($key, 'Dish name')->run(unicode: FALSE);
    });

    $this->assertSame([$key => 'plum compote'], $result);
  }

  public static function dataProviderAcceptsKey(): \Iterator {
    yield 'lowercase' => ['dish'];
    yield 'underscored' => ['dish_name'];
    yield 'mixed case' => ['dishName'];
    yield 'trailing digit' => ['dish2'];
    yield 'leading digit behind prefix' => ['2nd'];
  }

  #[DataProvider('dataProviderRejectsKeyUnderPrefix')]
  #[Group('module:text')]
  public function testRejectsKeyUnderPrefix(string $key, string $prefix): void {
    $this->captureOutputThrows(\InvalidArgumentException::class, $this->rejection($key, $prefix), function () use ($key, $prefix): void {
      Prompty::flow()->text($key, 'Dish name', discovered: 'plum compote')->run(unicode: FALSE, env_prefix: $prefix);
    });
  }

  public static function dataProviderRejectsKeyUnderPrefix(): \Iterator {
    // With an empty prefix the key starts the variable name, and a name
    // cannot start with a digit.
    yield 'digit-led key behind empty prefix' => ['2nd', ''];
    yield 'hyphenated prefix' => ['dish', 'MY-APP_'];
  }

  // Step conditions.

  /**
   * A flow whose second child is shown only when the first answer is 'x'.
   *
   * The condition reads the earlier answer directly, as a caller would when
   * the step it depends on always runs first.
   *
   * @param callable|null $spy
   *   Optional callback receiving the results the condition was given.
   *
   * @return array<string, mixed>|null
   *   The collected answers.
   */
  protected function runSiblingFlow(?callable $spy = NULL): ?array {
    return Prompty::flow()
      ->confirm('course', 'Send order?')
        ->children()
          ->text('childa', 'Dish name')
          ->text('childb', 'Garnish')
            ->when(function (array $results) use ($spy): bool {
              if ($spy !== NULL) {
                $spy($results);
              }

              return $results['childa'] === 'x';
            })
        ->end()
      ->run(unicode: FALSE);
  }

  #[Group('module:text')]
  #[Group('module:confirm')]
  public function testConditionNeverSeesMissingEarlierAnswer(): void {
    $this->setEnvVars(['course' => 'yes', 'childa' => 'x', 'childb' => 'y']);

    $seen = [];
    $result = NULL;
    $this->captureOutput(function () use (&$seen, &$result): void {
      $result = $this->runSiblingFlow(function (array $results) use (&$seen): void {
        $seen[] = $results;
      });
    });

    $this->assertSame(['course' => TRUE, 'childa' => 'x', 'childb' => 'y'], $result);
    $this->assertNotSame([], $seen);

    foreach ($seen as $results) {
      $this->assertArrayHasKey('childa', $results);
    }
  }

  #[Group('module:text')]
  #[Group('module:confirm')]
  public function testFlowCompletesWhenWarningsBecomeExceptions(): void {
    $this->setEnvVars(['course' => 'yes', 'childa' => 'x', 'childb' => 'y']);

    set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
      throw new \ErrorException($message, 0, $severity, $file, $line);
    });

    $result = NULL;

    try {
      $this->captureOutput(function () use (&$result): void {
        $result = $this->runSiblingFlow();
      });
    }
    finally {
      restore_error_handler();
    }

    $this->assertSame(['course' => TRUE, 'childa' => 'x', 'childb' => 'y'], $result);
  }

  #[DataProvider('dataProviderTreeReflectsConditionalSiblingVisibility')]
  #[Group('module:text')]
  #[Group('module:confirm')]
  public function testTreeReflectsConditionalSiblingVisibility(string $childa, ?string $childb, array $contains, array $not_contains): void {
    $env = ['course' => 'yes', 'childa' => $childa];
    $expected = ['course' => TRUE, 'childa' => $childa, 'childb' => $childb];

    if ($childb !== NULL) {
      $env['childb'] = $childb;
    }

    $this->setEnvVars($env);

    $result = NULL;
    $output = $this->captureOutput(function () use (&$result): void {
      $result = $this->runSiblingFlow();
    });

    $this->assertSame($expected, $result);

    foreach ($contains as $contain) {
      $this->assertIsString($contain);
      $this->assertStringContainsString($contain, $output);
    }

    foreach ($not_contains as $not_contain) {
      $this->assertIsString($not_contain);
      $this->assertStringNotContainsString($not_contain, $output);
    }
  }

  public static function dataProviderTreeReflectsConditionalSiblingVisibility(): \Iterator {
    yield 'sibling renders and the tree stays open' => ['x', 'y', ['|  |  x', '|     y'], []];
    yield 'sibling hidden and the tree closes' => ['z', NULL, ['|     z'], ['|  |  z']];
  }

  #[Group('module:text')]
  public function testStoredResultSettlesTheConnector(): void {
    $p = $this->createAndSetInstance(['unicode' => FALSE], TRUE);
    $this->setEnvVars(['childa' => 'x', 'grandchild' => 'g']);

    // A step may be any callable, so the value the flow stores is not always
    // the one the widget inside it returned.
    $steps = [
      [
        '__key' => 'childa',
        '__call' => function (PromptyRuntime $runtime, PromptyStepContext $context): string {
          $value = (new PromptyTextControl($runtime, $context, 'Dish name'))->ask();

          return strtoupper(is_string($value) ? $value : '');
        },
        '__children' => [
          [
            '__key' => 'grandchild',
            '__call' => function (PromptyRuntime $runtime, PromptyStepContext $context): string {
              $value = (new PromptyTextControl($runtime, $context, 'Garnish'))->ask();

              return is_string($value) ? $value : '';
            },
            '__children' => [],
            '__condition' => NULL,
          ],
        ],
        '__condition' => NULL,
      ],
      [
        '__key' => 'childb',
        '__call' => fn(): string => 'y',
        '__children' => [],
        '__condition' => fn(array $results): bool => $results['childa'] === 'X',
      ],
    ];

    $output = $this->captureOutput(function () use ($p, $steps): void {
      $this->walk($p, $steps, 1);
    });

    /** @var array<string, mixed> $results */
    $results = $this->promptyRuntime($p)->results;
    $this->assertSame('X', $results['childa']);
    $this->assertSame('y', $results['childb']);

    // The stored 'X' makes the later sibling visible, so the child group is
    // drawn with the bar that continues to it.
    $this->assertStringContainsString('|  |  +  Garnish', $output);
  }

  /**
   * Tests that a condition can read the key of a step that was skipped.
   *
   * A warning becomes an exception here, so a condition that reads a missing
   * key fails the test.
   *
   * @param \Closure $build
   *   Receives an empty flow and returns it with the steps added.
   * @param array<string, mixed> $expected
   *   The answers.
   * @param list<string> $contains
   *   Text that the output holds.
   */
  #[DataProvider('dataProviderConditionReadsSkippedStep')]
  #[Group('module:text')]
  public function testConditionReadsSkippedStep(\Closure $build, array $expected, array $contains): void {
    $flow = $build(Prompty::flow());
    $this->assertInstanceOf(PromptyFlow::class, $flow);
    $result = NULL;

    set_error_handler(static function (int $severity, string $message, string $file, int $line): never {
      throw new \ErrorException($message, 0, $severity, $file, $line);
    });

    try {
      $output = $this->captureOutput(static function () use ($flow, &$result): void {
        $result = $flow->run(unicode: FALSE, interactive: FALSE);
      });
    }
    finally {
      restore_error_handler();
    }

    $this->assertSame($expected, $result);

    foreach ($contains as $contain) {
      $this->assertStringContainsString($contain, $output);
    }
  }

  public static function dataProviderConditionReadsSkippedStep(): \Iterator {
    $never = static fn(array $r): bool => $r['dish'] === 'soup';
    $is_skipped = static fn(array $r): bool => $r['sauce'] === NULL;
    $is_answered = static fn(array $r): bool => $r['sauce'] !== NULL;

    yield 'sibling' => [
      static fn(PromptyFlow $flow): PromptyFlow => $flow
        ->text('dish', 'Dish name', default: 'tart')
        ->text('sauce', 'Sauce')->when($never)
        ->text('note', 'Note', default: 'hot')->when($is_skipped),
      ['dish' => 'tart', 'sauce' => NULL, 'note' => 'hot'],
      [],
    ];

    yield 'sibling skipped by the answer' => [
      static fn(PromptyFlow $flow): PromptyFlow => $flow
        ->text('dish', 'Dish name', default: 'tart')
        ->text('sauce', 'Sauce')->when($never)
        ->text('note', 'Note')->when($is_answered),
      ['dish' => 'tart', 'sauce' => NULL, 'note' => NULL],
      [],
    ];

    yield 'child of the parent answered last' => [
      static fn(PromptyFlow $flow): PromptyFlow => $flow
        ->text('dish', 'Dish name', default: 'tart')
          ->children()
            ->text('sauce', 'Sauce')->when($never)
            ->text('note', 'Note', default: 'hot')->when($is_skipped)
          ->end(),
      ['dish' => 'tart', 'sauce' => NULL, 'note' => 'hot'],
      ['|     hot'],
    ];

    yield 'nested siblings keep the connector open' => [
      static fn(PromptyFlow $flow): PromptyFlow => $flow
        ->text('table', 'Table', default: '4')
          ->children()
            ->text('dish', 'Dish name', default: 'tart')
            ->text('sauce', 'Sauce')->when($never)
            ->text('note', 'Note', default: 'hot')->when($is_skipped)
          ->end(),
      ['table' => '4', 'dish' => 'tart', 'sauce' => NULL, 'note' => 'hot'],
      ['|  |  tart', '|     hot'],
    ];

    yield 'nested siblings close the connector' => [
      static fn(PromptyFlow $flow): PromptyFlow => $flow
        ->text('table', 'Table', default: '4')
          ->children()
            ->text('dish', 'Dish name', default: 'tart')
            ->text('sauce', 'Sauce')->when($never)
            ->text('note', 'Note')->when($is_answered)
          ->end(),
      ['table' => '4', 'dish' => 'tart', 'sauce' => NULL, 'note' => NULL],
      ['|     tart'],
    ];

    yield 'child of a skipped sibling' => [
      static fn(PromptyFlow $flow): PromptyFlow => $flow
        ->text('dish', 'Dish name', default: 'tart')
        ->text('side', 'Side')->when($never)
          ->children()
            ->text('sauce', 'Sauce')
          ->end()
        ->text('note', 'Note', default: 'hot')->when($is_skipped),
      ['dish' => 'tart', 'side' => NULL, 'sauce' => NULL, 'note' => 'hot'],
      [],
    ];

    yield 'skipped child of the answered step' => [
      static fn(PromptyFlow $flow): PromptyFlow => $flow
        ->text('dish', 'Dish name', default: 'tart')
          ->children()
            ->text('sauce', 'Sauce')->when($never)
          ->end()
        ->text('note', 'Note', default: 'hot')->when($is_skipped),
      ['dish' => 'tart', 'sauce' => NULL, 'note' => 'hot'],
      [],
    ];

    yield 'after a section' => [
      static fn(PromptyFlow $flow): PromptyFlow => $flow
        ->text('dish', 'Dish name', default: 'tart')
        ->section('Extras')
        ->text('sauce', 'Sauce')->when($never)
        ->text('note', 'Note', default: 'hot')->when($is_skipped),
      ['dish' => 'tart', 'sauce' => NULL, 'note' => 'hot'],
      ['Extras'],
    ];

    yield 'after a note' => [
      static fn(PromptyFlow $flow): PromptyFlow => $flow
        ->text('dish', 'Dish name', default: 'tart')
        ->note('Oven is hot')
        ->text('sauce', 'Sauce')->when($never)
        ->text('note', 'Note', default: 'hot')->when($is_skipped),
      ['dish' => 'tart', 'sauce' => NULL, 'note' => 'hot'],
      ['Oven is hot'],
    ];

    // PHP turns this key into an integer in the array of answers.
    yield 'numeric key' => [
      static fn(PromptyFlow $flow): PromptyFlow => $flow
        ->text('7', 'Table', default: '4')
        ->text('sauce', 'Sauce')->when(static fn(array $r): bool => $r['7'] !== '4')
        ->text('note', 'Note', default: 'hot')->when($is_skipped),
      ['7' => '4', 'sauce' => NULL, 'note' => 'hot'],
      [],
    ];

    yield 'guarded' => [
      static fn(PromptyFlow $flow): PromptyFlow => $flow
        ->text('dish', 'Dish name', default: 'tart')
          ->children()
            ->text('sauce', 'Sauce')->when($never)
            ->text('note', 'Note', default: 'hot')->when(static fn(array $r): bool => ($r['sauce'] ?? '') === '')
          ->end(),
      ['dish' => 'tart', 'sauce' => NULL, 'note' => 'hot'],
      [],
    ];
  }

  /**
   * Tests when each condition runs, and the answers it is given.
   *
   * A condition is tested ahead of its step to settle the connector, once for
   * the lines of the widget and once for the stored answer.
   */
  #[Group('module:text')]
  public function testConditionCalls(): void {
    $calls = [];
    $spy = static function (string $name, bool $is_due) use (&$calls): \Closure {
      return static function (array $r) use ($name, $is_due, &$calls): bool {
        $calls[] = $name . ': ' . implode(',', array_keys($r));

        return $is_due;
      };
    };

    $flow = Prompty::flow()
      ->text('dish', 'Dish name', default: 'tart')
        ->children()
          ->text('sauce', 'Sauce')->when($spy('sauce', FALSE))
        ->end()
      ->text('side', 'Side')->when($spy('side', FALSE))
      ->text('note', 'Note', default: 'hot')->when($spy('note', TRUE));

    $this->captureOutput(static function () use ($flow): void {
      $flow->run(interactive: FALSE);
    });

    $this->assertSame([
      'side: dish,sauce',
      'note: dish,sauce,side',
      'side: dish,sauce',
      'note: dish,sauce,side',
      'sauce: dish',
      'side: dish,sauce',
      'note: dish,sauce,side',
    ], $calls);
  }

  // Tree walking and connectors.

  /**
   * Walk the steps of 1 depth.
   *
   * @param \AlexSkrypnyk\Prompty\Prompty $p
   *   The instance to draw with.
   * @param array<mixed> $steps
   *   The step arrays.
   * @param int $depth
   *   The nesting depth of the steps.
   * @param bool $numbering
   *   Whether the steps are numbered.
   * @param string $prefix
   *   The number of the parent.
   * @param array<mixed> $results
   *   The answers before the steps.
   *
   * @return mixed
   *   How the walk ended.
   */
  protected function walk(Prompty $p, array $steps, int $depth, bool $numbering = FALSE, string $prefix = '', array $results = []): mixed {
    $runner = new PromptyFlowRunner($this->promptyRuntime($p));
    $this->setProperty($runner, 'results', $results);

    return $this->callProtected($runner, 'walk', $steps, $depth, $numbering, $prefix);
  }

  /**
   * Create a step closure that draws a completed step for a fixed value.
   *
   * Simulates what a widget closure does when the flow walker calls it.
   */
  protected function resolvedStep(string $value): \Closure {
    return function (PromptyRuntime $runtime, PromptyStepContext $context) use ($value): string {
      $p = $this->createInstance();
      $this->captureOutput(function () use ($p, $value, $context): void {
        $this->promptyRuntime($p)->output->printLines($this->promptyRuntime($p)->layout->completed('label', $value, $context->depth(), $context->open()));
      });

      return $value;
    };
  }

  protected function cancelledStep(): \Closure {
    return fn(): null => NULL;
  }

  /**
   * Expand a declarative spec into the steps the walk consumes.
   *
   * Each spec key becomes the step's '__key'. A string leaf becomes a
   * resolved step and a NULL leaf a cancelled step, both with no children or
   * condition. An array node maps its 'value', 'children' and 'condition'
   * onto '__call', '__children' and '__condition'.
   */
  protected function buildSteps(array $spec): array {
    $steps = [];

    foreach ($spec as $key => $node) {
      if (!is_array($node)) {
        $steps[] = ['__key' => $key, '__call' => is_string($node) ? $this->resolvedStep($node) : $this->cancelledStep(), '__children' => [], '__condition' => NULL];

        continue;
      }

      $children = isset($node['children']) && is_array($node['children']) ? $node['children'] : [];
      $value = $node['value'] ?? NULL;

      $steps[] = [
        '__key' => $key,
        '__call' => is_string($value) ? $this->resolvedStep($value) : $this->cancelledStep(),
        '__children' => $this->buildSteps($children),
        '__condition' => $node['condition'] ?? NULL,
      ];
    }

    return $steps;
  }

  #[DataProvider('dataProviderWalkFlow')]
  public function testWalkFlow(
    array $spec,
    array $initial_results,
    int $depth,
    string $expected_result,
    array $expected_values,
    array $absent_keys,
    ?string $expected_output,
  ): void {
    $p = $this->createAndSetInstance();

    $steps = $this->buildSteps($spec);

    $result = NULL;
    $output = $this->captureOutput(function () use ($p, $steps, $depth, $initial_results, &$result): void {
      $result = $this->walk($p, $steps, $depth, results: $initial_results);
    });

    $this->assertSame($expected_result, $result);

    if ($expected_output !== NULL) {
      $this->assertSame($expected_output, $output);
    }

    /** @var array<string, mixed> $results */
    $results = $this->promptyRuntime($p)->results;

    foreach ($expected_values as $key => $value) {
      $this->assertArrayHasKey($key, $results);
      $this->assertSame($value, $results[$key]);
    }

    foreach ($absent_keys as $absent_key) {
      $this->assertIsString($absent_key);
      $this->assertArrayNotHasKey($absent_key, $results);
    }
  }

  public static function dataProviderWalkFlow(): \Iterator {
    yield 'flat steps resolve in order' => [['name' => 'my-app', 'framework' => 'vue'], [], 0, 'done', ['name' => 'my-app', 'framework' => 'vue'], [], NULL];

    yield 'failing condition skips the step' => [
      ['name' => 'my-app', 'conditional' => ['value' => 'skipped', 'condition' => fn($r): false => FALSE]],
      [],
      0,
      'done',
      ['name' => 'my-app', 'conditional' => NULL],
      [],
      NULL,
    ];

    yield 'condition reads earlier results' => [
      ['conditional' => ['value' => 'passed', 'condition' => fn($r): bool => ($r['name'] ?? '') === 'my-app']],
      ['name' => 'my-app'],
      0,
      'done',
      ['conditional' => 'passed'],
      [],
      NULL,
    ];

    yield 'children resolve after the parent' => [
      ['parent' => ['value' => 'parent-val', 'children' => ['child1' => 'child1-val', 'child2' => 'child2-val']]],
      [],
      0,
      'done',
      ['parent' => 'parent-val', 'child1' => 'child1-val', 'child2' => 'child2-val'],
      [],
      NULL,
    ];

    yield 'separator drawn before a visible child' => [
      [
        'parent' => [
          'value' => 'parent-val',
          'children' => [
            'visible_child' => ['value' => 'visible', 'condition' => fn($r): bool => ($r['parent'] ?? '') === 'parent-val'],
            'hidden_child' => ['value' => 'hidden', 'condition' => fn($r): false => FALSE],
          ],
        ],
      ],
      [],
      0,
      'done',
      ['visible_child' => 'visible', 'hidden_child' => NULL],
      [],
      "|  |\n",
    ];

    yield 'no separator when every child is hidden' => [
      ['parent' => ['value' => 'parent-val', 'children' => ['child' => ['value' => 'nope', 'condition' => fn($r): false => FALSE]]]],
      [],
      0,
      'done',
      ['parent' => 'parent-val', 'child' => NULL],
      [],
      '',
    ];

    yield 'cancelled step stops the walk' => [
      ['name' => 'my-app', 'cancelled' => NULL, 'unreached' => 'should-not-run'],
      [],
      0,
      'cancelled',
      ['name' => 'my-app'],
      ['unreached'],
      NULL,
    ];

    yield 'cancelled child stops the walk' => [
      ['parent' => ['value' => 'parent-val', 'children' => ['child' => NULL]]],
      [],
      0,
      'cancelled',
      ['parent' => 'parent-val'],
      ['child'],
      NULL,
    ];

    yield 'hidden last sibling leaves the previous one as last visible' => [
      ['child1' => 'val1', 'child2' => 'val2', 'child3' => ['value' => 'val3', 'condition' => fn($r): false => FALSE]],
      [],
      1,
      'done',
      ['child1' => 'val1', 'child2' => 'val2', 'child3' => NULL],
      [],
      NULL,
    ];

    yield 'passing condition keeps the last sibling visible' => [
      ['first' => 'val1', 'second' => ['value' => 'val2', 'condition' => fn($r): true => TRUE]],
      [],
      1,
      'done',
      ['first' => 'val1', 'second' => 'val2'],
      [],
      NULL,
    ];
  }

  #[DataProvider('dataProviderWalkFlowNumbering')]
  public function testWalkFlowNumbering(string $number_prefix, int $step_index, string $expected_number): void {
    $p = $this->createAndSetInstance();

    $steps = [];
    $numbers = [];

    for ($i = 1; $i <= max($step_index, 3); $i++) {
      $resolved = $this->resolvedStep('val' . $i);
      $call = function (PromptyRuntime $runtime, PromptyStepContext $context) use (&$numbers, $resolved): string {
        $numbers[] = $this->stripAnsi($context->label('Dish'));

        return $resolved($runtime, $context);
      };

      $steps[] = ['__key' => 'step' . $i, '__call' => $call, '__children' => [], '__condition' => NULL];
    }

    $this->captureOutput(function () use ($p, $steps, $number_prefix): void {
      $this->walk($p, $steps, 0, TRUE, $number_prefix);
    });

    $this->assertSame('Dish (' . $expected_number . ')', $numbers[$step_index - 1]);

    /** @var array<string, mixed> $results */
    $results = $this->promptyRuntime($p)->results;
    $this->assertCount(count($steps), $results);
  }

  public static function dataProviderWalkFlowNumbering(): \Iterator {
    yield 'top level' => ['', 1, '1'];
    yield 'nested level' => ['1', 2, '1.2'];
    yield 'deeply nested' => ['1.1', 3, '1.1.3'];
  }

}
