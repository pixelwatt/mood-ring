# How this repository works

| Path | What it is |
| --- | --- |
| [`spec.md`](spec.md) | A snapshot of the Mood Ring spec. The living document is the original. |
| [`briefs/`](briefs/README.md) | The work, in order, with a draft of each brief |
| [`reference/`](reference/) | Copies of code this library starts from |
| [`misses.md`](misses.md) | The log of defects that got past the session that wrote them |
| `../tokens/` | The decided values: palette, schemes, radius and focus ring |
| `../AGENTS.md` | The rules every change follows |

## The spec

When the spec changes, export it as Markdown, replace `spec.md` as a whole, and keep the note at its top with the new revision and date. Never edit the snapshot to match the code.

## Reference copies

`reference/backplane/` holds eight Backplane files as they stood at Backplane 0.1.0: the three renderers, the option set and settings classes they work with, the two screens that use them, and the admin stylesheet. `reference/method/` holds Method's admin stylesheet at 2.0.0-beta31, which shows the direction of the look. Both are here so that a session with only this repository can read them. They are not linted, not shipped and never edited.

## Tokens

`tokens/palette.json` holds the nine families, wp-admin's grays and the four status colors. `tokens/schemes.json` says which family leads in each product. `tokens/primitives.json` holds the radius, the focus ring, the spacing and type scales and the control height. `tests/php/Unit/PaletteTest.php` holds the palette to the spec's rules: dark text passes on steps 50 to 500, white text passes on 600 to 950, each status color passes on white, and Method's three source colors are unchanged. A value here changes only with a decision in the spec.

## From brief to merge

1. **Build.** A session takes the brief and builds it on its own branch, as `core-builder` (Fable) or `builder` (Opus).
2. **Test.** A different session writes the tests, as `test-writer`, from the brief and the spec.
3. **Review.** A session reviews the pull request as `reviewer` (Fable). It changes nothing.
4. **Merge.** A person reads the pull request and the review, and merges.

## What the scaffold does not have yet

| Missing | Arrives with |
| --- | --- |
| A local WordPress, the reference screen and browser tests | MR-08 |
| Tagged releases, and the script a product uses to take a pinned copy | MR-09 |

## Checks in CI

| Job | What it runs |
| --- | --- |
| Styles | On the newest Node 22, the newest Node 24 and Node 24.11.1: `npm run check`: Stylelint, then the Sass build, which `scripts/build.mjs` runs on the token files. Then it fails if `dist/` differs from what that build made. Then `composer test`, with the tests that need Node required, and `composer suite` |
| Coding standards and static analysis | `composer lint` and `composer analyse` on PHP 8.1 |
| Entry file | On PHP 7.4 and 8.0, the versions below the 8.1 floor: `php -l mood-ring.php`, the one file a site below PHP 8.1 reads, and `php tests/php/Loader/old-php.php`, which fails if that file does anything there. That check runs twice, without `WP_SANDBOX_SCRAPING` and, with the argument `sandbox`, with it |
| Unit tests | `composer test` and then `composer suite`, on every PHP version from 8.1 to 8.6. The second reads the log the first wrote, and fails when a test file, a test method or a data set in `tests/php/Unit` did not run, when nothing did, or when a test failed or raised an error, so that a `test` script that swallows the exit code does not pass. A job that runs `composer test` runs `composer suite` after it |
| Release scripts | On the newest Node 22 and the newest Node 24: builds the zip a release of the commit would carry, in a scratch repository, and holds the copy and the unzipped zip to their manifest |
| CI passed | Passes only when every job above succeeded. A new job must be added to its `needs` list |

## Branch rules

Set one ruleset on the default branch, in the repository's settings under Rules. A ruleset, not a classic branch protection rule: a classic rule leaves admins unrestricted by default.

- Bypass list: empty, so that the rules bind the maintainer and any session that uses the maintainer's credentials.
- Restrict deletions, and block force pushes.
- Require a pull request before merging, with no required approvals. GitHub does not let an author approve their own pull request, and the sessions open pull requests under the maintainer's account. Raise it to one approval when another account opens them. `CODEOWNERS` still requests the review.
- Require one status check: `CI passed`. That job passes only when every other job succeeded, so the ruleset never has to list job names.

With the ruleset active, nobody pushes to `main` directly. Use a branch and a pull request, or switch the ruleset to Disabled for the push and back again.

## Not checked when the scaffold was made

The workspace that made it could not reach Packagist and had no Docker, so `composer install` and PHPUnit had never run. Both first ran on a developer's machine on 6 December 2026, where `composer check` and `npm run check` passed, and `composer.lock` is committed. The CI workflow's first result is not recorded here.
