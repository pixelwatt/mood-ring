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

## Changes made because a cause repeated

- **untested rule**, from the `capstan` repository's log, where it had eleven rows by 11 December 2026. Carried here from pixelwatt/capstan#26: step 6 of the test writer names three breaks for each rule, and the definition says what the test writer reads in a later round.
