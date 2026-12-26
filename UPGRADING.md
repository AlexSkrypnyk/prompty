# Upgrade from 1.x to 2.x

Follow this guide to move a PHP script from Prompty 1.x to 2.x. The public methods, their named arguments and the configuration keys stay the same, so most scripts only need the new files.

Prompty 1.x gets security fixes until 28 February 2027, and no new features.

## Check what affects your script

Find how your script gets Prompty, then make the change:

| Your script | What to change |
|-------------|----------------|
| Embeds Prompty with `embed.php` | [Embed the new version](#upgrade-an-embedded-script) |
| Requires a downloaded `Prompty.php` | Replace the file with `Prompty.php` from the [latest release](https://github.com/AlexSkrypnyk/prompty/releases/latest) |
| Uses Composer's autoloader | Run `composer require 'alexskrypnyk/prompty:^2'` |
| Requires `vendor/alexskrypnyk/prompty/Prompty.php` | Load `vendor/autoload.php` in its place, because the package has no `Prompty.php` in 2.x |
| Downloads `Prompty.php` from the `main` branch | Download it from a [release](https://github.com/AlexSkrypnyk/prompty/releases), because the repository has no copy in 2.x |

The Composer package also leaves out `starter.php` and `playground/`. Download `starter.php` from a release, and find the playground scripts [on GitHub](https://github.com/AlexSkrypnyk/prompty/tree/main/playground).

## Upgrade an embedded script

A script embedded with 1.x keeps every feature when you embed 2.x into it. To upgrade the script:

1. Replace `embed.php` and `Prompty.php` with the files from the [latest release](https://github.com/AlexSkrypnyk/prompty/releases/latest).
2. Embed the new version:

   ```bash
   php embed.php my-script.php
   ```

3. If a CI job checks your embedded script against a release, replace the job with the one that `embed.php` prints. The check in 2.x also needs `Prompty.php`, which the 1.x job doesn't download.
4. Confirm that the embedded code matches its marker:

   ```bash
   php embed.php --check my-script.php
   ```

Optional: to make the script smaller, embed only the [modules](README.md#modules) it calls.

## Check nested flows with a custom indent

In 2.x, the `indent` that you set with `spacing` applies to every level of a flow. In 1.x, it moved the top level only. If your script sets `indent` to anything other than 2 spaces, its nested steps move, so update any test that compares their output.
