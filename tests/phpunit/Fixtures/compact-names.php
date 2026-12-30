<?php

/**
 * @file
 * Fixture - prints as JSON the methods of a class file that --compact renames.
 *
 * Pass the path of the class file. It also prints the methods of each PHP class
 * that the file names.
 */

declare(strict_types=1);

define('EMBED_LIBRARY', TRUE);
require __DIR__ . '/../../../embed.php';

$source = (string) file_get_contents($argv[1]);
$tokens = token_get_all($source);
$methods = embed_compact_members($tokens, embed_compact_internal_classes($source))['methods'];
$kept = array_column(array_filter($methods, fn(array $method): bool => $method['is_api']), 'name');
$php_methods = [];

foreach ($tokens as $token) {
  if (!is_array($token) || $token[0] !== T_NAME_FULLY_QUALIFIED) {
    continue;
  }

  $class = ltrim($token[1], '\\');

  if ((class_exists($class) || interface_exists($class)) && (new \ReflectionClass($class))->isInternal()) {
    $php_methods[$class] = get_class_methods($class);
  }
}

echo json_encode([
  'renamed' => array_values(array_unique(array_filter(array_diff(array_column($methods, 'name'), $kept), fn(string $name): bool => !str_starts_with($name, '__')))),
  'php' => $php_methods,
], JSON_THROW_ON_ERROR);
