# Mood Ring

The admin interface library shared by [Method](https://github.com/pixelwatt/method), Capstan and Backplane. It gives the three products one look in wp-admin and one way to draw settings screens, metaboxes and lists, with a color scheme for each product.

**Status: scaffold.** The repository holds the layout, the tooling, the decided values in `tokens/`, a test that holds the palette to its contrast rules, and the loader that picks which bundled copy runs. No component is built yet.

## How it is used

Each product bundles a copy. On every request the newest copy on the site runs for all of them, PHP and stylesheet together. A product draws its screens through the PHP helpers and never writes the class names by hand.

A product makes two calls. As its plugin file or its theme's `functions.php` is included, it announces its copy: the folder the copy sits in, and that folder's address.

```php
require_once __DIR__ . '/mood-ring/mood-ring.php';
mood_ring_1_announce( __DIR__ . '/mood-ring', plugins_url( 'mood-ring', __FILE__ ) );
```

When Mood Ring signals that it has loaded, the product marks each screen that is its own and names its scheme. The stylesheet is enqueued on those screens and on no other.

```php
add_action(
	'mood_ring_1_loaded',
	static function (): void {
		\MoodRing\V1\Screens::mark( 'toplevel_page_example', 'example' );
	}
);
```

- A copy is announced before `after_setup_theme` fires. The choice is made at priority 0 of that hook, and a copy announced later is ignored.
- The copy's version is read from the header of its `mood-ring.php`. A product never passes it.
- A version is three numbers, and the first is 0 or 1. Nothing may follow them but `-alpha`, `-beta` or `-rc` and a number: `1.4.0`, `1.4.0-beta2` or `1.4.0-beta.2`. No number in it has a leading zero, so `1.04.0` and `1.4.0-beta02` are refused. A copy with any other version is ignored.
- An ignored copy is reported through `_doing_it_wrong()`: one announced late, one with a version of another form, one whose folder lacks `mood-ring.php` or `src/boot.php`, and one announced with a folder or an address that is not a string or is empty. A folder may end in a slash or a backslash, and an address in a slash. One that is nothing else, such as `/`, counts as empty.
- A report is a WordPress notice, and WordPress decides who sees a notice. On WordPress 6.6 and 7.2 it shows a notice on the page only where `WP_DEBUG` and error display are both on, and there to everyone, a visitor included.
- A product's copy does not load on the request that activates the product. WordPress includes a plugin after `after_setup_theme` in order to activate it, so the copy is late and is ignored. That copy is not reported, because the product did nothing wrong. Mood Ring knows the request by the constant `WP_SANDBOX_SCRAPING`, which WordPress defines before it includes the plugin. The product's copy takes part from the next request on.
- A product's copy does not load on the request that uninstalls the product either, when the product is a plugin that registered its uninstall code with `register_uninstall_hook()` and has no `uninstall.php`. WordPress includes that plugin's main file after `after_setup_theme` there too, so the copy is late and is ignored, and it is not reported. Mood Ring knows the request by the action `pre_uninstall_plugin`, which WordPress fires before it uninstalls a plugin. A product that is a plugin should prefer `uninstall.php`: WordPress then does not include the plugin's main file at all.
- The chosen copy's `src/boot.php` returns anything PHP can call: a closure, the name of a function, a class and method pair, or an object with `__invoke`. When it returns nothing PHP can call, that is reported the same way, with the copy's folder and version, and Mood Ring does not load. No other copy is tried, because one copy's boot file has already run.
- Below PHP 8.1 the signal never comes, so a product that draws its screens on the signal draws nothing there.

The scheme is set by `data-moodring="example"`, either on the element that carries Mood Ring's scope or on an element around it.

- The scope's own `data-moodring` always decides, whatever wraps it. A name with no scheme gives the neutral gray scheme, even inside a wrapper that names one.
- A scope with no `data-moodring` of its own takes the scheme named around it, and every `data-moodring` around it must give the same name: a wrapper inside a wrapper, or a wrapper inside a scope that names its scheme. Every rule that matches then sets the same scheme.
- When the names around a scope with none of its own differ, which scheme it takes is not defined.
- A scope with no scheme anywhere takes the neutral gray scheme.

### Buttons

A product draws a button with `Page::button()`. It writes no class name by hand, and it does not call `submit_button()`, which prints wp-admin's own button. The form is the product's own, and so is saving: no helper draws a form.

```php
use MoodRing\V1\Page;

echo '<form method="post" action="' . esc_url( $address ) . '">';
wp_nonce_field( 'example_save' );
// The product's fields.
Page::button(
	array(
		'label' => 'Save changes',
		'style' => 'primary',
	)
);
echo '</form>';
```

`Page::button( $args )` prints the button. `Page::get_button( $args )` takes the same arguments and returns it, for a cell of a list table.

- `label` is required: the button's words. One that is missing, blank or not a string throws.
- `style` is `primary`, `secondary`, `destructive` or `link`, and `secondary` when left out. Any other value throws.
- `url` makes the button a link. With the key `url` in the arguments the helper draws a link or nothing, and never a `button` element. A `url` that is null, false or a blank string draws nothing and throws nothing, and so does an address that `esc_url()` empties. `button()` then prints nothing and `get_button()` returns an empty string. Those are what WordPress returns for a person with nowhere to go: `get_edit_post_link()` returns null for a person who may not edit, `get_edit_user_link()` an empty string, and `get_permalink()` false for a post that is gone. A `url` of any other kind, such as a number, throws.
- `accessible_name` is the button's accessible name, for a label that does not say what it acts on: `Approve "Summer fair"` where the label is `Approve`. It should hold the label's words, and the helper does not check that it does. Left out, blank or not a string, it is none, and it never throws.

Four arguments are for a `button` element. Beside `url`, each throws for being in the arguments, whatever its value, `'disabled' => false` included.

- `type` is `submit` or `button`, and `submit` when left out. Any other value throws, `reset` included.
- `name` and `value` are the pair the form sends for the button that was pressed, as in HTML. `name` is a string that is not blank. `value` is a string, may be empty and is not trimmed. A `value` without a `name` throws, and a `name` without a `value` is sent with an empty value. Both are printed through `esc_attr()`.
- `disabled` draws the button disabled, for any value PHP counts as true.

A key that is in the arguments counts as given, whatever its value: `'style' => null` throws, as any other wrong style does. A key the helper does not know is ignored. What is wrong is found before the address is looked at, so a wrong `style` throws beside a `url` that is null.

`name` is never the accessible name. A button with `'name' => 'save'` sends a field called `save` with the form, and a screen reader hears the button's label.

### Row actions

`Page::get_row_actions( $actions )` returns the links for a row of a list table. Each action takes `label` and `url`, and may take `destructive` and `accessible_name`.

- `accessible_name` is the link's accessible name, as a button's is. Before the first release this key was `name`, which is now ignored as any unknown key is.
- The key `url` must be there. An action whose `url` is null, false or a blank string is left out and nothing throws, and so is one whose address `esc_url()` empties. So `'url' => get_edit_post_link( $id )` draws no Edit link for a person who may not edit, and the rest of the row is drawn. A `url` of any other kind throws.

## Releases, and a product's copy

A release is made from a tag. A tag is `v` and a version the loader accepts, such as `v1.4.0` or `v1.4.0-beta.2`, and that version is the one the `Version:` header of `mood-ring.php` states at the tagged commit. The header is the one place the version is stated. To cut a release, change the header in a commit on `main`, then tag that commit. Pushing the tag runs `.github/workflows/release.yml`, which attaches `mood-ring-<version>.zip` to a draft release for a person to publish. A tag with `-alpha`, `-beta` or `-rc` makes a draft marked as a pre-release.

A release holds `mood-ring.php`, `src/`, `dist/`, `scss/`, `tokens/` and `LICENSE`, and the `MANIFEST.sha256` that lists them. It holds no Composer file, and no product loads Mood Ring through Composer: a copy's `src/boot.php` registers its own autoloader.

A product takes a copy with Node 22 or newer and git, from a checkout of this repository that is a clean copy of the tag: `HEAD` is the tagged commit and `git status` shows nothing. Untracked files count, even where git's configuration hides them from `git status`. Files that git ignores do not.

```sh
node ../mood-ring/scripts/copy-release.mjs v1.4.0 mood-ring   # write the copy into ./mood-ring
node ../mood-ring/scripts/check-copy.mjs mood-ring            # hold it to its manifest
```

- `copy-release.mjs <tag> <folder>` copies only the files git tracks at the tag in those six parts, then writes `MANIFEST.sha256` into the folder: one `<sha256>  <path>` line for each other file, sorted. The copy's version is the header of its own `mood-ring.php`, and no other file states it. It refuses before writing anything: a tag of another form, a tag the checkout does not have, a checkout that is not a clean copy of the tag, a header that differs from the tag, a path that is not a folder, a folder that holds a file and is not an earlier copy, and a folder with an empty folder where the release has a file. The last two refusals name what is in the way. An earlier copy is a folder whose `MANIFEST.sha256` lists `mood-ring.php` and every other file in it. A link counts as a file. An empty folder anywhere else is left in place. Over an earlier copy, the files this release lacks are removed, and so is any folder that their removal leaves empty. Only what is found inside the folder is ever removed, and no link inside it is followed. The folder itself may be a link to a folder.
- `check-copy.mjs <folder>` fails when the folder or its manifest is missing, when a line of the manifest is not `<sha256>  <path>` or lists a path twice, and when a file in the copy differs from the manifest, is missing, is not a plain file, or is not listed. Nothing is skipped, not even a `.DS_Store`. It holds the folder to its manifest and to nothing else.
- Both exit with 0 when they succeed, 1 when they refuse or fail, and 2 when they are given the wrong number of arguments.
- The zip of a release holds a `mood-ring/` folder that is exactly what `copy-release.mjs` writes, manifest included, so `check-copy.mjs` passes on it unzipped.

## Working on it

```sh
composer install    # coding standards, static analysis, unit tests
npm ci              # Sass and Stylelint
composer check
npm run check
```

The reference screen shows every component in every scheme on a local WordPress. It needs Docker.

```sh
npm run env:start       # start WordPress at the oldest and the newest supported version
npm run test:browser    # run the browser tests on both
npm run env:stop
```

`npm run env:start` prints each site's address and sign-in. [`docs/README.md`](docs/README.md#the-reference-screen-and-the-browser-tests) says how to add a view, accept a screenshot and list a known failure.

- [`AGENTS.md`](AGENTS.md) has the rules every change follows.
- [`docs/spec.md`](docs/spec.md) is a snapshot of the spec.
- [`docs/briefs/`](docs/briefs/README.md) holds the work, in order.

## Requirements

PHP 8.1 or newer and WordPress 6.6 or newer.

## Licence

GPL, version 2 or later. See [`LICENSE`](LICENSE).
