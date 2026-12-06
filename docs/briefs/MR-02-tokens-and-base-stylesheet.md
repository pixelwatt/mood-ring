---
title: "MR-02 Tokens, schemes and the base stylesheet"
label: model:opus
---

<!-- A draft. It becomes a GitHub issue once a person has read it. See README.md in this folder. -->

## Build

A build step that turns the files in `tokens/` into custom properties, the scope that every rule sits inside, each product's scheme, and the few base rules every component shares, such as the focus ring. The compiled stylesheet goes in `dist/`, with a CI check that it matches a fresh build.

## Read first

- `docs/spec.md`, section "Tokens"
- `docs/spec.md`, section "Palette"
- `docs/spec.md`, section "Schemes"
- `docs/spec.md`, section "Markup and CSS rules"
- `docs/spec.md`, section "Accessibility"
- `tokens/palette.json`
- `tokens/schemes.json`
- `tokens/primitives.json`
- `docs/reference/method/admin.scss`

## Rules this brief is responsible for

Each one gets a test.

- [ ] Every palette step, every gray and every status color is a custom property named `--moodring-…`.
- [ ] Setting `data-moodring` to a product's name on a wrapper sets the lead and support tokens inside that wrapper and nowhere else.
- [ ] The fill token is the lead family's step 600, and the token for text on a fill is white.
- [ ] No selector in the compiled stylesheet matches outside the scope.
- [ ] The focus ring is 2px, in the lead family's step 600, and set off from the control.
- [ ] No raw color, spacing or radius value appears outside `scss/tokens/`, and Stylelint passes.
- [ ] `dist/mood-ring.css` matches a fresh build, and CI fails when it does not.
- [ ] A test computes the contrast of every text and background token pair the stylesheet defines, and fails below 4.5:1.

## Settle before building

- The spec fixes the radius and the focus ring but gives no spacing scale and no type scale. Propose both in the pull request, and wait for a person to approve them before a component uses them.
- wp-admin's warning amber is 2.21:1 on white and its information blue is 2.35:1, so neither can be an icon or a border on white at 3:1. As a fill, only the red passes with white text (4.72:1), and the red fails with dark text (3.36:1). Propose how each status color is used so that text reaches 4.5:1 and icons and borders reach 3:1.

## Not in this brief

- Any component (MR-04 to MR-06).
- The CMB2 adapter (MR-07).

## Depends on

- Nothing.
