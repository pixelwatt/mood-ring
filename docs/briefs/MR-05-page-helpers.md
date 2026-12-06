---
title: "MR-05 Page helpers: header, tabs, sections, notices, badges and the status table"
label: model:opus
---

<!-- A draft. It becomes a GitHub issue once a person has read it. See README.md in this folder. -->

## Build

The PHP helpers and mixins for the parts of a screen that are not fields: the page header, tabs, a section with a header band, notices, status badges and the status table.

## Read first

- `docs/spec.md`, section "Components"
- `docs/spec.md`, section "PHP helpers"
- `docs/spec.md`, section "Schemes"
- `docs/spec.md`, section "Accessibility"
- `docs/reference/method/admin.scss`
- `docs/reference/backplane/SettingsPage.php`
- `docs/reference/backplane/Diagnostics.php`
- `docs/reference/backplane/admin.css`

## Rules this brief is responsible for

Each one gets a test.

- [ ] The header takes its logo and version from the product that calls it. The helper names no product.
- [ ] Tabs are links.
- [ ] The current tab is marked for assistive technology as well as by its look. *(Added in drafting. Not in the spec.)*
- [ ] A header band is a step-600 fill with white text.
- [ ] A notice or a badge uses one of the four status colors, with an icon or words as well.
- [ ] The status table marks each row with one of four levels, as Backplane's does: good, information, warning and error. Each level has an icon and is named in words.
- [ ] Panels have a 3px corner radius.
- [ ] Everything a helper prints is escaped.

## Settle before building

- The spec's open question on Method's logo and background image. Give the header a place for a logo the product supplies, and stop if Method needs more than that.

## Not in this brief

- The list table skin and wizard steps (MR-06).

## Depends on

- MR-01
- MR-02
