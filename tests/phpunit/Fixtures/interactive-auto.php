<?php

/**
 * @file
 * Fixture - a flow that reads input only when STDIN is a terminal.
 */

declare(strict_types=1);

require __DIR__ . '/../../../build/Prompty.php';

use AlexSkrypnyk\Prompty\Prompty;

$results = Prompty::flow()
  ->select('course', 'Course', options: ['starter' => 'Starter', 'main' => 'Main', 'dessert' => 'Dessert'], default: 'main')
  ->multiselect('extras', 'Extras', options: ['bread' => 'Bread', 'olives' => 'Olives', 'herbs' => 'Herbs'], default: ['bread'])
  ->text('note', 'Kitchen note', default: 'no nuts')
  ->run(interactive: 'auto');

echo 'Answers: ' . json_encode($results) . PHP_EOL;
