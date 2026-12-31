<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty;

/**
 * Runs 1 action for each item, and draws a bar of how many are done.
 *
 * @prompty-internal
 * @prompty-module tasks
 */
class PromptyProgress extends PromptyTask {

  /**
   * The most columns the bar takes.
   */
  protected const int BAR_WIDTH = 20;

  /**
   * The items to work through.
   *
   * @var array<mixed>
   */
  protected array $items;

  /**
   * The number of items whose action has returned.
   */
  protected int $done = 0;

  /**
   * Constructs a progress bar.
   *
   * Prompty::progress() documents the arguments after the first 2.
   *
   * @param PromptyRuntime $runtime
   *   What the library shares.
   * @param PromptyStepContext $context
   *   The flow step the work runs in, or a neutral context outside a flow.
   * @param string $label
   *   The label.
   * @param array<mixed> $items
   *   The items to work through.
   * @param callable $action
   *   The work to run for 1 item.
   * @param string|callable $hint
   *   The hint, or a callable that receives the results.
   * @param string|callable $success
   *   The result line on success, or a callable that receives the results.
   * @param string|callable $failure
   *   The result line on failure, or a callable that receives the exception.
   */
  public function __construct(
    PromptyRuntime $runtime,
    PromptyStepContext $context,
    string $label,
    array $items,
    callable $action,
    string|callable $hint = '',
    string|callable $success = '',
    string|callable $failure = '',
  ) {
    parent::__construct($runtime, $context, $label, $action, $hint, $success, $failure);

    $this->items = $items;
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  protected function perform(\Closure $redraw): mixed {
    $results = [];

    foreach ($this->items as $key => $item) {
      $results[$key] = ($this->action)($item);
      $this->done++;
      $redraw();
    }

    return $results;
  }

  /**
   * Returns no detail lines, because there can be a result for every item.
   *
   * @param mixed $value
   *   The results.
   *
   * @return list<string>
   *   No lines.
   */
  #[\Override]
  protected function details(mixed $value): array {
    return [];
  }

  /**
   * Starts nothing.
   *
   * A child process holds the count it was forked with, so its frames would
   * replace the bar with an earlier one.
   *
   * @param resource|\Closure|null $output
   *   The output target the bar is drawn on (NULL = echo).
   * @param int $rows
   *   The number of terminal rows the bar occupies.
   *
   * @return int|null
   *   NULL.
   */
  #[\Override]
  protected function animate($output, int $rows): ?int {
    return NULL;
  }

  /**
   * Renders the label, then the bar and the count.
   *
   * @param int $index
   *   Not used, because the bar changes with the count alone.
   *
   * @return list<string>
   *   The rows. There is no bar without items, and only the count when the
   *   terminal has no room for a bar.
   */
  #[\Override]
  protected function frame(int $index): array {
    $label = $this->renderLabel('active', 'cyan');
    $total = count($this->items);

    if ($total === 0) {
      return $label;
    }

    $text = $this->runtime->text;
    $style = $this->runtime->style;
    $gutter = $this->gutter();
    $gap = $this->runtime->settings->current()->spacing['indent'];
    $filled = $style->symbol('progress_filled');
    $empty = $style->symbol('progress_empty');

    // The widest count is reserved, so the bar keeps its width.
    $room = $this->runtime->terminal->columns() - $text->displayWidth($gutter . $gap . $total . '/' . $total);
    // A configured symbol can be wide, or empty.
    $cells = max(0, intdiv(min(static::BAR_WIDTH, $room), max(1, $text->displayWidth($filled), $text->displayWidth($empty))));
    $done = intdiv($cells * $this->done, $total);
    $bar = $cells > 0 ? $style->color(str_repeat($filled, $done), 'cyan') . $style->color(str_repeat($empty, $cells - $done), 'gray') . $gap : '';

    return [...$label, ...$text->wrap($gutter, $bar . $style->color($this->done . '/' . $total, 'dim'), $gutter)];
  }

}
