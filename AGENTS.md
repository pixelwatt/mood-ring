# Mood Ring

Mood Ring is the admin interface library shared by Method, Capstan and Backplane: one stylesheet, one set of PHP helpers that draw settings screens, metaboxes and lists, and a color scheme for each product. Each product bundles a copy, and the newest copy on a site runs for all of them.

A mistake here shows up in three products at once. Prefer the correct change to the quick one, and prefer stopping to guessing.

## What decides a question

Two sources, in this order. When they disagree, the higher one wins and you report the disagreement.

1. **The spec**, in `docs/spec.md`. It ends with a table of numbered decisions and a list of open questions.
2. **The brief**, which is the GitHub issue you were given. Drafts of the briefs are in `docs/briefs/`.

`tokens/` holds the decided values: the palette and the status colors, each product's scheme, and the fixed radius, focus ring, spacing, type sizes and control height.

## When to stop and report

- The spec and the brief do not say what should happen, and the choice would be visible on a screen or in the PHP helpers' names or arguments. Do not pick an answer and move on.
- The brief touches one of the spec's open questions.
- A change would rename or remove a helper, or one of its arguments. That is a new major version, and never part of an ordinary brief.
- The brief needs a tool this session does not have, such as Docker. Say which checks you could not run. Never report a check as passed when it did not run.

## Layout

```
docs/spec.md            snapshot of the spec (never edit)
docs/briefs/            drafts of the briefs
docs/reference/         copies of Backplane's renderers and Method's admin stylesheet, to start from (never edit)
tokens/                 the decided values, as data
scss/                   the stylesheet's source
scss/tokens/            the only place a raw color, spacing or radius value may appear
scss/adapters/cmb2/     the same components, output under CMB2's selectors
scss/adapters/list-table/  the skin for WordPress's list table, inside the wrapper `Page::list_table()` draws
scripts/                the build, and the scripts that make a release and copy one into a product
mood-ring.php           the entry file every copy carries: PHP 7.4 must read it, and its code never changes once a release has shipped
src/                    the PHP helpers                namespace MoodRing\V1\
tests/php/Unit/         tests that need no WordPress
tests/php/suite.php     the check that every test in tests/php/Unit ran and passed, which `composer suite` runs
tests/php/Loader/       what the loader's tests run: a stand-in site, and the check of the entry file below PHP 8.1
tests/mood-ring-reference/  the plugin that draws the reference screen, on the local sites only and in no release
tests/mood-ring-loader/  the products that the loader's tests put on the local sites, and in no release
tests/browser/          the local sites, the browser tests and their reference images. sites.json pins WordPress and PHP
dist/                   the compiled stylesheet, built by `npm run build` and committed (never edit by hand)
```

## Commands

| Command | What it does |
| --- | --- |
| `composer install` and `npm ci` | Install the tools |
| `composer check` | Coding standards, PHPStan at level 8, the unit tests, and the check that every one of them ran and passed |
| `composer suite` | That last check alone. It reads the log `composer test` wrote, so run that first, and run it whole |
| `npm run check` | Stylelint, then the Sass build |
| `npm run env:start` and `npm run env:stop` | Start and stop the local WordPress, at the oldest and the newest supported version. They need Docker. `-- oldest` or `-- newest` takes one of the two |
| `npm run test:browser` | The browser tests on the local sites, which must be running: every view opens in Chromium, Firefox and WebKit, and in Chromium the accessibility check and the screenshots. `-- oldest` or `-- newest` takes one site |
| `npm run test:loader` | The tests of the loader on the local sites, which must be running. It changes the active plugins, the theme and `WP_DEBUG` there, and puts them back. `-- oldest` or `-- newest` takes one site |
| `npm run test:runner` | The tests of `npm run test:browser`: it breaks a copy of the repository, on a site of its own that it starts and removes, and holds that command to failing. It needs Docker. `-- oldest` or `-- newest` takes the site |
| `node scripts/copy-release.mjs <tag> <folder>` and `node scripts/check-copy.mjs <folder>` | Copy a tagged release into a product's folder, and hold a copy to its manifest. They need git and Node 22 or newer |

Run both checks before you say a change is finished. A session that starts a local site stops it before it finishes.

## Rules

Each of these comes from `docs/spec.md`.

1. **The helpers are the promise.** Within a major version, a helper's name and arguments only grow. Class names in the markup are internal and may change.
2. **One unit.** The PHP and the stylesheet of one copy are always used together. Nothing may assume a helper from one version meets a stylesheet from another.
3. **Scope.** Styles apply only inside an element that carries Mood Ring's scope. Nothing here restyles a core screen or another plugin's.
4. **Tokens.** Every value a scheme or a later release might change is a custom property named `--moodring-…`. No raw color, spacing or radius value appears outside `scss/tokens/`.
5. **Schemes.** The lead family is the only one on buttons, links, selected controls and focus rings. Support families never mark a state. Fills are step 600 with white text.
6. **Status.** A state uses a status color with an icon or words as well. Destructive actions use the error red.
7. **One mixin per component.** It is output under Mood Ring's class and again under CMB2's selector, so the two cannot drift.
8. **Class names** are block, element and modifier with the `moodring-` prefix. A selector is the scope class, then one or two of Mood Ring's classes with at most one state among them, and a pseudo-element where one is needed: 0,4,1 at most. No element names, no IDs, no `!important`, and logical properties. The two adapters are the only places that may match other selectors: the one for CMB2, and the one for WordPress's list table, whose every selector starts at Mood Ring's wrapper for a list.
9. **No JavaScript** in version 1.
10. **Accessibility is built into the helpers.** A label is tied to its control, a description and an error are tied to it, a required field says so in words unless it is locked, and every control is at least 24 by 24 pixels with a visible focus ring. The target is WCAG 2.2 AA.
11. **PHP 8.1 and WordPress 6.6** are the floors. The entry file that every copy carries is the one exception: PHP 7.4 must be able to read it, and it does nothing below 8.1. Escape everything a helper prints.
12. **Nothing names a product** outside `tokens/schemes.json`.
13. **Beside wp-admin.** Wherever wp-admin styles a state of a control, Mood Ring's rule for that state sets the property itself, not only a token. A control carries Mood Ring's own classes and none of wp-admin's styling classes. The list table adapter is the exception: there a control that WordPress prints keeps WordPress's classes and is drawn from Mood Ring's mixins.
14. **Words.** Words a product hands a helper may be long, blank or wrong. A part that shows them breaks a word that is longer than its whole line, and a status table's label, a status word and a tab keep theirs whole. Blank words count as none, and what is empty is not drawn. `Markup::blank()` is the one test of blankness: white space as Unicode defines it, and a NUL. What a product writes in its code throws when it is wrong, and words that may come from data never throw.
15. **Small screens.** Every part reflows at 320 pixels wide. The stylesheet holds one condition, `@media screen and (max-width: 782px)`, and the tests read what must hold on both sides of it. A brief that needs another condition says which.

## How work is done

- One brief is one issue, one branch (`brief/<issue number>-<short-name>`) and one pull request.
- **A new CI job goes in the `needs` list of the `CI passed` job.** The branch ruleset requires only that one check, so a job that is not in the list can fail without blocking a merge.
- **A pull request's description is true at its head commit.** The session that pushes last brings its checks, and what it says is tested, up to date. It does so whether CI is green or red, and when it is red it says what fails and why.
- Each issue carries a label that says which model does it: `model:fable`, `model:opus` or `model:sonnet`.

| Tier | Work |
| --- | --- |
| Fable | The loader, anything that changes what a released helper promises, and every review |
| Opus | Components, renderers, styles, and the tests for code Fable wrote |
| Sonnet | Mechanical work with an exact description |

- **Tests are written by a different session from the code**, from the brief and the spec, without reading the implementation first. In a later round the test writer works from the review and the builder's account of the change, and still reads the changed code only after its tests are written. A request for a later round asks for no more than that.
- **Every pull request is reviewed by the `reviewer` agent** before a person looks at it.
- **`dist/` is built, never written.** It is committed, because a product copies a tagged release and must not need a Sass build. After any change under `scss/` or `tokens/`, run `npm run build` and commit the result with the change. After a rebase or a merge, build again. When `dist/` conflicts, rebuild it: never merge that file by hand.
- Never push to `main`, never force-push, never tag and never publish a release.

## Finished means

- The behaviour in the brief exists, and each rule the brief lists has a test. A rule that takes a browser to show is named in the pull request and carried to the browser tests (MR-08).
- `composer check` and `npm run check` pass, and you ran them.
- `git status` is clean after `npm run check`, so the committed `dist/` is the one a fresh build makes.
- No file under `docs/spec.md`, `docs/reference/` or `tokens/` changed, unless the brief says so.
- The pull request says what was built, what was not, which checks ran and which could not, and every choice you made that the spec did not make. It also says how to use what changed: the helpers, commands and arguments, so that the test writer can work from it without reading the code. It says what changed in words, and quotes none of the changed code.

## When something goes wrong

When a review, a later test, CI or a person finds a defect that got past the session that wrote it, add a line to `docs/misses.md` with its cause. When the pull request is still open, the line goes in that pull request. The causes are counted, and the commonest ones change this file.
