<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty;

/**
 * Adds the task step to a flow builder.
 *
 * @prompty-module tasks
 */
trait PromptyTasksStepTrait {

  /**
   * {@inheritdoc}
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
    // Prompty::task() calls the action with no arguments, so the action is
    // resolved to a closure bound to the answers.
    $bind = static fn(array $results): \Closure => static fn(): mixed => $action($results);
    $resolved = ['label' => $label, 'action' => $bind, 'stream' => $stream];
    $fixed = ['hint' => $hint, 'success' => $success, 'failure' => $failure];

    $start = static function (PromptyRuntime $runtime, PromptyInterimStepContext $context, array $arguments): mixed {
      /** @var array{label: string, action: \Closure} $arguments */
      return Prompty::task(...$arguments, ctx: $context->ctx());
    };

    // A flow stores the outcome rather than the return value, which can be
    // NULL, the value a cancelled step answers with.
    return $this->addWidget($key, $start, $resolved, $fixed, static fn(mixed $value): bool => $value !== FALSE);
  }

}
