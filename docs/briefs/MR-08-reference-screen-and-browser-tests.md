---
title: "MR-08 Reference screen and browser tests"
label: model:opus
---

<!-- A draft. It becomes a GitHub issue once a person has read it. See README.md in this folder. -->

## Build

A small plugin inside this repository, never shipped, that shows every component in every scheme on one admin screen. With it come a local WordPress, browser tests that check the screen for accessibility failures, and screenshot comparisons between releases.

## Read first

- `docs/spec.md`, section "Testing"
- `docs/spec.md`, section "Accessibility"
- `docs/spec.md`, section "Components"
- `docs/spec.md`, section "Schemes"

## Rules this brief is responsible for

Each one gets a test.

- [ ] Every component in the Components table appears on the screen, in each of the three schemes.
- [ ] An automated accessibility check finds no WCAG 2.2 AA failure in any scheme.
- [ ] Screenshots are compared with the last release's, and a difference fails the run until a person accepts it.
- [ ] The browser tests run on the oldest and the newest supported WordPress.
- [ ] The reference plugin is left out of every release.

## Not in this brief

- CMB2 screens, which join the reference screen in MR-07.

## Depends on

- MR-04
- MR-05
- MR-06
