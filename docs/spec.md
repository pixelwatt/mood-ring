# Mood Ring Spec

> **Snapshot.** This is a copy of the living document [Mood Ring Spec](https://claude.ai/artifact/AhVWWzngogviZeRm3u8Wxt) at revision 51, taken on 14 December 2026. The living document is the original. Never edit this file: when the spec changes, the copy is replaced as a whole (see docs/README.md).

Mood Ring is the shared admin interface library for Method, Capstan and Backplane. It gives the three products one look and one way to draw settings screens, metaboxes and lists, and it takes a different color scheme for each product.

## Scope

It covers wp-admin only. Each product's public pages follow the frontend rules in the Capstan spec, and the block editor keeps WordPress's own interface.

| Mood Ring provides | Each product supplies |
| --- | --- |
| Design tokens: color, type, spacing, corner radius, focus ring | Its color scheme: which palette family leads and which support |
| One stylesheet, compiled from Sass | Its own logo and artwork |
| Components for settings pages, metaboxes, lists and notices | Its screens: which fields and sections appear |
| PHP helpers that draw those components from a field schema, and read a submission back into clean values | Storing what a form submits |
| A CMB2 adapter, so CMB2 screens look the same as hand-built ones | Its CMB2 box and field definitions |
| The loader that picks which bundled copy runs | A pinned copy of the library |

- The name comes from the 1975 ring that changes color with its wearer, as the library does with each product.
- More products can adopt it later. The three color schemes are the only place it names a product.

## How it loads

Every product bundles its own copy, and on each request the newest copy on the site runs for all of them.

1. Each bundled copy announces itself: its version, its folder and its address. The product calls `mood_ring_1_announce( $folder, $address )`, and the version is read from the `Version` header of the copy's entry file (decision 16).
2. Plugins load before the theme, so the choice waits until both have loaded. It is made on WordPress's `after_setup_theme` hook, at priority 0. A copy announces before that hook begins to fire, and one that announces while it fires or later is ignored (decision 15).
3. The copy with the highest version is chosen. Its PHP is loaded, and no other copy's PHP runs.
4. On admin screens that use Mood Ring, that copy's stylesheet is enqueued once, under one handle.

- **One unit.** The PHP helpers and the stylesheet always come from the same copy, so markup and styles always match.
- **What must stay stable.** Within a major version, the PHP helpers' names and arguments only grow. Class names in the markup are internal and can change between releases.
- **Hand-written markup.** A product that writes Mood Ring's class names by hand loses that protection, so screens are drawn through the helpers.
- **A new major version.** It gets a new PHP namespace and a new style handle, so an old and a new major can run on one site while products move over.
- **The announcing code.** It is a few lines that never change within a major version, because every copy carries it and the first one loaded defines it. It accepts a copy only when the version has a form it knows and the major is 0 or 1 (decision 17).
- **Ignored copies are reported.** A copy is ignored when it is announced late, when its folder lacks `mood-ring.php` or `src/boot.php`, when its version has another form, or when it is announced with a folder or an address that is not a string or is empty. A developer is told through WordPress's `_doing_it_wrong()`, and a visitor sees nothing. A chosen copy whose `src/boot.php` returns nothing PHP can call is reported the same way, and no other copy is tried (decision 19).
- **When WordPress includes a plugin late.** WordPress includes a plugin's file after the choice on the request that activates it, and on the request that uninstalls a plugin with a registered uninstall hook. The copy is still ignored there, and it is not reported, because the product did nothing wrong. It takes part from the next request on (decision 19).
- **Where it applies.** Only on screens a product marks as its own. It never restyles core screens or another plugin's.
- **Old PHP.** The entry file that every copy carries can be read by PHP 7.4, and it does nothing below PHP 8.1. A site on an old version never reads the rest, so it cannot fail on newer syntax. A product draws its screens when Mood Ring signals that it has loaded, and shows a plain notice if that never happens (decision 12).
- **What a product calls.** Three names, each carrying the major version: `mood_ring_1_announce( $folder, $address )` to announce its copy, the action `mood_ring_1_loaded` to learn that Mood Ring has loaded, and `MoodRing\V1\Screens::mark( $screen, $scheme )` to mark a screen as its own. The announcing call cannot gain an argument within major 1 (decision 16).

CMB2 and Action Scheduler choose between bundled copies the same way.

## Tokens

Every value a scheme or a later release might change is a CSS custom property, named `--moodring-…`.

- **Why custom properties.** One stylesheet serves every product, so a product's colors cannot be compiled in. They are set at run time on the product's own screens.
- **Sass variables** are used only for breakpoints and build-time values.
- **A house style.** The corner radius, focus ring, spacing, type sizes, control height, neutral colors and status colors are Mood Ring's own fixed values. They are the same on every site and every WordPress version (decision 2).
- **Core's tokens.** WordPress 7.1 added design tokens of its own for wp-admin. Mood Ring does not read them. Because its values are tokens, pointing them at core's later is a change to one file.
- **Neutrals.** The grays are the 13 that wp-admin has used since WordPress 5.7, copied in as fixed values, because these screens sit inside wp-admin. WordPress 7.0 began to use other grays beside them, and Mood Ring's stay as they are.
- **Corner radius.** Small throughout: 2px on controls and 3px on panels. Nothing is pill-shaped, and a radio alone is round (decisions 7 and 28).
- **Where a token is set.** A token that the scope sets is set nowhere else. A scheme's rule sets the lead and support steps and nothing more, and every other token is set only in the scope's own rule. A component that needs a value of its own declares a token under its own name (decision 23).
- **Surface.** `--moodring-surface` is white, and `--moodring-on-surface` is the dark text color (decision 23).
- **Borders and the round radius.** A control's border is 1px, in gray-40, `#787c82`, which is 4.20:1 on white and 3.68:1 on wp-admin's page gray. A radio alone takes a round radius of 50% (decision 28).

The fixed scales (decision 14):

| Token group | Values |
| --- | --- |
| Spacing | 4, 8, 12, 16, 24, 32 and 48 pixels |
| Type sizes | 12, 13, 14, 16 and 23 pixels. 13 is wp-admin's body size, and 23 is its page title |
| Type weights | 400 and 600 |
| Font | wp-admin's own system font stack. No web font is loaded |
| Control height | 40 pixels, which is what WordPress 7.0's own controls use |

## Palette

Nine color families, each with eleven steps from 50 to 950. The [palette and contrast grid](https://claude.ai/artifact/F8bCBbRNw6jY8PnziD6B1T) shows every swatch and every pairing.

| Family | Hue | Step 500 | Step 600 | Origin |
| --- | --- | --- | --- | --- |
| Teal | 192° | `#2b9d9a` | `#108280` | Method's tablet breakpoint color, unchanged at 500 |
| Orange | 60° | `#d17c28` | `#ae620d` | Method's mobile breakpoint color, unchanged at 500 |
| Purple | 334° | `#c477b5` | `#af52a0` | Method's wide breakpoint color, `#9b2d8c`, unchanged at 700 |
| Violet | 303° | `#a77bdf` | `#8a62bc` | New |
| Lime | 120° | `#829909` | `#6a7d00` | New |
| Rose | 2° | `#de698e` | `#ba5174` | New |
| Indigo | 268° | `#698bec` | `#5371c8` | New |
| Sky | 227° | `#1a9bc6` | `#007ea4` | New |
| Brass | 89° | `#a48d50` | `#88733c` | New, kept low in strength |

Every family follows the same rules, because all nine were built to the same brightness at each step.

- **50 to 500** take dark text, wp-admin's `#1d2327`.
- **600 to 950** take white text.
- **On white,** 600 and darker work as text, and 500 and darker work for borders, icons and large text.
- **Fills are step 600 with white text** in every product (decision 4).
- **No hue alone carries meaning.** Same-step swatches differ only in hue, so a state always has an icon or words as well.

## Schemes

Each product has one family that leads and two that support (decision 3).

| Product | Leads | Supports |
| --- | --- | --- |
| Method | Teal | Orange, then Purple |
| Capstan, with HELM and Capstan Events | Violet | Lime, Rose |
| Backplane | Indigo | Sky, Brass |

- **The lead family** is the only one used on buttons, links, selected controls and focus rings.
- **Support families** are for header bands, tints, tags, charts and illustration. They never mark a state.
- **Status colors** are shared by every product and belong to no scheme: an error red (#d63638), a warning amber (#996800), a success green (#008a20) and an information blue (#2271b1). They are fixed values, the same on every WordPress version (decision 13). Each passes 4.5:1 on white, so it works as an icon, a border, or a fill with white text. Destructive actions use the error red.
- **Why support colors stay off controls.** Lime sits 25° from success green and Rose 23° from error red, and Capstan's screens show both states constantly.
- **Addons share their product's scheme** (decision 10). They are told apart by name and icon, because more addons are planned than there are hues.
- **A scheme is set** by the `data-moodring` attribute, such as `data-moodring="capstan"`. It sits on the element that carries Mood Ring's scope class or on an element around it, and it sets the lead and support tokens (decision 20).
- **Which name decides.** A scope's own `data-moodring` always decides, whatever wraps it. A scope with none of its own takes the name around it, and every name around it must be the same. When those names differ, which scheme it takes is not defined (decision 20).
- **No scheme.** A scope with no name, or with a name that has no scheme, takes a neutral gray scheme. Every token a scheme sets is still set, from wp-admin's grays. The fill and the focus ring are gray-70, `#3c434a`, with white text on the fill (decision 21).

## Components

Version 1 holds what the three products' admin screens need, and nothing else (decision 8).

| Component | Needed by |
| --- | --- |
| Page header, with the product's logo and version | All three |
| Tabs | All three |
| Section with a header band | All three |
| Field row: label, control, description, error, and an inherited-value state | All three |
| Controls: text, textarea, number, select, multiselect, checkbox, radio, toggle, choice pills | All three |
| Buttons: primary, secondary, destructive, link | All three |
| Notices and status badges, in the four status colors | All three |
| Status table | Backplane, Capstan |
| Repeatable group | Method, HELM |
| List table skin | Capstan |
| Wizard steps | Capstan |

- The inherited-value state comes from Backplane, where a site can inherit a setting from the network.
- Choice pills come from Method's options page. A selected pill carries a check mark as well as the lead color.

## PHP helpers

Screens are drawn through PHP helpers, which start from the renderers Backplane already has (decision 5).

- **One schema, two renderers.** A product describes its fields once. A native renderer draws them as Mood Ring's own markup, and a CMB2 renderer registers the same fields with CMB2.
- **Where they come from.** Backplane's `Renderer` interface, `NativeRenderer` and `Cmb2Renderer` move into Mood Ring and are widened to cover the components above. Backplane then uses the library's.
- **Field types at the start** are Backplane's six: toggle, text, textarea, number, select and multiselect. Checkbox, radio, choice pills and repeatable groups are added.
- **Page helpers** draw the header, tabs, sections, notices, badges and the status table.
- **Saving stays with the product.** A renderer reads a submission and returns clean values. Storing them is the product's job: Capstan saves through its services, and Backplane through its settings class.
- **Tabs.** A schema may group its sections into tabs. Each tab is a link and its own form, so a submission holds one tab's fields. Reading it returns a value for every field of that tab, an empty one included, and a helper lays those values over what is already stored. A product can therefore keep every tab under one option key when it chooses to (decision 18).
- **Accessibility is built in once.** Every helper ties a label to its control, ties descriptions and errors to it, marks required fields in words, and escapes its output.
- **Lists.** Capstan's lists extend WordPress's list table class. Mood Ring skins that table and supplies the badge and row-action helpers. It does not replace the class.
- **JavaScript.** Version 1 ships none of its own (decision 9). Tabs are links, notices use WordPress's own dismissal, and repeatable groups are drawn through CMB2.
- **Reading a form.** The native renderer prints a hidden field that names the tab it drew, and reading takes the tab from that field. When the field is missing or names no tab, nothing is read, so a product lays nothing over what is stored (decision 24).
- **What a field reads back as.** A toggle or a checkbox is on only when it is sent as `1`. A choice must be one of the schema's choices, compared exactly. A number is brought within its limits, and an empty or non-numeric entry reads back as nothing. A schema whose limits contradict each other is refused (decision 25).
- **Required and inherited.** A required field says "Required" in its label and carries `aria-required`, with no HTML `required` attribute. The renderer draws the box that lets a field inherit, and names it with its own words followed by the field's label (decision 25).
- **Classes and ids.** Controls and buttons carry Mood Ring's own classes only, and no two forms on one screen share an id (decision 25).

## CMB2

CMB2 screens and hand-built screens look the same, because each component's styles are written once and applied to both.

- Each component is one Sass mixin. It is output under Mood Ring's own class and again under the matching CMB2 selector.
- CMB2's own stylesheet stays loaded, so other plugins' CMB2 boxes on the same screen keep their normal look.
- Mood Ring's styles apply only inside boxes and pages that carry its scope class, `moodring`. A product never types it: the CMB2 renderer adds it through CMB2's own class setting, and a helper returns it for a box a product registers by hand. CMB2's class setting cannot add an attribute, so the renderer also prints the wrapper that names the scheme (decision 20).
- This covers Method's options pages and HELM's listing metaboxes in the classic editor.
- **Tabs.** A schema with tabs becomes one CMB2 box for each tab, joined by CMB2's own tab group, so the tabs are links here too. CMB2 gives each box its own option key. Where a product asks for one key, the renderer points every box at the shared option. CMB2 writes field by field, so saving one tab leaves the others as they were (decision 18).

## Markup and CSS rules

- **Source.** Sass, using `@use`. The compiled stylesheet ships in every release, so no product needs a Sass build to use it.
- **Class names.** Block, element and modifier, with the `moodring-` prefix: `moodring-field`, `moodring-field__label`, `moodring-button--destructive`. States use `is-` and `has-`, as WordPress does.
- **Selectors.** A selector is the scope class, then one or two of Mood Ring's classes, with at most one state among them: a pseudo-class, an attribute, or an `is-` or `has-` class. A pseudo-element may follow. No element names, no IDs and no `!important`. That is 0,4,1 at most (decision 26). The CMB2 adapter is the one exception: it matches CMB2's own selectors where it has to override them.
- **Beside wp-admin.** wp-admin styles its own controls in every state. Wherever it styles a state, Mood Ring's rule for that state sets the property itself, not only a token, so wp-admin's rule never shows through. Every control the helpers draw clears wp-admin's focus shadow and border color, and shows Mood Ring's ring (decision 27).
- **Conditions.** The stylesheet holds no at-rule except `@charset`. A brief that needs a condition says which, and its tests read both sides of it (decision 23).
- **Parts.** Anything that might be styled on its own gets its own element and class. Text never sits bare beside a sibling element.
- **Direction.** Logical properties throughout, such as `margin-inline-start`, so right-to-left needs no second stylesheet.
- **Values.** No raw color, spacing or radius value appears outside the token files. Outside them a declaration holds tokens, keywords, numbers without a unit, and percentages where no token is required. `calc()` may add and subtract tokens and multiply one by -1, and no color is written by name (decision 23).
- **Checked by a linter.** Stylelint enforces the class pattern, the specificity limit and the rule on raw values.

## Accessibility

Everything meets WCAG 2.2 AA, as the Capstan spec requires of all markup.

| Requirement | How Mood Ring meets it |
| --- | --- |
| Text contrast of 4.5:1 | Text and fills come only from palette steps that pass, set by the tokens |
| Borders, icons and focus rings at 3:1 | Step 500 or darker on white, and each of the four status colors |
| Focus is visible and never hidden | A 2px ring in the lead color at step 600, 2px from the control, on every focusable element and on the scope element itself. It shows when the browser shows focus: always from the keyboard and in text fields, and not after a mouse click on a button (decision 22) |
| Targets of at least 24 by 24 pixels | Every control and button is at least that size |
| Meaning never by color alone | Selected, error, success and inherited states each carry an icon or words |
| Errors named in text and tied to their field | Built into the field row helper |
| Reflow at 320 pixels wide, and text at 200% | Field rows stack, and nothing has a fixed height |
| Reduced motion and forced colors | No motion is needed to use a screen, and borders stay visible in forced-colors mode |

## Distribution

- **Repository.** Its own, `mood-ring`, under the pixelwatt account, with tagged releases.
- **Licence.** GPL, version 2 or later, the same as Capstan and Backplane, so it can ship inside both and take code from Backplane (decision 11).
- **How a product takes it.** A script copies a tagged release into the product, records the version and writes a manifest of file hashes, as Capstan does with its contract. No product loads it through Composer at run time.
- **What a release holds.** The PHP, the compiled stylesheet, the Sass source and the token files.
- **Requirements.** PHP 8.1 and WordPress 6.6, the lowest any of the three supports. Backplane needs WordPress 6.6, Method 6.7 and Capstan 7.0, and all three need PHP 8.1 once Method raises its minimum (decision 12).

## Adoption

| Product | What changes |
| --- | --- |
| Capstan, HELM, Capstan Events | Every admin screen is built on Mood Ring from the first one. HELM's CMB2 metaboxes use the adapter. |
| Backplane | Its three renderer classes move into Mood Ring. Its settings page, styled with core's classes today, takes the Indigo scheme. |
| Method | Mood Ring replaces `assets/scss/admin.scss`. The options page keeps CMB2 and takes the Teal scheme. It can split its settings into tabs, and they stay under the one option key they have today (decision 18). The logo, the background image and the social platform labels stay in Method. Its minimum PHP version rises from 7.4 to 8.1, and it draws its options page only once Mood Ring has loaded, with a plain notice when it has not. |

Mood Ring is built before Capstan's first admin screen. Capstan's storage and permission work does not depend on it, so the two can run side by side.

## Testing

- **Loader.** With two copies of different versions on one site, the newer one runs, once, whichever loads first and whether each sits in a plugin or the theme. On PHP 7.4 the entry file loads without an error and nothing else is read.
- **Renderers.** Each field type draws the same label, description, error and value through both renderers.
- **A reference screen** shows every component in every scheme. Browser tests check it for accessibility failures and compare screenshots between releases. They run on the oldest and the newest supported WordPress, because wp-admin's own styles differ between them.
- **CMB2.** The adapter's tests run on each supported CMB2 version.
- **Contrast.** A test computes the ratio of every text and background token pair and fails below the threshold.

## Decisions

"Applied" says whether this document already follows the default, and whose choice it was.

| # | Decision | Default | Applied | Why |
| --- | --- | --- | --- | --- |
| 1 | Name | Mood Ring | Yes. You chose it on 5 December 2026. | The ring changes color with whoever wears it. |
| 2 | Core's tokens or a house style | A house style: Mood Ring's own fixed values for radius, focus ring, spacing and neutrals | Yes. You confirmed this on 5 December 2026. | Every client site looks the same, whatever WordPress version it runs. |
| 3 | Color schemes | Method: Teal leads, Orange and Purple support. Capstan: Violet leads, Lime and Rose support. Backplane: Indigo leads, Sky and Brass support. | Yes. You confirmed this on 5 December 2026. The six new hues, their names, and the rule that support colors never mark a state are my proposals, which you accepted with the table. | Method keeps its breakpoint colors. Capstan gets the livelier set and Backplane the quieter one. |
| 4 | Fills | Step 600 with white text, in every product | Yes. You confirmed this on 5 December 2026. | Method's teal and orange sources fail with white text, at 3.28:1 and 3.16:1. |
| 5 | PHP helpers | In version 1, starting from Backplane's renderers | Yes. You asked for helpers now if they made sense. Starting from Backplane's code is my recommendation. | Capstan has about ten admin screens to build, and adding helpers afterwards would mean rewriting them. |
| 6 | How copies are chosen | The newest bundled copy runs, PHP and stylesheet together | Yes. Newest wins is yours. Loading both as one unit is mine. | Markup and styles always match, so class names need not be frozen. |
| 7 | Corner radius | 2px on controls, 3px on panels, no pills. A radio alone is round (decision 28) | Yes. You asked for the radius to be dialed far down. The values are mine. | Method's page uses 8px, 24px and 100px today. |
| 8 | Components in version 1 | The eleven in the Components table | Yes. The list is mine, taken from the three products' screens. | Each one is used by a product today or is in Capstan's spec. |
| 9 | JavaScript | None of its own in version 1 | Yes. This is mine. | Tabs are links, notices use WordPress's dismissal, and repeatable groups are drawn through CMB2. |
| 10 | Addons | HELM and Capstan Events use Capstan's scheme | Yes. This is mine. | Participation and CRM are planned, and there is no hue left to give them. |
| 11 | Licence and repository | GPL version 2 or later, in its own repository | Yes. This is mine. | It ships inside GPL plugins and takes code from Backplane. |
| 12 | Lowest supported versions | PHP 8.1 and WordPress 6.6 for Mood Ring. Method's minimum PHP version rises to 8.1. The PHP version check sits in the entry file that every copy carries, not in Method. | Yes. On 5 December 2026 you gave Method's floor as WordPress 6.7 and agreed to raise its PHP minimum. The 8.1 figure is mine. On 6 December 2026 you agreed to move the version check out of Method and into the entry file, which I recommended. | Mood Ring starts from Backplane's code, which needs PHP 8.1. A theme's files can reach a site without WordPress checking its PHP version, and Method has run on PHP 7.4. |
| 13 | Status colors | Mood Ring's own four, fixed on every WordPress version: red #d63638, amber #996800, green #008a20 and blue #2271b1 | Yes. You confirmed this on 6 December 2026. The four values are my recommendation, taken from the palette wp-admin has had since WordPress 5.7. | WordPress 7.0 changed wp-admin's own status colors, so "wp-admin's own" means different values on 6.6 and on 7.0. The amber and blue used before fail 3:1 on white, at 2.21:1 and 2.35:1. |
| 14 | Spacing, type and control height | Spacing of 4, 8, 12, 16, 24, 32 and 48 pixels. Type at 12, 13, 14, 16 and 23 pixels in wp-admin's own font stack, in weights 400 and 600. Controls 40 pixels tall. | Yes. You confirmed this on 6 December 2026. The values are my recommendation. | The spec named spacing and type as tokens and gave no values. 13 and 23 pixels match wp-admin's body text and page titles. WordPress 7.0's own controls are 40 pixels tall with a 2px corner radius. |
| 15 | When the newest copy is chosen | On WordPress's after\_setup\_theme hook, at priority 0. A copy announces itself before that hook begins to fire. One announced while the hook fires, at any priority, or later is ignored. | Yes. You confirmed this on 8 December 2026, on issue 1 of the mood-ring repository, before the loader was built. The hook, the priority and the rule for a late copy are my recommendation. On 12 December 2026, on issue 13, you settled that a copy announced while the hook fires is late at any priority. This row used to say only "after that", which was looser than what you settled on issue 1. That wording was mine. | WordPress includes the plugins, then the child theme's and the parent theme's functions.php, and then fires after\_setup\_theme. So it is the first hook by which every copy, one in a theme included, has announced itself. The order is the same in WordPress 6.6 and 7.0. |
| 16 | The names a product calls | mood\_ring\_1\_announce( $folder, $address ) announces a copy, and the copy's version is read from the Version header of its entry file. The action mood\_ring\_1\_loaded, with no arguments, says that Mood Ring has loaded. MoodRing\\V1\\Screens::mark( $screen, $scheme ) marks a screen as the product's own. | Yes. You confirmed this on 11 December 2026, on issue 1, after the first review of the loader. The build session chose the names, and I recommended keeping them. | Each name carries the major version, so a second major can run beside this one. The announcing call cannot gain an argument within major 1, because the first copy included defines it for every copy. Two arguments are enough to find a copy, and anything else a product has to say goes through helpers that live in the chosen copy and can grow. |
| 17 | Which copies the announcing code accepts | A copy's version is three numbers, optionally followed by -alpha, -beta or -rc and a number, such as 1.4.0, 1.4.0-beta2 or 1.4.0-beta.2. No number in it has a leading zero, so 1.04.0 and 1.4.0-beta02 are refused. Its major is 0 or 1. A copy with any other version is ignored, and the announcing code says so through WordPress's \_doing\_it\_wrong(), so that a developer sees it and a visitor does not. Releases carry only versions of this form. | Yes. You settled this on 12 December 2026, on issue 13 of the mood-ring repository. Both parts are my recommendation. You settled the leading zeros the same day, after the build and after the tests. Pull request 17 built it. The loader as first built took any label after a hyphen, ignored a version it refused in silence and did not look at the major. | The announcing code can never change within major 1, so the form of a version is fixed for good. The labels allowed are the ones whose order a person can predict: alpha, then beta, then rc, then the release. PHP orders any other label in a way nobody would guess. Without the check on the major, one product that announces a major-2 copy through the major-1 call would take Mood Ring away from every major-1 product on the site. |
| 18 | Tabs, and where a tabbed screen keeps its values | A schema may group its sections into tabs. Each tab is a link and its own form. Reading a submission returns a value for every field of that tab, an empty one included. Keeping every tab under one stored value is the product's choice: a helper lays a tab's values over what is already stored, and the CMB2 renderer points every tab's box at one option key. Without that choice, CMB2 keeps a key for each tab, as it does on its own. | Yes. You asked for this on 12 December 2026, because Method keeps all its options under one key, and you agreed to this shape, which is my proposal. It is not built yet: issues 3, 5 and 7 of the mood-ring repository build it. | With tabs as links, a form holds one tab's fields. A product that stored those as the whole value would wipe the other tabs, and a browser does not send an unticked box at all, so the reading has to return it as empty. CMB2 uses a box's option key as its page address too, so its own tabs give each tab a key. With one key, Method's stored options stay where they are and nothing has to be moved. |
| 19 | What the announcing code reports | Every ignored copy is reported through WordPress's \_doing\_it\_wrong(): one announced late, one whose folder lacks mood-ring.php or src/boot.php, one with a version of another form, and one announced with a bad argument. A chosen copy whose src/boot.php returns nothing PHP can call is reported too, and no other copy is tried. On a request where WordPress itself includes a plugin late, to activate it or to uninstall it, the late copy is ignored without a report. Each copy is reported once, and a report names the copy's folder without a trailing slash. | Yes. You settled each part on 12 December 2026, on issues 13 and 19 of the mood-ring repository. Each part is my recommendation. Pull request 17 built all of it but two parts, which wait for issue 19: the uninstall rule, and the folder's slash in the report for a late copy. | The announcing code cannot change after the first release, so a silent path would stay silent for good. WordPress includes a plugin after the choice on the request that activates it, and on the request that uninstalls one with a registered uninstall hook. A report there would blame a product that did nothing wrong. Core defines WP\_SANDBOX\_SCRAPING before the first and fires pre\_uninstall\_plugin before the second. Once one copy's boot file has run, another copy's would run in the same namespace. |
| 20 | The scope, and where a scheme's name goes | The scope class is moodring. A product never types it: the CMB2 renderer adds it, and a helper returns it for a box a product registers by hand. A scheme is named by data-moodring on the scope or on an element around it, and the renderer prints that wrapper. A scope's own name always decides, and a name with no scheme gives the neutral gray. A scope with no name of its own takes the name around it, and every name around it must be the same. When they differ, which scheme it takes is not defined. | Yes. You settled this on 12 December 2026, on issues 2 and 7 of the mood-ring repository, across the three reviews of pull request 16. The class name is the build session's. The rules for nesting are my recommendation. My wording after the second review called every nesting of two names unsupported, which was too wide, and you narrowed it after the third. Pull request 16 built the stylesheet's part, and issue 7 builds the renderer's. | CMB2's class setting can add a class and cannot add an attribute. A scope that names its scheme must not change color because of what a product puts around it. Every scheme rule has the same weight in the stylesheet, so with two different names around an unnamed scope the later rule wins, and that order is not a promise. |
| 21 | A scope with no scheme | A scope with no name, or with a name that has no scheme, takes a neutral gray scheme. Every token a scheme sets is still set, from wp-admin's grays. The fill and the focus ring are gray-70, #3c434a, with white text on the fill. | Yes. You settled this on 12 December 2026, on issue 2: the gray-70 lead before the build, and the full gray scheme after the first review. The first was the build session's recommended option, and the second is my recommendation. The build session chose which gray stands for each step. Pull request 16 built it. | Screens::mark() takes any name, so a screen can arrive with a name Mood Ring does not know. With only the fill set, a component's hover or tint would have no color there. Gray names no product, and white on gray-70 is 10.03:1. |
| 22 | The focus ring's offset, and when it shows | The ring sits 2px from the control. It shows when the browser shows focus, which is CSS's :focus-visible: always from the keyboard and in text fields, and not after a mouse click on a button or a checkbox. The scope element gets the ring too when it takes focus. | Yes. You settled this on 12 December 2026, on issue 2. The offset and :focus-visible were the build session's recommended options, and the ring on the scope element is my recommendation after the first review. Pull request 16 built it, and the offset is in tokens/primitives.json. wp-admin's own focus styles still hide the ring on most of its controls, and issue 4 settles that before the components are built. | The spec said the ring is set off from the control and gave no distance. An offset equal to the ring's 2px width keeps it clear of the control's own border. A ring after every mouse click is noise on buttons, and the browser already shows it to everyone who uses the keyboard. |
| 23 | Where a token is set, and the surface pair | A token that the scope sets is set nowhere else: no rule keyed on a class, an element or a state declares it again. A scheme's rule sets the lead and support steps and nothing more, and every other token is set only in the scope's own rule, whose one selector is the scope class. Outside the token files a declaration holds tokens, keywords, numbers without a unit, and percentages where no token is required. calc() may add and subtract tokens and multiply one by -1, and no color is written by name. The stylesheet holds no at-rule but @charset. A component that needs a value of its own declares a token under its own name. --moodring-surface is white, and --moodring-on-surface is the dark text color. | Yes. You settled this on 12 December 2026, on issue 2, after the third review of pull request 16. The rule on tokens is my recommendation, and it is a little looser than the reviewer's, which allowed no token outside the scope's rules. The surface pair is the build session's choice, kept as built. The stylesheet already followed the rule. On 13 December 2026, on issue 20, you settled the sharper form, what a declaration may hold and the rule on at-rules, across the three reviews of pull request 24, which added the tests. Each is my recommendation or the reviewer's. | The tests read a token's value on the scope. A rule keyed on a class could point one button's fill at a support color, and no test would see it. A component token with its own name closes that and still lets a button differ. |
| 24 | Which tab a submission is read as | The native renderer prints a hidden field with a form's fields that names the tab it drew. It is there and empty for a schema without tabs. read() takes the tab from that field and not from an argument. When the field is missing, or names no tab of the schema, nothing is read: read() returns no values and no inherit flags, and null as the tab. Drawing is unchanged: an empty or unknown tab draws the first one. | Yes. You settled this on 13 December 2026, on issue 3 of the mood-ring repository, after the build. It is my recommendation. Pull request 23 built it. | As first built, the product passed the tab as an argument. Whenever it did not match the form that was sent, every field of the tab being read was missing, each read back as empty, and the product laid those empties over what was stored. A tab renamed while its page was open was enough. |
| 25 | What the native renderer draws and reads | A required field says Required inside its label and carries aria-required, with no HTML required attribute. The renderer draws the box that lets a field inherit, and its accessible name is its own words followed by the field's label. A toggle or a checkbox reads as on only when it is sent as 1, and an inherit box the same. It is drawn on for any stored value PHP counts as true. A choice must be one of the schema's choices, compared exactly. A number keeps min and max on the control and always prints step, the schema's or any, and read() brings an entry to the nearest limit. An empty or non-numeric entry reads back as null. A schema is refused when min is above max, when a step is not above 0, or when a limit is not finite. Controls and buttons carry Mood Ring's own classes only. No two forms on one screen share an id. A product reads a Field or a Section and does not build one. | Yes. You settled these on 13 and 14 December 2026, on issues 3 and 25: six answers in the build session, on the build session's recommended options, and the rest across the three reviews of pull request 23, mostly on my recommendation. The box's name through aria-labelledby is mine, where the reviewer suggested aria-describedby. Pull request 23 built all of it. Pills take one choice for now, and a tags field for many is not built. | The browser's own pop-up for a missing value would stop a tab's form before the product could say what is wrong in its own words. A number outside its limits gets no words from the product, because read() corrects it, so the browser's message stays for numbers. A list of a form's controls shows names and not descriptions, so two boxes named only by the product's words could not be told apart. A value read loosely lets a hand-made request store what the schema never offered. |
| 26 | What a selector may hold | The scope class, then one or two of Mood Ring's classes, with at most one state among them: a pseudo-class, an attribute, or an is- or has- class. A pseudo-element may follow. No element names, no IDs and no !important. That is 0,4,1 at most. The CMB2 adapter stays the one exception. | Yes. You settled this on 14 December 2026, on issue 4, before MR-04 was built. It is my recommendation, and it replaces one class per selector and the linter's 0,2,0. Pull request 26 built it: the linter holds most of it, and tests hold the rest. | The scope class and one component class used all of 0,2,0, so a hover or a checked state on any component already broke the limit. A label that reacts to the input beside it needs two classes and a state. |
| 27 | Controls beside wp-admin | wp-admin styles its own controls in every state. Wherever it styles a state, Mood Ring's rule for that state sets the property itself, not only a token. Every control the helpers draw clears wp-admin's focus shadow and border color on :focus and shows the ring on :focus-visible. No control carries wp-admin's button classes. A select keeps the browser's own arrow, and wp-admin's is cleared. "Every focusable element shows the focus ring" means every one the helpers draw. | Yes. You settled this on 14 December 2026, on issue 4, before the build and after the first review of pull request 26. The rule on focus is my recommendation, and the browser's arrow is the build session's. My first wording said a state on a Mood Ring class outweighs wp-admin's rules. That holds only where the state's rule sets the property, which the first build did not do. A test that reads the controls beside wp-admin's stylesheets at 6.6 and 7.2.0 found five places where wp-admin won. Pull request 26 built it. | wp-admin's state rules weigh 0,2,1. A property left in Mood Ring's base rule at 0,2,0 loses to them, and one set again in a state's rule at 0,3,0 wins. wp-admin's arrow is an image that differs between versions, and the stylesheet's own rules on raw values leave no way to draw one. |
| 28 | The look of fields and controls | A field row is always stacked, label above control. A checkbox and a radio are 24 by 24, a toggle is 48 by 24, and text controls, selects, pills and buttons are at least 40px tall. A control's border is 1px in gray-40, #787c82. A radio alone is round, the one exception to decision 7. A disabled control or button is drawn in grays, with no lead or status color and no change on hover, and the label beside a disabled choice is gray too. An invalid control keeps its red border in every state. An error's words are dark and bold. | Yes. You settled these on 14 December 2026, on issue 4: four answers in the build session, and the rest before the build and across the two reviews of pull request 26. The round radio, the disabled look, the red border when checked and gray-40 are my recommendations. Gray-40 replaced your first answer, gray-30. Pull request 26 built all of it, and tokens/primitives.json holds the border width and the round radius. | A radio's shape is what tells it from a checkbox. Gray-30 is 3.24:1 on white and 2.85:1 on wp-admin's page gray, and a helper cannot know which one a product puts a field on. Gray-40 is 4.20:1 and 3.68:1. A disabled button that looks live invites a press that does nothing. |

## Open questions

- [ ] Translation of Mood Ring's own strings, such as "Required". A bundled library has no text domain that WordPress loads for it.
- [ ] Which CMB2 versions the adapter supports.
- [ ] The check, on a running site with Method active as the theme, of the hook on which the newest copy is chosen. The hook itself is decided (decision 15), and the check waits for a local WordPress.
- [ ] Whether Method's logo and background image sit inside the page header component or outside it.
