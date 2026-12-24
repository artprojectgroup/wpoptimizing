# Interface icons

The SVG files in this folder are copied unmodified from the WordPress icon library
(`@wordpress/icons`, Gutenberg `packages/icons/src/library`): the set WordPress 7.2 redrew, with
strokes, for the admin menu and toolbar. WordPress itself ships only part of it
(`wp-includes/images/icon-library`); the plugin needs a few more drawn the same way.

- Origin: https://github.com/WordPress/gutenberg/tree/trunk/packages/icons — at the commit pinned
  in `tools/icon-source.txt`.
- Licence: GPL-2.0-or-later, the same as WordPress and this plugin.

Do not edit them by hand. The Dashicon → icon table lives in `wpoptimizing_icon_map()`
(`includes/icons.php`); after changing it, refresh this folder with
`python3 tools/sync-icons.py` (to update the set, change the commit in `tools/icon-source.txt`).
