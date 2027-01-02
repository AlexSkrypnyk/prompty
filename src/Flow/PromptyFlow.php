<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty;

/**
 * Declares the steps of a flow as 1 chain, then runs them.
 *
 * Each widget method adds a step under a key. children() opens a scope under
 * the step added last and end() closes it, so the chain nests the way the
 * tree draws.
 *
 * A widget argument given as a closure receives the answers collected so far
 * when the step is reached, and its return value is the argument. Arguments
 * that take a callable on the widget itself keep their meaning: transform,
 * validate, order, a suggest's options and the action, hint, success and
 * failure of a task or a progress bar.
 *
 * @phpstan-import-type PromptyAnswers from Prompty
 * @phpstan-import-type PromptyFlowOptions from Prompty
 *
 * @prompty-module flow
 */
final class PromptyFlow {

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
   * Receives the top-level steps and the run options, and runs the flow.
   *
   * @var \Closure(list<array<string, mixed>>, PromptyFlowOptions): (PromptyAnswers|null)
   */
  protected \Closure $runner;

  /**
   * Open scopes, outermost first, each holding the steps added to it.
   *
   * @var list<list<array<string, mixed>>>
   */
  protected array $scopes = [[]];

  /**
   * Keys of the steps whose child scopes are open, outermost first.
   *
   * @var list<string>
   */
  protected array $parents = [];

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
   * Constructs a flow with no step.
   *
   * Prompty::flow() creates one.
   *
   * @param \Closure(list<array<string, mixed>>, PromptyFlowOptions): (PromptyAnswers|null) $runner
   *   Receives the top-level steps and the run options, and runs the flow.
   */
  public function __construct(\Closure $runner) {
    $this->runner = $runner;
  }

  /**
   * Sets the message drawn before the first step.
   *
   * @param string|callable $message
   *   The intro message, or a callable that receives the answers so far and
   *   returns the message, or NULL when it draws its own output. An intro
   *   passed to run() replaces it.
   *
   * @return static
   *   The flow.
   */
  public function intro(string|callable $message): static {
    $this->intro = $message;

    return $this;
  }

  /**
   * Adds a text input step.
   *
   * @param string $key
   *   The step key the answer is stored under.
   * @param string|\Closure $label
   *   The widget label.
   * @param string|\Closure $default
   *   Pre-filled value that the first printable key replaces.
   * @param string|\Closure $placeholder
   *   Placeholder text shown while the input is empty. It is never the answer.
   * @param string|\Closure $description
   *   Optional description rendered below the label.
   * @param bool|\Closure $editor
   *   Whether Ctrl+G opens the text in the editor of the user.
   * @param string|\Closure $help
   *   Optional help rendered below the input.
   * @param mixed $discovered
   *   Pre-filled value that bypasses interactive input.
   * @param callable|null $transform
   *   Optional transform of the answer.
   * @param bool|string|\Closure $required
   *   TRUE or a message to reject a blank answer.
   * @param callable|null $validate
   *   Optional validator of the answer.
   * @param int|\Closure|null $timeout
   *   Seconds to wait for a key before the default answers. NULL uses the
   *   configured value.
   *
   * @return static
   *   The flow.
   *
   * @see \AlexSkrypnyk\Prompty\Prompty::text()
   *
   * @prompty-module text
   */
  public function text(
    string $key,
    string|\Closure $label,
    #[\SensitiveParameter] string|\Closure $default = '',
    string|\Closure $placeholder = '',
    string|\Closure $description = '',
    bool|\Closure $editor = FALSE,
    string|\Closure $help = '',
    #[\SensitiveParameter] mixed $discovered = NULL,
    ?callable $transform = NULL,
    bool|string|\Closure $required = FALSE,
    ?callable $validate = NULL,
    int|\Closure|null $timeout = NULL,
  ): static {
    return $this->addWidget($key, PromptyTextControl::class, get_defined_vars());
  }

  /**
   * Adds a step that asks for text with several lines.
   *
   * @param string $key
   *   The step key the answer is stored under.
   * @param string|\Closure $label
   *   The widget label.
   * @param string|\Closure $default
   *   Pre-filled value that the first printable key replaces.
   * @param string|\Closure $placeholder
   *   Placeholder text shown while the input is empty. It is never the answer.
   * @param string|\Closure $description
   *   Optional description rendered below the label.
   * @param int|\Closure $rows
   *   The rows of text shown at once.
   * @param bool|\Closure $editor
   *   Whether Ctrl+G opens the text in the editor of the user.
   * @param string|\Closure $help
   *   Optional help rendered below the input.
   * @param mixed $discovered
   *   Pre-filled value that bypasses interactive input.
   * @param callable|null $transform
   *   Optional transform of the answer.
   * @param bool|string|\Closure $required
   *   TRUE or a message to reject a blank answer.
   * @param callable|null $validate
   *   Optional validator of the answer.
   * @param int|\Closure|null $timeout
   *   Seconds to wait for a key before the default answers. NULL uses the
   *   configured value.
   *
   * @return static
   *   The flow.
   *
   * @see \AlexSkrypnyk\Prompty\Prompty::textarea()
   *
   * @prompty-module textarea
   */
  public function textarea(
    string $key,
    string|\Closure $label,
    #[\SensitiveParameter] string|\Closure $default = '',
    string|\Closure $placeholder = '',
    string|\Closure $description = '',
    int|\Closure $rows = 5,
    bool|\Closure $editor = FALSE,
    string|\Closure $help = '',
    #[\SensitiveParameter] mixed $discovered = NULL,
    ?callable $transform = NULL,
    bool|string|\Closure $required = FALSE,
    ?callable $validate = NULL,
    int|\Closure|null $timeout = NULL,
  ): static {
    return $this->addWidget($key, PromptyTextareaControl::class, get_defined_vars());
  }

  /**
   * Adds a text input step that never shows what is typed.
   *
   * @param string $key
   *   The step key the answer is stored under.
   * @param string|\Closure $label
   *   The widget label.
   * @param string|\Closure $description
   *   Optional description rendered below the label.
   * @param string|\Closure $help
   *   Optional help rendered below the input.
   * @param mixed $discovered
   *   Pre-filled value that bypasses interactive input.
   * @param callable|null $transform
   *   Optional transform of the answer.
   * @param bool|string|\Closure $required
   *   TRUE or a message to reject a blank answer.
   * @param callable|null $validate
   *   Optional validator of the answer.
   * @param int|\Closure|null $timeout
   *   Seconds to wait for a key before the default answers. NULL uses the
   *   configured value.
   *
   * @return static
   *   The flow.
   *
   * @see \AlexSkrypnyk\Prompty\Prompty::password()
   *
   * @prompty-module password
   */
  public function password(
    string $key,
    string|\Closure $label,
    string|\Closure $description = '',
    string|\Closure $help = '',
    #[\SensitiveParameter] mixed $discovered = NULL,
    ?callable $transform = NULL,
    bool|string|\Closure $required = FALSE,
    ?callable $validate = NULL,
    int|\Closure|null $timeout = NULL,
  ): static {
    return $this->addWidget($key, PromptyPasswordControl::class, get_defined_vars());
  }

  /**
   * Adds a whole number step.
   *
   * @param string $key
   *   The step key the answer is stored under.
   * @param string|\Closure $label
   *   The widget label.
   * @param int|\Closure|null $default
   *   Pre-filled number that the first typed digit replaces.
   * @param string|\Closure $description
   *   Optional description rendered below the label.
   * @param int|\Closure|null $min
   *   The lowest answer. NULL sets no limit.
   * @param int|\Closure|null $max
   *   The highest answer. NULL sets no limit.
   * @param int|\Closure $step
   *   How much an arrow key changes the number.
   * @param string|\Closure $help
   *   Optional help rendered below the input.
   * @param mixed $discovered
   *   Pre-filled value that bypasses interactive input.
   * @param callable|null $transform
   *   Optional transform of the answer.
   * @param bool|string|\Closure $required
   *   TRUE or a message to show for an empty input, which is always rejected.
   * @param callable|null $validate
   *   Optional validator of the answer.
   * @param int|\Closure|null $timeout
   *   Seconds to wait for a key before the default answers. NULL uses the
   *   configured value.
   *
   * @return static
   *   The flow.
   *
   * @see \AlexSkrypnyk\Prompty\Prompty::number()
   *
   * @prompty-module number
   */
  public function number(
    string $key,
    string|\Closure $label,
    #[\SensitiveParameter] int|\Closure|null $default = NULL,
    string|\Closure $description = '',
    int|\Closure|null $min = NULL,
    int|\Closure|null $max = NULL,
    int|\Closure $step = 1,
    string|\Closure $help = '',
    #[\SensitiveParameter] mixed $discovered = NULL,
    ?callable $transform = NULL,
    bool|string|\Closure $required = FALSE,
    ?callable $validate = NULL,
    int|\Closure|null $timeout = NULL,
  ): static {
    return $this->addWidget($key, PromptyNumberControl::class, get_defined_vars());
  }

  /**
   * Adds a single-select step.
   *
   * @param string $key
   *   The step key the answer is stored under.
   * @param string|\Closure $label
   *   The widget label.
   * @param array<int|string, string|array<int|string, string>>|\Closure $options
   *   Map of option key to display label, or of heading to such a map.
   * @param string|\Closure $default
   *   Option key to focus initially.
   * @param string|\Closure $description
   *   Optional description rendered below the label.
   * @param array<int|string, string>|\Closure $hints
   *   Map of option key to hint text.
   * @param array<int|string, string>|\Closure $disabled
   *   Map of option key to the reason the option can't be chosen.
   * @param int|\Closure|null $scroll
   *   Options drawn at once. NULL uses the configured value.
   * @param bool|\Closure $filter
   *   TRUE to narrow the options to the ones that match the typed text.
   * @param string|\Closure $help
   *   Optional help rendered below the options.
   * @param mixed $discovered
   *   Pre-filled value that bypasses interactive input.
   * @param callable|null $transform
   *   Optional transform of the answer.
   * @param bool|string|\Closure $required
   *   TRUE or a message to reject a blank answer.
   * @param callable|null $validate
   *   Optional validator of the answer.
   * @param int|\Closure|null $timeout
   *   Seconds to wait for a key before the default answers. NULL uses the
   *   configured value.
   *
   * @return static
   *   The flow.
   *
   * @see \AlexSkrypnyk\Prompty\Prompty::select()
   *
   * @prompty-module select
   */
  public function select(
    string $key,
    string|\Closure $label,
    array|\Closure $options = [],
    #[\SensitiveParameter] string|\Closure $default = '',
    string|\Closure $description = '',
    array|\Closure $hints = [],
    array|\Closure $disabled = [],
    int|\Closure|null $scroll = NULL,
    bool|\Closure $filter = FALSE,
    string|\Closure $help = '',
    #[\SensitiveParameter] mixed $discovered = NULL,
    ?callable $transform = NULL,
    bool|string|\Closure $required = FALSE,
    ?callable $validate = NULL,
    int|\Closure|null $timeout = NULL,
  ): static {
    return $this->addWidget($key, PromptySelectControl::class, get_defined_vars());
  }

  /**
   * Adds a multi-select step.
   *
   * @param string $key
   *   The step key the answer is stored under.
   * @param string|\Closure $label
   *   The widget label.
   * @param array<int|string, string|array<int|string, string>>|\Closure $options
   *   Map of option key to display label, or of heading to such a map.
   * @param list<int|string>|\Closure $default
   *   Option keys to pre-check.
   * @param string|\Closure $description
   *   Optional description rendered below the label.
   * @param array<int|string, string>|\Closure $hints
   *   Map of option key to hint text.
   * @param array<int|string, string>|\Closure $disabled
   *   Map of option key to the reason the option can't be chosen.
   * @param int|\Closure|null $scroll
   *   Options drawn at once. NULL uses the configured value.
   * @param bool|\Closure $filter
   *   TRUE to narrow the options to the ones that match the typed text.
   * @param string|\Closure $order
   *   The order of the answer's keys, or a comparator.
   * @param int|\Closure|null $min
   *   The fewest options to accept. NULL sets no limit.
   * @param int|\Closure|null $max
   *   The most options to accept. NULL sets no limit.
   * @param string|\Closure $help
   *   Optional help rendered below the options.
   * @param mixed $discovered
   *   Pre-filled value that bypasses interactive input.
   * @param callable|null $transform
   *   Optional transform of the answer.
   * @param bool|string|\Closure $required
   *   TRUE or a message to reject an empty answer.
   * @param callable|null $validate
   *   Optional validator of the answer.
   * @param int|\Closure|null $timeout
   *   Seconds to wait for a key before the default answers. NULL uses the
   *   configured value.
   *
   * @return static
   *   The flow.
   *
   * @see \AlexSkrypnyk\Prompty\Prompty::multiselect()
   *
   * @prompty-module multiselect
   */
  public function multiselect(
    string $key,
    string|\Closure $label,
    array|\Closure $options = [],
    #[\SensitiveParameter] array|\Closure $default = [],
    string|\Closure $description = '',
    array|\Closure $hints = [],
    array|\Closure $disabled = [],
    int|\Closure|null $scroll = NULL,
    bool|\Closure $filter = FALSE,
    string|\Closure $order = 'options',
    int|\Closure|null $min = NULL,
    int|\Closure|null $max = NULL,
    string|\Closure $help = '',
    #[\SensitiveParameter] mixed $discovered = NULL,
    ?callable $transform = NULL,
    bool|string|\Closure $required = FALSE,
    ?callable $validate = NULL,
    int|\Closure|null $timeout = NULL,
  ): static {
    return $this->addWidget($key, PromptyMultiselectControl::class, get_defined_vars());
  }

  /**
   * Adds a text input step that suggests matching options.
   *
   * @param string $key
   *   The step key the answer is stored under.
   * @param string|\Closure $label
   *   The widget label.
   * @param array<int|string, string>|\Closure $options
   *   The suggestions, or a closure that receives the typed text and returns
   *   them. This closure does not receive the answers.
   * @param string|\Closure $default
   *   Pre-filled value that the first printable key replaces.
   * @param string|\Closure $placeholder
   *   Placeholder text shown while the input is empty. It is never the answer.
   * @param string|\Closure $description
   *   Optional description rendered below the label.
   * @param int|\Closure|null $scroll
   *   Suggestions drawn at once. NULL uses the configured value.
   * @param string|\Closure $help
   *   Optional help rendered below the suggestions.
   * @param mixed $discovered
   *   Pre-filled value that bypasses interactive input.
   * @param callable|null $transform
   *   Optional transform of the answer.
   * @param bool|string|\Closure $required
   *   TRUE or a message to reject a blank answer.
   * @param callable|null $validate
   *   Optional validator of the answer.
   * @param int|\Closure|null $timeout
   *   Seconds to wait for a key before the default answers. NULL uses the
   *   configured value.
   *
   * @return static
   *   The flow.
   *
   * @see \AlexSkrypnyk\Prompty\Prompty::suggest()
   *
   * @prompty-module suggest
   */
  public function suggest(
    string $key,
    string|\Closure $label,
    array|\Closure $options = [],
    #[\SensitiveParameter] string|\Closure $default = '',
    string|\Closure $placeholder = '',
    string|\Closure $description = '',
    int|\Closure|null $scroll = NULL,
    string|\Closure $help = '',
    #[\SensitiveParameter] mixed $discovered = NULL,
    ?callable $transform = NULL,
    bool|string|\Closure $required = FALSE,
    ?callable $validate = NULL,
    int|\Closure|null $timeout = NULL,
  ): static {
    return $this->addWidget($key, PromptySuggestControl::class, get_defined_vars(), ['options', 'transform', 'validate']);
  }

  /**
   * Adds a text input step that completes file and directory names.
   *
   * @param string $key
   *   The step key the answer is stored under.
   * @param string|\Closure $label
   *   The widget label.
   * @param string|\Closure $default
   *   Pre-filled path. Typing adds to one that ends with a separator.
   * @param string|\Closure $placeholder
   *   Placeholder text shown while the input is empty. It is never the answer.
   * @param string|\Closure $description
   *   Optional description rendered below the label.
   * @param int|\Closure|null $scroll
   *   Entries drawn at once. NULL uses the configured value, or 10.
   * @param bool|\Closure $directories_only
   *   Suggest only directories.
   * @param string|\Closure $help
   *   Optional help rendered below the suggestions.
   * @param mixed $discovered
   *   Pre-filled value that bypasses interactive input.
   * @param callable|null $transform
   *   Optional transform of the answer.
   * @param bool|string|\Closure $required
   *   TRUE or a message to reject a blank answer.
   * @param callable|null $validate
   *   Optional validator of the answer.
   * @param int|\Closure|null $timeout
   *   Seconds to wait for a key before the default answers. NULL uses the
   *   configured value.
   *
   * @return static
   *   The flow.
   *
   * @see \AlexSkrypnyk\Prompty\Prompty::path()
   *
   * @prompty-module path
   */
  public function path(
    string $key,
    string|\Closure $label,
    #[\SensitiveParameter] string|\Closure $default = '',
    string|\Closure $placeholder = '',
    string|\Closure $description = '',
    int|\Closure|null $scroll = NULL,
    bool|\Closure $directories_only = FALSE,
    string|\Closure $help = '',
    #[\SensitiveParameter] mixed $discovered = NULL,
    ?callable $transform = NULL,
    bool|string|\Closure $required = FALSE,
    ?callable $validate = NULL,
    int|\Closure|null $timeout = NULL,
  ): static {
    return $this->addWidget($key, PromptyPathControl::class, get_defined_vars());
  }

  /**
   * Adds a yes/no step.
   *
   * @param string $key
   *   The step key the answer is stored under.
   * @param string|\Closure $label
   *   The widget label.
   * @param bool|\Closure $default
   *   The answer focused initially.
   * @param string|\Closure $description
   *   Optional description rendered below the label.
   * @param bool|\Closure $cancel_on_no
   *   Cancel the flow when the answer is no.
   * @param string|\Closure $help
   *   Optional help rendered below the answers.
   * @param mixed $discovered
   *   Pre-filled value that bypasses interactive input.
   * @param callable|null $transform
   *   Optional transform of the answer.
   * @param bool|string|\Closure $required
   *   Accepted so every widget shares 1 signature.
   * @param callable|null $validate
   *   Optional validator of the answer.
   * @param int|\Closure|null $timeout
   *   Seconds to wait for a key before the default answers. NULL uses the
   *   configured value.
   *
   * @return static
   *   The flow.
   *
   * @see \AlexSkrypnyk\Prompty\Prompty::confirm()
   *
   * @prompty-module confirm
   */
  public function confirm(
    string $key,
    string|\Closure $label,
    #[\SensitiveParameter] bool|\Closure $default = TRUE,
    string|\Closure $description = '',
    bool|\Closure $cancel_on_no = FALSE,
    string|\Closure $help = '',
    #[\SensitiveParameter] mixed $discovered = NULL,
    ?callable $transform = NULL,
    bool|string|\Closure $required = FALSE,
    ?callable $validate = NULL,
    int|\Closure|null $timeout = NULL,
  ): static {
    return $this->addWidget($key, PromptyConfirmControl::class, get_defined_vars());
  }

  /**
   * Adds a step that waits for a key before the flow continues.
   *
   * @param string $key
   *   The step key the answer is stored under.
   * @param string|\Closure $label
   *   The widget label.
   * @param string|\Closure $description
   *   Optional description rendered below the label.
   * @param string|\Closure $help
   *   Optional help rendered below the label.
   * @param bool|\Closure $enter_only
   *   Continue only on Enter.
   * @param bool|\Closure $erase
   *   Remove the pause from the screen once it continues.
   * @param int|\Closure|null $timeout
   *   Seconds to wait for a key before the default answers. NULL uses the
   *   configured value.
   *
   * @return static
   *   The flow.
   *
   * @see \AlexSkrypnyk\Prompty\Prompty::pause()
   *
   * @prompty-module pause
   */
  public function pause(
    string $key,
    string|\Closure $label,
    string|\Closure $description = '',
    string|\Closure $help = '',
    bool|\Closure $enter_only = FALSE,
    bool|\Closure $erase = FALSE,
    int|\Closure|null $timeout = NULL,
  ): static {
    return $this->addWidget($key, PromptyPauseControl::class, get_defined_vars());
  }

  /**
   * Adds a step that runs an action under a spinner, or with its output drawn.
   *
   * The flow stores TRUE when the action succeeded and FALSE when it failed.
   *
   * @param string $key
   *   The step key the outcome is stored under.
   * @param string|\Closure $label
   *   The task label.
   * @param callable $action
   *   The work to run. Receives the answers collected so far, with NULL for a
   *   skipped step, and returns FALSE on failure.
   * @param string|callable $hint
   *   Optional dim line under the label, or a callable that receives the
   *   action's return value.
   * @param string|callable $success
   *   The result line on success, or a callable that receives the action's
   *   return value.
   * @param string|callable $failure
   *   The result line on failure, or a callable that receives the action's
   *   return value, or the exception it threw.
   * @param bool|\Closure $stream
   *   Draw what the action writes instead of a spinner.
   *
   * @return static
   *   The flow.
   *
   * @see \AlexSkrypnyk\Prompty\Prompty::task()
   *
   * @prompty-module tasks
   */
  public function task(
    string $key,
    string|\Closure $label,
    callable $action,
    string|callable $hint = '',
    string|callable $success = '',
    string|callable $failure = '',
    bool|\Closure $stream = FALSE,
  ): static {
    // PromptyTask calls the action with no arguments, so the action is
    // resolved to a closure bound to the answers.
    $arguments = [
      'label' => $label,
      'action' => static fn(array $results): \Closure => static fn(): mixed => $action($results),
      'hint' => $hint,
      'success' => $success,
      'failure' => $failure,
      'stream' => $stream,
    ];

    return $this->addTask($key, PromptyTask::class, $arguments);
  }

  /**
   * Adds a step that runs an action for each item under a progress bar.
   *
   * The flow stores TRUE once every item is done.
   *
   * @param string $key
   *   The step key the outcome is stored under.
   * @param string|\Closure $label
   *   The label.
   * @param array<mixed>|\Closure $items
   *   The items to work through, in order.
   * @param callable $action
   *   The work to run for 1 item. Receives the item, then the answers
   *   collected so far, with NULL for a skipped step.
   * @param string|callable $hint
   *   Optional dim line under the label, or a callable that receives the
   *   results.
   * @param string|callable $success
   *   The result line on success, or a callable that receives the results.
   * @param string|callable $failure
   *   The result line on failure, or a callable that receives the exception.
   *
   * @return static
   *   The flow.
   *
   * @see \AlexSkrypnyk\Prompty\Prompty::progress()
   *
   * @prompty-module tasks
   */
  public function progress(
    string $key,
    string|\Closure $label,
    array|\Closure $items,
    callable $action,
    string|callable $hint = '',
    string|callable $success = '',
    string|callable $failure = '',
  ): static {
    // PromptyProgress calls the action with the item alone, so the action is
    // resolved to a closure bound to the answers.
    $arguments = [
      'label' => $label,
      'items' => $items,
      'action' => static fn(array $results): \Closure => static fn(mixed $item): mixed => $action($item, $results),
      'hint' => $hint,
      'success' => $success,
      'failure' => $failure,
    ];

    return $this->addTask($key, PromptyProgress::class, $arguments);
  }

  /**
   * Adds a step an application describes as an object.
   *
   * @param \AlexSkrypnyk\Prompty\PromptyStepInterface $step
   *   The step. A when() after it replaces its condition().
   *
   * @return static
   *   The flow.
   */
  public function add(PromptyStepInterface $step): static {
    $key = $step->key();

    $call = static function (PromptyRuntime $runtime, PromptyStepContext $context) use ($step, $key): mixed {
      $widgets = [
        'text' => PromptyTextControl::class,
        'textarea' => PromptyTextareaControl::class,
        'password' => PromptyPasswordControl::class,
        'number' => PromptyNumberControl::class,
        'select' => PromptySelectControl::class,
        'multiselect' => PromptyMultiselectControl::class,
        'suggest' => PromptySuggestControl::class,
        'path' => PromptyPathControl::class,
        'confirm' => PromptyConfirmControl::class,
      ];

      $widget = $step->widget();

      if (!isset($widgets[$widget])) {
        throw new \UnexpectedValueException(sprintf('Step "%s" names the widget "%s". A step provider names 1 of: %s.', $key, $widget, implode(', ', array_keys($widgets))));
      }

      // A full build has every widget, so only a reduced build runs this.
      // @codeCoverageIgnoreStart
      if (isset(self::MISSING[$widget])) {
        PromptyRuntime::rejectCall('PromptyFlow', $widget, self::MISSING);
      }

      // @codeCoverageIgnoreEnd
      $arguments = $step->arguments($context->results());

      foreach (['runtime', 'context'] as $reserved) {
        if (array_key_exists($reserved, $arguments)) {
          throw new \UnexpectedValueException(sprintf('The arguments of step "%s" include "%s". The flow passes it to the widget itself.', $key, $reserved));
        }
      }

      if (!is_string($arguments['label'] ?? NULL)) {
        throw new \UnexpectedValueException(sprintf('The arguments of step "%s" have no string "label". A step provider returns named arguments, such as [\'label\' => \'Dessert\'].', $key));
      }

      return self::callWidget($widgets[$widget], $arguments, $runtime, $context);
    };

    return $this->addStep($key, $call, $step->condition(...));
  }

  /**
   * Adds a heading over the top-level steps that follow it.
   *
   * The heading is drawn only when a step before the next section renders.
   *
   * @param string $title
   *   The heading text, drawn bold. A newline starts another heading line.
   * @param string $description
   *   Optional description drawn dim below the title.
   *
   * @return static
   *   The flow.
   *
   * @throws \LogicException
   *   When a child scope is open.
   * @throws \InvalidArgumentException
   *   When the title is blank.
   */
  public function section(string $title, string $description = ''): static {
    if ($this->parents !== []) {
      throw new \LogicException(sprintf('Section "%s" is among the children of step "%s". A section heads top-level steps, so close the children with end() first.', $title, $this->parents[count($this->parents) - 1]));
    }

    if (trim($title) === '') {
      throw new \InvalidArgumentException('A section must have a title: it is the heading drawn above its steps.');
    }

    return $this->addEntry(['__section' => $title, '__description' => $description, '__condition' => NULL]);
  }

  /**
   * Adds a note drawn in the tree where it sits.
   *
   * A closure given for the message or the type receives the answers so far
   * and runs when the note is reached.
   *
   * @param string|\Closure $message
   *   The message. A newline starts another line, and SGR styling is kept.
   * @param string|\Closure $type
   *   One of 'info', 'success', 'warning' or 'error'. run() rejects any other
   *   string, and a closure's return value is checked when the note is drawn.
   *
   * @return static
   *   The flow.
   */
  public function note(string|\Closure $message, string|\Closure $type = 'info'): static {
    return $this->addEntry(['__note' => $message, '__type' => $type, '__condition' => NULL]);
  }

  /**
   * Sets the condition of the step, section or note added last.
   *
   * @param callable $condition
   *   Receives the answers collected so far, with NULL for a skipped step,
   *   and returns FALSE to skip the step and its children.
   *
   * @return static
   *   The flow.
   *
   * @throws \LogicException
   *   When the current scope has nothing to apply the condition to.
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
   * Leaves the step added last out of the step numbering.
   *
   * The step draws no number and is not counted in the 'total' numbering.
   * Its children draw no numbers either.
   *
   * @return static
   *   The flow.
   *
   * @throws \LogicException
   *   When the entry added last is not a step.
   */
  public function unnumbered(): static {
    $entry = $this->lastStep('unnumbered()', 'leaves out the number of the step added before it', 'Only a step has a number.');
    $this->scopes[count($this->scopes) - 1][$entry]['__numbered'] = FALSE;

    return $this;
  }

  /**
   * Opens a scope for the children of the step added last.
   *
   * Steps added until the matching end() run after the step, nested under it.
   *
   * @return static
   *   The flow.
   *
   * @throws \LogicException
   *   When the entry added last is not a step.
   */
  public function children(): static {
    $entry = $this->lastStep('children()', 'opens a scope under the step added before it', 'Only a step takes children.');
    $step = $this->scopes[count($this->scopes) - 1][$entry];

    /** @var string $key */
    $key = $step['__key'];
    /** @var list<array<string, mixed>> $children */
    $children = $step['__children'];
    $this->parents[] = $key;
    $this->scopes[] = $children;

    return $this;
  }

  /**
   * Closes the scope the last children() opened.
   *
   * @return static
   *   The flow.
   *
   * @throws \LogicException
   *   When no scope is open.
   */
  public function end(): static {
    if ($this->parents === []) {
      $last = array_key_last($this->keys);

      throw new \LogicException($last === NULL ? 'end() closes a scope opened with children(), and none is open.' : sprintf('end() after step "%s" closes a scope opened with children(), and none is open.', $last));
    }

    $children = array_pop($this->scopes);
    array_pop($this->parents);

    $scope = count($this->scopes) - 1;
    $entry = array_key_last($this->scopes[$scope]);

    if ($entry !== NULL) {
      $this->scopes[$scope][$entry]['__children'] = $children;
    }

    return $this;
  }

  /**
   * Runs the flow.
   *
   * @param string|callable|null $intro
   *   Intro message drawn before the first step. NULL keeps the one set with
   *   intro(). A callable receives the answers so far and returns the
   *   message, or NULL when it draws its own output.
   * @param string|callable|null $outro
   *   Outro message drawn after the last step, or a callable as for $intro.
   * @param string|callable|null $cancelled
   *   Message drawn when the flow is cancelled, or a callable as for $intro.
   * @param string|callable|null $failed
   *   Message drawn when a step throws after the flow has drawn anything,
   *   before the exception is rethrown, or a callable as for $intro. NULL
   *   draws the 'failed' label.
   * @param bool|string $numbering
   *   TRUE numbers steps as (1), (2) and nested (2.1). 'total' also shows the
   *   number of top-level steps due, through the 'step_total' label. FALSE
   *   draws no numbers. A step marked with unnumbered() takes no number.
   * @param array<string, string>|null $symbols_unicode
   *   Partial unicode symbol overrides.
   * @param array<string, string>|null $symbols_ascii
   *   Partial ASCII symbol overrides.
   * @param array<string, string>|null $colors
   *   Partial ANSI color overrides.
   * @param array<string, string>|null $spacing
   *   Partial spacing overrides.
   * @param array<string, string>|null $labels
   *   Partial label overrides.
   * @param bool|null $unicode
   *   Force unicode (TRUE) or ASCII (FALSE). NULL keeps the current setting.
   * @param bool|null $ansi
   *   Force ANSI colors (TRUE) or suppress them (FALSE). NULL keeps the
   *   current setting.
   * @param string|null $env_prefix
   *   Environment variable prefix.
   * @param list<string>|null $truthy
   *   Values treated as TRUE.
   * @param list<string>|null $falsy
   *   Values treated as FALSE.
   * @param mixed $output
   *   Where rendered output is written: a writable stream resource, or a
   *   callable that receives each chunk as a string.
   * @param bool|string|null $interactive
   *   Read input (TRUE), or answer every step without reading it (FALSE).
   *   'auto' reads input only when STDIN is a terminal.
   * @param int|null $scroll
   *   Options a select or multiselect, or suggestions a suggest or path, draws
   *   at once. 0 draws every one, or 10 in a path.
   * @param int|null $width
   *   Terminal columns that rendered lines wrap to. 0 detects the width.
   * @param bool|null $legend
   *   Draw the keys each widget accepts under it (TRUE), or leave them out.
   * @param string|null $back_key
   *   The key that steps back to the previous step, from 'ctrl-a' to
   *   'ctrl-z'. '' turns stepping back off.
   * @param int|null $timeout
   *   Seconds each step waits for a key before it answers from its default. 0
   *   waits forever.
   * @param bool|null $plain
   *   Print each question once and read a typed line for the answer (TRUE), or
   *   draw widgets that redraw in place (FALSE).
   *
   * @return PromptyAnswers|null
   *   The answers keyed by step key, with NULL for a skipped step, or NULL
   *   when the flow is cancelled.
   *
   * @throws \InvalidArgumentException
   *   When $numbering is a string other than 'total', a configuration option
   *   is one configure() rejects, the environment variable a step is looked
   *   up as cannot be exported, or a note has a string type that is not a
   *   note type.
   * @throws \LogicException
   *   When a scope opened with children() is still open.
   * @throws \UnexpectedValueException
   *   When an intro, outro, cancelled or failed callable returns anything
   *   other than a string or NULL.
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
    ?int $timeout = NULL,
    ?bool $plain = NULL,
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
  public function __call(string $name, #[\SensitiveParameter] array $arguments): never {
    PromptyRuntime::rejectCall('PromptyFlow', $name, self::MISSING);
  }

  /**
   * Adds a widget step whose closure arguments resolve when it is reached.
   *
   * @param string $key
   *   The step key.
   * @param class-string<\AlexSkrypnyk\Prompty\PromptyControl<covariant string|int|bool|list<string>>>|\Closure $widget
   *   The control or the closure to start, as callWidget() describes.
   * @param array<string, mixed> $arguments
   *   The arguments of the step method, keyed by name. The key is left out of
   *   what the widget receives.
   * @param list<string> $fixed
   *   The arguments passed as given. Any other one that is a closure is
   *   replaced by what the closure returns.
   * @param \Closure|null $outcome
   *   Maps the widget's return value to the answer the flow stores, or NULL
   *   to store it as is.
   *
   * @return static
   *   The flow.
   */
  protected function addWidget(
    string $key,
    string|\Closure $widget,
    #[\SensitiveParameter] array $arguments,
    array $fixed = ['order', 'transform', 'validate'],
    ?\Closure $outcome = NULL,
  ): static {
    unset($arguments['key']);

    $call = static function (PromptyRuntime $runtime, PromptyStepContext $context) use ($widget, $arguments, $fixed, $outcome): mixed {
      $results = $context->results();

      foreach ($arguments as $name => $value) {
        if ($value instanceof \Closure && !in_array($name, $fixed, TRUE)) {
          $arguments[$name] = $value($results);
        }
      }

      $value = self::callWidget($widget, $arguments, $runtime, $context);

      return $outcome instanceof \Closure ? $outcome($value) : $value;
    };

    return $this->addStep($key, $call);
  }

  /**
   * Adds a step that runs a task and stores whether it succeeded.
   *
   * @param string $key
   *   The step key.
   * @param class-string<\AlexSkrypnyk\Prompty\PromptyTask> $task
   *   The class of the task.
   * @param array<string, mixed> $arguments
   *   The arguments of the task, keyed by name. A closure is replaced by what
   *   it returns, apart from the hint and the result lines.
   *
   * @return static
   *   The flow.
   *
   * @prompty-module tasks
   */
  protected function addTask(string $key, string $task, #[\SensitiveParameter] array $arguments): static {
    $start = static fn(PromptyRuntime $runtime, PromptyStepContext $context, #[\SensitiveParameter] array $arguments): mixed => (new $task($runtime, $context, ...$arguments))->run();

    // A flow stores the outcome rather than the return value, which can be
    // NULL, the value a cancelled step answers with.
    return $this->addWidget($key, $start, $arguments, ['hint', 'success', 'failure'], static fn(mixed $value): bool => $value !== FALSE);
  }

  /**
   * Starts the widget or the task of a step that is reached.
   *
   * @param class-string<\AlexSkrypnyk\Prompty\PromptyControl<covariant string|int|bool|list<string>>>|\Closure $widget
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
  protected static function callWidget(string|\Closure $widget, #[\SensitiveParameter] array $arguments, PromptyRuntime $runtime, PromptyStepContext $context): mixed {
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
   * Finds the step added last to the current scope.
   *
   * @param string $method
   *   The calling method's name, such as 'children()'.
   * @param string $action
   *   What the method does, for the message when the scope is empty.
   * @param string $rule
   *   Why the entry must be a step, for the message when it is not.
   *
   * @return int
   *   The step's index in the current scope.
   *
   * @throws \LogicException
   *   When the current scope is empty, or its last entry is a section or a
   *   note.
   */
  protected function lastStep(string $method, string $action, string $rule): int {
    $scope = $this->scopes[count($this->scopes) - 1];
    $entry = array_key_last($scope);

    if ($entry === NULL) {
      throw new \LogicException($this->emptyScopeMessage($method . ' ' . $action));
    }

    $step = $scope[$entry];

    if (!isset($step['__key'])) {
      $kind = isset($step['__section']) ? 'section' : 'note';
      $text = $step['__section'] ?? $step['__note'];

      // A closure message has no text until the note is reached, and text with
      // control characters can't be shown.
      $is_shown = is_string($text) && preg_match('/^\P{Cc}*$/Du', $text) === 1;

      throw new \LogicException($is_shown ? sprintf('%s follows the %s "%s". %s', $method, $kind, $text, $rule) : sprintf('%s follows a %s. %s', $method, $kind, $rule));
    }

    return $entry;
  }

  /**
   * Rejects a flow whose child scopes are not all closed.
   *
   * @throws \LogicException
   *   When a scope opened with children() is still open.
   */
  protected function assertClosed(): void {
    if ($this->parents !== []) {
      throw new \LogicException(sprintf('The children of step "%s" are still open. Close them with end() before run().', $this->parents[count($this->parents) - 1]));
    }
  }

  /**
   * Builds the message for a call that needs an entry in an empty scope.
   *
   * @param string $action
   *   What the call does, starting with its name.
   *
   * @return string
   *   The message, naming the step whose children are empty.
   */
  protected function emptyScopeMessage(string $action): string {
    if ($this->parents === []) {
      return $action . ', and the flow has no step yet.';
    }

    return sprintf('%s, and the children of step "%s" have no step yet.', $action, $this->parents[count($this->parents) - 1]);
  }

}
