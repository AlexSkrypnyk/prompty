<?php

/**
 * @file
 * Fixture - a standalone multiselect widget that prints its answer.
 */

declare(strict_types=1);

require __DIR__ . '/../../../dist/Prompty.php';

use AlexSkrypnyk\Prompty\Prompty;

$answer = Prompty::multiselect('Extras', options: ['bread' => 'Bread', 'olives' => 'Olives', 'herbs' => 'Herbs']);

echo 'Answer: ' . ($answer === NULL ? 'NULL' : implode(',', $answer)) . PHP_EOL;
