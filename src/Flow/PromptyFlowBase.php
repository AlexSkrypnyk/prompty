<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty;

/**
 * Holds what a flow builder needs, whatever modules the build has.
 *
 * That is the intro, conditions and the run. Each widget module adds its step
 * method with a trait, and the flow-tree module adds the methods that shape
 * the tree.
 *
 * A method that a module extends is a seam: here it does nothing beyond what a
 * build without that module needs, and exactly 1 module overrides it.
 *
 * @prompty-module flow
 *
 * @phpstan-import-type PromptyAnswers from Prompty
 * @phpstan-import-type PromptyFlowOptions from Prompty
 */
abstract class PromptyFlowBase implements PromptyFlowBuilderInterface {

  /**
   * The module of each step method that a module adds.
   */
  protected const array STEP_MODULES = [
    'text' => 'text',
    'select' => 'select',
    'multiselect' => 'multiselect',
    'suggest' => 'suggest',
    'confirm' => 'confirm',
    'pause' => 'pause',
    'task' => 'tasks',
    'section' => 'flow-tree',
    'note' => 'flow-tree',
    'add' => 'flow-tree',
    'unnumbered' => 'flow-tree',
    'children' => 'flow-tree',
    'end' => 'flow-tree',
  ];

  /**
   * Open scopes, outermost first, each holding the steps added to it.
   *
   * @var list<list<array<string, mixed>>>
   */
  protected array $scopes = [[]];

  /**
   * Every step key added, so a reused key is rejected where it is added.
   *
   * @var array<string, true>
   */
  protected array $keys = [];

  /**
   * The intro message or callable set with intro().
   *
   * @var string|callable|null
   */
  protected $intro;

  /**
   * Receives the top-level steps and the run options, and runs the flow.
   *
   * @var \Closure(list<array<string, mixed>>, PromptyFlowOptions): (PromptyAnswers|null)
   */
  protected \Closure $runner;

  /**
   * Constructs a flow builder.
   *
   * @param \Closure(list<array<string, mixed>>, PromptyFlowOptions): (PromptyAnswers|null) $runner
   *   Receives the top-level steps and the run options, and runs the flow.
   */
  public function __construct(\Closure $runner) {
    $this->runner = $runner;
  }

  /**
   * {@inheritdoc}
   */
  public function intro(string|callable $message): static {
    $this->intro = $message;

    return $this;
  }

  /**
   * {@inheritdoc}
   */
  public function when(callable $condition): static {
    $scope = count($this->scopes) - 1;
    $entry = array_key_last($this->scopes[$scope]);

    if ($entry === NULL) {
      throw new \LogicException($this->emptyScopeMessage('when() sets the condition of the step added before it'));
    }

    $this->scopes[$scope][$entry]['__condition'] = $condition;

    return $this;
  }

  /**
   * {@inheritdoc}
   */
  public function run(
    string|callable|null $intro = NULL,
    string|callable|null $outro = NULL,
    string|callable|null $cancelled = NULL,
    string|callable|null $failed = NULL,
    bool|string $numbering = FALSE,
    ?array $symbols_unicode = NULL,
    ?array $symbols_ascii = NULL,
    ?array $colors = NULL,
    ?array $spacing = NULL,
    ?array $labels = NULL,
    ?bool $unicode = NULL,
    ?bool $ansi = NULL,
    ?string $env_prefix = NULL,
    ?array $truthy = NULL,
    ?array $falsy = NULL,
    mixed $output = NULL,
    bool|string|null $interactive = NULL,
    ?int $scroll = NULL,
    ?int $width = NULL,
    ?bool $legend = NULL,
    ?string $back_key = NULL,
  ): ?array {
    $this->assertClosed();

    $options = [
      'intro' => $intro ?? $this->intro,
      'outro' => $outro,
      'cancelled' => $cancelled,
      'failed' => $failed,
      'numbering' => $numbering,
      'symbols_unicode' => $symbols_unicode,
      'symbols_ascii' => $symbols_ascii,
      'colors' => $colors,
      'spacing' => $spacing,
      'labels' => $labels,
      'unicode' => $unicode,
      'ansi' => $ansi,
      'env_prefix' => $env_prefix,
      'truthy' => $truthy,
      'falsy' => $falsy,
      'output' => $output,
      'interactive' => $interactive,
      'scroll' => $scroll,
      'width' => $width,
      'legend' => $legend,
      'back_key' => $back_key,
    ];

    return ($this->runner)($this->scopes[0], $options);
  }

  /**
   * Rejects a call to a step method this build does not hold.
   *
   * @param string $name
   *   The method name.
   * @param array<int|string, mixed> $arguments
   *   The arguments.
   *
   * @throws \BadMethodCallException
   *   When the method is in a module the build leaves out.
   * @throws \Error
   *   When no module has the method.
   */
  public function __call(string $name, array $arguments): never {
    // PHP matches method names without case.
    $module = static::STEP_MODULES[strtolower($name)] ?? NULL;

    if ($module === NULL) {
      throw new \Error(sprintf('Call to undefined method PromptyFlow::%s().', $name));
    }

    throw new \BadMethodCallException(sprintf('PromptyFlow::%s() is in the "%s" module, which this build leaves out. To add it, embed again with --with=%2$s and any module it needs, or use the full Prompty.php.', $name, $module));
  }

  /**
   * Adds a widget step whose closure arguments resolve when it is reached.
   *
   * @param string $key
   *   The step key.
   * @param \Closure $widget
   *   Receives the named arguments and the flow context, and asks the step.
   * @param array<string, mixed> $resolved
   *   Arguments that take the return value of a closure given for them.
   * @param array<string, mixed> $fixed
   *   Arguments passed as given.
   * @param \Closure|null $outcome
   *   Maps the widget's return value to the answer the flow stores, or NULL
   *   to store it as is.
   *
   * @return static
   *   The flow.
   */
  protected function addWidget(string $key, \Closure $widget, array $resolved, array $fixed = [], ?\Closure $outcome = NULL): static {
    $call = static function (array $ctx) use ($widget, $resolved, $fixed, $outcome): mixed {
      /** @var array<string, mixed> $results */
      $results = $ctx['results'];
      $arguments = array_map(static fn(mixed $value): mixed => $value instanceof \Closure ? $value($results) : $value, $resolved);
      $value = static::callWidget($widget, [...$arguments, ...$fixed], $ctx);

      return $outcome instanceof \Closure ? $outcome($value) : $value;
    };

    return $this->addStep($key, $call);
  }

  /**
   * Calls a widget with named arguments built when its step is reached.
   *
   * @param \Closure $widget
   *   The widget.
   * @param array<string, mixed> $arguments
   *   The widget's named arguments.
   * @param array<string, mixed> $ctx
   *   The flow context.
   *
   * @return mixed
   *   The widget's return value.
   */
  protected static function callWidget(\Closure $widget, array $arguments, array $ctx): mixed {
    return $widget(...$arguments, ctx: $ctx);
  }

  /**
   * Adds a keyed step to the current scope.
   *
   * @param string $key
   *   The step key.
   * @param \Closure $call
   *   Receives the flow context and returns the answer, or NULL to cancel.
   * @param callable|null $condition
   *   The step condition, or NULL for none.
   *
   * @return static
   *   The flow.
   *
   * @throws \InvalidArgumentException
   *   When the key is empty or already used anywhere in the flow.
   */
  protected function addStep(string $key, \Closure $call, ?callable $condition = NULL): static {
    if ($key === '') {
      throw new \InvalidArgumentException('A step must have a key: it names the answer in the results and the variable the answer can come from.');
    }

    // The results are flat, so a key reused anywhere in the tree would let a
    // later answer overwrite an earlier one.
    if (isset($this->keys[$key])) {
      throw new \InvalidArgumentException(sprintf('Step "%s" appears more than once in the flow. Each answer is stored under its step key, so a later step would overwrite the earlier answer in the results.', $key));
    }

    $this->keys[$key] = TRUE;

    return $this->addEntry([
      '__key' => $key,
      '__call' => $call,
      '__children' => [],
      '__condition' => $condition,
      '__numbered' => TRUE,
    ]);
  }

  /**
   * Appends a step, section or note to the current scope.
   *
   * @param array<string, mixed> $entry
   *   The step array.
   *
   * @return static
   *   The flow.
   */
  protected function addEntry(array $entry): static {
    $this->scopes[count($this->scopes) - 1][] = $entry;

    return $this;
  }

  /**
   * Seam: builds the message for a call that needs an entry in an empty scope.
   *
   * The flow-tree module extends it with the open step.
   *
   * @param string $action
   *   What the call does, starting with its name.
   *
   * @return string
   *   The message.
   */
  protected function emptyScopeMessage(string $action): string {
    return $action . ', and the flow has no step yet.';
  }

  /**
   * Seam: rejects a flow with an open scope. The flow-tree module overrides it.
   */
  protected function assertClosed(): void {
  }

}
