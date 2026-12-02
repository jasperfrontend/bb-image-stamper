# BB Image Stamper

A Beaver Builder plugin that cuts a photo into the shape of a 3D dodecahedron.

You pick or upload a photo, frame a square part of it, then turn, move and size a dodecahedron on top of it. Press **Stamp** and the result is saved as a reusable stamp. A **Stamped Image** module places it on the page: the photo, clipped to the outline of the shape, optionally with the visible 3D edges drawn over it.

The photo itself is never modified. Nothing new is written to the media library. A stamp is only a reference to the original attachment plus a few numbers: the square crop, the rotation and position of the shape, and its projected outline. The module renders those as an inline SVG with a `<clipPath>`, so stamped images only exist through this plugin.

## Contents

- [Requirements](#requirements)
- [Installation](#installation)
- [Using it](#using-it)
- [How it works](#how-it-works)
- [Repository layout](#repository-layout)
- [Development](#development)
- [Releases and updates](#releases-and-updates)
- [Translations](#translations)
- [Roadmap](#roadmap)
- [License](#license)

## Requirements

- WordPress 6.4 or newer
- PHP 7.4 or newer
- Beaver Builder (any edition that supports custom modules). Developed and tested with 2.11.1, including its iframe editor UI introduced in 2.9.

Without Beaver Builder the plugin still registers the stamp library, but there is no module to place stamps with.

## Installation

1. Download `bb-image-stamper-plugin.zip` from the [latest release](https://github.com/jasperfrontend/bb-image-stamper/releases/latest) and upload it through **Plugins > Add New > Upload Plugin**. Copying the `wordpress/wp-content/plugins/bb-image-stamper-plugin` folder into `wp-content/plugins/` works too.
2. Activate **BB Image Stamper**.
3. Open a page in Beaver Builder. The **Stamped Image** module is listed under **Media**.

After that, new versions show up on the normal WordPress update screen, like any other plugin. See [Releases and updates](#releases-and-updates).

## Using it

### Making a stamp

1. Add a **Stamped Image** module and open its settings.
2. Click **Choose photo**. The standard media dialog opens, so you can pick an existing photo or upload a new one.
3. Shape the stamp in the preview. Pick a drag mode first:
   - **Frame photo**: drag to choose which square part of the photo is used. The **Photo zoom** slider sets how much of the photo the square covers.
   - **Rotate shape**: drag to turn the dodecahedron in 3D. Hold Shift while dragging to spin it around the viewing axis. **Reset rotation** returns to the starting pose.
   - **Move shape**: drag to position the shape inside the square.

   **Shape size** sets the size of the dodecahedron. Arrow keys work on the preview as well (hold Shift for bigger steps).
4. Give the stamp a name and press **Stamp**. The page preview updates straight away.
5. Save the module as usual.

If you try to save the module while the preview has changes that were not stamped yet, the first Save is held back with a warning. Press **Stamp** to keep the changes, or Save again to discard them.

### The stamp library

Every stamp is stored once and can be used on any number of pages. The dropdown at the top of the editor lists all stamps. Pick one to place it, or pick **New stamp** to start over.

Pressing **Stamp** on an existing stamp updates it everywhere it is used. The editor says so whenever a saved stamp is loaded. Use **Save as new** to keep the original and save your changes as a separate stamp.

All stamps are listed with a preview under **Media > Stamps** in wp-admin, where they can be renamed or deleted. New stamps can only be made from the module.

### Module settings

| Tab | Setting | What it does |
|---|---|---|
| Stamp | Stamp editor | Photo, framing, shape and the stamp library, as described above. |
| Display | Show 3D edges | Draws the visible edges of the dodecahedron over the photo. |
| Display | Edge colour, Edge width | Colour (with transparency) and line width in pixels. The width stays the same at any image size. |
| Display | Max width | Maximum width of the stamped image, per breakpoint. |
| Display | Alignment | Left, centre or right, per breakpoint. |
| Display | Alt text | Accessible description. Leave it empty to use the photo's alt text from the media library. |

## How it works

### Geometry

`assets/js/bbis-geometry.js` holds the solid: 20 vertices, 12 pentagonal faces and 30 edges, all generated from the golden ratio. The shape's rotation is stored as a quaternion, so dragging never runs into gimbal lock.

Each frame the vertices are rotated and projected with a mild perspective onto the square. The clip outline is the convex hull of the projected vertices. A face counts as visible when it faces the camera, and an edge is drawn as visible when at least one of its two faces is. Hidden edges are shown dashed in the editor only, to help read the shape.

The same file runs in the browser and in Node, which is how it is tested.

### Stored data

A stamp is a private post of type `bbis_stamp`, with its data in the `_bbis_stamp` meta field:

```json
{
  "v": 1,
  "attachment_id": 123,
  "crop":    { "x": 0.3125, "y": 0, "w": 0.625, "h": 1 },
  "shape":   { "q": [0.95, 0.2, -0.25, 0.05], "cx": 0.5, "cy": 0.5, "r": 0.42 },
  "polygon": [[0.41, 0.12], [0.73, 0.18], "..."],
  "edges":   [[0.41, 0.12, 0.55, 0.30], "..."]
}
```

- `crop` is the square, as fractions of the full photo's width (`x`, `w`) and height (`y`, `h`). Fractions make the stamp independent of which image size is loaded.
- `shape` is what the editor needs to reopen the stamp: rotation quaternion `q`, centre `cx`/`cy` and circumradius `r`, all relative to the square.
- `polygon` (the clip outline) and `edges` (the visible edges) are computed in the editor when you press Stamp, so the server never has to do any 3D math.

Everything is validated and clamped on save (`BBIS_Stamps::sanitize()`), and saving requires a nonce plus the `edit_posts` and `upload_files` capabilities.

### Rendering

`BBIS_Stamps::render_svg()` outputs a square SVG with a `viewBox` of 0 to 1000. The photo is placed as an `<image>` so that the stored crop fills the viewBox, and it is clipped with a `<clipPath>` built from the polygon. Edge lines use `vector-effect="non-scaling-stroke"` so their width is constant in screen pixels.

The image size is picked automatically: the smallest registered size with the same aspect ratio as the original that still gives at least 1200 pixels across the crop, falling back to the full image. Hard-cropped sizes such as the thumbnail are skipped, because they would shift the crop.

### Beaver Builder integration

- The module lives in `modules/image-stamper/` and has the slug `image-stamper`. It passes its own `url` and `dir`, because Beaver Builder's automatic path detection fails when the plugin folder is a symlink or junction.
- The editor is a custom field type, `bbis-stamp-editor`, registered through the `fl_builder_custom_fields` filter. Its markup is an Underscore template in `fields/stamp-editor.php`.
- Since Beaver Builder 2.9 the settings panel runs in the top window while the layout renders in an iframe. The editor scripts are therefore enqueued on `fl_builder_ui_enqueue_scripts` (the top window), and also on `wp_enqueue_scripts` while the builder is active, which covers the legacy single-window UI.
- Only the hidden stamp ID input triggers Beaver Builder's preview refresh. The editor's own controls have no `name` and stop their `change` events, so dragging and sliding never cause a refresh.
- The editor UI reuses Beaver Builder's own classes and CSS variables (button group, field description, error colour, panel colours), so it follows the builder's light and dark themes.

### Ajax endpoints

All go through `admin-ajax.php` with the `bbis_editor` nonce.

| Action | Purpose |
|---|---|
| `bbis_list_stamps` | Stamp IDs and titles for the library dropdown. |
| `bbis_get_stamp` | One stamp's data plus its photo URL and dimensions. |
| `bbis_save_stamp` | Create a stamp, or update one when an `id` is passed. |

## Repository layout

```
.
├── README.md                     this file
├── .env.example                  local site URL and test credentials (copy to .env)
├── .github/workflows/release.yml builds and publishes a release for every version tag
├── bin/build-release.py          builds the release zip and update manifest
├── docs/v2.md                    plan for the next major version
└── wordpress/wp-content/plugins/bb-image-stamper-plugin/
    ├── bb-image-stamper.php      plugin header, bootstrap, text domain
    ├── includes/
    │   ├── class-bbis-stamps.php post type, validation, SVG rendering, admin list
    │   ├── class-bbis-ajax.php   ajax endpoints
    │   ├── class-bbis-assets.php editor scripts, styles and translated strings
    │   └── class-bbis-updater.php updates from GitHub releases
    ├── fields/stamp-editor.php   template for the bbis-stamp-editor field
    ├── modules/image-stamper/    the Stamped Image module
    │   ├── image-stamper.php     module class and settings form
    │   ├── includes/frontend.php markup
    │   ├── includes/frontend.css.php  per-instance CSS (width, alignment)
    │   ├── css/frontend.css
    │   ├── js/settings.js        attaches the editor to the settings form
    │   └── icon.svg
    ├── assets/
    │   ├── js/bbis-geometry.js   dodecahedron math (browser and Node)
    │   ├── js/bbis-editor.js     the interactive editor
    │   └── css/bbis-editor.css   editor layout
    ├── languages/                .pot template and translations
    └── tests/geometry.test.js    geometry tests
```

`local/` (the LocalWP site), `dist/` (local release builds), `.env`, `.idea/` and `docs/private/` are ignored by git.

## Development

### Local site

Development runs on a [LocalWP](https://localwp.com/) site with Beaver Builder installed. The site lives in `local/`, and the plugin folder is linked into it, so edits in this repository are live:

```powershell
New-Item -ItemType Junction `
  -Path   local\app\public\wp-content\plugins\bb-image-stamper-plugin `
  -Target wordpress\wp-content\plugins\bb-image-stamper-plugin
```

Copy `.env.example` to `.env` and fill in the site URL and a test user. `WP_APP_PASS` is an application password for `WP_USER`, used for REST API calls. The `.env` file has Windows line endings, so strip `\r` when loading it from a POSIX shell.

Things worth knowing about this setup:

- **Laravel Herd** listens on `127.0.0.1:443` and answers for `.local` hosts with its own certificate. Quit Herd while working on the LocalWP site.
- **Firefox** does not accept LocalWP's self-signed certificate even after LocalWP trusts it in Windows. Accept the warning once per site; Firefox remembers the exception.
- `WP_DEBUG` and `WP_DEBUG_LOG` are on in the local `wp-config.php`. Notices go to `local/app/public/wp-content/debug.log`.
- Asset URLs carry the file's modification time in their version, so edited scripts and styles are never served from cache.

### Tests and checks

Run these from the plugin folder.

```sh
# Geometry: solid structure, rotations, and that the clip outline matches the
# true silhouette for 200 random orientations
node --test tests/*.test.js

# PHP syntax (LocalWP's PHP works fine for this)
php -l bb-image-stamper.php
```

## Releases and updates

The repository is public, and that is what makes updates work without any account, key or extra plugin.

### How sites get updates

The plugin header sets `Update URI` to this repository. WordPress (5.8 and newer) then never confuses the plugin with something on wordpress.org, and asks the plugin itself whether there is an update, through the `update_plugins_github.com` filter. `BBIS_Updater` answers by reading the manifest of the latest release:

```
https://github.com/jasperfrontend/bb-image-stamper/releases/latest/download/bb-image-stamper.json
```

That URL is a plain download redirect, not a GitHub API call, so the API rate limit does not apply. The answer is cached for six hours (30 minutes after a failed check), and **Check again** on Dashboard > Updates clears the cache. The update then installs like any other plugin, WordPress auto-updates included, and **View details** shows the release notes.

The manifest is only trusted when its download link points at a release asset of this repository.

### Making a release

1. Raise the version in `bb-image-stamper.php`, in both the `Version` header and `BBIS_VERSION`. Update `Tested up to` when needed.
2. Commit, then tag and push:

   ```sh
   git tag v0.2.0
   git push origin main v0.2.0
   ```

3. The [Release workflow](.github/workflows/release.yml) then:
   - runs the geometry tests and a PHP syntax check on PHP 7.4, the oldest supported version;
   - stops if the tag, the `Version` header and `BBIS_VERSION` disagree;
   - builds `bb-image-stamper-plugin.zip` (without the tests) and `bb-image-stamper.json`;
   - publishes a GitHub release with both files and generated release notes.

Tags with a suffix, such as `v0.2.0-beta.1`, become pre-releases. Pre-releases are never "latest", so sites do not receive them.

To check a release build locally first:

```sh
python bin/build-release.py --tag v0.2.0
```

This writes the zip and manifest to `dist/`.

## Translations

All text uses the `bb-image-stamper` text domain, including the editor's JavaScript strings, which PHP passes in through `wp_localize_script`. The template and translations are in `languages/`; Dutch (`nl_NL`) ships with the plugin.

The plugin README has the regeneration commands: [`wordpress/wp-content/plugins/bb-image-stamper-plugin/README.md`](wordpress/wp-content/plugins/bb-image-stamper-plugin/README.md#translations).

## Roadmap

The next major version is planned in [docs/v2.md](docs/v2.md):

- **Choose the number of sides**, instead of always a dodecahedron.
- **Edit stamps from wp-admin**, and possibly make them open in Beaver Builder like pages. That document also explains why Beaver Builder cannot open stamps today.

Smaller items:

- **More room to edit.** In Beaver Builder's default panel size the preview fills the visible area and the Stamp button sits below the fold. A larger pop-out editor would help.
- **Image resolution.** The 1200 pixel target for picking an image size is a first guess and may need tuning, or a setting.

## License

GPL-2.0-or-later, like WordPress and Beaver Builder.
