# How this repository works

| Path | What it is |
| --- | --- |
| [`spec.md`](spec.md) | A snapshot of the Mood Ring spec. The living document is the original. |
| [`briefs/`](briefs/README.md) | The work, in order, with a draft of each brief |
| [`reference/`](reference/) | Copies of code this library starts from |
| [`by-hand.md`](by-hand.md) | What a person checks, because no machine here can |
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
| Tagged releases, and the script a product uses to take a pinned copy | MR-09 |

## The reference screen and the browser tests

`tests/mood-ring-reference/` is a plugin that shows every component in every scheme, drawn through the helpers alone. It is on the local sites only and in no release. Two components are not on it yet: the repeatable group, which arrives with MR-07 (#7), and the four buttons outside a list table, which wait for a helper that draws them (#57).

### The local sites

There are two, `oldest` and `newest`. [`tests/browser/sites.json`](../tests/browser/sites.json) pins the WordPress release, the PHP version and the port of each. The commands and the CI job read it, and no version is written anywhere else.

| Command | What it does |
| --- | --- |
| `npm run env:start` | Starts both sites, and prints each one's address and sign-in |
| `npm run env:stop` | Stops both. What is on them is kept |
| `npm run env:run -- newest cli wp option list` | Runs a command in a site's container, through `wp-env run` |
| `npm run env:destroy` | Removes both, with their databases |
| `npm run test:browser` | Runs the browser tests on both, one after the other |
| `npm run test:loader` | Runs the tests of the loader on both, one after the other |
| `npm run test:runner -- newest` | Breaks a copy of the repository on purpose, and holds `test:browser` to failing for each break and for nothing else |

- **One site.** Each command takes `oldest` or `newest` after `--`, as in `npm run env:start -- newest`. With neither it takes both. What follows the names goes on to `wp-env` or to `playwright test`, as in `npm run test:browser -- newest --project=firefox`.
- **Ports.** The sites have ports of their own, beside Capstan's, which has wp-env's default. For a second worktree at the same time, set `WP_ENV_PORT` for `env:start` and for `test:browser`, and name one site: `WP_ENV_PORT=8910 npm run test:browser -- newest`.
- **A new version.** Change the number in `sites.json`, run `npm run env:start -- newest --update`, then accept the screenshots that change. The tests refuse a site that does not run what `sites.json` pins.

### The tests

The tests run on this machine, and the browsers run in Playwright's Linux image, here and in CI, so that both draw with the same fonts. Each engine opens every view without an error. The accessibility check and the screenshots run in Chromium. Results are in `tests/browser/results/`, which git ignores: `results/<site>/report/index.html` is the report.

`components.spec.mjs` holds the screen to the spec's Components table. A component that is not on the screen yet is named there with its issue, and its test fails when it arrives, so that whoever adds it moves the row.

`npm run test:runner` tests the tests. It copies the repository to a folder of its own, adds views that fail, changes one pixel of a reference image, lists a failure that is not there, pins other versions, and reads what the commands do. It starts a site of its own on a free port and removes it, so the sites above may run or not. It takes one site, `newest` when none is named, and about three minutes.

### The loader on WordPress

`npm run test:loader` holds the loader on the running sites: which copy runs, on which hook, on the requests that activate and uninstall a plugin, and what each report shows. It needs no browser. It takes `oldest` or `newest`, and `WP_ENV_PORT` as the other commands do, and it refuses a site that runs another checkout's Mood Ring.

- **It changes the site while it runs:** the active plugins and theme, `WP_DEBUG` and `WP_DEBUG_DISPLAY`. Run nothing else on that site meanwhile. At its end it puts back the reference plugin, the default theme and both constants. After a run that was cut short, run it again, and it does the same.
- **The fixture products** are in `tests/mood-ring-loader/`, and in no release. The command copies them into the site and gives each a copy of this repository's Mood Ring with a version of its own. A folder whose name is not valid UTF-8 is made in the container, under `/tmp`, because macOS refuses the name.
- **`probe.php`** is a must-use plugin for the run. It says at the end of each response what it saw, and it answers WordPress's requests to other sites, which the local sites block.
- **`headers.json`** lists Version headers and what WordPress reads from each. `StandInsTest` holds the unit tests' stand-in to the same list.

### Adding a view

1. Add the view to `tests/mood-ring-reference/views.json`: its id, a `title`, and `schemes`. `all` draws it once for each scheme in `tokens/schemes.json` and once with no scheme. `none` draws it once, with no scheme.
2. Write `tests/mood-ring-reference/views/<id>.php`. It returns a function that prints the view through the helpers, and is given the screen's address.
3. Run `npm run test:browser -- --update-snapshots=missing` to make its reference images, look at them, and commit them.

Each view is a screen of its own in the admin menu, so no other view's screenshot changes. The tests take it up from `views.json`.

### Accepting a screenshot

The reference images are in `tests/browser/screenshots/<site>/`, one for each view at 1200 and at 320 pixels wide. They are the last release's until a pull request replaces one, and what changed since a release is that folder's history since its tag. No pixel may differ.

1. When an image differs, look at the three in the report: what was drawn, the reference, and the difference. In CI they are in the job's artifact, `browser-tests-oldest` or `browser-tests-newest`.
2. When the change is meant, run `npm run test:browser -- --update-snapshots`, look at each image that git shows as changed, and commit them.
3. List each changed image and why in the pull request's description. A person accepts them by merging it.

### Listing a known failure

The accessibility check is axe-core, with its rules for WCAG 2.0, 2.1 and 2.2 at levels A and AA, on what is inside Mood Ring's scope. A failure in a component that a pull request does not fix gets an issue and a line in `tests/browser/known-failures.json`:

```json
{ "rule": "color-contrast", "element": ".example > a", "view": "components-none", "issue": 50 }
```

- `rule` and `element` are as the failing test prints them, and `view` is the id of a screen: the view's id and the scheme's name, or `none`.
- Add `"site": "newest"` or `"width": 320` when the failure is on one site or at one width only. Without them the line stands for both.
- The run fails on a failure that is not in the file, and on a line that no longer fails, so a line goes when its issue is fixed.
- axe-core cannot decide everything. What it leaves to a person is attached to each test in the report, as `undecided.json`, and fails nothing.

## Checks in CI

| Job | What it runs |
| --- | --- |
| Styles | On the newest Node 22, the newest Node 24 and Node 24.11.1: `npm run check`: Stylelint, then the Sass build, which `scripts/build.mjs` runs on the token files. Then it fails if `dist/` differs from what that build made. Then `composer test`, with the tests that need Node required, and `composer suite` |
| Coding standards and static analysis | `composer lint` and `composer analyse` on PHP 8.1 |
| Entry file | On PHP 7.4 and 8.0, the versions below the 8.1 floor: `php -l mood-ring.php`, the one file a site below PHP 8.1 reads, and `php tests/php/Loader/old-php.php`, which fails if that file does anything there. That check runs twice, without `WP_SANDBOX_SCRAPING` and, with the argument `sandbox`, with it |
| Unit tests | `composer test` and then `composer suite`, on every PHP version from 8.1 to 8.6. The second reads the log the first wrote, and fails when a test file, a test method or a data set in `tests/php/Unit` did not run, when nothing did, or when a test failed or raised an error, so that a `test` script that swallows the exit code does not pass. A job that runs `composer test` runs `composer suite` after it |
| Release scripts | On the newest Node 22 and the newest Node 24: builds the zip a release of the commit would carry, in a scratch repository, and holds the copy and the unzipped zip to their manifest |
| Browser tests | One job for each site of `tests/browser/sites.json`: `npm run env:start` and `npm run test:browser` on it. When it fails, it keeps the report, with every image it drew that differs, for 14 days |
| Loader | One job for each site: `npm run env:start` and `npm run test:loader` on it |
| Browser test runner | One job for each site: `npm run test:runner` on it, which shows that the job above fails when it should |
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
