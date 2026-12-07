---
title: "MR-04 Styles for fields, controls and buttons"
label: model:opus
---

<!-- A draft. It becomes a GitHub issue once a person has read it. See README.md in this folder. -->

## Build

One Sass mixin for each of the field row, every control, the choice pills, the toggle and the four buttons, output under Mood Ring's own classes.

## Read first

- `docs/spec.md`, section "Components"
- `docs/spec.md`, section "Schemes"
- `docs/spec.md`, section "Tokens"
- `docs/spec.md`, section "Markup and CSS rules"
- `docs/spec.md`, section "Accessibility"
- `docs/reference/method/admin.scss`

## Rules this brief is responsible for

Each one gets a test.

- [ ] Each component is one mixin, so that MR-07 can output the same mixin under CMB2's selectors.
- [ ] Controls have a 2px corner radius, and nothing is pill-shaped.
- [ ] Only the lead family appears on a control. A support family never does.
- [ ] The destructive button uses the error red.
- [ ] Controls and buttons are 40 pixels tall, and nothing a person can press is smaller than 24 by 24 pixels.
- [ ] Every focusable element shows the focus ring.
- [ ] Field rows stack at 320 pixels wide, and nothing has a fixed height.
- [ ] Borders stay visible in forced-colors mode, and nothing needs motion to be used.

## Not in this brief

- Page-level components (MR-05, MR-06).

## Depends on

- MR-02
- MR-03
