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
| The compiled stylesheet in `dist/`, and the check that it is up to date | MR-02 |
| A local WordPress, the reference screen and browser tests | MR-08 |
| Tagged releases, and the script a product uses to take a pinned copy | MR-09 |

## Not checked when the scaffold was made

The workspace that made it could not reach Packagist and had no Docker. These ran: Stylelint and the Sass build, PHP syntax, the coding standard, PHPStan at level 8, and the palette test through a stand-in for PHPUnit. `composer install`, PHPUnit itself and the CI workflow have not run. There is no `composer.lock` yet: run `composer install` once and commit it.
