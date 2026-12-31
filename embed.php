<?php

/**
 * @file
 * Embedder - minifies and embeds a PHP class into a target script.
 *
 * Part of the Prompty project.
 *
 * @see https://github.com/AlexSkrypnyk/prompty
 *
 * Run the script without arguments to see the usage, arguments and options.
 *
 * The target script must contain // @embed-start and // @embed-end markers.
 * The minified class is inserted between these markers, and the start marker
 * records the class, its version, the minification mode, the SHA-256 of the
 * inserted code and the SHA-256 of this script.
 *
 * The class can be embedded with some of its modules only, and the start
 * marker then lists them. A class or a method names its module in its docblock,
 * so the list is read from the class file itself.
 *
 * The same source, mode and modules always produce the same bytes, so the
 * inserted code can be compared with a rebuild from a release. On the first
 * embed, a kill switch block is injected after the embed region if one is not
 * already present; a re-embed changes nothing outside the markers.
 * The embedded script is then run to verify it works, and the snippets that
 * let the consumer's repository verify the embedded code are printed.
 *
 * --check verifies an embedded script against its marker and, with --sums,
 * against a rebuild from the release the marker names.
 *
 * A script that defines EMBED_LIBRARY before it loads this file gets the
 * functions only, and nothing runs.
 */

declare(strict_types=1);

define('EMBED_SOURCE', __DIR__ . '/Prompty.php');

define('EMBED_MARKER_START', '@embed-start');
define('EMBED_MARKER_END', '@embed-end');

// Group 1 is the rest of the start marker line, group 2 the embedded code and
// group 3 the rest of the end marker line. A marker sits on 1 line.
define('EMBED_REGION_PATTERN', '/^[ \t]*\/\/[ \t]*' . preg_quote(EMBED_MARKER_START, '/') . '\b([^\n]*)\n(.*?)^[ \t]*\/\/[ \t]*' . preg_quote(EMBED_MARKER_END, '/') . '\b([^\n]*)/ms');

define('EMBED_MODES', ['min', 'compact']);

// The module that every build holds.
define('EMBED_BASE_MODULE', 'base');

// The edition that holds every module of the class file.
define('EMBED_FULL_EDITION', 'full');

define('EMBED_EDITIONS', [
  'slim' => ['base', 'input', 'text', 'select', 'multiselect', 'confirm', 'flow'],
  'output' => ['base', 'tasks', 'table-box'],
]);

// Group 1 is the module names, each in single quotes.
define('EMBED_MODULES_PATTERN', '/\bconst\s+array\s+MODULES\s*=\s*\[([^\]]*)\]/');

// Group 1 is the methods the build lost, each with its module. A class with
// this constant is part of the public API.
define('EMBED_MISSING_PATTERN', '/\bconst\s+array\s+MISSING\s*=\s*\[([^\]]*)\]/');

// The start of a class at the start of a line, with its modifiers.
define('EMBED_CLASS_PATTERN', '/^(?:(?:abstract|final|readonly)\s+)*class\s+\w+/m');

// The keywords that can stand between a docblock and 'class'.
define('EMBED_CLASS_MODIFIERS', [T_ABSTRACT, T_FINAL, T_READONLY]);

// The line that names a build. scripts/build.php writes the first one, so a
// class file without it stays without it.
define('EMBED_BUNDLE_PATTERN', '/^\/\/ Bundle: .*$/m');

define('EMBED_RELEASE_REPO', 'AlexSkrypnyk/prompty');
define('EMBED_RELEASE_FINGERPRINT', '755E824E80F849135F5F4043E71EDB25C4F6D89D');
define('EMBED_SUMS_EMBEDDER', 'embed.php');

// Windows' cmd.exe cannot open /dev/null, and a failed redirect skips the
// command.
define('EMBED_NULL_DEVICE', PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null');

// Docblock tags for static analysis tools, which the embedded class does not
// need.
define('EMBED_TOOL_TAG_PATTERN', '/^\s*\*\s*@(?:phpstan|psalm|phan)-/');

// The docblock tag of a class that scripts do not call.
define('EMBED_INTERNAL_TAG_PATTERN', '/^\h*\*\h*@prompty-internal\h*\R/m');

define('EMBED_SHORT_NAME_ALPHABET', 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ');

define('EMBED_RESERVED_VARIABLES', [
  'this', 'GLOBALS', '_SERVER', '_GET', '_POST', '_FILES', '_COOKIE', '_SESSION', '_REQUEST', '_ENV', 'argc', 'argv',
]);

// Short method names avoid keywords, so a renamed call never reads as one.
define('EMBED_RESERVED_WORDS', [
  'abstract', 'and', 'array', 'as', 'break', 'callable', 'case', 'catch', 'class', 'clone', 'const', 'continue', 'declare', 'default', 'die', 'do',
  'echo', 'else', 'elseif', 'empty', 'enddeclare', 'endfor', 'endforeach', 'endif', 'endswitch', 'endwhile', 'enum', 'eval', 'exit', 'extends',
  'final', 'finally', 'fn', 'for', 'foreach', 'function', 'global', 'goto', 'if', 'implements', 'include', 'instanceof', 'insteadof', 'interface',
  'isset', 'list', 'match', 'namespace', 'new', 'or', 'parent', 'print', 'private', 'protected', 'public', 'readonly', 'require', 'return', 'self',
  'static', 'switch', 'throw', 'trait', 'try', 'unset', 'use', 'var', 'while', 'xor', 'yield',
]);

// These read or write variables by name, so renaming breaks them.
define('EMBED_NAME_SENSITIVE_FUNCTIONS', ['compact', 'extract']);

// Tokens that can sit between a visibility keyword and the member it applies
// to.
define('EMBED_MODIFIER_TOKENS', [
  T_WHITESPACE, T_STRING, T_ARRAY, T_STATIC, T_READONLY, T_FINAL, T_ABSTRACT, T_NS_SEPARATOR, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED,
]);

define('EMBED_DECLARATION_TOKENS', [T_CLASS, T_TRAIT, T_INTERFACE, T_ENUM]);

// The words of a class header that are not class names.
define('EMBED_HEADER_WORDS', ['abstract', 'final', 'readonly', 'class', 'trait', 'interface', 'extends', 'implements']);

define('EMBED_AMPERSAND_TOKENS', [T_AMPERSAND_FOLLOWED_BY_VAR_OR_VARARG, T_AMPERSAND_NOT_FOLLOWED_BY_VAR_OR_VARARG]);

// The keywords that open and close a block written with ':' in place of '{'.
define('EMBED_BLOCK_TOKENS', [T_IF, T_FOR, T_FOREACH, T_WHILE, T_SWITCH]);
define('EMBED_BLOCK_END_TOKENS', [T_ENDIF, T_ENDFOR, T_ENDFOREACH, T_ENDWHILE, T_ENDSWITCH]);

// Tokens before a name that make it a member or a declaration.
define('EMBED_MEMBER_TOKENS', [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION]);

/**
 * Finds the nearest token that is not whitespace.
 *
 * @param array<int, array{int, string, int}|string> $tokens
 *   Tokens from token_get_all().
 * @param int $index
 *   The index the search starts at.
 * @param int $step
 *   Search direction: 1 forward, -1 backward.
 *
 * @return int|null
 *   The token's index, or NULL when only whitespace remains.
 */
function find_significant_token(array $tokens, int $index, int $step): ?int {
  $count = count($tokens);

  while ($index >= 0 && $index < $count) {
    if (!is_array($tokens[$index]) || $tokens[$index][0] !== T_WHITESPACE) {
      return $index;
    }

    $index += $step;
  }

  return NULL;
}

/**
 * Tells whether a token is '&'.
 *
 * @param array{int, string, int}|string $token
 *   A token from token_get_all().
 *
 * @return bool
 *   TRUE for '&' in any of its token types.
 */
function embed_is_ampersand(array|string $token): bool {
  return $token === '&' || (is_array($token) && in_array($token[0], EMBED_AMPERSAND_TOKENS, TRUE));
}

/**
 * Removes static analysis tags from a docblock.
 *
 * A tag runs to the next tag, blank line or the end of the docblock. A blank
 * line left doubled or before the end is dropped.
 *
 * @param string $docblock
 *   The docblock.
 *
 * @return string
 *   The docblock without the tags.
 */
function embed_docblock_strip_tool_tags(string $docblock): string {
  $lines = [];
  $is_in_tag = FALSE;

  foreach (explode("\n", $docblock) as $line) {
    if ($is_in_tag && preg_match('/^\s*\*(?:\s*$|\s*@|\/)/', $line) !== 1) {
      continue;
    }

    $is_in_tag = preg_match(EMBED_TOOL_TAG_PATTERN, $line) === 1;

    if ($is_in_tag) {
      continue;
    }

    $is_blank = preg_match('/^\s*\*\s*$/', $line) === 1;
    $is_end = str_ends_with(rtrim($line), '*/');

    if (($is_blank || $is_end) && $lines !== [] && preg_match('/^\s*\*\s*$/', $lines[count($lines) - 1]) === 1) {
      array_pop($lines);
    }

    $lines[] = $line;
  }

  return implode("\n", $lines);
}

/**
 * Returns the short name at a position: 'a' to 'Z', then 'aa' onwards.
 *
 * @param int $index
 *   The position, from 0.
 *
 * @return string
 *   The short name.
 */
function embed_short_name(int $index): string {
  $base = strlen(EMBED_SHORT_NAME_ALPHABET);
  $name = '';

  do {
    $name = EMBED_SHORT_NAME_ALPHABET[$index % $base] . $name;
    $index = intdiv($index, $base) - 1;
  } while ($index >= 0);

  return $name;
}

/**
 * Assigns short names, the shortest to the most used name.
 *
 * @param array<string, int> $counts
 *   Uses keyed by name, in order of first use.
 * @param array<string, bool> $reserved
 *   Lowercase names that no short name may take.
 * @param bool $is_case_insensitive
 *   Whether 2 short names that differ only in case would collide, as method
 *   names do.
 *
 * @return array<string, string>
 *   Short names keyed by name.
 */
function embed_short_names(array $counts, array $reserved, bool $is_case_insensitive = FALSE): array {
  // The sort is stable, so names used equally often keep their order.
  arsort($counts);

  $map = [];
  $index = 0;

  foreach (array_keys($counts) as $name) {
    do {
      $short = embed_short_name($index);
      $index++;
    } while (isset($reserved[strtolower($short)]));

    if ($is_case_insensitive) {
      $reserved[strtolower($short)] = TRUE;
    }

    $map[(string) $name] = $short;
  }

  return $map;
}

/**
 * Rejects a class that refers to variables by name.
 *
 * @param array<int, array{int, string, int}|string> $tokens
 *   Tokens of the class from token_get_all().
 *
 * @throws \RuntimeException
 *   When the class uses a variable variable, 'global', "${...}"
 *   interpolation or a function that reads variables by name.
 */
function embed_compact_assert_supported(array $tokens): void {
  foreach ($tokens as $index => $token) {
    $construct = match (TRUE) {
      $token === '$' => 'a variable variable',
      is_array($token) && $token[0] === T_GLOBAL => '"global"',
      is_array($token) && $token[0] === T_STRING_VARNAME => '"${...}" interpolation',
      default => NULL,
    };

    if ($construct === NULL && is_array($token) && in_array($token[0], [T_STRING, T_NAME_FULLY_QUALIFIED], TRUE) && in_array(strtolower(ltrim($token[1], '\\')), EMBED_NAME_SENSITIVE_FUNCTIONS, TRUE)) {
      $previous = find_significant_token($tokens, $index - 1, -1);
      $next = find_significant_token($tokens, $index + 1, 1);
      $is_member = $previous !== NULL && is_array($tokens[$previous]) && in_array($tokens[$previous][0], EMBED_MEMBER_TOKENS, TRUE);

      if (!$is_member && $next !== NULL && $tokens[$next] === '(') {
        $construct = ltrim($token[1], '\\') . '()';
      }
    }

    if ($construct !== NULL) {
      throw new \RuntimeException(sprintf('The class uses %s, which refers to variables by name, so --compact cannot rename them.', $construct));
    }
  }
}

/**
 * Reads the name, parameters and extent of a method.
 *
 * @param array<int, array{int, string, int}|string> $tokens
 *   Tokens of the class from token_get_all().
 * @param int $index
 *   The index of the method's 'function' token.
 * @param string $class
 *   The lowercase name of the class that declares the method.
 * @param bool $is_api
 *   Whether a script can call the method.
 *
 * @return array{name: string, class: string, is_api: bool, start: int, body: int|null, end: int, parameters: list<string>, references: list<string>}
 *   The method, with the index of its 'function' token, of the '{' that opens
 *   its body or NULL when it has none, and of its last token. The
 *   parameters, and those of them passed by reference.
 *
 * @throws \RuntimeException
 *   When the method has no name, returns by reference, promotes a
 *   constructor parameter, or has no end.
 */
function embed_compact_method(array $tokens, int $index, string $class, bool $is_api): array {
  $count = count($tokens);
  $name_index = find_significant_token($tokens, $index + 1, 1);

  if ($name_index !== NULL && embed_is_ampersand($tokens[$name_index])) {
    throw new \RuntimeException('The class has a method that returns by reference, which --compact does not support.');
  }

  if ($name_index === NULL || !is_array($tokens[$name_index]) || $tokens[$name_index][0] !== T_STRING) {
    throw new \RuntimeException('The class has a "function" keyword outside a method body that is not a method declaration.');
  }

  $name = $tokens[$name_index][1];
  $parameters = [];
  $references = [];
  $is_by_reference = FALSE;
  $depth = 0;
  $i = $name_index + 1;

  for (; $i < $count; $i++) {
    $token = $tokens[$i];

    if ($token === '(') {
      $depth++;
    }
    elseif ($token === ')') {
      $depth--;

      if ($depth === 0) {
        break;
      }
    }
    elseif (is_array($token) && in_array($token[0], [T_PUBLIC, T_PROTECTED, T_PRIVATE, T_READONLY], TRUE)) {
      throw new \RuntimeException(sprintf('Method %s() promotes a constructor parameter, which --compact does not support.', $name));
    }
    elseif (embed_is_ampersand($token)) {
      $is_by_reference = TRUE;
    }
    elseif (is_array($token) && $token[0] === T_VARIABLE) {
      $parameters[] = substr($token[1], 1);

      if ($is_by_reference) {
        $references[] = substr($token[1], 1);
      }

      $is_by_reference = FALSE;
    }
  }

  $method = [
    'name' => $name,
    'class' => $class,
    'is_api' => $is_api,
    'start' => $index,
    'body' => NULL,
    'end' => $i,
    'parameters' => $parameters,
    'references' => $references,
  ];
  $depth = 0;

  for ($i++; $i < $count; $i++) {
    $token = $tokens[$i];

    // An abstract method ends at its signature.
    if ($depth === 0 && $token === ';') {
      return ['end' => $i] + $method;
    }

    if ($token === '{' || (is_array($token) && in_array($token[0], [T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES], TRUE))) {
      $method['body'] ??= $i;
      $depth++;
    }
    elseif ($token === '}') {
      $depth--;

      if ($depth === 0) {
        return ['end' => $i] + $method;
      }
    }
  }

  throw new \RuntimeException(sprintf('Method %s() has no end.', $name));
}

/**
 * Lists the classes whose public members no script can reach.
 *
 * A class needs the '@prompty-internal' tag to be one of them. A tagged class
 * still counts as public API when a class that is public API inherits its
 * members, and when it extends or implements anything declared outside the
 * file, such as \Countable, whose methods PHP calls by name.
 *
 * @param string $source
 *   The content of the class file, with its comments.
 *
 * @return list<string>
 *   The lowercase class names.
 */
function embed_compact_internal_classes(string $source): array {
  $parents = [];
  $internal = [];

  foreach (embed_declarations($source) as $declaration) {
    // PHP matches class names without case.
    $name = strtolower($declaration['name']);
    $header_start = str_starts_with($declaration['code'], '/**') ? (int) strpos($declaration['code'], '*/') + 2 : 0;
    $header = strtolower(substr($declaration['code'], $header_start, (int) strpos($declaration['code'], '{', $header_start) - $header_start));
    preg_match_all('/[\w\\\\]+/', $header, $words);
    $parents[$name] = array_diff($words[0], [...EMBED_HEADER_WORDS, $name]);

    if ($declaration['kind'] === 'class' && preg_match(EMBED_INTERNAL_TAG_PATTERN, substr($declaration['code'], 0, $header_start)) === 1) {
      $internal[] = $name;
    }
  }

  $list_ancestors = function (string $name) use (&$list_ancestors, $parents): array {
    return array_merge($parents[$name] ?? [], ...array_map($list_ancestors, array_values($parents[$name] ?? [])));
  };

  $is_api = fn(string $name): bool => !in_array($name, $internal, TRUE) || array_diff($list_ancestors($name), array_keys($parents)) !== [];
  $inherited = array_merge(...array_map($list_ancestors, array_values(array_filter(array_keys($parents), $is_api))));

  return array_values(array_filter($internal, fn(string $name): bool => !$is_api($name) && !in_array($name, $inherited, TRUE)));
}

/**
 * Lists the properties, constants and methods of the classes of a file.
 *
 * @param array<int, array{int, string, int}|string> $tokens
 *   Tokens of the classes from token_get_all().
 * @param list<string> $internal
 *   The classes from embed_compact_internal_classes().
 *
 * @return array{properties: array<string, bool>, constants: array<string, bool>, methods: list<array{name: string, class: string, is_api: bool, start: int, body: int|null, end: int, parameters: list<string>, references: list<string>}>}
 *   Whether each property and each constant keeps its name, keyed by name, and
 *   the methods in source order. A name that 1 class has to keep is kept in
 *   every class. A class that is not internal keeps every constant, because
 *   this script reads some of them.
 *
 * @throws \RuntimeException
 *   When a method cannot be read.
 */
function embed_compact_members(array $tokens, array $internal): array {
  $properties = [];
  $constants = [];
  $methods = [];
  $visibility = NULL;
  $class = '';
  $is_internal = FALSE;
  $count = count($tokens);

  for ($i = 0; $i < $count; $i++) {
    if (!is_array($tokens[$i])) {
      continue;
    }

    $token_type = $tokens[$i][0];

    if (in_array($token_type, EMBED_DECLARATION_TOKENS, TRUE)) {
      $previous = find_significant_token($tokens, $i - 1, -1);

      // A constant can hold Prompty::class, which declares nothing.
      if ($previous === NULL || !is_array($tokens[$previous]) || $tokens[$previous][0] !== T_DOUBLE_COLON) {
        $class = strtolower(embed_name_after($tokens, $i));
        $is_internal = in_array($class, $internal, TRUE);
      }

      $visibility = NULL;
      continue;
    }

    if (in_array($token_type, [T_PUBLIC, T_PROTECTED, T_PRIVATE], TRUE)) {
      $visibility = $token_type;
      continue;
    }

    // A member without a visibility keyword is public.
    $is_api = !$is_internal && ($visibility === NULL || $visibility === T_PUBLIC);

    if ($token_type === T_VARIABLE) {
      $name = substr($tokens[$i][1], 1);
      $properties[$name] = $is_api || ($properties[$name] ?? FALSE);
      $visibility = NULL;
      continue;
    }

    // 1 declaration can hold several constants, each with its own '='.
    if ($token_type === T_CONST) {
      for (; $tokens[$i] !== ';'; $i++) {
        if ($tokens[$i] === '=') {
          $name = $tokens[(int) find_significant_token($tokens, $i - 1, -1)][1];
          $constants[$name] = !$is_internal || ($constants[$name] ?? FALSE);
        }
      }

      $visibility = NULL;
      continue;
    }

    // Skipping the body leaves only class-level tokens for this loop.
    if ($token_type === T_FUNCTION) {
      $method = embed_compact_method($tokens, $i, $class, $is_api);
      $methods[] = $method;
      $i = $method['end'];
      $visibility = NULL;
      continue;
    }

    if (!in_array($token_type, EMBED_MODIFIER_TOKENS, TRUE)) {
      $visibility = NULL;
    }
  }

  return ['properties' => $properties, 'constants' => $constants, 'methods' => $methods];
}

/**
 * Collects the names that calls pass arguments by.
 *
 * @param array<int, array{int, string, int}|string> $tokens
 *   Tokens of the class from token_get_all().
 *
 * @return array<string, array<string, bool>>
 *   Argument names keyed by what embed_compact_callee() returns for the
 *   function, method or class called. The name '...' stands for an unpacked
 *   array, whose keys can name any parameter, and '(...)' for a closure made of
 *   the method.
 */
function embed_compact_named_arguments(array $tokens): array {
  $named = [];
  $callees = [];
  $class = '';
  $count = count($tokens);

  for ($i = 0; $i < $count; $i++) {
    $token = $tokens[$i];

    if (is_array($token) && $token[0] === T_CLASS && !embed_compact_is_class_name($tokens, $i)) {
      $class = strtolower(embed_name_after($tokens, $i));
    }

    if ($token === '(') {
      $callees[] = embed_compact_callee($tokens, $i, $class);
      continue;
    }

    // NULL marks an array or an attribute, whose elements are no arguments.
    if ($token === '[' || (is_array($token) && $token[0] === T_ATTRIBUTE)) {
      $callees[] = NULL;
      continue;
    }

    if ($token === ')' || $token === ']') {
      array_pop($callees);
      continue;
    }

    $callee = $callees === [] ? NULL : $callees[count($callees) - 1];

    if (!is_array($token) || $callee === NULL) {
      continue;
    }

    $next = find_significant_token($tokens, $i + 1, 1);

    $previous = find_significant_token($tokens, $i - 1, -1);

    // The '...' of a variadic parameter follows its type instead.
    if ($previous === NULL || $next === NULL || !in_array($tokens[$previous], ['(', ','], TRUE)) {
      continue;
    }

    if ($token[0] === T_ELLIPSIS) {
      $named[$callee][$tokens[$next] === ')' ? '(...)' : '...'] = TRUE;
      continue;
    }

    // A name that is a keyword, such as 'default', has its own token type.
    if ($tokens[$next] === ':' && preg_match('/^[A-Za-z_]\w*$/', $token[1]) === 1) {
      $named[$callee][$token[1]] = TRUE;
    }
  }

  return $named;
}

/**
 * Tells whether a 'class' token reads the name of a class.
 *
 * @param array<int, array{int, string, int}|string> $tokens
 *   Tokens of the class from token_get_all().
 * @param int $index
 *   The index of the T_CLASS token.
 *
 * @return bool
 *   TRUE for Prompty::class, and FALSE for the declaration of a class.
 */
function embed_compact_is_class_name(array $tokens, int $index): bool {
  $previous = find_significant_token($tokens, $index - 1, -1);

  return $previous !== NULL && is_array($tokens[$previous]) && $tokens[$previous][0] === T_DOUBLE_COLON;
}

/**
 * Names the function or method that an opening parenthesis calls.
 *
 * @param array<int, array{int, string, int}|string> $tokens
 *   Tokens of the class from token_get_all().
 * @param int $index
 *   The index of the '(' token.
 * @param string $class
 *   The lowercase name of the class that holds the call.
 *
 * @return string
 *   The lowercase name, or '' when there is no name or the parenthesis opens
 *   the parameters of a declaration. The call of a constructor gives 'new ' and
 *   the lowercase name of its class. For 'self', 'static' and 'parent' the
 *   class that holds the call follows, as in 'new parent promptytable'.
 */
function embed_compact_callee(array $tokens, int $index, string $class): string {
  $name_index = find_significant_token($tokens, $index - 1, -1);

  if ($name_index === NULL || !is_array($tokens[$name_index])) {
    return '';
  }

  $previous = find_significant_token($tokens, $name_index - 1, -1);

  $previous_type = $previous !== NULL && is_array($tokens[$previous]) ? $tokens[$previous][0] : NULL;

  $name = strtolower($tokens[$name_index][1]);
  $created = NULL;

  if ($previous_type === T_NEW) {
    $created = $name;
  }
  elseif ($name === '__construct' && $previous !== NULL && $previous_type === T_DOUBLE_COLON) {
    $created = strtolower($tokens[(int) find_significant_token($tokens, $previous - 1, -1)][1]);
  }

  if ($created !== NULL) {
    $is_relative = in_array($created, ['self', 'static', 'parent'], TRUE);

    return 'new ' . substr('\\' . $created, (int) strrpos('\\' . $created, '\\') + 1) . ($is_relative ? ' ' . $class : '');
  }

  return $tokens[$name_index][0] === T_STRING && $previous_type !== T_FUNCTION ? $name : '';
}

/**
 * Lists the classes whose constructors can receive arguments by name.
 *
 * An expression can name the class to create, as in 'new $control(...)'. It can
 * be any class that the file names with '::class' or in a string, so those
 * count as well. The class of an object can be any class of the file. A script
 * creates no internal class, so the calls in the file are the only ones.
 *
 * @param array<int, array{int, string, int}|string> $tokens
 *   Tokens of the classes from token_get_all().
 * @param array<string, array<string, bool>> $named
 *   The argument names from embed_compact_named_arguments().
 *
 * @return list<string>
 *   The lowercase class names, with the classes they extend.
 */
function embed_compact_named_constructors(array $tokens, array $named): array {
  $parents = [];
  $declared = [];
  $class_names = [];
  $class = '';
  $is_computed = FALSE;
  $is_of_object = FALSE;

  foreach ($tokens as $index => $token) {
    if (!is_array($token)) {
      continue;
    }

    $next = find_significant_token($tokens, $index + 1, 1);

    if ($token[0] === T_NEW && $next !== NULL) {
      $after = $tokens[(int) find_significant_token($tokens, $next + 1, 1)];
      $is_computed = $is_computed || $tokens[$next] === '(' || $tokens[$next][0] === T_VARIABLE || (is_array($after) && $after[0] === T_DOUBLE_COLON);
    }
    elseif ($token[0] === T_EXTENDS) {
      $parents[$class] = strtolower(embed_name_after($tokens, $index));
    }
    elseif ($token[0] === T_CLASS && !embed_compact_is_class_name($tokens, $index)) {
      $class = strtolower(embed_name_after($tokens, $index));
      $declared[] = $class;
    }
    elseif ($token[0] === T_CLASS) {
      $operator = (int) find_significant_token($tokens, $index - 1, -1);
      $named_class = $tokens[(int) find_significant_token($tokens, $operator - 1, -1)];
      $name = is_array($named_class) && $named_class[0] !== T_VARIABLE ? strtolower($named_class[1]) : '';
      $is_of_object = $is_of_object || $name === '';
      array_push($class_names, $name, ...(in_array($name, ['self', 'static', 'parent'], TRUE) ? [$class] : []));
    }
    elseif ($token[0] === T_CONSTANT_ENCAPSED_STRING) {
      $class_names[] = strtolower(trim((string) strrchr('\\' . $token[1], '\\'), '\\\'"'));
    }
    elseif (in_array(strtolower(ltrim($token[1], '\\')), ['get_class', 'get_called_class', 'get_parent_class'], TRUE)) {
      $is_of_object = TRUE;
    }
  }

  // What 'static' names depends on the call, so it stands for every class that
  // extends another or is extended.
  $related = [...array_keys($parents), ...array_values($parents)];
  $classes = $is_computed ? array_values(array_intersect($declared, $is_of_object ? $declared : $class_names)) : [];

  if ($is_computed && array_intersect($class_names, ['static', 'parent']) !== []) {
    array_push($classes, ...$related);
  }

  foreach (array_keys($named) as $callee) {
    if (!str_starts_with($callee, 'new ')) {
      continue;
    }

    [$name, $caller] = [...explode(' ', substr($callee, 4)), ''];
    array_push($classes, ...match ($name) {
      'self' => [$caller],
      'static' => [$caller, ...$related],
      'parent' => [$parents[$caller] ?? ''],
      default => [$name],
    });
  }

  // The classes added here are visited too, and each class only once.
  for ($index = 0; $index < count($classes); $index++) {
    $parent = $parents[$classes[$index]] ?? NULL;

    if ($parent !== NULL && !in_array($parent, $classes, TRUE)) {
      $classes[] = $parent;
    }
  }

  return array_values(array_unique($classes));
}

/**
 * Finds the tokens that name a constant to rename.
 *
 * A constant is named where it is declared, and after 'self', 'static',
 * 'parent' or a class of the file. When an expression or a qualified name names
 * the class, the constant can belong to any class, so it keeps its name. Every
 * constant keeps its name in a file that reads one by a computed name.
 *
 * @param array<int, array{int, string, int}|string> $tokens
 *   Tokens of the classes from token_get_all().
 * @param array<string, bool> $constants
 *   The constants from embed_compact_members().
 *
 * @return array<int, string>
 *   The constant names, keyed by token index.
 */
function embed_compact_constants(array $tokens, array $constants): array {
  $classes = ['self', 'static', 'parent'];
  $uses = [];
  $kept = array_filter($constants);

  foreach ($tokens as $index => $token) {
    if (is_array($token) && in_array($token[0], EMBED_DECLARATION_TOKENS, TRUE)) {
      $classes[] = strtolower(embed_name_after($tokens, $index));
    }
  }

  foreach ($tokens as $index => $token) {
    if (!is_array($token)) {
      continue;
    }

    $previous = find_significant_token($tokens, $index - 1, -1);
    $next = find_significant_token($tokens, $index + 1, 1);

    if (in_array(strtolower(ltrim($token[1], '\\')), ['constant', 'defined'], TRUE) || ($token[0] === T_DOUBLE_COLON && $next !== NULL && $tokens[$next] === '{')) {
      return [];
    }

    if ($token[0] !== T_STRING || !isset($constants[$token[1]])) {
      continue;
    }

    $previous_type = $previous !== NULL && is_array($tokens[$previous]) ? $tokens[$previous][0] : NULL;

    // A type, the 'const' keyword or a comma comes before the name in a
    // declaration.
    if ((($previous !== NULL && $tokens[$previous] === ',') || in_array($previous_type, [T_CONST, T_ARRAY, T_STRING], TRUE)) && $next !== NULL && $tokens[$next] === '=') {
      $uses[$index] = $token[1];
      continue;
    }

    if ($previous === NULL || $previous_type !== T_DOUBLE_COLON || ($next !== NULL && $tokens[$next] === '(')) {
      continue;
    }

    $class = $tokens[(int) find_significant_token($tokens, $previous - 1, -1)];

    if (!is_array($class) || !in_array($class[0], [T_STRING, T_STATIC], TRUE)) {
      $kept[$token[1]] = TRUE;
    }
    elseif (in_array(strtolower($class[1]), $classes, TRUE)) {
      $uses[$index] = $token[1];
    }
  }

  return array_filter($uses, fn(string $name): bool => !isset($kept[$name]));
}

/**
 * Lists the variables of a method that reads its variables by name.
 *
 * @param array<int, array{int, string, int}|string> $tokens
 *   Tokens of the classes from token_get_all().
 * @param array{start: int, end: int} $method
 *   The method.
 *
 * @return array<string, bool>
 *   The names as keys, or none when the method does not call
 *   get_defined_vars().
 */
function embed_compact_variables_by_name(array $tokens, array $method): array {
  $names = [];
  $is_read = FALSE;

  for ($i = $method['start']; $i <= $method['end']; $i++) {
    if (!is_array($tokens[$i])) {
      continue;
    }

    if ($tokens[$i][0] === T_VARIABLE) {
      $names[substr($tokens[$i][1], 1)] = TRUE;
    }

    $is_read = $is_read || strtolower(ltrim($tokens[$i][1], '\\')) === 'get_defined_vars';
  }

  return $is_read ? $names : [];
}

/**
 * Picks the parameters whose body uses are shorter through an alias.
 *
 * The alias is assigned at the top of the body, so it costs its assignment
 * and saves the difference in length on every use.
 *
 * @param array<int, array{int, string, int}|string> $tokens
 *   Tokens of the class from token_get_all().
 * @param array{name: string, class: string, is_api: bool, start: int, body: int|null, end: int, parameters: list<string>, references: list<string>} $method
 *   The method.
 * @param array<int, string> $candidates
 *   Parameters that keep their names in the signature.
 *
 * @return list<string>
 *   The parameters to alias, in signature order.
 */
function embed_compact_aliases(array $tokens, array $method, array $candidates): array {
  if ($method['body'] === NULL || $candidates === []) {
    return [];
  }

  $uses = array_fill_keys($candidates, 0);

  for ($i = $method['body']; $i <= $method['end']; $i++) {
    if (!is_array($tokens[$i]) || $tokens[$i][0] !== T_VARIABLE || !isset($uses[substr($tokens[$i][1], 1)])) {
      continue;
    }

    $previous = find_significant_token($tokens, $i - 1, -1);

    if ($previous === NULL || !is_array($tokens[$previous]) || $tokens[$previous][0] !== T_DOUBLE_COLON) {
      $uses[substr($tokens[$i][1], 1)]++;
    }
  }

  // Assumes a 1-letter alias: '$a=$name;' against 'name' becoming 'a'.
  $aliased = array_filter($uses, fn(int $count, string $name): bool => $count * (strlen($name) - 1) > strlen($name) + 5, ARRAY_FILTER_USE_BOTH);

  return array_values(array_intersect($method['parameters'], array_keys($aliased)));
}

/**
 * Tells whether a name token is a method or an instance property.
 *
 * @param array<int, array{int, string, int}|string> $tokens
 *   Tokens of the class from token_get_all().
 * @param int $index
 *   The index of the T_STRING token.
 *
 * @return string|null
 *   'method' for a method call or declaration, 'property' for an instance
 *   property access, or NULL for any other name.
 */
function embed_compact_member_role(array $tokens, int $index): ?string {
  $previous_index = find_significant_token($tokens, $index - 1, -1);
  $next_index = find_significant_token($tokens, $index + 1, 1);
  $previous = $previous_index === NULL ? NULL : $tokens[$previous_index];
  $previous_type = is_array($previous) ? $previous[0] : $previous;

  $is_member = $previous_type === T_OBJECT_OPERATOR || $previous_type === T_NULLSAFE_OBJECT_OPERATOR;
  $is_call = $next_index !== NULL && $tokens[$next_index] === '(';

  if (($is_call && ($is_member || $previous_type === T_DOUBLE_COLON)) || $previous_type === T_FUNCTION) {
    return 'method';
  }

  return $is_member && !$is_call ? 'property' : NULL;
}

/**
 * Finds the body uses of $this that a short alias may replace.
 *
 * A regular closure rebinds $this and cannot see an alias local without a use
 * clause, so $this inside one is left out. Control-flow blocks and arrow
 * functions keep the method's $this, and an arrow function captures the alias
 * by value, so uses in them are included.
 *
 * @param array<int, array{int, string, int}|string> $tokens
 *   Tokens of the class from token_get_all().
 * @param array{body: int|null, end: int} $method
 *   The method.
 *
 * @return list<int>
 *   The token indices of the aliasable $this uses, in order.
 */
function embed_compact_this_uses(array $tokens, array $method): array {
  if ($method['body'] === NULL) {
    return [];
  }

  $uses = [];
  $depth = 0;
  $closure_depths = [];
  $is_closure_pending = FALSE;

  for ($i = $method['body']; $i <= $method['end']; $i++) {
    $token = $tokens[$i];

    if (is_array($token) && $token[0] === T_FUNCTION) {
      $is_closure_pending = TRUE;
      continue;
    }

    if ($token === '{' || (is_array($token) && in_array($token[0], [T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES], TRUE))) {
      $depth++;

      if ($is_closure_pending) {
        $closure_depths[] = $depth;
        $is_closure_pending = FALSE;
      }

      continue;
    }

    if ($token === '}') {
      if ($closure_depths !== [] && end($closure_depths) === $depth) {
        array_pop($closure_depths);
      }

      $depth--;
      continue;
    }

    if ($closure_depths === [] && is_array($token) && $token[0] === T_VARIABLE && $token[1] === '$this') {
      $uses[] = $i;
    }
  }

  return $uses;
}

/**
 * Renames the internals of a file's classes and removes optional whitespace.
 *
 * Protected properties and methods get short names, the shortest for the
 * most used, and so do the public ones of an internal class. A renamed member
 * is renamed in every class, because a call does not name the class it calls.
 * A name that a script can use therefore stays as it is in every class. The
 * constants of an internal class get short names too.
 *
 * Variables and parameters get short names per method, closures included, so
 * every method starts again from 'a'. Parameters keep their names in the
 * signature when a script can call the method, and when a call can pass them by
 * name. The body can use a short alias for them. A method that calls
 * get_defined_vars() keeps all of its names.
 *
 * @param string $class_code
 *   The class declarations, without an opening tag.
 * @param list<string> $internal
 *   The classes from embed_compact_internal_classes().
 *
 * @return string
 *   The compacted class declarations.
 *
 * @throws \RuntimeException
 *   When the class uses a construct that renaming would break.
 */
function embed_compact(string $class_code, array $internal): string {
  $tokens = token_get_all('<?php ' . $class_code);
  embed_compact_assert_supported($tokens);

  $members = embed_compact_members($tokens, $internal);
  $named = embed_compact_named_arguments($tokens);
  $named_constructors = embed_compact_named_constructors($tokens, $named);
  $constants = embed_compact_constants($tokens, $members['constants']);
  $methods = $members['methods'];

  // PHP matches method names without case, so both lists are lowercase.
  $kept_methods = [];
  $renamed_methods = [];

  foreach ($methods as $method) {
    $name = strtolower($method['name']);

    if ($method['is_api'] || str_starts_with($name, '__')) {
      $kept_methods[$name] = TRUE;
    }
    else {
      $renamed_methods[$name] = TRUE;
    }
  }

  $renamed_methods = array_diff_key($renamed_methods, $kept_methods);
  $words = array_fill_keys(EMBED_RESERVED_WORDS, TRUE);
  $kept_constants = array_diff_key($members['constants'], array_flip($constants));
  $reserved = ['m' => $kept_methods + $words, 'p' => [], 'c' => array_change_key_case($kept_constants) + $words];
  $renamed_properties = [];

  foreach ($members['properties'] as $property => $is_api) {
    if ($is_api) {
      $reserved['p'][strtolower($property)] = TRUE;
    }
    else {
      $renamed_properties[$property] = TRUE;
    }
  }

  // Per method scope: variables that keep their names everywhere, and
  // parameters that keep their names in the signature because a caller can
  // pass them by name. The body refers to such a parameter through an alias
  // when that is shorter.
  $kept = [];
  $signature_kept = [];
  $aliases = [];

  // $this uses to rewrite, keyed by token index with the method scope. A
  // method aliases $this when the 1-char alias assignment '$x=$this;', 9
  // bytes, costs less than the 3 bytes each rewritten '$this' then saves.
  $this_rewrite = [];
  $this_aliased = [];

  foreach ($methods as $scope => $method) {
    $read_by_name = embed_compact_variables_by_name($tokens, $method);
    $kept[$scope] = array_fill_keys(EMBED_RESERVED_VARIABLES, TRUE) + ($named[''] ?? []) + $read_by_name;
    $method_name = strtolower($method['name']);
    $is_called_by_name = $method_name === '__construct' ? $method['is_api'] || in_array($method['class'], $named_constructors, TRUE) : isset($kept_methods[$method_name]);
    // A call of a closure does not name the method, so an array unpacked into
    // any closure can hold the parameter names of every method made into one.
    $is_unpacked = isset($named[$method_name]['...']) || (isset($named[$method_name]['(...)']) && isset($named['']['...']));
    $by_name = $is_called_by_name || $is_unpacked ? $method['parameters'] : array_intersect($method['parameters'], array_keys($named[$method_name] ?? []));
    $signature_kept[$scope] = array_fill_keys(array_diff($by_name, array_keys($kept[$scope])), TRUE);
    $aliases[$scope] = embed_compact_aliases($tokens, $method, array_diff(array_keys($signature_kept[$scope]), $method['references']));
    $reserved['s' . $scope] = array_change_key_case($kept[$scope] + $signature_kept[$scope]);

    $this_uses = embed_compact_this_uses($tokens, $method);

    if (count($this_uses) * 3 > 9 && $read_by_name === []) {
      $this_aliased[$scope] = TRUE;

      foreach ($this_uses as $this_use) {
        $this_rewrite[$this_use] = $scope;
      }
    }
  }

  // Each occurrence to rename, keyed by token index, with the group whose
  // map renames it: 'm' methods, 'p' properties, 'c' constants, 's<n>'
  // variables of method n.
  $occurrences = [];
  $counts = [];
  $method_count = count($methods);
  $scope = 0;

  foreach ($tokens as $index => $token) {
    if (!is_array($token)) {
      continue;
    }

    while ($scope < $method_count && $index > $methods[$scope]['end']) {
      $scope++;
    }

    $is_in_method = $scope < $method_count && $index >= $methods[$scope]['start'];
    $group = NULL;
    $name = $token[1];

    if ($token[0] === T_VARIABLE) {
      $name = substr($name, 1);
      $previous = find_significant_token($tokens, $index - 1, -1);
      $is_static_property = $previous !== NULL && is_array($tokens[$previous]) && $tokens[$previous][0] === T_DOUBLE_COLON;

      $is_in_signature = $is_in_method && $index < ($methods[$scope]['body'] ?? PHP_INT_MAX);

      if ($name === 'this') {
        $group = isset($this_rewrite[$index]) ? 's' . $scope : NULL;
      }
      elseif (!$is_in_method || $is_static_property) {
        $group = isset($renamed_properties[$name]) ? 'p' : NULL;
      }
      elseif (isset($kept[$scope][$name])) {
        $group = NULL;
      }
      elseif (!isset($signature_kept[$scope][$name]) || (!$is_in_signature && in_array($name, $aliases[$scope], TRUE))) {
        $group = 's' . $scope;
      }
    }
    elseif ($token[0] === T_STRING) {
      $role = embed_compact_member_role($tokens, $index);
      $name = $role === 'method' ? strtolower($name) : $name;
      $group = match (TRUE) {
        isset($constants[$index]) => 'c',
        $role === 'method' && isset($renamed_methods[$name]) => 'm',
        $role === 'property' && isset($renamed_properties[$name]) => 'p',
        default => NULL,
      };
    }

    if ($group === NULL) {
      continue;
    }

    $occurrences[$index] = [$group, $name];
    $counts[$group][$name] = ($counts[$group][$name] ?? 0) + 1;
  }

  // Each alias assignment is 1 more use of the alias.
  foreach ($aliases as $scope => $names) {
    foreach ($names as $name) {
      $counts['s' . $scope][$name]++;
    }
  }

  // The $this alias assignment is 1 more use of the alias.
  foreach (array_keys($this_aliased) as $scope) {
    $counts['s' . $scope]['this']++;
  }

  $maps = [];

  foreach ($counts as $group => $group_counts) {
    $maps[$group] = embed_short_names($group_counts, $reserved[$group] ?? [], $group === 'm');
  }

  // Alias assignments, keyed by the index of the '{' that opens the body.
  $insertions = [];

  foreach ($aliases as $scope => $names) {
    foreach ($names as $name) {
      $body = (int) $methods[$scope]['body'];
      $insertions[$body] = ($insertions[$body] ?? '') . sprintf('$%s=$%s;', $maps['s' . $scope][$name], $name);
    }
  }

  foreach (array_keys($this_aliased) as $scope) {
    $body = (int) $methods[$scope]['body'];
    $insertions[$body] = ($insertions[$body] ?? '') . sprintf('$%s=$this;', $maps['s' . $scope]['this']);
  }

  $output = '';

  // Token 0 is the opening tag added above.
  foreach (array_slice($tokens, 1, NULL, TRUE) as $index => $token) {
    if (isset($occurrences[$index])) {
      [$group, $name] = $occurrences[$index];
      $output .= (is_array($token) && $token[0] === T_VARIABLE ? '$' : '') . $maps[$group][$name];
      continue;
    }

    $output .= (is_array($token) ? $token[1] : $token) . ($insertions[$index] ?? '');
  }

  return embed_compact_whitespace($output);
}

/**
 * Removes the whitespace and the trailing commas that PHP does not need.
 *
 * @param string $code
 *   Code without an opening tag.
 *
 * @return string
 *   The code with a space only between 2 word characters.
 */
function embed_compact_whitespace(string $code): string {
  $tokens = token_get_all('<?php ' . $code);
  $count = count($tokens);
  $output = '';

  for ($i = 1; $i < $count; $i++) {
    if (!is_array($tokens[$i])) {
      $next = find_significant_token($tokens, $i + 1, 1);
      $is_trailing_comma = $tokens[$i] === ',' && $next !== NULL && in_array($tokens[$next], [')', ']', '}'], TRUE);
      $output .= $is_trailing_comma ? '' : $tokens[$i];
      continue;
    }

    if ($tokens[$i][0] !== T_WHITESPACE) {
      $output .= $tokens[$i][1];
      continue;
    }

    $before = is_array($tokens[$i - 1]) ? $tokens[$i - 1][1] : $tokens[$i - 1];
    $after = '';

    if ($i + 1 < $count) {
      $after = is_array($tokens[$i + 1]) ? $tokens[$i + 1][1] : $tokens[$i + 1];
    }

    $before_last = $before !== '' ? $before[strlen($before) - 1] : '';
    $after_first = $after !== '' ? $after[0] : '';

    $is_word_pair = preg_match('/[a-zA-Z0-9_$]/', $before_last) === 1 && preg_match('/[a-zA-Z0-9_$\\\\]/', $after_first) === 1;

    // '+ +' and '- -' would read as '++' and '--', and a dot beside a digit
    // as a float.
    $is_doubled_sign = in_array($before_last, ['+', '-'], TRUE) && $after_first === $before_last;
    $is_number_dot = ($before_last === '.' && ctype_digit($after_first)) || (ctype_digit($before_last) && $after_first === '.');

    if ($is_word_pair || $is_doubled_sign || $is_number_dot) {
      $output .= ' ';
    }
  }

  return $output;
}

/**
 * Formats the sizes of files as aligned rows.
 *
 * @param list<array{label: string, path: string, content: string, note?: string}> $rows
 *   For each file, its label, its path, its content and an optional note.
 *
 * @return string
 *   The rows under a 'Sizes:' heading.
 */
function embed_stats(array $rows): string {
  $cells = [];

  foreach ($rows as $row) {
    $bytes = strlen($row['content']);
    $lines = substr_count($row['content'], "\n") + ($row['content'] === '' || str_ends_with($row['content'], "\n") ? 0 : 1);
    $cells[] = [
      $row['label'],
      number_format($bytes) . ($bytes === 1 ? ' byte' : ' bytes'),
      number_format($lines) . ($lines === 1 ? ' line' : ' lines'),
      trim($row['path'] . ' ' . ($row['note'] ?? '')),
    ];
  }

  $widths = [];

  for ($column = 0; $column < 3; $column++) {
    $widths[$column] = max(0, ...array_map(fn(array $cell): int => strlen($cell[$column]), $cells));
  }

  $output = 'Sizes:' . PHP_EOL;

  foreach ($cells as $cell) {
    $output .= sprintf('  %s  %s  %s  %s', str_pad($cell[0], $widths[0]), str_pad($cell[1], $widths[1], ' ', STR_PAD_LEFT), str_pad($cell[2], $widths[2], ' ', STR_PAD_LEFT), $cell[3]) . PHP_EOL;
  }

  return $output;
}

/**
 * Reads the class name and the version constant of a class file.
 *
 * @param array<int, array{int, string, int}|string> $tokens
 *   Tokens from token_get_all().
 *
 * @return array{class: string, version: string}
 *   The class name, or 'unknown' when there is no class. The value of the
 *   VERSION constant, 'development' while it holds the placeholder token,
 *   or 'unknown' when it is missing or not a plain version string.
 */
function embed_source_identity(array $tokens): array {
  $class = 'unknown';
  $version = 'unknown';
  $count = count($tokens);

  for ($i = 0; $i < $count; $i++) {
    if (!is_array($tokens[$i])) {
      continue;
    }

    if ($tokens[$i][0] === T_CLASS && $class === 'unknown') {
      $name_index = find_significant_token($tokens, $i + 1, 1);

      if ($name_index !== NULL && is_array($tokens[$name_index]) && $tokens[$name_index][0] === T_STRING) {
        $class = $tokens[$name_index][1];
      }

      continue;
    }

    if ($tokens[$i][0] !== T_CONST || $version !== 'unknown') {
      continue;
    }

    // A constant can have a type before its name, so look back from the '='.
    $equals_index = $i + 1;

    while ($equals_index < $count && !in_array($tokens[$equals_index], ['=', ';'], TRUE)) {
      $equals_index++;
    }

    $name_index = find_significant_token($tokens, $equals_index - 1, -1);

    if ($name_index === NULL || !is_array($tokens[$name_index]) || $tokens[$name_index][1] !== 'VERSION') {
      continue;
    }

    $value_index = find_significant_token($tokens, $equals_index + 1, 1);

    if ($value_index === NULL || !is_array($tokens[$value_index]) || $tokens[$value_index][0] !== T_CONSTANT_ENCAPSED_STRING) {
      continue;
    }

    $value = substr($tokens[$value_index][1], 1, -1);

    if (str_starts_with($value, '__')) {
      $version = 'development';
    }
    elseif (preg_match('/^[0-9A-Za-z][0-9A-Za-z.+_-]*$/', $value) === 1) {
      $version = $value;
    }
  }

  return ['class' => $class, 'version' => $version];
}

/**
 * Reads the modules a class file holds.
 *
 * @param string $source
 *   The content of the class file.
 *
 * @return list<string>|null
 *   The module names in order, or NULL when the class has no MODULES constant.
 */
function embed_source_modules(string $source): ?array {
  if (preg_match(EMBED_MODULES_PATTERN, $source, $match) !== 1) {
    return NULL;
  }

  preg_match_all("/'([^']*)'/", $match[1], $names);

  return $names[1];
}

/**
 * Lists the classes, traits and interfaces of a class file.
 *
 * @param string $source
 *   The content of the class file.
 *
 * @return list<array{name: string, kind: string, parent: string|null, start: int, code: string, module: string|null, requires: list<string>, traits: list<string>, methods: list<array{name: string, module: string|null, is_public: bool, is_static: bool, start: int, end: int}>}>
 *   For each declaration, its name, 'class', 'trait' or 'interface', the class
 *   it extends or NULL, the offset its docblock starts at, its code with the
 *   docblock, the module its docblock names or NULL, the modules that module
 *   needs, and its traits and methods from embed_members().
 */
function embed_declarations(string $source): array {
  $kinds = [T_CLASS => 'class', T_TRAIT => 'trait', T_INTERFACE => 'interface'];
  $tokens = token_get_all($source);
  $declarations = [];
  $current = NULL;
  $start = NULL;
  $docblock = '';
  $offset = 0;
  $depth = 0;

  foreach ($tokens as $index => $token) {
    $type = is_array($token) ? $token[0] : $token;
    $text = is_array($token) ? $token[1] : $token;
    $token_start = $offset;
    $offset += strlen($text);

    if ($current === NULL) {
      if ($type === T_DOC_COMMENT) {
        $start = $token_start;
        $docblock = $text;
      }
      elseif (in_array($type, EMBED_CLASS_MODIFIERS, TRUE)) {
        $start ??= $token_start;
      }
      elseif (isset($kinds[$type])) {
        $current = [
          'name' => embed_name_after($tokens, $index),
          'kind' => $kinds[$type],
          'parent' => NULL,
          'start' => $start ?? $token_start,
          'code' => '',
          'module' => embed_docblock_words($docblock, 'module')[0] ?? NULL,
          'requires' => embed_docblock_words($docblock, 'requires'),
        ];
      }
      elseif ($type !== T_WHITESPACE) {
        $start = NULL;
        $docblock = '';
      }

      continue;
    }

    if ($type === T_EXTENDS && $depth === 0 && $current['kind'] === 'class') {
      $current['parent'] = embed_name_after($tokens, $index);
    }
    elseif (in_array($type, ['{', T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES], TRUE)) {
      $depth++;
    }
    elseif ($type === '}') {
      $depth--;

      if ($depth === 0) {
        $code = substr($source, $current['start'], $offset - $current['start']);
        $declarations[] = ['code' => $code] + $current + embed_members($code);
        $current = NULL;
        $start = NULL;
        $docblock = '';
      }
    }
  }

  return $declarations;
}

/**
 * Lists the traits and the methods of a declaration.
 *
 * @param string $code
 *   The code of a class, a trait or an interface.
 *
 * @return array{traits: list<string>, methods: list<array{name: string, module: string|null, is_public: bool, is_static: bool, start: int, end: int}>}
 *   The traits, and for each method its name, the module its docblock names or
 *   NULL, and its extent in the code. The extent starts at the docblock, and
 *   without one at the first attribute or modifier.
 */
function embed_members(string $code): array {
  $members = ['traits' => [], 'methods' => []];
  $empty = ['name' => '', 'module' => NULL, 'is_public' => TRUE, 'is_static' => FALSE];
  $tokens = token_get_all('<?php ' . $code);
  $offset = -strlen('<?php ');
  $depth = 0;
  $nesting = 0;
  $method = $empty;
  $start = NULL;
  $has_begun = FALSE;

  foreach ($tokens as $index => $token) {
    $type = is_array($token) ? $token[0] : $token;
    $text = is_array($token) ? $token[1] : $token;
    $token_start = $offset;
    $offset += strlen($text);

    if (in_array($type, ['{', T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES], TRUE)) {
      $depth++;
      continue;
    }

    if ($type === '}') {
      $depth--;
    }

    // Only the tokens between the bodies are read.
    if ($depth !== 1) {
      continue;
    }

    if (in_array($type, ['(', '[', T_ATTRIBUTE], TRUE)) {
      $nesting++;
    }
    elseif (in_array($type, [')', ']'], TRUE)) {
      $nesting--;
    }

    if ($nesting === 0 && in_array($type, [';', '}'], TRUE)) {
      if ($method['name'] !== '') {
        $members['methods'][] = $method + ['start' => $start ?? $token_start, 'end' => $offset];
      }

      $method = $empty;
      $start = NULL;
      $has_begun = FALSE;
      continue;
    }

    if ($type === T_WHITESPACE || $type === T_COMMENT) {
      continue;
    }

    if ($type === T_DOC_COMMENT) {
      // PHP reads the last docblock before the 'function' keyword.
      if ($method['name'] === '') {
        $method['module'] = embed_docblock_words($text, 'module')[0] ?? NULL;
        $start = $has_begun ? $start : $token_start;
      }

      continue;
    }

    $start ??= $token_start;
    $has_begun = TRUE;

    // A 'static' after the name is a return type.
    if ($nesting !== 0 || $method['name'] !== '') {
      continue;
    }

    if ($type === T_PROTECTED || $type === T_PRIVATE) {
      $method['is_public'] = FALSE;
    }
    elseif ($type === T_STATIC) {
      $method['is_static'] = TRUE;
    }
    elseif ($type === T_USE) {
      $members['traits'][] = embed_name_after($tokens, $index);
    }
    elseif ($type === T_FUNCTION) {
      $next = find_significant_token($tokens, $index + 1, 1);
      $method['name'] = embed_name_after($tokens, $next !== NULL && embed_is_ampersand($tokens[$next]) ? $next : $index);
    }
  }

  return $members;
}

/**
 * Reads the name that follows a keyword.
 *
 * @param array<int, array{int, string, int}|string> $tokens
 *   Tokens from token_get_all().
 * @param int $index
 *   The index of the keyword.
 *
 * @return string
 *   The name, or '' when the next token is not a name.
 */
function embed_name_after(array $tokens, int $index): string {
  $name_index = find_significant_token($tokens, $index + 1, 1);

  return $name_index !== NULL && is_array($tokens[$name_index]) ? $tokens[$name_index][1] : '';
}

/**
 * Reads the words of a @prompty-* docblock tag.
 *
 * @param string $docblock
 *   The docblock.
 * @param string $tag
 *   The tag name after '@prompty-'.
 *
 * @return list<string>
 *   The words after the tag, or no words when the docblock does not have it.
 */
function embed_docblock_words(string $docblock, string $tag): array {
  if (preg_match('/^\s*(?:\/\*)?\*\s*@prompty-' . preg_quote($tag, '/') . '\h+(.*?)\s*(?:\*\/)?$/m', $docblock, $match) !== 1) {
    return [];
  }

  return preg_split('/\s+/', $match[1], -1, PREG_SPLIT_NO_EMPTY) ?: [];
}

/**
 * Lists the modules that the docblocks of a class file name.
 *
 * @param list<array{name: string, kind: string, parent: string|null, start: int, code: string, module: string|null, requires: list<string>, traits: list<string>, methods: list<array{name: string, module: string|null, is_public: bool, is_static: bool, start: int, end: int}>}> $declarations
 *   The declarations of the class file.
 *
 * @return list<string>
 *   The modules of the declarations and of their methods, each once.
 */
function embed_modules_tagged(array $declarations): array {
  $methods = array_merge(...array_column($declarations, 'methods'));
  $modules = array_merge(array_column($declarations, 'module'), array_column($methods, 'module'));

  return array_values(array_unique(array_filter($modules)));
}

/**
 * Lists the modules of a named edition.
 *
 * @param string $edition
 *   The edition name.
 * @param list<string> $available
 *   The modules the class file holds.
 *
 * @return list<string>
 *   The module names.
 *
 * @throws \RuntimeException
 *   When no edition has that name.
 */
function embed_edition_modules(string $edition, array $available): array {
  if ($edition === EMBED_FULL_EDITION) {
    return $available;
  }

  $names = [EMBED_FULL_EDITION, ...array_keys(EMBED_EDITIONS)];

  return EMBED_EDITIONS[$edition] ?? throw new \RuntimeException(sprintf('Unknown edition "%s". The editions are: %s.', $edition, implode(', ', $names)));
}

/**
 * Rejects module names that a class file does not hold.
 *
 * @param list<string> $modules
 *   The module names to check.
 * @param list<string> $available
 *   The modules the class file holds.
 *
 * @throws \RuntimeException
 *   When a name is not one of the available modules.
 */
function embed_modules_assert_known(array $modules, array $available): void {
  $unknown = array_values(array_diff($modules, $available));

  if ($unknown !== []) {
    throw new \RuntimeException(sprintf('Unknown module "%s". The modules in the class file are: %s.', implode('", "', $unknown), implode(', ', $available)));
  }
}

/**
 * Resolves a set of modules into the modules of a build.
 *
 * The base module is added to every set. A module that another one needs is
 * not: the set has to name it.
 *
 * @param list<array{name: string, kind: string, parent: string|null, start: int, code: string, module: string|null, requires: list<string>, traits: list<string>, methods: list<array{name: string, module: string|null, is_public: bool, is_static: bool, start: int, end: int}>}> $declarations
 *   The declarations of the class file.
 * @param list<string> $available
 *   The modules the class file holds.
 * @param list<string> $modules
 *   The wanted modules, in any order.
 *
 * @return list<string>
 *   The modules of the build, in the order the class file lists them.
 *
 * @throws \RuntimeException
 *   When a module is unknown, or a module needs one the set leaves out.
 */
function embed_modules_resolve(array $declarations, array $available, array $modules): array {
  embed_modules_assert_known($modules, $available);

  $modules[] = EMBED_BASE_MODULE;
  $resolved = array_values(array_intersect($available, $modules));
  $unmet = [];

  foreach ($declarations as $declaration) {
    $module = $declaration['module'];

    if ($module === NULL || !in_array($module, $resolved, TRUE)) {
      continue;
    }

    $missing = array_diff($declaration['requires'], $resolved);

    if ($missing !== []) {
      $unmet[] = sprintf('Module "%s" needs "%s", which the set leaves out.', $module, implode('" and "', $missing));
    }
  }

  if ($unmet !== []) {
    throw new \RuntimeException(implode(' ', $unmet));
  }

  return $resolved;
}

/**
 * Picks the declarations of a build.
 *
 * A declaration that stays loses the methods whose module the build leaves
 * out.
 *
 * @param list<array{name: string, kind: string, parent: string|null, start: int, code: string, module: string|null, requires: list<string>, traits: list<string>, methods: list<array{name: string, module: string|null, is_public: bool, is_static: bool, start: int, end: int}>}> $declarations
 *   The declarations of the class file.
 * @param list<string> $modules
 *   The modules of the build.
 *
 * @return list<array{name: string, kind: string, parent: string|null, start: int, code: string, module: string|null, requires: list<string>, traits: list<string>, methods: list<array{name: string, module: string|null, is_public: bool, is_static: bool, start: int, end: int}>}>
 *   The declarations the build holds.
 */
function embed_declarations_kept(array $declarations, array $modules): array {
  $kept = array_filter($declarations, fn(array $declaration): bool => $declaration['module'] === NULL || in_array($declaration['module'], $modules, TRUE));

  return array_values(array_map(fn(array $declaration): array => embed_declaration_reduce($declaration, $modules), $kept));
}

/**
 * Removes the methods of a declaration that a build leaves out.
 *
 * @param array{name: string, kind: string, parent: string|null, start: int, code: string, module: string|null, requires: list<string>, traits: list<string>, methods: list<array{name: string, module: string|null, is_public: bool, is_static: bool, start: int, end: int}>} $declaration
 *   The declaration.
 * @param list<string> $modules
 *   The modules of the build.
 *
 * @return array{name: string, kind: string, parent: string|null, start: int, code: string, module: string|null, requires: list<string>, traits: list<string>, methods: list<array{name: string, module: string|null, is_public: bool, is_static: bool, start: int, end: int}>}
 *   The declaration without the methods whose docblock names another module.
 *   Each one goes with its docblock, its attributes and the blank line below.
 */
function embed_declaration_reduce(array $declaration, array $modules): array {
  $code = $declaration['code'];

  // From the last one, so the offsets of the others stay valid.
  foreach (array_reverse($declaration['methods']) as $method) {
    if ($method['module'] !== NULL && !in_array($method['module'], $modules, TRUE)) {
      $code = rtrim(substr($code, 0, $method['start']), " \t") . preg_replace('/^(?:[ \t]*\r?\n)+/', '', substr($code, $method['end']));
    }
  }

  return $code === $declaration['code'] ? $declaration : ['code' => $code] + embed_members($code) + $declaration;
}

/**
 * Lists the classes an application calls.
 *
 * @param list<array{name: string, kind: string, parent: string|null, start: int, code: string, module: string|null, requires: list<string>, traits: list<string>, methods: list<array{name: string, module: string|null, is_public: bool, is_static: bool, start: int, end: int}>}> $declarations
 *   The declarations of a class file.
 *
 * @return list<string>
 *   The names of the classes that have a MISSING constant.
 */
function embed_api_classes(array $declarations): array {
  return array_keys(preg_grep(EMBED_MISSING_PATTERN, array_column($declarations, 'code', 'name')) ?: []);
}

/**
 * Lists the declarations that the members of a class come from.
 *
 * The code in a script can spread a public API class over a parent and traits.
 *
 * @param list<array{name: string, kind: string, parent: string|null, start: int, code: string, module: string|null, requires: list<string>, traits: list<string>, methods: list<array{name: string, module: string|null, is_public: bool, is_static: bool, start: int, end: int}>}> $declarations
 *   The declarations of a class file.
 * @param string $class
 *   The class name.
 *
 * @return list<array{name: string, kind: string, parent: string|null, start: int, code: string, module: string|null, requires: list<string>, traits: list<string>, methods: list<array{name: string, module: string|null, is_public: bool, is_static: bool, start: int, end: int}>}>
 *   The class, the classes it extends and the traits they use. A name that the
 *   file does not declare is left out.
 */
function embed_class_parts(array $declarations, string $class): array {
  $by_name = array_column($declarations, NULL, 'name');
  $names = [$class];
  $parts = [];

  // The names added here are visited too, and each name only once.
  for ($index = 0; $index < count($names); $index++) {
    $part = $by_name[$names[$index]] ?? NULL;

    if ($part !== NULL) {
      $parts[] = $part;
      array_push($names, ...array_diff(array_filter([$part['parent'], ...$part['traits']]), $names));
    }
  }

  return $parts;
}

/**
 * Lists the methods an application can call.
 *
 * __callStatic() and __call() answer for a method that a build leaves out, so a
 * class with the first one has a static API, and one with the second an
 * instance API.
 *
 * @param list<array{name: string, kind: string, parent: string|null, start: int, code: string, module: string|null, requires: list<string>, traits: list<string>, methods: list<array{name: string, module: string|null, is_public: bool, is_static: bool, start: int, end: int}>}> $declarations
 *   The declarations of a class file.
 * @param string $class
 *   The class name.
 *
 * @return array<string, string|null>
 *   The module of each method, or NULL when every build has it, keyed by the
 *   lowercase name. A method with no module of its own is in the module of the
 *   declaration that holds it.
 */
function embed_api_methods(array $declarations, string $class): array {
  $parts = embed_class_parts($declarations, $class);
  $names = array_map(strtolower(...), array_column(array_merge(...array_column($parts, 'methods')), 'name'));
  $has_static_api = in_array('__callstatic', $names, TRUE);
  $has_instance_api = in_array('__call', $names, TRUE);
  $methods = [];

  foreach ($parts as $part) {
    foreach ($part['methods'] as $method) {
      $is_called = $method['is_public'] && ($method['is_static'] ? $has_static_api : $has_instance_api);

      if ($is_called && !str_starts_with($method['name'], '__')) {
        $methods[strtolower($method['name'])] ??= $method['module'] ?? $part['module'];
      }
    }
  }

  return $methods;
}

/**
 * Writes the line that names a build and the command that builds it again.
 *
 * The line depends only on the class file, the modules and the mode, so an
 * embed and a rebuild of it write the same line.
 *
 * @param array{class: string, version: string} $identity
 *   The class name and version, from embed_source_identity().
 * @param list<string> $modules
 *   The modules of the build.
 * @param bool $is_full
 *   Whether the build holds every module of the library.
 * @param string|null $mode
 *   The minification mode, or NULL for a class file with comments.
 *
 * @return string
 *   The line, without a trailing newline.
 */
function embed_bundle_line(array $identity, array $modules, bool $is_full, ?string $mode = NULL): string {
  $edition = $is_full ? EMBED_FULL_EDITION : NULL;

  foreach (EMBED_EDITIONS as $name => $edition_modules) {
    if (!$is_full && array_diff($modules, $edition_modules) === [] && array_diff($edition_modules, $modules) === []) {
      $edition = $name;
    }
  }

  if ($mode === NULL) {
    $command = 'php scripts/build.php ' . ($edition === NULL ? '--modules=' . implode(',', $modules) : '--edition=' . $edition);

    if (!in_array($identity['version'], ['development', 'unknown'], TRUE)) {
      $command .= ' --version=' . $identity['version'];
    }
  }
  else {
    $infix = $edition === EMBED_FULL_EDITION ? '' : '.' . ($edition ?? 'custom');
    $flags = ($mode === 'compact' ? '--compact ' : '') . ($edition === NULL ? embed_module_flags($modules) : '--edition=' . $edition);
    $command = sprintf('php embed.php %s --stdout %s%s.%s.php', $flags, $identity['class'], $infix, $mode);
  }

  return sprintf('// Bundle: %s %s, %s, %s. Modules: %s. Rebuild: %s', $identity['class'], $identity['version'], $edition === NULL ? 'custom modules' : $edition . ' edition', $mode ?? 'with comments', implode(',', $modules), $command);
}

/**
 * Writes the options that select a set of modules no edition names.
 *
 * @param list<string> $modules
 *   The modules.
 *
 * @return string
 *   The edition with the fewest differences, and --with and --without for them.
 */
function embed_module_flags(array $modules): string {
  $flags = [];

  foreach (EMBED_EDITIONS as $name => $edition_modules) {
    $with = array_diff($modules, $edition_modules);
    $without = array_diff($edition_modules, $modules);
    $changes = count($with) + count($without);
    $flags[$changes] ??= '--edition=' . $name . ($with === [] ? '' : ' --with=' . implode(',', $with)) . ($without === [] ? '' : ' --without=' . implode(',', $without));
  }

  return $flags[min(array_keys($flags))];
}

/**
 * Removes the code of the modules a build leaves out.
 *
 * @param string $source
 *   The content of the class file.
 * @param list<array{name: string, kind: string, parent: string|null, start: int, code: string, module: string|null, requires: list<string>, traits: list<string>, methods: list<array{name: string, module: string|null, is_public: bool, is_static: bool, start: int, end: int}>}> $declarations
 *   The declarations of the class file.
 * @param list<string> $modules
 *   The modules of the build, from embed_modules_resolve().
 *
 * @return string
 *   The class file with those modules only, and MODULES listing them. The
 *   MISSING constant of each public API class lists the methods it lost, with
 *   those it already listed. The line that names the build describes the
 *   modules, when the class file has one.
 */
function embed_source_reduce(string $source, array $declarations, array $modules): string {
  $kept = embed_missing_write($declarations, embed_declarations_kept($declarations, $modules));
  $list = "[\n" . implode('', array_map(fn(string $module): string => "    '" . $module . "',\n", $modules)) . '  ]';

  $line = embed_bundle_line(embed_source_identity(token_get_all($source)), $modules, FALSE);
  $reduced = (string) preg_replace(EMBED_MODULES_PATTERN, 'const array MODULES = ' . $list, embed_source_join($source, $declarations, $kept), 1);

  return (string) preg_replace(EMBED_BUNDLE_PATTERN, $line, $reduced, 1);
}

/**
 * Writes the methods that a build lost into its public API classes.
 *
 * @param list<array{name: string, kind: string, parent: string|null, start: int, code: string, module: string|null, requires: list<string>, traits: list<string>, methods: list<array{name: string, module: string|null, is_public: bool, is_static: bool, start: int, end: int}>}> $declarations
 *   The declarations of the class file.
 * @param list<array{name: string, kind: string, parent: string|null, start: int, code: string, module: string|null, requires: list<string>, traits: list<string>, methods: list<array{name: string, module: string|null, is_public: bool, is_static: bool, start: int, end: int}>}> $kept
 *   The declarations of the build.
 *
 * @return list<array{name: string, kind: string, parent: string|null, start: int, code: string, module: string|null, requires: list<string>, traits: list<string>, methods: list<array{name: string, module: string|null, is_public: bool, is_static: bool, start: int, end: int}>}>
 *   The declarations of the build, with their MISSING constants written. The
 *   names are sorted, so the order of the reductions does not matter.
 */
function embed_missing_write(array $declarations, array $kept): array {
  $classes = embed_api_classes($kept);

  foreach ($kept as $index => $declaration) {
    if (!in_array($declaration['name'], $classes, TRUE)) {
      continue;
    }

    $lost = array_filter(array_diff_key(embed_api_methods($declarations, $declaration['name']), embed_api_methods($kept, $declaration['name'])));
    preg_match(EMBED_MISSING_PATTERN, $declaration['code'], $match);
    preg_match_all("/'([^']+)'\s*=>\s*'([^']+)'/", $match[1] ?? '', $listed);
    $missing = array_combine($listed[1], $listed[2]) + $lost;
    ksort($missing);
    $entries = array_map(fn(string $method, string $module): string => sprintf("    '%s' => '%s',\n", $method, $module), array_keys($missing), $missing);
    $list = $entries === [] ? '[]' : "[\n" . implode('', $entries) . '  ]';
    $kept[$index]['code'] = (string) preg_replace(EMBED_MISSING_PATTERN, 'const array MISSING = ' . $list, $declaration['code'], 1);
  }

  return $kept;
}

/**
 * Joins some of the declarations of a class file into a class file.
 *
 * @param string $source
 *   The content of the class file.
 * @param list<array{name: string, kind: string, parent: string|null, start: int, code: string, module: string|null, requires: list<string>, traits: list<string>, methods: list<array{name: string, module: string|null, is_public: bool, is_static: bool, start: int, end: int}>}> $declarations
 *   The declarations of the class file.
 * @param list<array{name: string, kind: string, parent: string|null, start: int, code: string, module: string|null, requires: list<string>, traits: list<string>, methods: list<array{name: string, module: string|null, is_public: bool, is_static: bool, start: int, end: int}>}> $kept
 *   The declarations to keep.
 *
 * @return string
 *   The class file with those declarations only.
 */
function embed_source_join(string $source, array $declarations, array $kept): string {
  return substr($source, 0, $declarations[0]['start']) . implode("\n\n", array_column($kept, 'code')) . "\n";
}

/**
 * Reduces a class file to the modules asked for.
 *
 * @param string $source
 *   The content of the class file.
 * @param string|null $edition
 *   The edition to start from, or NULL for none.
 * @param list<string> $with
 *   Modules to add.
 * @param list<string> $without
 *   Modules to leave out.
 * @param list<string>|null $recorded
 *   The modules an earlier embed recorded, which the set starts from when no
 *   edition is given. NULL starts from every module.
 *
 * @return array{source: string, modules: list<string>|null}
 *   The class file with the chosen modules, and their names in order, or NULL
 *   when the class has no modules.
 *
 * @throws \RuntimeException
 *   When the set is not valid, or the class file cannot be reduced to it.
 */
function embed_source_select(string $source, ?string $edition = NULL, array $with = [], array $without = [], ?array $recorded = NULL): array {
  $available = embed_source_modules($source);

  if ($available === NULL) {
    if ($edition !== NULL || $with !== [] || $without !== [] || $recorded !== NULL) {
      throw new \RuntimeException('The class file has no modules to choose from. Use the Prompty.php of a release that has them.');
    }

    return ['source' => $source, 'modules' => NULL];
  }

  embed_modules_assert_known([...$with, ...$without], $available);
  $both = array_intersect($with, $without);

  if ($both !== []) {
    throw new \RuntimeException(sprintf('Module "%s" is in both --with and --without.', implode('", "', $both)));
  }

  if (in_array(EMBED_BASE_MODULE, $without, TRUE)) {
    throw new \RuntimeException(sprintf('Module "%s" is in every build, so --without cannot leave it out.', EMBED_BASE_MODULE));
  }

  $start = $edition === NULL ? $recorded ?? $available : embed_edition_modules($edition, $available);
  $modules = array_values(array_diff([...$start, ...$with], $without));
  embed_modules_assert_known($modules, $available);

  $is_whole = array_diff($available, $modules) === [];
  $declarations = embed_declarations($source);

  $tagged = embed_modules_tagged($declarations);
  $unlisted = array_diff($tagged, $available);

  // Every build but the full one would lose the code.
  if ($unlisted !== []) {
    throw new \RuntimeException(sprintf('The class file has code of module "%s", which its MODULES constant does not list.', implode('", "', $unlisted)));
  }

  // Minifying removes the docblocks that name the modules.
  if ($tagged === []) {
    if ($is_whole) {
      return ['source' => $source, 'modules' => $available];
    }

    throw new \RuntimeException('The class file does not say which code belongs to which module, as a minified copy does not. Use the Prompty.php with comments.');
  }

  $modules = embed_modules_resolve($declarations, $available, $modules);

  if (!$is_whole) {
    $source = embed_source_reduce($source, $declarations, $modules);
  }

  return ['source' => $source, 'modules' => $modules];
}

/**
 * Finds the modules that embedding again would remove without being asked to.
 *
 * A release can move code from 1 module into a new one. A marker written
 * before that lists only the first one, so its list alone would drop the code.
 *
 * Only the public API classes are compared. --compact shortens the names of
 * other methods, and a short name can match a method it does not stand for.
 *
 * @param string $region
 *   The code embedded now.
 * @param string $source
 *   The content of the class file.
 * @param list<string> $modules
 *   The modules the new code will have.
 *
 * @return list<string>
 *   The modules left out that hold a method the script has now.
 */
function embed_modules_dropped(string $region, string $source, array $modules): array {
  $declarations = embed_declarations($source);
  $kept = embed_declarations_kept($declarations, $modules);
  $embedded = embed_declarations("<?php\n" . $region);
  $dropped = [];

  foreach (embed_api_classes($declarations) as $class) {
    $lost = array_diff_key(embed_api_methods($declarations, $class), embed_api_methods($kept, $class));
    array_push($dropped, ...array_values(array_intersect_key($lost, embed_api_methods($embedded, $class))));
  }

  return array_values(array_diff(array_unique(array_filter($dropped)), $modules));
}

/**
 * Minifies a class file into the code that goes between the markers.
 *
 * Comments go, apart from the license header. A class file with a line that
 * names its build gets a new line for the minified code.
 *
 * @param string $source
 *   The content of the class file.
 * @param bool $is_compact
 *   Whether to rename internals as well.
 *
 * @return string
 *   The payload.
 *
 * @throws \RuntimeException
 *   When the class uses a construct that renaming would break.
 */
function embed_payload(string $source, bool $is_compact): string {
  $tokens = token_get_all($source);
  $class_header_index = NULL;
  $token_count = count($tokens);

  for ($i = 0; $i < $token_count; $i++) {
    if (!is_array($tokens[$i]) || $tokens[$i][0] !== T_CLASS) {
      continue;
    }

    $previous = $i;

    do {
      $previous = find_significant_token($tokens, $previous - 1, -1);
    } while ($previous !== NULL && is_array($tokens[$previous]) && in_array($tokens[$previous][0], EMBED_CLASS_MODIFIERS, TRUE));

    if ($previous !== NULL && is_array($tokens[$previous]) && $tokens[$previous][0] === T_DOC_COMMENT) {
      $class_header_index = $previous;
    }

    break;
  }

  // Build minified output: strip preamble and comments, keep class header.
  $output = '';
  $is_skipping_preamble = TRUE;

  for ($i = 0; $i < $token_count; $i++) {
    if (is_string($tokens[$i])) {
      $output .= $tokens[$i];
      continue;
    }

    $token_type = $tokens[$i][0];
    $token_value = $tokens[$i][1];

    if ($token_type === T_OPEN_TAG) {
      continue;
    }

    if ($token_type === T_DECLARE) {
      while ($i < $token_count) {
        $i++;

        if (is_string($tokens[$i]) && $tokens[$i] === ';') {
          break;
        }
      }

      continue;
    }

    // Skip the namespace declaration; --stdout mode re-adds it, embedding
    // inserts the class without one.
    if ($token_type === T_NAMESPACE) {
      while ($i < $token_count) {
        $i++;

        if (is_string($tokens[$i]) && $tokens[$i] === ';') {
          break;
        }
      }

      $is_skipping_preamble = FALSE;
      continue;
    }

    if ($token_type === T_COMMENT || $token_type === T_DOC_COMMENT) {
      if ($i === $class_header_index) {
        $output .= embed_docblock_strip_tool_tags($token_value);
      }

      continue;
    }

    if ($is_skipping_preamble && $token_type === T_WHITESPACE) {
      continue;
    }

    $output .= $token_value;
  }

  $lines = explode("\n", $output);
  $lines = array_map(rtrim(...), $lines);

  $collapsed = array_values(array_filter($lines, fn(string $line): bool => $line !== ''));

  // Collapse multi-line property array declarations to single lines.
  $result_lines = [];
  $i = 0;
  $line_count = count($collapsed);

  while ($i < $line_count) {
    $line = $collapsed[$i];

    if (preg_match('/^\s*(protected|public|private)\s+array\s+\$\w+\s*=\s*\[$/', $line)) {
      $depth = 1;
      $parts = [rtrim($line)];
      $i++;

      while ($i < $line_count && $depth > 0) {
        $inner = trim($collapsed[$i]);
        // Count only structural brackets (not those inside strings).
        $stripped = preg_replace('/"[^"]*"|\'[^\']*\'/', '', $inner) ?? $inner;
        $depth += substr_count($stripped, '[') - substr_count($stripped, ']');
        $parts[] = $inner;
        $i++;
      }

      $result_lines[] = implode(' ', $parts);

      continue;
    }

    $result_lines[] = $line;
    $i++;
  }

  // Join entire class body into a single line (after the header docblock).
  $class_start = NULL;

  foreach ($result_lines as $idx => $result_line) {
    if (preg_match(EMBED_CLASS_PATTERN, $result_line) === 1) {
      $class_start = $idx;

      break;
    }
  }

  if ($class_start !== NULL) {
    $before_class = array_slice($result_lines, 0, $class_start);
    $class_lines = array_slice($result_lines, $class_start);
    $class_single = implode(' ', array_map(trim(...), $class_lines));

    if ($is_compact) {
      $class_single = embed_compact($class_single, embed_compact_internal_classes($source));
    }

    $result_lines = array_merge($before_class, [$class_single]);
  }

  $minified = implode("\n", $result_lines);

  $payload = trim($minified) . "\n";
  $payload = (string) preg_replace(EMBED_CLASS_PATTERN, "// @phpstan-ignore-next-line\n$0", $payload, 1);

  if (preg_match(EMBED_BUNDLE_PATTERN, $source, $match) !== 1) {
    return $payload;
  }

  $is_full = str_contains($match[0], ', ' . EMBED_FULL_EDITION . ' edition, ');
  $line = embed_bundle_line(embed_source_identity(token_get_all($source)), embed_source_modules($source) ?? [], $is_full, $is_compact ? 'compact' : 'min');

  return $line . "\n" . $payload;
}

/**
 * Finds the embed regions of a script.
 *
 * @param string $content
 *   The script content.
 *
 * @return list<array{attributes: string, region: string, end: string}>
 *   For each region, the text after the start marker on its line, the bytes
 *   between the start marker line and the end marker line, and the text after
 *   the end marker on its line.
 */
function embed_region_find(string $content): array {
  preg_match_all(EMBED_REGION_PATTERN, $content, $matches, PREG_SET_ORDER);

  return array_map(fn(array $match): array => ['attributes' => $match[1], 'region' => $match[2], 'end' => $match[3]], $matches);
}

/**
 * Lists the class names that a script takes at the top level.
 *
 * A name is taken by a declaration or by an import. A declaration inside a
 * block or a function runs only when the block does, so it is not listed.
 *
 * @param string $code
 *   The code, with its open tag.
 *
 * @return array{declared: array<string, list<string>>, imported: array<int, list<string>>, namespace: string, block: int}
 *   The declared names, keyed by their namespace in lowercase, with '' for the
 *   global one. The imported names, keyed by the number of their namespace
 *   block, because an import ends with its block. The namespace and the block
 *   at the end of the code.
 */
function embed_names_taken(string $code): array {
  $tokens = token_get_all($code);

  foreach ($tokens as $index => $token) {
    if (is_array($token) && in_array($token[0], [T_COMMENT, T_DOC_COMMENT], TRUE)) {
      $tokens[$index] = [T_WHITESPACE, ' ', $token[2]];
    }
  }

  $token_count = count($tokens);
  $declared = [];
  $imported = [];
  $namespace = '';
  $block = 0;
  $depth = 0;
  $top_depth = 0;

  for ($i = 0; $i < $token_count; $i++) {
    $type = is_array($tokens[$i]) ? $tokens[$i][0] : $tokens[$i];

    if (in_array($type, ['{', T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES], TRUE) || (in_array($type, EMBED_BLOCK_TOKENS, TRUE) && embed_opens_colon_block($tokens, $i))) {
      $depth++;
      continue;
    }

    if ($type === '}' || in_array($type, EMBED_BLOCK_END_TOKENS, TRUE)) {
      $depth--;
      continue;
    }

    if ($type === T_NAMESPACE) {
      $namespace = strtolower(embed_name_after($tokens, $i));
      $block++;

      while ($i + 1 < $token_count && !in_array($tokens[$i + 1], [';', '{'], TRUE)) {
        $i++;
      }

      $top_depth = ($tokens[$i + 1] ?? ';') === '{' ? 1 : 0;
      continue;
    }

    if ($depth !== $top_depth) {
      continue;
    }

    if (in_array($type, EMBED_DECLARATION_TOKENS, TRUE)) {
      $next = find_significant_token($tokens, $i + 1, 1);

      // An anonymous class and Name::class have no name after the keyword.
      if ($next !== NULL && is_array($tokens[$next]) && $tokens[$next][0] === T_STRING) {
        $declared[$namespace][] = $tokens[$next][1];
      }

      continue;
    }

    if ($type !== T_USE) {
      continue;
    }

    $next = find_significant_token($tokens, $i + 1, 1);

    // The variables of a closure, or an import of functions or constants.
    if ($next === NULL || !is_array($tokens[$next]) || in_array($tokens[$next][0], [T_FUNCTION, T_CONST], TRUE)) {
      continue;
    }

    $import = '';

    for ($i++; $i < $token_count && $tokens[$i] !== ';'; $i++) {
      $import .= is_array($tokens[$i]) ? $tokens[$i][1] : $tokens[$i];
    }

    $imported[$block] = [...$imported[$block] ?? [], ...embed_import_names($import, $namespace)];
  }

  return ['declared' => $declared, 'imported' => $imported, 'namespace' => $namespace, 'block' => $block];
}

/**
 * Tells whether a control structure opens its block with ':'.
 *
 * @param array<int, array{int, string, int}|string> $tokens
 *   Tokens from token_get_all().
 * @param int $index
 *   The index of the keyword.
 *
 * @return bool
 *   TRUE when a ':' follows the condition.
 */
function embed_opens_colon_block(array $tokens, int $index): bool {
  $token_count = count($tokens);
  $depth = 0;

  for ($i = $index + 1; $i < $token_count; $i++) {
    if ($tokens[$i] === '(') {
      $depth++;
    }
    elseif ($tokens[$i] === ')' && --$depth === 0) {
      $next = find_significant_token($tokens, $i + 1, 1);

      return $next !== NULL && $tokens[$next] === ':';
    }
  }

  return FALSE;
}

/**
 * Lists the class names that an import takes.
 *
 * @param string $import
 *   The code between 'use' and the semicolon, without comments.
 * @param string $namespace
 *   The namespace the import is in.
 *
 * @return list<string>
 *   The names. An import of a class of the same namespace under its own name
 *   takes none.
 */
function embed_import_names(string $import, string $namespace): array {
  $prefix = '';

  if (preg_match('/^(.*\\\\)\s*\{(.*)\}\s*$/s', $import, $match) === 1) {
    $prefix = trim($match[1]);
    $import = $match[2];
  }

  $names = [];

  foreach (explode(',', $import) as $item) {
    $item = trim($item);

    if ($item === '' || preg_match('/^(?:function|const)\s/i', $item) === 1) {
      continue;
    }

    $parts = preg_split('/\s+as\s+/i', $item) ?: [$item];
    $class = ltrim($prefix . $parts[0], '\\');
    $name = $parts[1] ?? substr((string) strrchr('\\' . $class, '\\'), 1);

    if (strcasecmp($class, ltrim($namespace . '\\' . $name, '\\')) !== 0) {
      $names[] = $name;
    }
  }

  return $names;
}

/**
 * Finds the embedded classes whose names the script around them takes.
 *
 * PHP reports a repeated class only when it runs the declaration, so neither
 * 'php -l' nor a run that ends at the kill switch finds one.
 *
 * @param string $script
 *   The content of the script, with 1 embed region.
 * @param string $payload
 *   The code that goes between the markers.
 *
 * @return list<string>
 *   The names, as the payload declares them.
 */
function embed_names_clashing(string $script, string $payload): array {
  [$before, $after] = (preg_split(EMBED_REGION_PATTERN, $script, 2) ?: []) + ['', ''];
  ['namespace' => $namespace, 'block' => $block] = embed_names_taken($before);
  $names = embed_names_taken($before . $after);
  $taken = array_map(strtolower(...), [...$names['declared'][$namespace] ?? [], ...$names['imported'][$block] ?? []]);
  $embedded = embed_names_taken("<?php\n" . $payload)['declared'][''] ?? [];

  return array_values(array_filter($embedded, static fn(string $name): bool => in_array(strtolower($name), $taken, TRUE)));
}

/**
 * Parses the key=value attributes of a start marker.
 *
 * @param string $attributes
 *   The text after the start marker on its line.
 *
 * @return array<string, string>
 *   Attribute values keyed by name. Text that is not key=value is ignored.
 */
function embed_marker_parse(string $attributes): array {
  preg_match_all('/(?:^|\s)([a-z0-9]+)=(\S+)/', $attributes, $matches, PREG_SET_ORDER);

  $parsed = [];

  foreach ($matches as $match) {
    $parsed[$match[1]] = $match[2];
  }

  return $parsed;
}

/**
 * Checks whether a region holds code from an earlier embed.
 *
 * Markers record a hash from 1.1.0 on; an earlier embed is recognised by the
 * class it declares.
 *
 * @param array{attributes: string, region: string, end: string} $region
 *   A region as returned by embed_region_find().
 *
 * @return bool
 *   TRUE if the region was written by an earlier embed.
 */
function embed_region_is_embedded(array $region): bool {
  return isset(embed_marker_parse($region['attributes'])['sha256']) || preg_match(EMBED_CLASS_PATTERN, $region['region']) === 1;
}

/**
 * Builds a start marker line.
 *
 * @param array<string, string> $attributes
 *   Attribute values keyed by name, in the order they are written.
 *
 * @return string
 *   The start marker line, without a trailing newline.
 */
function embed_marker_build(array $attributes): string {
  $pairs = array_map(fn(string $key, string $value): string => $key . '=' . $value, array_keys($attributes), $attributes);

  return '// ' . EMBED_MARKER_START . ' ' . implode(' ', $pairs);
}

/**
 * Parses a SHA256SUMS file as written by 'sha256sum' in text mode.
 *
 * @param string $content
 *   The file content.
 *
 * @return array<string, string>
 *   Lowercase hex digests keyed by file name.
 *
 * @throws \RuntimeException
 *   When a line is malformed, a file is listed twice, or nothing is listed.
 */
function embed_sums_parse(string $content): array {
  $sums = [];

  foreach (explode("\n", $content) as $number => $line) {
    if ($line === '') {
      continue;
    }

    if (preg_match('/^([0-9a-f]{64})  ([^\s*][^\r\n]*)$/', $line, $match) !== 1) {
      throw new \RuntimeException(sprintf('Line %d of SHA256SUMS is not "<sha256>  <file>".', $number + 1));
    }

    if (isset($sums[$match[2]])) {
      throw new \RuntimeException(sprintf('SHA256SUMS lists %s more than once.', $match[2]));
    }

    $sums[$match[2]] = $match[1];
  }

  if ($sums === []) {
    throw new \RuntimeException('SHA256SUMS lists no files.');
  }

  return $sums;
}

/**
 * Checks an embedded script against its marker and a release.
 *
 * The code can hold any set of modules, so no release lists its hash. Once
 * this script and the class file match SHA256SUMS, the code is built again
 * from the mode and the modules in the marker, and compared byte by byte.
 *
 * @param string $script_path
 *   The embedded script.
 * @param string|null $sums_path
 *   The SHA256SUMS of the release, or NULL to check only that the embedded
 *   code matches the marker.
 * @param string $source_path
 *   The class file of the release. Read only when $sums_path is given.
 *
 * @return int
 *   The exit code: 0 when every check passes, 1 otherwise.
 */
function embed_check(string $script_path, ?string $sums_path, string $source_path): int {
  $content = is_file($script_path) ? file_get_contents($script_path) : FALSE;

  if ($content === FALSE) {
    fwrite(STDERR, sprintf('Error: Script not found: %s%s', $script_path, PHP_EOL));

    return 1;
  }

  $regions = embed_region_find(str_replace("\r\n", "\n", $content));

  if (count($regions) !== 1) {
    fwrite(STDERR, sprintf('Error: Found %d embed regions in %s, expected 1.%s', count($regions), $script_path, PHP_EOL));

    return 1;
  }

  $attributes = embed_marker_parse($regions[0]['attributes']);
  $formats = [
    'class' => '/^[A-Za-z_][A-Za-z0-9_]*$/',
    'version' => '/^[0-9A-Za-z][0-9A-Za-z.+_-]*$/',
    'mode' => '/^(' . implode('|', EMBED_MODES) . ')$/',
    'modules' => '/^[a-z][a-z0-9-]*(,[a-z][a-z0-9-]*)*$/',
    'sha256' => '/^[0-9a-f]{64}$/',
    'embedder' => '/^[0-9a-f]{64}$/',
  ];

  // A class without modules has no list, and neither has a marker written
  // before modules were recorded.
  if (!isset($attributes['modules'])) {
    unset($formats['modules']);
  }

  foreach ($formats as $key => $format) {
    if (!isset($attributes[$key]) || preg_match($format, $attributes[$key]) !== 1) {
      fwrite(STDERR, sprintf('Error: The start marker has no valid "%s" attribute. Re-embed the script to write one.%s', $key, PHP_EOL));

      return 1;
    }
  }

  // Only the region is hashed, and a closing tag or a lone carriage return
  // ends a line comment, so other text on a marker line can run as code.
  $expected = substr(embed_marker_build(array_replace($formats, array_intersect_key($attributes, $formats))), strlen('// ' . EMBED_MARKER_START));

  if ($regions[0]['attributes'] !== $expected || $regions[0]['end'] !== '') {
    fwrite(STDERR, sprintf('Error: A marker line holds text that embed.php does not write. Re-embed the script.%s', PHP_EOL));

    return 1;
  }

  $has_failed = FALSE;
  $report = function (bool $has_passed, string $message) use (&$has_failed): void {
    echo sprintf('  %s  %s%s', $has_passed ? 'OK  ' : 'FAIL', $message, PHP_EOL);
    $has_failed = $has_failed || !$has_passed;
  };

  echo sprintf('Embedded %s %s (%s) in %s%s', $attributes['class'], $attributes['version'], $attributes['mode'], $script_path, PHP_EOL);

  $region_hash = hash('sha256', $regions[0]['region']);
  $report($region_hash === $attributes['sha256'], $region_hash === $attributes['sha256'] ? 'The embedded code matches the marker hash.' : 'The embedded code does not match the marker hash, so it changed after embedding.');

  if ($sums_path === NULL) {
    echo sprintf('NOT VERIFIED AGAINST A RELEASE. Pass --sums with the verified SHA256SUMS of %s %s to check that the code is the released code.%s', $attributes['class'], $attributes['version'], PHP_EOL);

    return $has_failed ? 1 : 0;
  }

  $sums_content = is_file($sums_path) ? file_get_contents($sums_path) : FALSE;

  if ($sums_content === FALSE) {
    fwrite(STDERR, sprintf('Error: SHA256SUMS not found: %s%s', $sums_path, PHP_EOL));

    return 1;
  }

  try {
    $sums = embed_sums_parse($sums_content);
  }
  catch (\RuntimeException $runtime_exception) {
    fwrite(STDERR, sprintf('Error: %s%s', $runtime_exception->getMessage(), PHP_EOL));

    return 1;
  }

  $is_release = !in_array($attributes['version'], ['development', 'unknown'], TRUE);
  $report($is_release, $is_release ? sprintf('Version %s is a release version.', $attributes['version']) : sprintf('Version "%s" is not a release, so no release lists this code.', $attributes['version']));

  $embedder_sum = $sums[EMBED_SUMS_EMBEDDER] ?? NULL;
  $is_embedder_trusted = FALSE;

  if ($embedder_sum === NULL) {
    $report(FALSE, sprintf('SHA256SUMS does not list %s.', EMBED_SUMS_EMBEDDER));
  }
  else {
    $is_embedder_trusted = $embedder_sum === hash_file('sha256', __FILE__);
    $report($is_embedder_trusted, $is_embedder_trusted ? sprintf('This %s matches SHA256SUMS.', EMBED_SUMS_EMBEDDER) : sprintf('This %s is not the one in SHA256SUMS. Run the check with the %1$s of the release.', EMBED_SUMS_EMBEDDER));
    $report($embedder_sum === $attributes['embedder'], $embedder_sum === $attributes['embedder'] ? sprintf('The script was embedded by the %s in SHA256SUMS.', EMBED_SUMS_EMBEDDER) : sprintf('The script was embedded by a different %s than the one in SHA256SUMS.', EMBED_SUMS_EMBEDDER));
  }

  $source_name = $attributes['class'] . '.php';
  $source_sum = $sums[$source_name] ?? NULL;
  $source = is_file($source_path) ? file_get_contents($source_path) : FALSE;
  $is_source_trusted = $source !== FALSE && $source_sum === hash('sha256', $source);

  $report($is_source_trusted, match (TRUE) {
    $source_sum === NULL => sprintf('SHA256SUMS does not list %s.', $source_name),
    $source === FALSE => sprintf('The class file was not found: %s. Download the %s of the release, or point --source at it.', $source_path, $source_name),
    $is_source_trusted => sprintf('%s matches %s in SHA256SUMS.', $source_path, $source_name),
    default => sprintf('%s does not match %s in SHA256SUMS.', $source_path, $source_name),
  });

  $mismatch = $is_embedder_trusted && $is_source_trusted
    ? embed_check_rebuild((string) $source, $attributes, $regions[0]['region'])
    : 'The embedded code was not compared with a rebuild, because the files to rebuild it from are not verified.';
  $report($mismatch === NULL, $mismatch ?? sprintf('The embedded code matches a rebuild from %s.', $source_name));

  echo sprintf('SHA256SUMS is trusted as given. Verify SHA256SUMS.asc or its attestation before relying on this result.%s', PHP_EOL);

  return $has_failed ? 1 : 0;
}

/**
 * Compares embedded code with a rebuild of what its marker describes.
 *
 * @param string $source
 *   The content of the class file. It is read as text and never run.
 * @param array<string, string> $attributes
 *   The attributes of the start marker.
 * @param string $region
 *   The embedded code.
 *
 * @return string|null
 *   What differs, or NULL when the code is the code the marker describes.
 */
function embed_check_rebuild(string $source, array $attributes, string $region): ?string {
  $identity = embed_source_identity(token_get_all($source));

  if ($identity['class'] !== $attributes['class'] || $identity['version'] !== $attributes['version']) {
    return sprintf('The marker names %s %s, and the class file is %s %s.', $attributes['class'], $attributes['version'], $identity['class'], $identity['version']);
  }

  try {
    $selected = embed_source_select($source, recorded: isset($attributes['modules']) ? explode(',', $attributes['modules']) : NULL);
    $payload = embed_payload($selected['source'], $attributes['mode'] === 'compact');
  }
  catch (\RuntimeException $runtime_exception) {
    return sprintf('The embedded code cannot be rebuilt: %s', $runtime_exception->getMessage());
  }

  $modules = implode(',', $selected['modules'] ?? []);

  if (isset($attributes['modules']) && $attributes['modules'] !== $modules) {
    return sprintf('The marker lists the modules %s, and embed.php would write %s.', $attributes['modules'], $modules);
  }

  return $payload === $region ? NULL : 'The embedded code does not match a rebuild from the mode and the modules in the marker.';
}

/**
 * Runs a git command in a directory.
 *
 * @param string $dir
 *   The directory to run in.
 * @param string $arguments
 *   The git arguments, already escaped.
 *
 * @return string|null
 *   The first line of output, or NULL when git fails or prints nothing.
 */
function embed_git(string $dir, string $arguments): ?string {
  $output = [];
  $exit_code = 0;
  exec('git -C ' . escapeshellarg($dir) . ' ' . $arguments . ' 2>' . EMBED_NULL_DEVICE, $output, $exit_code);

  return $exit_code === 0 && isset($output[0]) && $output[0] !== '' ? $output[0] : NULL;
}

/**
 * Builds the snippets that make an embedded script verifiable.
 *
 * @param string $target_path
 *   The embedded script.
 * @param array<string, string> $attributes
 *   The attributes written into the start marker.
 *
 * @return string
 *   The text to print.
 */
function embed_guidance(string $target_path, array $attributes): string {
  $dir = dirname((string) realpath($target_path));
  $name = basename($target_path);
  $script = $name;
  $repo = '<owner>/<repo>';

  $remote = embed_git($dir, 'remote get-url origin');

  if ($remote !== NULL && preg_match('#^(?:https://github\.com/|git@github\.com:|ssh://git@github\.com/)([A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+?)(?:\.git)?/?$#', $remote, $match) === 1) {
    $repo = $match[1];
  }

  // Git prints the prefix with '/' on every platform, which is what the
  // snippets need: they run in GitHub Actions and in a POSIX shell.
  $prefix = embed_git($dir, 'rev-parse --show-prefix');

  if ($prefix !== NULL) {
    $script = $prefix . $name;
  }

  $values = [
    '{name}' => $name,
    '{script}' => $script,
    '{stem}' => (string) preg_replace('/[^a-z0-9]+/', '-', strtolower(pathinfo($name, PATHINFO_FILENAME))),
    '{repo}' => $repo,
    '{url}' => 'https://github.com/' . $repo . '/releases/latest/download/' . $name,
    '{release_repo}' => EMBED_RELEASE_REPO,
    '{fingerprint}' => EMBED_RELEASE_FINGERPRINT,
  ];

  $readme = <<<'SNIPPET'
## Verifying {name}

`{name}` runs on your machine with your permissions, so check that the file you downloaded is the one this repository built. Each release includes a build attestation for `{name}`. GitHub Actions signs it and ties it to the commit and workflow run that built the file.

To verify the file with the [GitHub CLI](https://cli.github.com):

```bash
curl -fsSL {url} -o {name}
gh attestation verify {name} --repo {repo}
php {name}
```

`gh attestation verify` fails when the file changed after the build or came from another repository's workflows.

To verify the file without the GitHub CLI, compare it with the checksum attached to the release:

```bash
curl -fsSL {url} -o {name}
curl -fsSL https://github.com/{repo}/releases/latest/download/{name}.sha256 -o {name}.sha256
sha256sum -c {name}.sha256    # macOS: shasum -a 256 -c {name}.sha256
```

When you download `{name}` from a host other than GitHub, tampering with that host alone fails the check, because the checksum comes from GitHub. Both checks trust this repository: anyone who controls it can rebuild the attestation and the checksum along with the file.

### The embedded Prompty library

`{name}` embeds [Prompty](https://github.com/{release_repo}) as minified code that's too long to review in a diff. On every pull request, CI rebuilds that code from the signed Prompty release named in its `// @embed-start` marker and compares them. The check fails when 1 byte differs.
SNIPPET;

  $publish = <<<'SNIPPET'
name: Publish {name}

on:
  release:
    types:
      - published

permissions:
  contents: read

jobs:
  publish:
    name: Publish {name}
    runs-on: ubuntu-latest

    permissions:
      contents: write     # Upload to the release.
      id-token: write     # Sign the attestation.
      attestations: write # Record the attestation.

    steps:
      - name: Checkout code
        uses: actions/checkout@v7 # Pin to a commit SHA.
        with:
          persist-credentials: false

      # Hash the file exactly as users download it. If a build step changes
      # it after checkout, run that step first and copy its output instead.
      - name: Checksum {name}
        run: |
          mkdir -p .publish
          cp {script} .publish/{name}
          cd .publish
          sha256sum {name} > {name}.sha256

      - name: Attest {name}
        uses: actions/attest-build-provenance@v4 # Pin to a commit SHA.
        with:
          subject-path: .publish/{name}

      - name: Upload {name} to the release
        env:
          GH_TOKEN: ${{ github.token }}
          TAG: ${{ github.event.release.tag_name }}
        run: gh release upload "${TAG}" .publish/{name} .publish/{name}.sha256 --clobber
SNIPPET;

  $check = <<<'SNIPPET'
  check-embedded-prompty:
    name: Check embedded Prompty
    runs-on: ubuntu-latest

    permissions:
      contents: read

    steps:
      - name: Checkout code
        uses: actions/checkout@v7 # Pin to a commit SHA.
        with:
          persist-credentials: false

      - name: Setup PHP
        uses: shivammathur/setup-php@v2 # Pin to a commit SHA.
        with:
          php-version: '8.3'

      - name: Download the Prompty release named in the marker
        env:
          GH_TOKEN: ${{ github.token }}
        run: |
          version="$(sed -n 's/.*@embed-start.* version=\([^ ]*\).*/\1/p' {script})"
          gh release download "${version}" --repo {release_repo} --dir .prompty --pattern embed.php --pattern Prompty.php --pattern SHA256SUMS --pattern SHA256SUMS.asc

      - name: Verify the Prompty release
        env:
          GH_TOKEN: ${{ github.token }}
        run: |
          gh attestation verify .prompty/embed.php --repo {release_repo}
          gh attestation verify .prompty/Prompty.php --repo {release_repo}
          gpg --batch --keyserver hkps://keys.openpgp.org --recv-keys {fingerprint}
          gpg --batch --status-fd 1 --verify .prompty/SHA256SUMS.asc .prompty/SHA256SUMS | grep -q '^\[GNUPG:\] VALIDSIG {fingerprint} '
          cd .prompty
          sha256sum --ignore-missing -c SHA256SUMS

      - name: Check the embedded code
        run: php .prompty/embed.php --check {script} --sums .prompty/SHA256SUMS

      # Proves the check above fails on a changed copy, so it can't pass
      # without checking anything.
      - name: Check that a changed copy fails
        run: |
          cp {script} .prompty/changed.php
          sed -i '/@embed-start/{n;s/^/ /;}' .prompty/changed.php
          ! php .prompty/embed.php --check .prompty/changed.php --sums .prompty/SHA256SUMS
SNIPPET;

  $snippets = [
    'a README section' => $readme,
    '.github/workflows/publish-{stem}.yml' => $publish,
    'a job for the workflow that tests pull requests' => $check,
  ];

  $output = PHP_EOL . sprintf('Embedded %s %s (%s). To let your repository and its users verify %s:%s', $attributes['class'], $attributes['version'], $attributes['mode'], $name, PHP_EOL);
  $index = 0;

  foreach ($snippets as $title => $snippet) {
    $index++;
    $output .= PHP_EOL . str_pad(sprintf('-- Snippet %d of %d: %s ', $index, count($snippets), strtr($title, $values)), 78, '-') . PHP_EOL;
    $output .= strtr($snippet, $values) . PHP_EOL;
  }

  $output .= str_pad('-- End of snippets ', 78, '-') . PHP_EOL;

  if (in_array($attributes['version'], ['development', 'unknown'], TRUE)) {
    $output .= sprintf('%s is version "%s", which no release lists, so snippet 3 fails until the script is embedded from a release.%s', $attributes['class'], $attributes['version'], PHP_EOL);
  }

  if ($repo === '<owner>/<repo>') {
    $output .= sprintf('Replace <owner>/<repo> in the snippets: no GitHub remote named "origin" was found for %s.%s', $name, PHP_EOL);
  }

  return $output;
}

if (defined('EMBED_LIBRARY')) {
  return;
}

$is_compact = FALSE;
$to_stdout = FALSE;
$is_payload_only = FALSE;
$is_check_mode = FALSE;
$is_killswitch_skipped = FALSE;
$is_verification_skipped = FALSE;
$is_payload_file_skipped = FALSE;
$source_override = NULL;
$sums_path = NULL;
$edition = NULL;
$module_lists = ['--with' => [], '--without' => []];
$positional = [];

for ($arg_i = 1; $arg_i < $argc; $arg_i++) {
  if ($argv[$arg_i] === '--compact') {
    $is_compact = TRUE;
  }
  elseif ($argv[$arg_i] === '--stdout') {
    $to_stdout = TRUE;
  }
  elseif ($argv[$arg_i] === '--payload') {
    $is_payload_only = TRUE;
  }
  elseif ($argv[$arg_i] === '--check') {
    $is_check_mode = TRUE;
  }
  elseif ($argv[$arg_i] === '--no-killswitch') {
    $is_killswitch_skipped = TRUE;
  }
  elseif ($argv[$arg_i] === '--no-verify') {
    $is_verification_skipped = TRUE;
  }
  elseif ($argv[$arg_i] === '--no-payload-file') {
    $is_payload_file_skipped = TRUE;
  }
  elseif (preg_match('/^(--edition|--with|--without)(?:=(.*))?$/s', $argv[$arg_i], $arg_match) === 1) {
    if (($arg_match[2] ?? '') === '') {
      fwrite(STDERR, sprintf('Error: %s requires a value, such as %s.%s', $arg_match[1], $arg_match[1] === '--edition' ? '--edition=slim' : $arg_match[1] . '=tasks,table-box', PHP_EOL));
      exit(1);
    }

    if ($arg_match[1] === '--edition') {
      $edition = $arg_match[2];
    }
    else {
      array_push($module_lists[$arg_match[1]], ...explode(',', $arg_match[2]));
    }
  }
  elseif ($argv[$arg_i] === '--source' || $argv[$arg_i] === '--sums') {
    $option = $argv[$arg_i];
    $arg_i++;

    if ($arg_i >= $argc) {
      fwrite(STDERR, sprintf('Error: %s requires a path argument.%s', $option, PHP_EOL));
      exit(1);
    }

    if ($option === '--source') {
      $source_override = $argv[$arg_i];
    }
    else {
      $sums_path = $argv[$arg_i];
    }
  }
  else {
    $positional[] = $argv[$arg_i];
  }
}

if ($positional === []) {
  $usage = <<<'USAGE'
Embedder - minifies and embeds a PHP class into a target script.

Usage:
  php embed.php [options] <target-script> [<output-script>]
  php embed.php [options] --stdout <output-file>
  php embed.php [options] --payload <output-file>
  php embed.php --check <embedded-script> [--sums <SHA256SUMS>]
                [--source <path>]

Arguments:
  <target-script>   Script containing // @embed-start and // @embed-end markers.
                    Modified in place unless <output-script> is provided.
  <output-script>   Optional output path. The target script is copied here
                    before embedding.

Options:
  --source <path>   Path to the PHP class file to embed. Defaults to Prompty.php
                    in the same directory as this script.
  --edition=<name>  Embed a named set of modules: full, slim or output.
  --with=<list>     Add modules to the set, separated by commas.
  --without=<list>  Leave modules out of the set, separated by commas.
  --compact         Shorten internal property/method names, rename local
                    variables and the parameters of internal methods, and
                    reduce whitespace for a smaller output.
  --stdout          Output the processed class as a standalone PHP file instead
                    of embedding into a target script.
  --payload         Output exactly the code that embedding inserts between the
                    markers. Releases publish it for each edition.
  --check           Check an embedded script: its code against the hash in its
                    start marker and, with --sums, against a release.
  --sums <path>     With --check, the SHA256SUMS of the release named in the
                    start marker. Verify its signature before passing it. The
                    release's embed.php has to run the check, with the
                    release's Prompty.php beside it or in --source.
  --no-killswitch   Skip injecting the kill switch block on the first embed and
                    the post-embed verification run.
  --no-verify       Skip the post-embed verification run, still injecting the
                    kill switch block.
  --no-payload-file Skip writing the embedded code to <Class>.<mode>.payload
                    beside the output script.

Modules:
  Prompty.php is made of modules, and a script can embed the ones it calls.
  Without a flag, a first embed takes every module. --edition replaces the set,
  then --with adds to it and --without leaves out of it. A module that another
  one needs has to be in the set, and embed.php names it when it is not. The
  "base" module is always embedded.

    full     Every module.
    slim     base, input, text, select, multiselect, confirm, flow
    output   base, tasks, table-box

Embedding:
  Before embedding, embed.php writes the code it inserts between the markers to
  <Class>.<mode>.payload beside the output script, so it can be inspected and
  compared with the payload of the same edition and mode in a release. After
  embedding, it prints the sizes of the target script before and after, the
  source class and the embedded code.

Re-embedding:
  Running embed.php on a previously embedded script replaces the embedded region
  with the latest class content. All code outside the markers is preserved, and
  no kill switch is added. Use --source to point at an updated Prompty.php for
  version updates.

  The start marker records the embedded modules, and embedding again keeps them.
  Pass --edition=full to go back to every module. A marker without a list, as
  older versions wrote it, stands for every module. When a release moves code
  from an embedded module into a new one, embed.php names the new module and
  writes nothing until --with or --without says what to do with it.

Verifying:
  After embedding, embed.php prints a README section and 2 GitHub Actions
  snippets that let the script's repository and users verify it.

USAGE;
  fwrite(STDERR, $usage);
  exit(1);
}

if ((int) $to_stdout + (int) $is_payload_only + (int) $is_check_mode > 1) {
  fwrite(STDERR, sprintf('Error: Use only 1 of --stdout, --payload and --check.%s', PHP_EOL));
  exit(1);
}

if ($sums_path !== NULL && !$is_check_mode) {
  fwrite(STDERR, sprintf('Error: --sums is only used with --check.%s', PHP_EOL));
  exit(1);
}

if ($is_payload_file_skipped && ($to_stdout || $is_payload_only || $is_check_mode)) {
  fwrite(STDERR, sprintf('Error: --no-payload-file is only used when embedding into a script.%s', PHP_EOL));
  exit(1);
}

$has_module_flags = $edition !== NULL || $module_lists !== ['--with' => [], '--without' => []];

if ($has_module_flags && $is_check_mode) {
  fwrite(STDERR, sprintf('Error: --edition, --with and --without are not used with --check, which reads the modules from the start marker.%s', PHP_EOL));
  exit(1);
}

$source_path = $source_override ?? EMBED_SOURCE;

if ($is_check_mode) {
  exit(embed_check($positional[0], $sums_path, $source_path));
}

$stdout_path = $positional[0];
$input_path = $positional[0];
$target_path = $positional[1] ?? $input_path;
$recorded_modules = NULL;
$recorded_region = '';
$input_script = NULL;

// --stdout and --payload take an output file, not a target script.
if (!$to_stdout && !$is_payload_only) {
  if (!is_file($input_path)) {
    fwrite(STDERR, sprintf('Error: Target script not found: %s%s', $input_path, PHP_EOL));
    exit(1);
  }

  $input_content = (string) file_get_contents($input_path);
  $input_regions = embed_region_find($input_content);

  if (count($input_regions) === 1) {
    $input_script = $input_content;
    $recorded_list = embed_marker_parse($input_regions[0]['attributes'])['modules'] ?? NULL;
    $recorded_modules = $recorded_list === NULL ? NULL : explode(',', $recorded_list);
    $recorded_region = $input_regions[0]['region'];
  }
}

if (!is_file($source_path)) {
  fwrite(STDERR, sprintf('Error: Source class not found: %s. Download Prompty.php from a release, or point --source at it.%s', $source_path, PHP_EOL));
  exit(1);
}

$source = file_get_contents($source_path);

if ($source === FALSE) {
  fwrite(STDERR, sprintf('Error: Could not read source class: %s%s', $source_path, PHP_EOL));
  exit(1);
}

// The class with modules is never the only declaration of an assembled file.
if (embed_source_modules($source) !== NULL && count(embed_declarations($source)) === 1) {
  fwrite(STDERR, sprintf('Error: %s holds only 1 class of the library. Download Prompty.php from a release, or point --source at it.%s', $source_path, PHP_EOL));
  exit(1);
}

$identity = embed_source_identity(token_get_all($source));

// Nothing is written until the modules resolve, the class is minified and its
// names are free in the script.
try {
  $selected = embed_source_select($source, $edition, $module_lists['--with'], $module_lists['--without'], $recorded_modules);

  // --edition replaces the recorded set, so nothing is kept from it.
  if ($edition === NULL && $recorded_modules !== NULL && $selected['modules'] !== NULL) {
    $dropped = array_diff(embed_modules_dropped($recorded_region, $source, $selected['modules']), $module_lists['--without']);

    if ($dropped !== []) {
      throw new \RuntimeException(sprintf('Module "%s" holds code that the script has, and the start marker does not list it. Pass --with=%s to keep the code, or --without=%2$s to leave it out.', implode('", "', $dropped), implode(',', $dropped)));
    }
  }

  $payload = embed_payload($selected['source'], $is_compact);
  $clashing = $input_script === NULL ? [] : embed_names_clashing($input_script, $payload);

  if ($clashing !== []) {
    throw new \RuntimeException(sprintf('The script outside the markers declares or imports "%s", and the embedded code declares the same name. Rename the class in the script, or move the import of an embedded class between the markers.', implode('", "', $clashing)));
  }
}
catch (\RuntimeException $runtime_exception) {
  fwrite(STDERR, sprintf('Error: %s%s', $runtime_exception->getMessage(), PHP_EOL));
  exit(1);
}

if (!$to_stdout && !$is_payload_only && isset($positional[1]) && !copy($input_path, $target_path)) {
  fwrite(STDERR, sprintf('Error: Could not copy target script to output: %s%s', $target_path, PHP_EOL));
  exit(1);
}

$modules_list = $selected['modules'] === NULL ? NULL : implode(',', $selected['modules']);
$namespace = '';

if (preg_match('/^\s*namespace\s+(.+?)\s*;/m', $source, $ns_match)) {
  $namespace = $ns_match[1];
}

$mode = $is_compact ? 'compact' : 'min';
$source_row = ['label' => $identity['class'] . ' source', 'path' => $source_path, 'content' => $source];
$payload_label = $identity['class'] . ' embeddable';
$payload_note = sprintf('(%s%% of the source)', number_format(strlen($payload) / max(1, strlen($source)) * 100, 1));

if ($is_payload_only) {
  if (file_put_contents($stdout_path, $payload) === FALSE) {
    fwrite(STDERR, sprintf('Error: Could not write %s%s', $stdout_path, PHP_EOL));
    exit(1);
  }

  echo sprintf('Written to %s%s', $stdout_path, PHP_EOL);
  $payload_row = ['label' => $payload_label, 'path' => $stdout_path, 'content' => $payload, 'note' => $payload_note];
  echo PHP_EOL . embed_stats([$source_row, $payload_row]);
  exit(0);
}

if ($to_stdout) {
  $standalone = "<?php\n\ndeclare(strict_types=1);\n\n";

  if ($namespace !== '') {
    $standalone .= "namespace {$namespace};\n\n";
  }

  $standalone .= $payload;

  if (file_put_contents($stdout_path, $standalone) === FALSE) {
    fwrite(STDERR, sprintf('Error: Could not write %s%s', $stdout_path, PHP_EOL));
    exit(1);
  }

  $lint_output = [];
  $lint_exit = 0;
  exec('php -l ' . escapeshellarg($stdout_path) . ' 2>&1', $lint_output, $lint_exit);

  if ($lint_exit !== 0) {
    fwrite(STDERR, sprintf('Error: PHP lint failed:%s', PHP_EOL));
    fwrite(STDERR, implode(PHP_EOL, $lint_output) . PHP_EOL);
    exit(1);
  }

  echo sprintf('Written to %s%s', $stdout_path, PHP_EOL);
  $standalone_row = ['label' => $identity['class'] . ' standalone', 'path' => $stdout_path, 'content' => $standalone];
  echo PHP_EOL . embed_stats([$source_row, $standalone_row]);
  exit(0);
}

$embedder_hash = hash_file('sha256', __FILE__);

if ($embedder_hash === FALSE) {
  fwrite(STDERR, sprintf('Error: Could not hash %s.%s', __FILE__, PHP_EOL));
  exit(1);
}

$attributes = [
  'class' => $identity['class'],
  'version' => $identity['version'],
  'mode' => $mode,
  ...($modules_list === NULL ? [] : ['modules' => $modules_list]),
  'sha256' => hash('sha256', $payload),
  'embedder' => $embedder_hash,
];

// Written before the target is read, so the payload can be inspected even
// when embedding fails.
$payload_file = NULL;

if (!$is_payload_file_skipped) {
  $payload_dir = dirname($target_path);
  $payload_file = ($payload_dir === '.' ? '' : $payload_dir . '/') . $identity['class'] . '.' . $mode . '.payload';

  if (basename($payload_file) === basename($target_path)) {
    fwrite(STDERR, sprintf('Error: The payload file would overwrite the target script %s. Pass --no-payload-file.%s', $target_path, PHP_EOL));
    exit(1);
  }

  if (file_put_contents($payload_file, $payload) === FALSE) {
    fwrite(STDERR, sprintf('Error: Could not write the payload file %s%s', $payload_file, PHP_EOL));
    exit(1);
  }

  echo sprintf('Wrote the embeddable %s to %s%s', $identity['class'], $payload_file, PHP_EOL);
}

$embedded = embed_marker_build($attributes) . "\n";
$embedded .= $payload;
$embedded .= '// ' . EMBED_MARKER_END;

$target = file_get_contents($target_path);

if ($target === FALSE) {
  fwrite(STDERR, sprintf('Error: Could not read target file: %s%s', $target_path, PHP_EOL));
  exit(1);
}

$target_regions = embed_region_find($target);
$region_count = count($target_regions);

if ($region_count === 0) {
  fwrite(STDERR, sprintf('Error: Could not find // %s and // %s markers in target file.%s', EMBED_MARKER_START, EMBED_MARKER_END, PHP_EOL));
  exit(1);
}

if ($region_count > 1) {
  fwrite(STDERR, sprintf('Error: Found %d embed regions in target file, expected 1.%s', $region_count, PHP_EOL));
  exit(1);
}

// Escape backslashes and dollar signs in the replacement to prevent
// preg_replace from interpreting \033 as backreference \0 + "33".
$result = preg_replace(EMBED_REGION_PATTERN, str_replace(['\\', '$'], ['\\\\', '\\$'], $embedded), $target, 1);

if ($result === NULL) {
  fwrite(STDERR, sprintf('Error: Failed to replace marker region.%s', PHP_EOL));
  exit(1);
}

$has_killswitch = str_contains((string) $result, "if (!getenv('SHOULD_PROCEED'))");

// A re-embed replaces only the region, so a script embedded without the kill
// switch keeps running.
$should_add_killswitch = !$has_killswitch && !$is_killswitch_skipped && !embed_region_is_embedded($target_regions[0]);

if ($should_add_killswitch) {
  $killswitch = <<<'KILLSWITCH'

// Kill switch - stop here when running under tests.
// In production, set SHOULD_PROCEED=1 to continue past this point.
if (!getenv('SHOULD_PROCEED')) {
  return;
}
KILLSWITCH;

  if (str_contains((string) $result, '// phpcs:enable')) {
    $result = preg_replace('/(\/\/ phpcs:enable\n)/', '$1' . $killswitch, (string) $result, 1);
  }
  else {
    $result = preg_replace('/(\/\/ ' . preg_quote(EMBED_MARKER_END, '/') . '[^\n]*\n)/', '$1' . $killswitch, (string) $result, 1);
  }
}

// The marker hash is only valid if no later rewrite of the file touched the
// embedded code.
$written_regions = embed_region_find((string) $result);

if (count($written_regions) !== 1 || $written_regions[0]['region'] !== $payload) {
  fwrite(STDERR, sprintf('Error: The embedded code differs from the code that was hashed.%s', PHP_EOL));
  exit(1);
}

if (file_put_contents($target_path, $result) === FALSE) {
  fwrite(STDERR, sprintf('Error: Could not write the target script %s%s', $target_path, PHP_EOL));
  exit(1);
}

$lint_output = [];
$lint_exit = 0;
exec('php -l ' . escapeshellarg($target_path) . ' 2>&1', $lint_output, $lint_exit);

if ($lint_exit !== 0) {
  fwrite(STDERR, sprintf('Error: PHP lint failed after embedding:%s', PHP_EOL));
  fwrite(STDERR, implode(PHP_EOL, $lint_output) . PHP_EOL);
  exit(1);
}

echo sprintf('Embedded into %s%s', $target_path, PHP_EOL);

if ($modules_list !== NULL) {
  echo sprintf('Modules: %s%s', $modules_list, PHP_EOL);
}

if ($should_add_killswitch) {
  echo sprintf('Added a kill switch after the embed region: the script returns early unless SHOULD_PROCEED is set. Pass --no-killswitch to skip it.%s', PHP_EOL);
}

$growth = strlen((string) $result) - strlen($target);
$before_row = ['label' => 'Target script before', 'path' => $target_path, 'content' => $target];
$payload_row = [
  'label' => $payload_label,
  'path' => $payload_file ?? '',
  'content' => $payload,
  'note' => $payload_note . ($payload_file === NULL ? ' (not written to a file)' : ''),
];
$after_row = [
  'label' => 'Target script after',
  'path' => $target_path,
  'content' => (string) $result,
  'note' => sprintf('(%s%s bytes)', $growth < 0 ? '-' : '+', number_format(abs($growth))),
];

echo PHP_EOL . embed_stats([$before_row, $source_row, $payload_row, $after_row]);

$final = file_get_contents($target_path);
$final_has_killswitch = $final !== FALSE && str_contains($final, "if (!getenv('SHOULD_PROCEED'))");

if (!$final_has_killswitch) {
  fwrite(STDERR, sprintf('Warning: No kill switch found in the target file. Please test the embedded script manually.%s', PHP_EOL));
}

// Verification runs the embedded script, and --no-killswitch leaves it with
// nothing to stop before the real work.
$should_verify = $final_has_killswitch && !$is_killswitch_skipped && !$is_verification_skipped;

if ($should_verify && stream_isatty(STDIN)) {
  echo sprintf('Verifying embedded script (interactive input required)...%s', PHP_EOL);

  $verify_exit = 0;
  passthru('php ' . escapeshellarg($target_path), $verify_exit);

  if ($verify_exit !== 0) {
    fwrite(STDERR, sprintf('Warning: Embedded script exited with code %d.%s', $verify_exit, PHP_EOL));
  }
}
elseif ($should_verify) {
  echo sprintf('Verifying embedded script...%s', PHP_EOL);

  $descriptors = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
  $verify_proc = proc_open('php ' . escapeshellarg($target_path), $descriptors, $verify_pipes);

  if (is_resource($verify_proc)) {
    // Send minimal input to get through the flow.
    fwrite($verify_pipes[0], "\n\n\n\n");
    fclose($verify_pipes[0]);

    stream_get_contents($verify_pipes[1]);
    fclose($verify_pipes[1]);

    stream_get_contents($verify_pipes[2]);
    fclose($verify_pipes[2]);

    $verify_exit = proc_close($verify_proc);

    if ($verify_exit !== 0) {
      fwrite(STDERR, sprintf('Warning: Embedded script exited with code %d.%s', $verify_exit, PHP_EOL));
    }
  }
}

echo embed_guidance($target_path, $attributes);
