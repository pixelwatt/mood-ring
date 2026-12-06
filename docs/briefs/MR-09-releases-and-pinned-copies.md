---
title: "MR-09 Releases, and how a product takes a pinned copy"
label: model:opus
---

<!-- A draft. It becomes a GitHub issue once a person has read it. See README.md in this folder. -->

## Build

A release made from a tag, and the script a product runs to copy a tagged release into itself, record the version and write a manifest of file hashes, as Capstan does with its contract.

## Read first

- `docs/spec.md`, section "Distribution"
- `docs/spec.md`, section "How it loads"

## Rules this brief is responsible for

Each one gets a test.

- [ ] A release holds the PHP, the compiled stylesheet, the Sass source and the token files, and nothing else.
- [ ] The version is stated in one place, and the loader reads it from there.
- [ ] The script refuses a checkout that is not a clean copy of the tag it was asked for.
- [ ] A product's copy carries its version and a manifest, and a check fails when a file in the copy differs from the manifest.
- [ ] No product loads Mood Ring through Composer at run time.

## Not in this brief

- Changing any product. Capstan takes its first copy in CAP-13.

## Depends on

- MR-01
- MR-02
