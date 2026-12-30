<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty;

/**
 * Holds what a flow builder needs, whatever modules the build has.
 *
 * That is the intro, conditions and the run. Each widget module adds its step
 * method with a trait, and PromptyFlowTreeStepTrait adds the methods that shape
 * the tree.
 *
 * A method that a trait extends is a seam: here it does nothing beyond what a
 * flow without that trait needs, and exactly 1 trait overrides it.
 *
 * @prompty-module flow
 *
 * @phpstan-import-type PromptyAnswers from Prompty
 * @phpstan-import-type PromptyFlowOptions from Prompty
 */
abstract class PromptyFlowBase implements PromptyFlowBuilderInterface {

  /**
   * The step methods this build leaves out, each with its module.
   *
   * The names are lowercase. embed.php writes the list when it reduces a
   * build, and a build with every module has none.
   *
   * @var array<string, string>
   */
  protected const array MISSING = [];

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
      // PromptyConfig::with() takes the options after the first 5 in the same
      // order.
      'config' => array_slice(func_get_args(), 5),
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
    $module = static::MISSING[strtolower($name)] ?? NULL;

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
   * @param class-string<\AlexSkrypnyk\Prompty\PromptyControl<covariant string|bool|list<string>>>|\Closure $widget
   *   The control or the closure to start, as callWidget() describes.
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
  protected function addWidget(string $key, string|\Closure $widget, array $resolved, array $fixed = [], ?\Closure $outcome = NULL): static {
    $call = static function (PromptyRuntime $runtime, PromptyStepContext $context) use ($widget, $resolved, $fixed, $outcome): mixed {
      $results = $context->results();
      $arguments = array_map(static fn(mixed $value): mixed => $value instanceof \Closure ? $value($results) : $value, $resolved);
      $value = static::callWidget($widget, [...$arguments, ...$fixed], $runtime, $context);

      return $outcome instanceof \Closure ? $outcome($value) : $value;
    };

    return $this->addStep($key, $call);
  }

  /**
   * Starts the widget or the task of a step that is reached.
   *
   * @param class-string<\AlexSkrypnyk\Prompty\PromptyControl<covariant string|bool|list<string>>>|\Closure $widget
   *   The class of a control, or a closure. The closure receives the runtime,
   *   the context of the step and the named arguments, in this order, and
   *   returns the answer or NULL.
   * @param array<string, mixed> $arguments
   *   The named arguments, resolved against the answers.
   * @param PromptyRuntime $runtime
   *   The runtime of the instance that runs the flow.
   * @param PromptyStepContext $context
   *   The context of the step.
   *
   * @return mixed
   *   The answer, or NULL.
   */
  protected static function callWidget(string|\Closure $widget, array $arguments, PromptyRuntime $runtime, PromptyStepContext $context): mixed {
    return $widget instanceof \Closure ? $widget($runtime, $context, $arguments) : (new $widget($runtime, $context, ...$arguments))->ask();
  }

  /**
   * Adds a keyed step to the current scope.
   *
   * @param string $key
   *   The step key.
   * @param \Closure $call
   *   Receives the runtime and the context of the step, and returns the
   *   answer, or NULL to cancel.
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
   * PromptyFlowTreeStepTrait extends it with the open step.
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
   * Seam: rejects a flow with an open scope.
   *
   * PromptyFlowTreeStepTrait overrides it.
   */
  protected function assertClosed(): void {
  }

}
