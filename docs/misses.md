# Misses

A miss is a defect that got past the session that wrote it: found by the review, by a test written later, by CI, or by a person. Add one line for each, with its cause. When one cause shows up three times, change `AGENTS.md`, an agent definition or a check so that it cannot happen the same way again, and note the change here.

Causes:

- **spec gap**: the spec did not say, and the session chose instead of stopping
- **spec misread**: the spec said, and the code does something else
- **broken promise**: a helper's name or arguments changed within a major version
- **leak**: a style applied outside Mood Ring's scope
- **accessibility**: a control without a label, a focus ring, enough contrast or a large enough target
- **untested rule**: a rule in the brief had no test
- **test fitted to code**: the test asserts what the code does, not what the spec says
- **scope**: the change did more than the brief asked
- **environment**: a check was reported as passed but had not run, or could not run
- **other**: say what

| Date | Issue or pull request | Found by | Cause | What happened | What changed because of it |
| --- | --- | --- | --- | --- | --- |
| 2026-12-09 | #11 (MR-01) | `reviewer` agent | untested rule | "Does nothing below PHP 8.1" was tested only on PHP 7.4, so the guard could drop to 8.0 with every check green. A site on PHP 8.0 would then read `src/`. | CI's `entry` job runs the old-PHP check on 7.4 and 8.0, and `LoaderTest` requires both. |
| 2026-12-09 | #11 (MR-01) | `reviewer` agent | untested rule | The old-PHP check could not see the signal fire: its stand-in recorded no hook fired, and its product hooked the signal only after announcing. A signal fired below 8.1 passed. | `old-php.php` fails when any hook but WordPress's own fires, and one product now hooks the signal before it announces. |
| 2026-12-09 | #11 (MR-01) | `reviewer` agent | untested rule | Priority 0 on `after_setup_theme`, settled on #1, had no test. Priority 10, `PHP_INT_MAX`, `init` and `admin_init` all passed. The pull request said "Only the hook is tested", which was not true either. | `test_the_copy_is_chosen_on_after_setup_theme_at_priority_0` watches the signal from priorities 0, 1 and 10 with a copy in the theme. |
| 2026-12-12 | #16 (MR-02) | `reviewer` agent | spec gap | Nested schemes: the builder chose "the later rule wins" and listed it as a choice instead of asking. A wrapper that named one scheme overrode a scope that named another, and a wrapper gave a scheme to a scope that named an unknown one. | Rob settled it on #2. The scope's own attribute decides, and the README says a wrapper inside a wrapper is not supported. |
| 2026-12-12 | #16 (MR-02) | `reviewer` agent | spec misread | The spec puts the focus ring "on every focusable element", but `.moodring :focus-visible` left out the scope element itself. | `.moodring:focus-visible` is added to the ring's rule. |
| 2026-12-12 | #16 (MR-02) | `reviewer` agent | untested rule | The ring's test read only the `outline` shorthand, and the test stand-in did not know its longhands. An `outline-color`, `outline-style: none` or `outline-width: 0` after the ring changed or removed it with both checks green. | The stand-in expands `outline` into its longhands and follows the cascade between them, and refuses to answer for the shorthand itself. The ring's tests read width, style, color and offset. |
| 2026-12-12 | #16 (MR-02) | `reviewer` agent | untested rule | The stand-in skipped the block of any at-rule it did not read, so `@scope (body)` or `@starting-style` could restyle every admin screen with both checks green. The test writer had said it throws on anything it cannot read, which held for selectors only. | The stand-in throws on an at-rule, a nested rule or a shorthand (`font`, `all`) it cannot read, and the scope test allows only `@media` and `@supports` in `dist/`, read from the text as well as through the stand-in. |
| 2026-12-12 | #16 (MR-02) | `reviewer` agent | untested rule | A raw value written as a custom property outside `scss/tokens/`, such as `--moodring-field-gap: 6px` or `lab()`, passed: the compiled test skipped every `--moodring-` declaration, and the source test knew neither custom properties nor `lab()`. | In `dist/`, only a token decided in `tokens/` may hold a raw value, and it must be that file's value. In the source, a custom property or Sass variable outside `scss/tokens/` may not hold a raw length or color. |
| 2026-12-12 | #16 (MR-02) | `reviewer` agent | untested rule | The font was read on the scope element only, so `.moodring input { font-family: Georgia }` passed. | The stand-in inherits a property down the path. The font is checked on ten kinds of element in every scheme and state, and every `font-family` in `dist/` must be wp-admin's stack or `inherit`. |
| 2026-12-12 | #16 (MR-02) | `reviewer` agent | untested rule | The stand-in read a rule inside `@media` or `@supports` as if it always applied. That is the safe reading for "nothing matches outside the scope", and the unsafe one for a value that must be there: the focus ring inside `@supports not (display: grid)` or `@media (min-width: 783px)`, or every scheme inside `@media print`, passed with both checks green. | Each test of a value that must hold runs twice, with the rules inside a condition applied and with them left out (`Stylesheet::without_conditions()`), and fails in either. |
| 2026-12-12 | #16 (MR-02) | `reviewer` agent | untested rule | The ring's tests focused only elements with no class. A rule keyed on a class reaches 0,2,0, as the ring's does, so `.moodring .moodring-button { outline-style: none; }` after the ring took it off a focused button with both checks green. | `test_no_rule_takes_the_ring_off_the_element_it_is_keyed_to` builds, for every selector in `dist/`, a focused element it matches, with the classes, attributes and states it asks for, and checks the whole ring on it in every scheme. |
| 2026-12-12 | #16 (MR-02) | `reviewer` agent | untested rule | The contrast test put every scheme's name on a wrapper. Since round two the scope's own `data-moodring` has rules of its own, so `--moodring-on-surface: var(--moodring-gray-30)` in `.moodring[data-moodring]`, 3.24:1, passed with both checks green. | The contexts the ring, font and contrast tests use put each name on a wrapper, on the scope, and on the scope inside another scheme's wrapper. |

## Changes made because a cause repeated

- **untested rule**, from the `capstan` repository's log, where it had eleven rows by 11 December 2026. Carried here from pixelwatt/capstan#26: step 6 of the test writer names three breaks for each rule, and the definition says what the test writer reads in a later round.
