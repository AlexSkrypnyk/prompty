<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty\Tests\Unit\Prompty;

use AlexSkrypnyk\Prompty\PromptyPathControl;

/**
 * A path control that splits paths as it does on Windows.
 */
class PromptyPathControlWindows extends PromptyPathControl {

  /**
   * {@inheritdoc}
   */
  #[\Override]
  protected function separators(): string {
    return '/\\';
  }

}
