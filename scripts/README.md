# Maintainer scripts

These scripts build, check and record Prompty. They're for people who change the library, and releases don't include them. Run them from the root of the repository.

| Script              | What it does                                                                      | Run by                                      |
|---------------------|-----------------------------------------------------------------------------------|---------------------------------------------|
| `build.php`         | Assembles `src/` into `Prompty.php`, then runs `build-release.php`.               | `composer build`, CI and the release        |
| `build-release.php` | Builds the files of a release and `SHA256SUMS` in `build/`.                       | `build.php`                                 |
| `check-embed.php`   | Compares what a demo prints before and after embedding.                           | `composer lint`, CI and the release         |
| `check-release.php` | Checks that a directory holds every file of a release and that the files embed.   | CI and the release                          |
| `test-builds.php`   | Runs the unit tests against each edition and each module.                         | `composer test-builds` and CI               |
| `update-assets.php` | Records the playground scripts into the SVGs in `assets/`.                        | You, after a change to rendering            |

The docblock at the top of each script lists its arguments and environment variables.

The directories hold the files that the scripts load or write:

- `lib/`: code that several scripts load. `script.php` runs a script and prints its messages, `embed-library.php` loads the functions of `embed.php` and `release.php` lists the files of a release.
- `recorder/`: the parts of `update-assets.php`. `sessions/` holds the `expect` script that answers each demo, `cast.php` evens out the timing of a recording and `svg-term-render.js` renders it.
- `assets/`: the recorded SVGs, which the project's `README.md` and the pages in `docs/` show.
