<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty\Tests\Functional;

use PHPUnit\Framework\AssertionFailedError;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Functional tests for the size of the code each edition embeds.
 */
#[CoversNothing]
#[Group('functional')]
final class PayloadSizeTest extends EmbedTestCase {

  /**
   * The most bytes each payload can have, keyed by edition and mode.
   *
   * Sizes are of a build from src/, which holds the __PROMPTY_VERSION__ token
   * in place of a version, so the length of a version does not count.
   */
  protected const array CEILINGS = [
    'full' => ['min' => 125382, 'compact' => 84996],
    'slim' => ['min' => 94563, 'compact' => 65232],
    'output' => ['min' => 62339, 'compact' => 41570],
  ];

  /**
   * Tests that a payload fits its ceiling, and that 1 byte more does not.
   */
  #[DataProvider('dataProviderPayloadCeiling')]
  public function testPayloadCeiling(string $edition, string $mode): void {
    $this->assertWithinCeiling($edition, $mode, self::$root . '/build/Prompty.php');

    $room = self::CEILINGS[$edition][$mode] - $this->measure($edition, $mode, self::$root . '/build/Prompty.php');

    $this->assertWithinCeiling($edition, $mode, $this->padSource($room));

    $this->expectException(AssertionFailedError::class);
    $this->expectExceptionMessage(sprintf('The %s %s payload is %d bytes, 1 over its ceiling', $edition, $mode, self::CEILINGS[$edition][$mode] + 1));
    $this->assertWithinCeiling($edition, $mode, $this->padSource($room + 1));
  }

  public static function dataProviderPayloadCeiling(): \Iterator {
    foreach (self::CEILINGS as $edition => $ceilings) {
      foreach (array_keys($ceilings) as $mode) {
        yield $edition . ', ' . $mode => [$edition, $mode];
      }
    }
  }

  public function testEveryEditionHasCeilings(): void {
    $this->processRun('php', ['-r', 'define("EMBED_LIBRARY", TRUE); require $argv[1]; echo implode(",", [EMBED_FULL_EDITION, ...array_keys(EMBED_EDITIONS)]);', self::$root . '/build/embed.php']);
    $this->assertProcessSuccessful();

    $this->assertSame(array_keys(self::CEILINGS), explode(',', $this->processGet()->getOutput()));
  }

  protected function assertWithinCeiling(string $edition, string $mode, string $source): void {
    $ceiling = self::CEILINGS[$edition][$mode];
    $size = $this->measure($edition, $mode, $source);

    $this->assertLessThanOrEqual($ceiling, $size, sprintf('The %s %s payload is %d bytes, %d over its ceiling. Make it smaller, or raise the ceiling in the same change.', $edition, $mode, $size, $size - $ceiling));
  }

  protected function measure(string $edition, string $mode, string $source): int {
    $path = self::$tmp . '/Prompty.payload';
    $this->runEmbed(...$this->withMode($mode === 'compact', ['--source', $source, '--edition=' . $edition, '--payload', $path]));

    return strlen($this->readFile($path));
  }

  /**
   * Copy Prompty.php with a longer version, which adds bytes to a payload.
   */
  protected function padSource(int $bytes): string {
    return $this->copyReleasedSource('__PROMPTY_VERSION__' . str_repeat('0', $bytes));
  }

}
