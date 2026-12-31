<?php

/**
 * @file
 * Fixture - a standalone text widget that prints its answer.
 */

declare(strict_types=1);

require __DIR__ . '/../../../dist/Prompty.php';

use AlexSkrypnyk\Prompty\Prompty;

$answer = Prompty::text('Dish name');

echo 'Answer: ' . var_export($answer, TRUE) . PHP_EOL;
