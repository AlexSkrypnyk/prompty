<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty;

/**
 * Draws the keys a widget accepts below it.
 *
 * @prompty-module input
 */
trait PromptyLegendTrait {

  /**
   * Renders the keys a widget accepts, drawn like help.
   *
   * A segment whose label is blank is left out, so an empty label removes
   * that key from the legend. The back key is listed last, and only in a flow
   * step it can step back from.
   *
   * @param string $widget
   *   The widget type: text, select, multiselect, suggest, confirm, pause, or
   *   pause_enter for a pause that continues only on Enter.
   * @param int $depth
   *   The current nesting depth.
   * @param array<int, bool> $open
   *   Tracks which depth levels have continuing siblings.
   *
   * @return array<int, string>
   *   The rendered legend lines, or no lines when the legend is off.
   */
  #[\Override]
  public function renderLegend(string $widget, int $depth = 0, array $open = []): array {
    $config = $this->settings->current();

    if (!$config->showLegend) {
      return [];
    }

    $move = $this->style->label('legend_move') === '' ? '' : $this->style->symbol('legend_vertical') . ' ' . $this->style->label('legend_move');
    $toggle = $this->style->label('legend_toggle') === '' ? '' : $this->style->symbol('legend_horizontal') . ' ' . $this->style->label('legend_toggle');
    $enter = $this->style->label('legend_enter');

    $segments = match ($widget) {
      'select' => [$move, $enter],
      'multiselect' => [$move, $this->style->label('legend_space'), $enter],
      'suggest' => [$this->style->label('legend_type'), $move, $enter],
      'confirm' => [$toggle, $this->style->label('legend_yes_no'), $enter],
      'pause' => [$this->style->label('legend_any_key')],
      'pause_enter' => [$this->style->label('legend_continue')],
      default => [$enter],
    };

    if ($config->backKey !== '' && $this->style->label('legend_back') !== '' && $this->pending !== NULL && $this->backTarget() !== NULL) {
      $segments[] = str_replace('-', '+', $config->backKey) . ' ' . $this->style->label('legend_back');
    }

    $segments = array_filter($segments, fn(string $segment): bool => trim($segment) !== '');

    return $this->runtime->layout->help(implode(' ' . $this->style->symbol('legend_separator') . ' ', $segments), $depth, $open);
  }

}
