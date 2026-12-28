# BB Image Stamper (plugin folder)

This folder is the installable WordPress plugin. Released versions are on the [releases page](https://github.com/jasperfrontend/bb-image-stamper/releases).

For what the plugin does, how it works and how to develop it, see the [project README](../../../../README.md). This file covers releases and translations.

## Releases

Pushing a version tag such as `v0.2.0` makes GitHub Actions build a zip of this folder and publish it as a release, together with an update manifest. Sites running the plugin are offered the new version on their normal WordPress update screen; `includes/class-bbis-updater.php` handles that.

The version number lives in two places in `bb-image-stamper.php`, the `Version:` header and the `BBIS_VERSION` constant. Both must change together; the release build refuses to run otherwise.

Full steps: [Releases and updates](../../../../README.md#releases-and-updates) in the project README.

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

"Stack" appears twice: once as the module's name and once with the context `noun: one saved stack of layers` (the library's post type). Both are "Stapel" in Dutch, but other languages may need different words.

Regenerate with WP-CLI. LocalWP ships it; replace `wp` with the full PHP and phar call if it is not on your PATH.

```sh
# 1. Rebuild the template from the source
wp i18n make-pot . languages/bb-image-stamper.pot --slug=bb-image-stamper --domain=bb-image-stamper --exclude=tests,languages --headers='{"Report-Msgid-Bugs-To":""}'

# 2. Pull new or changed strings into each translation, then translate them
wp i18n update-po languages/bb-image-stamper.pot languages/

# 3. Compile
wp i18n make-mo languages/
wp i18n make-php languages/
```

To add a language, copy the `.pot` to `bb-image-stamper-{locale}.po`, set its `Language` and `Plural-Forms` headers, translate, then run step 3.
