<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty;

/**
 * Draws the keys a widget accepts below it.
 *
 * @prompty-module legend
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
  protected function renderLegend(string $widget, int $depth = 0, array $open = []): array {
    if (!$this->cfgShowLegend) {
      return [];
    }

    $move = $this->label('legend_move') === '' ? '' : $this->cfgSymbols['legend_vertical'] . ' ' . $this->label('legend_move');
    $toggle = $this->label('legend_toggle') === '' ? '' : $this->cfgSymbols['legend_horizontal'] . ' ' . $this->label('legend_toggle');
    $enter = $this->label('legend_enter');

    $segments = match ($widget) {
      'select' => [$move, $enter],
      'multiselect' => [$move, $this->label('legend_space'), $enter],
      'suggest' => [$this->label('legend_type'), $move, $enter],
      'confirm' => [$toggle, $this->label('legend_yes_no'), $enter],
      'pause' => [$this->label('legend_any_key')],
      'pause_enter' => [$this->label('legend_continue')],
      default => [$enter],
    };

    if ($this->cfgBackKey !== '' && $this->label('legend_back') !== '' && $this->pending !== NULL && $this->backTarget() !== NULL) {
      $segments[] = str_replace('-', '+', $this->cfgBackKey) . ' ' . $this->label('legend_back');
    }

    $segments = array_filter($segments, fn(string $segment): bool => trim($segment) !== '');

    return $this->renderHelp(implode(' ' . $this->cfgSymbols['legend_separator'] . ' ', $segments), $depth, $open);
  }

}
