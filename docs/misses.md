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
| 2026-12-09 | #11 (MR-01), carried in #13 | `reviewer` agent | spec gap | The spec did not say which versions count, or what happens to a copy whose version does not. The build chose both: a suffix of any kind was accepted, and a copy that said `1.5`, `v1.9.0` or `1.9.0+build.5` was ignored in silence, with no signal, no error and no screens. | Decision 17 fixes the form, and Rob's answers on #13 refuse a leading zero. The announcing code accepts only that form, and reports every copy it ignores through `_doing_it_wrong()`, for whatever reason it is ignored. |
| 2026-12-09 | #11 (MR-01), carried in #13 | `reviewer` agent | other: neither the spec nor the build thought of a copy of another major announced through major 1's call | The announcing code did not look at the major. A `2.0.0` copy announced through `mood_ring_1_announce()` beat a `1.9.0` copy, and would have taken Mood Ring away from every major-1 product on the site. | Decision 17: the announcing code for major 1 accepts a major of 0 or 1 and ignores any other, with the same message. |
| 2026-12-12 | #13, in #17 | test writer, round two | untested rule | Nothing held the command CI runs to the tests it should run. An `<exclude>` for `LoaderTest.php` in `phpunit.xml.dist`, or a `--filter` in `composer test`, left CI green while no loader rule was held. The first round's command breaks covered the CI jobs, not the suite they run. | `SuiteTest` runs `composer test` with a JUnit log and fails unless every test method in `tests/php/Unit` ran. A `test` script that runs nothing at all is still not caught: only CI can see that. |
| 2026-12-12 | #13, in #17 | `reviewer` agent | untested rule | Decision 17's "with the same message", for a refused form and a refused major, had no test: the tests asked a report only for the folder and the quoted version. A second check for a major above 1, with its own message that named neither the form nor the major, passed both checks. | `test_a_refused_major_and_a_refused_form_are_reported_with_the_same_message` compares the reports for majors 2, 9 and 10 with those for refused forms, once the folder and the version are taken out. It catches a message of its own for majors 2 and up, for 10 and up, for 2 alone, and for a leading zero. |
| 2026-12-12 | #13, in #17 | `reviewer` agent | untested rule | Nothing held the hyphen before `-alpha`, `-beta` or `-rc`. With it widened to `[-_+.~]`, copies that stated `1.4.0.beta2`, `1.4.0_beta2` or `1.4.0+beta2` were accepted with every check green, and the form cannot be narrowed after the first release. | The refused versions take every other separator before the label (`.`, `_`, `+`, `~`, `--`, `/`, `:`, an en dash), and before its number (`-`, `_`, `+`, `~`). A pattern that takes any of them in the hyphen's place, any character, no hyphen or several, fails `test_any_other_version_is_ignored_and_reported`. |

## Changes made because a cause repeated

- **untested rule**, from the `capstan` repository's log, where it had eleven rows by 11 December 2026. Carried here from pixelwatt/capstan#26: step 6 of the test writer names three breaks for each rule, and the definition says what the test writer reads in a later round.
