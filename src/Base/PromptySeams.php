<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty;

/**
 * Declares every method of the base that a module can override.
 *
 * A seam is the only way the base reaches a module. Here it returns what a
 * build without that module needs, and exactly 1 module overrides it.
 */
abstract class PromptySeams {

}
