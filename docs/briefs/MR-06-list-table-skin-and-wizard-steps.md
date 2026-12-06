---
title: "MR-06 List table skin and wizard steps"
label: model:opus
---

<!-- A draft. It becomes a GitHub issue once a person has read it. See README.md in this folder. -->

## Build

A skin for WordPress's list tables inside the scope, the badge and row-action helpers that lists use, and the wizard steps component.

## Read first

- `docs/spec.md`, section "Components"
- `docs/spec.md`, section "PHP helpers"
- `docs/spec.md`, section "Accessibility"
- `docs/spec.md`, section "Markup and CSS rules"

## Rules this brief is responsible for

Each one gets a test.

- [ ] The skin applies only to a list table inside the scope. Core's own lists are untouched.
- [ ] Mood Ring does not replace the list table class. A product still extends WordPress's.
- [ ] Row actions can be reached and seen with the keyboard alone. *(Added in drafting. Not in the spec.)*
- [ ] The wizard marks the current step for assistive technology, and says in words which steps are done. *(Added in drafting. Not in the spec.)*
- [ ] No JavaScript is added.

## Not in this brief

- Any list of Capstan's own. Those are in Capstan's briefs.

## Depends on

- MR-05
