# Mood Ring

The admin interface library shared by [Method](https://github.com/pixelwatt/method), Capstan and Backplane. It gives the three products one look in wp-admin and one way to draw settings screens, metaboxes and lists, with a color scheme for each product.

**Status: scaffold.** The repository holds the layout, the tooling, the decided values in `tokens/`, and a test that holds the palette to its contrast rules. No component is built yet.

## How it is used

Each product bundles a copy. On every request the newest copy on the site runs for all of them, PHP and stylesheet together. A product draws its screens through the PHP helpers and never writes the class names by hand.

## Working on it

```sh
composer install    # coding standards, static analysis, unit tests
npm ci              # Sass and Stylelint
composer check
npm run check
```

- [`AGENTS.md`](AGENTS.md) has the rules every change follows.
- [`docs/spec.md`](docs/spec.md) is a snapshot of the spec.
- [`docs/briefs/`](docs/briefs/README.md) holds the work, in order.

## Requirements

PHP 8.1 or newer and WordPress 6.6 or newer.

## Licence

GPL, version 2 or later. See [`LICENSE`](LICENSE).
