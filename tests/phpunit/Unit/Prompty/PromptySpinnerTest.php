<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty\Tests\Unit\Prompty;

use AlexSkrypnyk\Prompty\PromptySpinner;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests for the spinner where it cannot animate.
 *
 * TaskTerminalTest and TaskEndTest run it on a terminal.
 */
#[CoversClass(PromptySpinner::class)]
#[Group('unit')]
#[Group('module:tasks')]
final class PromptySpinnerTest extends PromptyTestCase {

  #[DataProvider('dataProviderAnimateDoesNotFork')]
  public function testAnimateDoesNotFork(?\Closure $output): void {
    $spinner = new PromptySpinner();

    $drawn = $this->captureOutput(function () use ($spinner, $output, &$pid): void {
      $pid = $spinner->animate($output, fn(int $index): array => ['frame'], 1);
      $spinner->stopAnimation($pid);
      $spinner->stopAnimations();
    });

    $this->assertNull($pid);
    $this->assertSame('', $drawn);
  }

  public static function dataProviderAnimateDoesNotFork(): \Iterator {
    yield 'buffered echo' => [NULL];
    yield 'callable target' => [fn(string $chunk): null => NULL];
  }

}
