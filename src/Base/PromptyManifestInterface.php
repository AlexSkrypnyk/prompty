<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty;

/**
 * Declares what a build says about itself: its version and its modules.
 *
 * The modules come from the MODULES constant of the class. scripts/build.php
 * checks it against the @prompty-module tags in the source.
 */
interface PromptyManifestInterface {

  /**
   * Returns the version of the library.
   *
   * @return string
   *   The version, or 'development' in a copy run from source.
   */
  public static function version(): string;

  /**
   * Checks whether this build holds a module.
   *
   * @param string $module
   *   The module name, such as 'tasks'.
   *
   * @return bool
   *   TRUE when the build holds the module.
   */
  public static function has(string $module): bool;

}
