# Methods

Use this page to look up the static methods of `Prompty` that read results, print text and describe the build. These methods have pages of their own:

- `text()`, `textarea()`, `password()`, `number()`, `select()`, `multiselect()`, `suggest()`, `path()`, `confirm()` and `pause()`: [Widgets](widgets.md)
- `note()`, `task()` and `progress()`: [Output](output.md)
- `flow()`: [Flows](flows.md)
- `configure()`: [Configuration](configuration.md)

The following table lists the other methods:

| Method                       | Returns  | Description                                                     |
|------------------------------|----------|-----------------------------------------------------------------|
| `Prompty::results()`         | `array`  | The answers collected by the last flow.                         |
| `Prompty::config()`          | `array`  | The resolved configuration, including detected values.          |
| `Prompty::version()`         | `string` | The release version, or `development` when running from source. |
| `Prompty::has($module)`      | `bool`   | Whether this build holds a [module](embedding.md#modules). False for an unknown name. |
| `Prompty::isDrawn($e)`       | `bool`   | Whether Prompty already showed the failure on screen before it threw the exception. |
| `Prompty::intro($message)`   | `void`   | Prints an intro banner outside `flow()`.                        |
| `Prompty::outro($message)`   | `void`   | Prints an outro banner outside `flow()`.                        |
| `Prompty::output($lines)`    | `int`    | Prints each string of the array on its own line. Returns the number of terminal rows. |
| `Prompty::style($text, ...)` | `string` | Styles each line of the text with the named colors.             |
| `Prompty::strip($text)`      | `string` | Removes ANSI escape sequences from the text.                    |
| `Prompty::width($text)`      | `int`    | Display width of the widest line of the text.                   |
| `Prompty::terminalWidth()`   | `int`    | The terminal width Prompty wraps its lines to.                  |
| `Prompty::table($rows)`      | `void`   | Prints a [table](output.md#tables-and-boxes), with optional `headers`.   |
| `Prompty::box($content)`     | `void`   | Prints a [box](output.md#tables-and-boxes), with an optional `title`.    |

The following example reads the answers 2 ways and prints a banner:

```php
// run() returns the collected answers.
$results = Prompty::flow()
  // ...
  ->run();

// Or read them later.
$results = Prompty::results();

// Print a banner yourself, such as from an outro callable that draws its
// own output.
Prompty::outro('Order sent to the kitchen!');
```
