# Install Prompty

Prompty is a single PHP file with no dependencies. It requires PHP 8.3 or later. Use this page to pick a file to download or to install the Composer package. To move a script from 1.x, follow [Upgrade from 1.x to 2.x](../UPGRADING.md).

After you install Prompty, ask your first question with the [quick start](../README.md#quick-start).

## Download from releases

Each release has 3 editions of that file. Pick the smallest one that has everything your script calls, and download its file from the [latest release](https://github.com/AlexSkrypnyk/prompty/releases/latest) assets:

| Edition  | File to download     | What it contains                                                                        |
|----------|----------------------|-----------------------------------------------------------------------------------------|
| `full`   | `Prompty.php`        | Every widget, output and flow                                                           |
| `slim`   | `Prompty.slim.php`   | Notes, flows and the `text`, `select`, `multiselect` and `confirm` widgets              |
| `output` | `Prompty.output.php` | Tasks, tables, boxes and notes, for a script that asks nothing                          |

Every edition accepts the [configuration](configuration.md) options and has the [text methods](methods.md). [Modules](embedding.md#modules) lists exactly what each edition holds. The files are built for each release, so the repository doesn't have a copy.

The same release has 3 more files:

- `embed.php` writes the class into your script. See [Embed Prompty in a script](embedding.md).
- `starter.php` is a template for a new script. See [Starter script](embedding.md#starter-script).
- `PromptyTestTrait.php` drives the widgets in tests. See [Test a script](testing.md).

### Minified and compact copies

Each edition also comes in 2 smaller copies that run the same way:

| Edition  | Minified                | Compact                     |
|----------|-------------------------|-----------------------------|
| `full`   | `Prompty.min.php`       | `Prompty.compact.php`       |
| `slim`   | `Prompty.slim.min.php`  | `Prompty.slim.compact.php`  |
| `output` | `Prompty.output.min.php` | `Prompty.output.compact.php` |

A minified copy has each class on 1 line. It has no blank lines, and no comments except the bundle line and the license header. A compact copy is a minified copy that also has no optional whitespace and has shorter internal names. Both copies keep the [Unicode symbols](display.md#unicode-ascii-and-ansi-colors), so save them as UTF-8.

### Bundle line

Every edition, copy and payload file has a `// Bundle:` line near the top. The line names the version, the edition, the modules and the command that builds the file again:

```text
// Bundle: Prompty 2.0.0, slim edition, min. Modules: base,input,text,select,multiselect,confirm,flow. Rebuild: php embed.php --edition=slim --stdout Prompty.slim.min.php
```

To run a command that starts with `php embed.php`, put `embed.php` and `Prompty.php` of the release that the line names in 1 directory. To build a payload file, replace `--stdout` with `--payload` and the filename with the name of the payload, such as `Prompty.slim.min.payload`. To run a command that starts with `php scripts/build.php`, check out the tag of the version in a clone of the repository. The command writes to the `.artifacts/build/` directory.

### Payload files

To check what an embedded script carries, compare it with the payload files. Each one holds the exact code that `embed.php` writes into a script for 1 edition, minified or compact:

| Edition  | Minified                     | Compact                          |
|----------|------------------------------|----------------------------------|
| `full`   | `Prompty.min.payload`        | `Prompty.compact.payload`        |
| `slim`   | `Prompty.slim.min.payload`   | `Prompty.slim.compact.payload`   |
| `output` | `Prompty.output.min.payload` | `Prompty.output.compact.payload` |

[Verify an embedded script](verifying.md) shows how to check a script against a release.

## Verify a download

Every release ships a `SHA256SUMS` file signed with the maintainer's GPG key. GitHub also signs a build attestation for every PHP file and payload, which ties the file to the workflow run that built it. To check a download with GPG or the GitHub CLI, follow [Verifying a release](../SECURITY.md#verifying-a-release) in `SECURITY.md`, which also lists the key's fingerprint.

## Composer

To install the package, run the following command in your project's root:

```bash
composer require alexskrypnyk/prompty
```

The package holds the library's classes and `PromptyTestTrait`, and Composer autoloads them. To embed Prompty in a script, download `Prompty.php` and `embed.php` from a [release](#download-from-releases).
