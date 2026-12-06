# Briefs

Mood Ring's first release, 0.1.0, is what Capstan's first admin screen needs: MR-01 to MR-06, MR-08 and MR-09. MR-07 follows as 0.2.0, for Method's options page and HELM's metaboxes.

## Order

| Brief | Model | Depends on |
| --- | --- | --- |
| [MR-01 Loader: the newest copy wins](MR-01-loader.md) | Fable | Nothing |
| [MR-02 Tokens, schemes and the base stylesheet](MR-02-tokens-and-base-stylesheet.md) | Opus | Nothing |
| [MR-03 Field schema and the native renderer](MR-03-field-schema-and-native-renderer.md) | Opus | MR-01 |
| [MR-04 Styles for fields, controls and buttons](MR-04-field-and-button-styles.md) | Opus | MR-02, MR-03 |
| [MR-05 Page helpers: header, tabs, sections, notices, badges and the status table](MR-05-page-helpers.md) | Opus | MR-01, MR-02 |
| [MR-06 List table skin and wizard steps](MR-06-list-table-skin-and-wizard-steps.md) | Opus | MR-05 |
| [MR-07 CMB2 renderer and adapter](MR-07-cmb2-renderer-and-adapter.md) | Opus | MR-03, MR-04 |
| [MR-08 Reference screen and browser tests](MR-08-reference-screen-and-browser-tests.md) | Opus | MR-04, MR-05, MR-06 |
| [MR-09 Releases, and how a product takes a pinned copy](MR-09-releases-and-pinned-copies.md) | Opus | MR-01, MR-02 |

```mermaid
flowchart LR
  MR01["MR-01<br>Loader: the newest copy wins"]
  MR02["MR-02<br>Tokens, schemes and the base stylesheet"]
  MR03["MR-03<br>Field schema and the native renderer"]
  MR04["MR-04<br>Styles for fields, controls and buttons"]
  MR05["MR-05<br>Page helpers"]
  MR06["MR-06<br>List table skin and wizard steps"]
  MR07["MR-07<br>CMB2 renderer and adapter"]
  MR08["MR-08<br>Reference screen and browser tests"]
  MR09["MR-09<br>Releases, and how a product takes a pinned copy"]
  MR01 --> MR03
  MR02 --> MR04
  MR03 --> MR04
  MR01 --> MR05
  MR02 --> MR05
  MR05 --> MR06
  MR03 --> MR07
  MR04 --> MR07
  MR04 --> MR08
  MR05 --> MR08
  MR06 --> MR08
  MR01 --> MR09
  MR02 --> MR09
```

An arrow runs from a brief to one that needs it. Briefs with no arrow between them can run at the same time.

## What a draft is

Each file here is a draft of one GitHub issue, in the form of `.github/ISSUE_TEMPLATE/brief.md`. Read a draft, change what is wrong, then create its issue. Two things in a draft are not in the issue form. A section named "Settle before building" lists what the spec leaves open: the session asks about it first and does not decide it. A rule marked "Added in drafting" is in neither the spec nor the contract: confirm it or strike it.

To create the issues once the drafts are right:

```sh
for tier in fable opus sonnet; do gh label create "model:$tier" --force; done
for f in docs/briefs/[A-Z]*-[0-9]*.md; do
  gh issue create \
    --title "$(sed -n 's/^title: "\(.*\)"$/\1/p' "$f")" \
    --label "$(sed -n 's/^label: //p' "$f")" \
    --body "$(tail -n +8 "$f")"
done
```

This loop has not been run. Try it on one file first.

## Notes

- The spec asks only that a new major version gets a new PHP namespace and a new style handle. The names `MoodRing\V1` and `mood-ring-1` were chosen when the repository was scaffolded.
- Fable builds MR-01 only. A mistake in the loader breaks every product on a site at once, and the rest is component work.
