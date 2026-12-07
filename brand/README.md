# Atheer SMTP brand

Atheer (أثير) means "the ether": the air that signals travel through. The mark is a
capital **A** drawn as a single peak, with two airwaves rising from its tip: an email
leaving your site and travelling through the air to the inbox.

## Logo files

| File | Use |
| --- | --- |
| `logo-mark.svg` | The app icon: white A and cyan waves on a blue tile. Default mark everywhere. |
| `logo-300x300.png` | The mark at 300×300, for profiles and directories. |
| `logo-stacked.svg`, `logo-stacked-300x300.png` | Mark above the name, 300×300 on white. |
| `logo-horizontal.svg` / `.png` | Mark beside the name, for light backgrounds. |
| `logo-horizontal-white.svg` | Mark beside the name, for blue or dark backgrounds. |
| `logo-glyph-blue.svg`, `logo-glyph-white.svg` | The A and waves without the tile, for small single-colour uses. |
| `banner.svg` | Source of the WordPress.org banners in `/.wordpress-org`. |

WordPress.org assets (upload to the SVN `assets/` folder, not the plugin):
`/.wordpress-org/icon-128x128.png`, `icon-256x256.png`, `icon.svg`,
`banner-772x250.jpg`, `banner-1544x500.jpg`.

## Colour

| Role | Name | Hex |
| --- | --- | --- |
| Primary | Atheer Blue | `#1E5BF0` |
| Base, dark backgrounds | Deep Blue | `#0B2A8A` |
| Accent, the airwaves | Signal Cyan | `#22D3EE` |
| Text on light | Ink | `#0A1633` |
| Light backgrounds | Mist | `#EAF6FD` |

Cyan is an accent: use it for the waves, highlights and the word "SMTP" on dark
backgrounds, never for body text on white (contrast is too low).

## Type

Inter Display Bold for "Atheer", SemiBold for "SMTP". Inter for supporting text. In
the WordPress admin the plugin uses the system font, like the rest of WordPress.

## Rules

- Keep clear space around the mark of at least the height of the inner wave.
- Don't recolour the waves, rotate the mark, or add effects.
- Smallest size: 16px for the tiled mark.

## Rebuilding

`python3 bin/brand/build.py <out-dir>` writes the SVGs (needs `fonttools` and Inter
installed); `node bin/brand/render.js <out-dir> banner.svg:banner-772x250.png:772:250 ...`
renders PNGs with Playwright.
