<?php

/**
 * @file
 * Fixture - a standalone pause widget that prints its answer.
 *
 * Pass --enter-only to continue only on Enter, and --timeout=<seconds> to
 * continue without a key.
 */

declare(strict_types=1);

require __DIR__ . '/../../../dist/Prompty.php';

use AlexSkrypnyk\Prompty\Prompty;

$opts = getopt('', ['enter-only', 'timeout:']);
$answer = Prompty::pause('Press any key to start the order...', enter_only: isset($opts['enter-only']), timeout: (int) ($opts['timeout'] ?? 0));

echo 'Answer: ' . var_export($answer, TRUE) . PHP_EOL;
