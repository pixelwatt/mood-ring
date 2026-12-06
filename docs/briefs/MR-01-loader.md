---
title: "MR-01 Loader: the newest copy wins"
label: model:fable
---

<!-- A draft. It becomes a GitHub issue once a person has read it. See README.md in this folder. -->

## Build

The code that lets several bundled copies share one site. Each copy announces its version, its folder and its address. Once plugins and the theme have loaded, the copy with the highest version loads its PHP and registers one stylesheet handle. It also adds the two calls a product makes: one to announce its copy, and one to mark a screen as its own and name its scheme.

## Read first

- `docs/spec.md`, section "How it loads"
- `docs/spec.md`, section "Distribution"
- `docs/spec.md`, section "Decisions"
- `docs/spec.md`, section "Open questions"

## Rules this brief is responsible for

Each one gets a test.

- [ ] With two copies of different versions on one site, the newer copy's PHP runs and the older copy's never does.
- [ ] The result is the same whichever copy loads first, and whether each copy sits in a plugin or in the theme.
- [ ] The stylesheet is enqueued once, under one handle, and only on screens a product has marked as its own.
- [ ] Every copy carries the announcing code, and nothing is defined twice.
- [ ] A second major version could run beside this one, because the PHP namespace and the style handle both carry the major version.
- [ ] The namespace is `MoodRing\V1` and the style handle is `mood-ring-1`. *(Added in drafting. Not in the spec.)*
- [ ] Nothing in the loader names a product.

## Settle before building

- The spec's open question on the hook: the copy must not be chosen before the theme has loaded. Test it with one copy in a theme.
- Decision 12 puts the PHP version check in Method. Putting it in the entry file that every copy carries would protect every product: the file would parse on PHP 7.4 and do nothing more below 8.1. Say which you propose in the pull request before building it.

## Not in this brief

- Any component or helper that draws something.
- Tokens and the stylesheet's contents (MR-02).
- The script a product uses to take a copy (MR-09).

## Depends on

- Nothing.
