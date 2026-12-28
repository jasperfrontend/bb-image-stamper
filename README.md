# BB Image Stamper

A Beaver Builder plugin for stacked images: colours and photos cut into shapes, with text on top.

The **Stack** module holds any number of layers. A layer is either a shape or text:

- A **shape layer** is a fill, a colour (with transparency) or a photo, cut out by a shape: a flat polygon with 3 to 12 sides, a 3D dodecahedron that you turn and position yourself, or no shape at all (the full square).
- A **text layer** is a heading and a paragraph, both optional.

Every layer has its own size, offset, rotation and opacity, and the layers can be put in any order. Whole stacks can be saved to a library and loaded into other modules.

Photos are never modified and nothing new is written to the media library. A photo layer is only a reference to the original attachment plus a few numbers: the square crop, the pose of the shape and its projected outline. The module renders every shape layer as an inline SVG, with a `<clipPath>` for photos.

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
- Beaver Builder 2.9 or newer (any edition that supports custom modules). Developed and tested with 2.11, including its iframe editor UI introduced in 2.9.

Without Beaver Builder the plugin still registers the stack library, but there is no module to place stacks with. On a Beaver Builder older than 2.9 the module is not registered either, because it relies on modules without a wrapper div (added in 2.9): admins get a notice in wp-admin, pages render without their stacks instead of crashing, and saved stacks stay in the library. The minimum is `BBIS_MIN_BB_VERSION` in `bb-image-stamper.php`.

## Installation

1. Download `bb-image-stamper-plugin.zip` from the [latest release](https://github.com/jasperfrontend/bb-image-stamper/releases/latest) and upload it through **Plugins > Add New > Upload Plugin**. Copying the `wordpress/wp-content/plugins/bb-image-stamper-plugin` folder into `wp-content/plugins/` works too.
2. Activate **BB Image Stamper**.
3. Open a page in Beaver Builder. The **Stack** module is listed under **Media**.

After that, new versions show up on the normal WordPress update screen, like any other plugin. See [Releases and updates](#releases-and-updates).

## Using it

### Building a stack

1. Add a **Stack** module and open its settings. It starts with one layer: a pentagon in a soft green.
2. Click a layer to edit it, or **Add** for a new one. The first layer in the list is at the back, the last one in front. Drag layers to restack them.
3. In a layer, pick its **Type**:
   - **Shape**: choose the **Fill** (a colour or a photo) and the **Shape** (a flat polygon with a number of sides, the 3D dodecahedron, or none for the full square).
   - **Text**: fill in a heading, a paragraph or both. An empty one takes no space. The **Text style** tab sets colours and typography.
4. On the **Position** tab, set the layer's size, offset, rotation and opacity. Offsets and size are percentages of the square. For text, size is the width of the text block.
5. Save the layer, then the module.

Layers without a label get one automatically in the list, such as "Pentagon, #a8c5c0".

### Framing photos and turning the dodecahedron

Photo layers and dodecahedron layers show an editor in the layer settings. Pick a drag mode:

- **Frame photo**: drag to choose which square part of the photo is used. The **Photo zoom** slider sets how much of the photo the square covers.
- **Rotate shape**: drag to turn the dodecahedron in 3D. Hold Shift while dragging to spin it around the viewing axis. **Reset rotation** returns to the starting pose.
- **Move shape**: drag to position the dodecahedron inside the square. **Shape size** sets its size.

Arrow keys work on the preview as well (hold Shift for bigger steps). Changes apply right away; there is nothing extra to press. The **Show 3D edges** setting draws the visible edges of the dodecahedron, in any colour and width.

### Global colours

Every colour field of a layer can use one of Beaver Builder's global colours: open the colour picker and choose one under **Presets**. When the global colour changes, every stack that uses it follows, also stacks in the library. Remove the global colour with the cross in the field to get a normal colour again. If a global colour is deleted, the layer goes back to the colour the field had before.

### Lighting the dodecahedron

A dodecahedron with a colour fill can have a light, so every visible face gets its own shade. Set **Light** to Yes under **Shape**:

- **Shadow colour** and **Light colour** are the two ends of the scale, with the fill colour in the middle. Leave them empty for a darker and a lighter version of the fill colour.
- **Light direction** is an angle in degrees: 135 is top left, 90 is top, 0 is right. The light stays where it is when the layer is rotated.

A lit dodecahedron ignores transparency in its colours. Use **Opacity** on the **Position** tab instead. Dodecahedrons made before 0.3.0 can be lit too.

### The stack library

The **Library** section under the layer list saves and loads whole stacks.

- **Load** replaces the module's layers with a copy of the chosen stack. Cancel the module settings to undo it. Later changes to the module do not change the library, and the other way round.
- **Save as new stack** saves the module's layers under the name you give.
- **Update chosen stack** overwrites the chosen stack with the module's layers.

All stacks are listed with a preview under **Media > Stacks** in wp-admin. Each stack's page shows the stack and a summary of its layers, front first, for example:

> **Top layer:** Heading "Hello world" in 25px bold Comic Sans MS<br>
> **Layer 2:** Colour #1daaff at 45%, shaped as a pentagon, rotated 12°<br>
> **Bottom layer:** photo-25.jpg cut out as a 600x600 square, shaped as a dodecahedron

Stacks can be renamed and deleted there. They are changed in Beaver Builder: load, edit, save again.

### Upgrading from older versions

0.2.5 starts fresh. Stack modules and library stacks saved by earlier versions are not converted: old modules no longer render, and old library items no longer show up. Rebuild them with the current module.

### Module settings

| Tab | Setting | What it does |
|---|---|---|
| Layers | Layer list | The layers, back to front, as described above. |
| Layers | Library | Load a stack from the library, or save the layers to it. |
| Display | Max width | Maximum width of the stack, per breakpoint. |
| Display | Alignment | Left, centre or right, per breakpoint. |
| Display | Link | Optional. Makes the whole square a link, with Beaver Builder's own link field (new window, nofollow, download). Not part of library stacks, so a loaded stack keeps the module's link. |

With a link, the square's wrapper is rendered as an `<a>` instead of a `<div>` (`BBIS_Stack_Module::get_link_attributes()`). It is a plain link, not Beaver Builder's scripted one from its Box module, because a stack never contains links of its own. The whole square is the hit area, including the transparent corners around a shape. While the builder is open the square is never a link, so a click still selects the module.

## How it works

### Geometry

`assets/js/bbis-geometry.js` holds the solid: 20 vertices, 12 pentagonal faces and 30 edges, all generated from the golden ratio. The shape's rotation is stored as a quaternion, so dragging never runs into gimbal lock.

Each frame the vertices are rotated and projected with a mild perspective onto the square. The clip outline is the convex hull of the projected vertices. A face counts as visible when it faces the camera, and an edge is drawn as visible when at least one of its two faces is. Hidden edges are shown dashed in the editor only, to help read the shape.

The same file runs in the browser and in Node, which is how it is tested.

### Light

Every visible face has a normal, the direction it looks in. The better that lines up with the direction of the light, the further the face moves from the shadow colour, through the fill colour, to the light colour. `BBIS_Layers::shades()` does this for the page and `BBISGeometry.shades()` for the editor's canvas, with the same numbers; `tests/light.test.js` checks that.

- Normals and light angles have y pointing up, so angles run counter-clockwise. Projected points have y pointing down.
- CSS rotates the whole layer clockwise, so the page adds the layer's rotation to the light angle. The canvas does not show that rotation and leaves it out.
- Colours that PHP cannot read, such as CSS variables, are mixed by the browser with `color-mix()`.
- Each face has a thin stroke in its own colour, which closes the hairline gaps between neighbouring faces.

### Stored data

Every name the plugin stores or sends starts with `bbis_` (`BBIS_Layers::PREFIX`): module settings, layer settings, tab and section IDs, and ajax parameters. Beaver Builder's own forms use plain names like `text`, `size` and `photo`, and its preview merges an open layer form into the module's settings (see below), so an unprefixed name can overwrite someone else's.

The module stores its layers in the `bbis_layers` setting, as Beaver Builder stores any repeated form: one settings object per layer. A shape layer that has been through the editor keeps the editor's result as JSON in its `bbis_stamp` setting:

```json
{
  "crop":    { "x": 0.3125, "y": 0, "w": 0.625, "h": 1 },
  "shape":   { "q": [0.95, 0.2, -0.25, 0.05], "cx": 0.5, "cy": 0.5, "r": 0.42 },
  "polygon": [[0.41, 0.12], [0.73, 0.18], "..."],
  "edges":   [[0.41, 0.12, 0.55, 0.30], "..."],
  "faces":   [{ "p": [[0.41, 0.12], "..."], "n": [-0.27, 0.59, 0.76] }, "..."]
}
```

- `crop` is the square, as fractions of the full photo's width (`x`, `w`) and height (`y`, `h`). Fractions make it independent of which image size is loaded. Without a crop, a photo layer uses the largest centred square.
- `shape` is what the editor needs to reopen the dodecahedron: rotation quaternion `q`, centre `cx`/`cy` and circumradius `r`, all relative to the square.
- `polygon` (the clip outline), `edges` (the visible edges) and `faces` (the visible faces, each with five corners `p` and its normal `n`) are computed in the editor. The server does no 3D projection; for a light it only compares directions. A dodecahedron layer that never went through the editor uses a default pose, precomputed in `BBIS_Layers::DEFAULT_SOLID` (a test checks it against the geometry code).
- Layers saved before 0.3.0 have no `faces` and render flat. The editor adds them when the light is switched on.
- After a save, Beaver Builder hands settings back with extra backslashes until the builder is reloaded. `BBIS_Stamps::decode()` and the editor remove them; without that, a reopened layer would fall back to the default pose.

A library stack is a private post of type `bbis_stack`, with its layers in the `_bbis_stack` meta field, in the same format. Layers are cleaned on save (`BBIS_Layers::clean()`): only the layer form's own settings are kept, and the editor's result is validated and clamped. Saving requires a nonce plus the `edit_posts` and `upload_files` capabilities.

### Rendering

The module outputs a square wrapper with one absolutely positioned element per layer, in list order and without any `z-index`. Positioned elements without a `z-index` paint in document order, so the order of the list is the order on screen. The wrapper isolates the stack (`isolation: isolate`), so nothing from outside can slide in between layers.

Each shape layer is an SVG with a `viewBox` of 0 to 1000: a polygon or rectangle for a colour, or an `<image>` clipped with a `<clipPath>` for a photo. A lit dodecahedron has one more polygon per visible face on top of its outline. The photo is placed so that the stored crop fills the viewBox. Edge lines use `vector-effect="non-scaling-stroke"` so their width is constant in screen pixels. Text layers are plain HTML.

Size, offset, rotation and opacity are written to the module's CSS file, per layer (`modules/bbis-stack/includes/frontend.css.php`), together with the text colours and typography.

For photos, the image size is picked automatically: the smallest registered size with the same aspect ratio as the original that still gives at least 1200 pixels across the crop, falling back to the full image. Hard-cropped sizes such as the thumbnail are skipped, because they would shift the crop.

### Beaver Builder integration

- The module lives in `modules/bbis-stack/`, slug `bbis-stack`. Beaver Builder's module guide asks for a prefixed module folder and file name, so it cannot clash with a core or third-party module. The module passes its own `url` and `dir`, because Beaver Builder's automatic path detection fails when the plugin folder is a symlink or junction.
- The module sets `include_wrapper` to `false`, as Beaver Builder's module guide recommends: there is no `fl-module-content` div, and `includes/frontend.php` prints the module's root element itself with `$module->render_attributes()`. That root carries both `fl-node-{id}` and `bbis-stamp-module`, so selectors for it are written as one compound selector (`.fl-node-{id}.bbis-stamp-module`, or `{node}.bbis-stamp-module` in a live preview). Margins from the Advanced tab apply to that root. There is no deprecated wrapped version.
- The layer list is a nested form (`bbis_layer`) in a field with `multiple` set, the same mechanism as Beaver Builder's own List module.
- Each row in the layer list shows the layer's label, or an automatic one ("Pentagon, #1daaff"). `js/settings.js` sets that text itself whenever a layer changes, because Beaver Builder only refreshes a row after its layer form is saved when the row had a `preview_text` value when the list was drawn (`ui-field-form.php` writes `data-preview-text` only then). New and unlabelled layers would otherwise keep their old text until the module is reopened.
- Beaver Builder's select toggles do not cascade (a toggle on a hidden select still shows its fields), so the fields that depend on more than one select are shown and hidden by the layer form's helper in `js/settings.js`.
- Two custom field types are registered through the `fl_builder_custom_fields` filter: `bbis-stamp-editor` (`fields/stamp-editor.php`), the editor inside a layer, and `bbis-stack-library` (`fields/stack-library.php`), the library controls.
- The editor reads the layer's fill, photo, shape and light straight from the layer form. Only its hidden result input has a `name`, so dragging never triggers Beaver Builder's preview refresh until a change is committed.
- While a layer form is open, Beaver Builder's preview sends the module form and the layer form as one set of settings, so a layer setting with the same name as a module setting overwrites it. A layer field named `type` once replaced the module's own type, and the module disappeared from the preview. Beaver Builder's field reference reserves `type` and `connection`; every name here has the `bbis_` prefix, so no layer setting can collide with a module setting.
- Beaver Builder only collects photo previews for a module's top-level photo fields, not for photos inside a nested form. The module fills in each layer's `bbis_photo_src` itself, so the thumbnails show.
- Since Beaver Builder 2.9 the settings panel runs in the top window while the layout renders in an iframe. The editor scripts are therefore enqueued on `fl_builder_ui_enqueue_scripts` (the top window), and also on `wp_enqueue_scripts` while the builder is active, which covers the legacy single-window UI.
- Global colours are CSS variables that Beaver Builder only defines in the layout's iframe, so the editor looks them up there to draw them on its canvas.
- A picked global colour is a Beaver Builder field connection: the layer's `connections` setting holds the colour's ID, and the field keeps its old value. `BBIS_Colors` turns connections into colours itself, because Beaver Builder skips the connections of a repeated form when its first item has none, and because library previews in wp-admin never pass through Beaver Builder. The result is the colour's CSS variable with its current value as the fallback, as wp-admin does not define the variables.
- The editor UI reuses Beaver Builder's own classes and CSS variables (button group, field description, panel colours), so it follows the builder's light and dark themes.

### Ajax endpoints

All go through `admin-ajax.php`, with the `bbis_editor` nonce in the `bbis_nonce` parameter. Other parameters are prefixed too: `bbis_id`, `bbis_title`, `bbis_layers`.

| Action | Purpose |
|---|---|
| `bbis_editor_image` | A photo's display URL and original dimensions, for the editor. |
| `bbis_list_stacks` | Stack IDs and titles for the library dropdown. |
| `bbis_get_stack` | One stack's layers. |
| `bbis_save_stack` | Create a stack, or update one when a `bbis_id` is passed. |

## Repository layout

```
.
├── README.md                     this file
├── .env.example                  local site URL and test credentials (copy to .env)
├── .github/workflows/release.yml builds and publishes a release for every version tag
├── bin/build-release.py          builds the release zip and update manifest
└── wordpress/wp-content/plugins/bb-image-stamper-plugin/
    ├── bb-image-stamper.php      plugin header, bootstrap, text domain
    ├── includes/
    │   ├── class-bbis-layers.php layer settings, validation, rendering, summaries
    │   ├── class-bbis-stacks.php stack library: post type, storage, wp-admin screens
    │   ├── class-bbis-stamps.php editor result validation, image helpers
    │   ├── class-bbis-ajax.php   ajax endpoints
    │   ├── class-bbis-assets.php editor scripts, styles and translated strings
    │   └── class-bbis-updater.php updates from GitHub releases
    ├── fields/stamp-editor.php   template for the editor inside a layer
    ├── fields/stack-library.php  template for the library controls
    ├── modules/bbis-stack/       the Stack module
    │   ├── bbis-stack.php        module class, settings form and layer form
    │   ├── includes/frontend.php markup
    │   ├── includes/frontend.css.php  per-instance CSS (layout, each layer's position and text style)
    │   ├── css/frontend.css
    │   ├── js/settings.js        layer form logic, editor, library, automatic labels
    │   └── icon.svg
    ├── assets/
    │   ├── js/bbis-geometry.js   dodecahedron math (browser and Node)
    │   ├── js/bbis-editor.js     the interactive editor
    │   └── css/bbis-editor.css   editor layout
    ├── languages/                .pot template and translations
    └── tests/                    geometry and light tests, and a check of the default dodecahedron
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

Planned:

- **Choose the number of sides of the 3D solid**, instead of always a dodecahedron.
- **Clip a whole stack** to one shape's outline, if it turns out to be needed.

Smaller items:

- **More room to edit.** In Beaver Builder's default panel size the editor fills the visible area. A larger pop-out editor would help.
- **Image resolution.** The 1200 pixel target for picking an image size is a first guess and may need tuning, or a setting.

## License

GPL-2.0-or-later, like WordPress and Beaver Builder.
