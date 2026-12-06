---
title: "MR-07 CMB2 renderer and adapter"
label: model:opus
---

<!-- A draft. It becomes a GitHub issue once a person has read it. See README.md in this folder. -->

## Build

The CMB2 renderer, which registers the same field schema with CMB2, and the adapter stylesheet, which outputs each component's mixin under CMB2's selectors, repeatable groups included. This is release 0.2.0.

## Read first

- `docs/spec.md`, section "CMB2"
- `docs/spec.md`, section "PHP helpers"
- `docs/spec.md`, section "Markup and CSS rules"
- `docs/spec.md`, section "Testing"
- `docs/reference/backplane/Cmb2Renderer.php`
- `docs/reference/method/admin.scss`

## Rules this brief is responsible for

Each one gets a test.

- [ ] One schema draws the same label, description, error and value through the native renderer and through CMB2.
- [ ] CMB2's own stylesheet stays loaded.
- [ ] Mood Ring's styles reach only boxes and pages that carry its scope class. Another plugin's CMB2 box on the same screen keeps its normal look.
- [ ] A product adds the scope through CMB2's own class setting.
- [ ] The adapter is the only stylesheet that may match selectors longer than one class.
- [ ] The adapter's tests run on each supported CMB2 version.

## Settle before building

- The spec's open question on which CMB2 versions are supported. Ask before building.

## Not in this brief

- Changing Method or HELM. Each adopts the adapter in its own repository.

## Depends on

- MR-03
- MR-04
