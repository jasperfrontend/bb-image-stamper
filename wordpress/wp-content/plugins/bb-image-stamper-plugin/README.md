# BB Image Stamper (plugin folder)

This folder is the installable WordPress plugin. Copy it to `wp-content/plugins/` or zip it up and upload it.

For what the plugin does, how it works and how to develop it, see the [project README](../../../../README.md). This file covers releases and translations.

## Releases (planned)

Not built yet. The intended setup:

- Each release is a versioned zip of this folder, built by GitHub Actions when a version tag is pushed.
- Sites running the plugin see the new version on their normal WordPress update screen and can update from there.
- The version number lives in two places in `bb-image-stamper.php`, the `Version:` header and the `BBIS_VERSION` constant, and both must change together.

## Translations

All user-facing text uses the `bb-image-stamper` text domain, including the editor's JavaScript strings, which PHP passes in through `wp_localize_script`. Translation files live in `languages/`:

| File | What it is |
|---|---|
| `bb-image-stamper.pot` | Template with every translatable string. Regenerate it after changing text. |
| `bb-image-stamper-{locale}.po` | A translation, editable in Poedit, Loco Translate or a text editor. |
| `bb-image-stamper-{locale}.mo` | Compiled `.po`, read by WordPress. |
| `bb-image-stamper-{locale}.l10n.php` | Compiled `.po` in the faster PHP format of WordPress 6.5 and newer. WordPress uses it before the `.mo`. |

Shipped so far: `nl_NL`.

Translations in `wp-content/languages/plugins/` override the files bundled here.

"Stamp" is both a noun and a verb, so it carries a context: `noun: one saved stamp` (the tab title and post type name) or `verb: button that saves the photo + shape`. They are translated separately.

Regenerate with WP-CLI. LocalWP ships it; replace `wp` with the full PHP and phar call if it is not on your PATH.

```sh
# 1. Rebuild the template from the source
wp i18n make-pot . languages/bb-image-stamper.pot --domain=bb-image-stamper --exclude=tests,languages --headers='{"Report-Msgid-Bugs-To":""}'

# 2. Pull new or changed strings into each translation, then translate them
wp i18n update-po languages/bb-image-stamper.pot languages/

# 3. Compile
wp i18n make-mo languages/
wp i18n make-php languages/
```

To add a language, copy the `.pot` to `bb-image-stamper-{locale}.po`, set its `Language` and `Plural-Forms` headers, translate, then run step 3.
