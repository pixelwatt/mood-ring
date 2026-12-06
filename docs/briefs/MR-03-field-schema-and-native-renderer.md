---
title: "MR-03 Field schema and the native renderer"
label: model:opus
---

<!-- A draft. It becomes a GitHub issue once a person has read it. See README.md in this folder. -->

## Build

The field schema a product writes once, the `Renderer` interface, and the native renderer, which draws a field row for each field type and reads a submission back into clean values. It starts from Backplane's three renderer files in `docs/reference/backplane/`.

## Read first

- `docs/spec.md`, section "PHP helpers"
- `docs/spec.md`, section "Components"
- `docs/spec.md`, section "Accessibility"
- `docs/spec.md`, section "Markup and CSS rules"
- `docs/reference/backplane/Renderer.php`
- `docs/reference/backplane/NativeRenderer.php`
- `docs/reference/backplane/OptionSet.php`

## Rules this brief is responsible for

Each one gets a test.

- [ ] Toggle, text, textarea, number, select, multiselect, checkbox, radio and choice pills all draw from one schema.
- [ ] Every control has a label tied to it.
- [ ] A description and an error are each tied to their control, and an error is in words.
- [ ] A required field says so in words, not only with a mark.
- [ ] A value inherited from elsewhere is shown as inherited, in words.
- [ ] A selected choice pill carries a check mark as well as the lead color.
- [ ] Everything the renderer prints is escaped.
- [ ] Reading a submission returns only the fields in the schema, each cleaned for its type. Keys the schema does not name are dropped.
- [ ] The renderer stores nothing. Saving belongs to the product.

## Settle before building

- The spec's open question on translating the library's own strings, such as "Required". Until it is decided, send every such string through one function, so that the decision changes one place.

## Not in this brief

- Styles (MR-04).
- The CMB2 renderer (MR-07).
- Repeatable groups, which version 1 draws only through CMB2.

## Depends on

- MR-01
