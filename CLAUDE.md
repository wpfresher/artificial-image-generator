# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Commands

**Development:**
```bash
npm run start          # Webpack dev mode with file watching
npm run build          # Compile SCSS/JS assets + generate .pot translation file
```

**Linting:**
```bash
npm run lint:js        # Lint JavaScript
npm run lint:css       # Lint CSS/SCSS
npm run format         # Auto-format code via wp-scripts
```

**Distribution:**
```bash
npm run build && npm run plugin-zip   # Build assets, then create the distribution ZIP
```

**PHP i18n:**
```bash
composer run makepot   # Regenerate languages/artificial-image-generator.pot
```

**PHP code standards:** `phpcs.xml` enforces the "WpFresher" ruleset with text domain `artificial-image-generator`.

**Tests:**
```bash
bin/install-wp-tests.sh <db-name> <db-user> <db-pass> [db-host] [wp-version]   # once; use a dedicated DB, it gets emptied
composer test                                                                 # PHPUnit (tests/test-*.php)
npm run test:e2e                                                              # Playwright (tests/e2e), see below
```

End-to-end tests start a throwaway WordPress Playground site with the plugin mounted (no Docker;
`AIMG_E2E_CHANNEL=chrome` uses an installed Chrome). Playground's FreeType draws no text, so the
canvas/GD parity spec only runs against a real site: CI sets `AIMG_E2E_URL` to WordPress on PHP's built-in
server. Never point `AIMG_E2E_URL` at a site with real data: the specs create posts, templates and images.

`tests/test-readme.php` keeps `readme.txt` under WordPress.org's limits: the Details tab (Description plus every custom `==`
section) under 2,500 words, FAQ and Changelog under 5,000 each.

**CI** (`.github/workflows/ci.yml`) runs phpcs, `wp-scripts lint-js src/js`, `wp-scripts lint-style`,
the asset build, PHPUnit (PHP 7.4, 8.3, 8.4) and the Playwright suite on every PR. `npm run build` also regenerates the `.pot`;
for asset-only rebuilds during development use `npx wp-scripts build --webpack-src-dir=src`.

## Architecture

### Entry Point & Bootstrap

`artificial-image-generator.php` loads the Composer PSR-4 autoloader then calls `artificial_image_generator()`, which returns the `Plugin` singleton via `Plugin::create()`. The singleton fires three hooks: `admin_notices` (flash notices), `init` (class instantiation), and `admin_menu` (admin UI registration).

**PSR-4 namespace:** `ArtificialImageGenerator\`

### Core Classes

| Class | File | Role |
|---|---|---|
| `Plugin` | `includes/Plugin.php` | Singleton bootstrap; defines `AIMG_*` constants; manages flash notice queue |
| `Api` | `includes/Api.php` | **Stable integration contract** (`AIMG_API_VERSION`, used by the Sokket MCP connector): `templates()`, `summary()`, `render()` (any merge tag overridable, never outbound, refuses `stock`/`ai` layers), `import()` (uploads-only path, provenance `source`). Wrappers: `aimg_render_template()`, `aimg_import_rendered_image()`, `aimg_get_template_summary()`, `aimg_get_template_summaries()`. Change a signature or return shape only together with `Api::VERSION`; `tests/test-api.php` |
| `PostTypes` | `includes/PostTypes.php` | Registers the hidden `aimg_template` custom post type |
| `Generator` | `includes/Generator.php` | `generate_for_post()` (all methods), template rendering, `generate_ai()`, Media Library import; stamps provenance meta |
| `PromptBuilder` | `includes/PromptBuilder.php` | Builds AI prompts from a post: prompt template + merge tags, style presets, negative instructions |
| `Queue` | `includes/Queue.php` | Background jobs for AI featured images: started at once by a non-blocking loopback (`aimg_run_job`, single-use token), with Action Scheduler or WP-Cron as backup; atomic queued→running claim; status in post meta |
| `Bulk\Runner` / `Bulk\RestController` | `includes/Bulk/` | Bulk Generate for existing posts: one run in option `aimg_bulk_run` (queue of IDs), timed batches (`aimg_bulk_batch`, Action Scheduler or WP-Cron) under the `aimg_bulk_lock` option lock, loopback kick while the page polls `GET /bulk`; waits on `aimg_rate_limited`; skips posts with a thumbnail or `_aimg_disable_auto` unless `replace`; never deletes old images. REST `/bulk`, `/bulk/preview`, `/bulk/{pause|resume|cancel|clear}` (`aimg_bulk_capability`); add-ons: `aimg_bulk_start_args`, JS `aimg.bulk.panels` and `aimg.bulk.filterActions` from `aimg_enqueue_bulk` |
| `Admin\Bulk` | `includes/Admin/Bulk.php` | Bulk Generate page (`aimg-bulk`), mounts the React app on `#aimg-bulk` |
| `Admin\Setup` | `includes/Admin/Setup.php` | First-run setup (`aimg-setup`, no menu item; React app `src/js/setup/` on `#aimg-setup`): method (template / AI→template / stock→template), post types, key, design, preview via `/templates/{id}/preview`; saves through `POST /settings`, then `POST /setup/done`. Fresh installs get option `aimg_setup_pending` → notice on the dashboard, Plugins and plugin pages until finished or dismissed; "Run setup" button in Settings |
| `Templates\Installer` | `includes/Templates/Installer.php` | First activation only (`aimg_version` absent): option `aimg_install_starter` → on `init` creates the published "Classic centered" starter when the site has no templates |
| `Admin\PostList` | `includes/Admin/PostList.php` | Post lists of types with thumbnails: "Image" column (thumb + Template/AI/Stock badge from `_aimg_generated_data`, queue status), "Generate/Regenerate image" row action (`admin_post_aimg_regenerate`; inline for templates, `Queue::enqueue( …, true )` for remote methods), "Regenerate featured images" bulk action → `Runner::start()` with `ids` + `replace` |
| `Providers\*` | `includes/Providers/` | `ProviderInterface`, `Result`, `OpenAI`, `Gemini` (Interactions API, one image per request), `Registry` (`aimg_providers` filter); setting `ai_provider` picks one, `aimg_get_ai_model()` reads its model (`api_model` for OpenAI, `{id}_model` otherwise); added providers get `{id}_key` / `{id}_model` fields automatically (`Settings::extra_provider_fields()`, optional `get_key_url()`); `aimg_ai_provider_chain` filters the providers `generate_ai()` tries in turn |
| `Stock\*` | `includes/Stock/` | Stock photos: `Unsplash`, `Pexels`, `Pixabay` (base `Provider`: key from `AIMG_{ID}_KEY` or `{id}_key` setting, cached GETs; Pixabay 24 h as its terms require), `Registry` (`aimg_stock_providers`; `key_mode()` required / optional / none), `AggregateInterface` (searches several libraries, `resolve()` gives the real photo), `Importer` (allowlisted hosts, size/type check, reuse by `_aimg_stock_key`, credit in caption + `_aimg_stock_data`), `Keywords`, `RestController` (`/stock`, `/stock/keywords`, `/stock/{p}/search`, `/import`, `/test`) |
| `AltText` / `Providers\TextClient` | `includes/AltText.php` | AI alt text (OpenAI or Gemini vision, models in `TextClient::MODELS`): REST `/alt-text` (count + batch IDs) and `/alt-text/{id}`, bulk panel on Bulk Generate, button in media details, filter "Missing alt text"; uses the AI quota |
| `Optimise\Editor` | `includes/Optimise/Editor.php` | Convert, crop, resize, watermark, focal point: `apply( $id, $changes )` stores a recipe (`_aimg_edits`) and always redraws from the untouched original (`_aimg_original`) into a new file; `restore()` is exact. Never overwrite or delete the original. A format-only change that is not smaller is refused (`aimg_not_smaller`, remembered in `_aimg_optimise_skipped`); a file replaced by something else becomes the new original (`is_edited()` false) |
| `Optimise\Crop` / `Watermark` / `Content` | `includes/Optimise/` | Crop drawing and focal point filters for WordPress's cropped sizes / the mark (`_aimg_watermarked` holds the settings hash) / swaps original URLs for the edited file in `the_content` (by `wp-image-{id}`); posts are never rewritten |
| `Optimise\RestController` / `Optimise\Usage` | `includes/Optimise/` | `/optimise` (IDs per task, worked through by the page one request at a time), `/optimise/{id}` / whether anything on the site uses an image (`aimg_image_is_used`) |
| `Admin\Optimise` / `Admin\Cleanup` | `includes/Admin/` | Optimize Images page (`aimg-optimise`, React app `src/js/optimise/`) and the image editor modal in media details (`src/js/image-editor/`, JS filters `aimg.optimise.panels`, `aimg.editor.tools`) / REST `/cleanup`: unused generated images older than a day, each re-checked before it is deleted |
| `Social` / `Compat\Seo` | `includes/Social.php` | 1200×630 og:image per post in `uploads/aimg-social/` (meta `_aimg_social_image`), made by cron action `aimg_make_social_image` on publish/update or first visit; tags through Yoast, Rank Math, AIOSEO, SEOPress or printed directly |
| `Archives` / `Admin\Archives` | `includes/Archives.php` | Term and author images (meta `_aimg_archive_image`), pattern `aimg/archive-image`, shortcode `[aimg_archive_image]` |
| `Naming` / `Compat\WooCommerce` | `includes/` | File name and title patterns for new images / category image in place of WooCommerce's placeholder |
| `Rendering\Hybrid` | `includes/Rendering/Hybrid.php` | `stock` / `ai` layer sources: fetched only inside `Hybrid::fetching()` (generation), cached per post in `_aimg_hybrid_images`; previews and the Studio use a GD-made sample in `uploads/aimg-cache/` |
| `Templates\Migrator` | `includes/Templates/Migrator.php` | Background migration of 1.x templates to v2, rerun on every version change; since 2.0.0 every template is migrated (`migrate( $id, true )`), ones that are not byte-identical per color × overlay are listed in `changed` (option `aimg_templates_migrated`) and in Site Health until saved in the Studio |
| `GenerateImages` | `includes/GenerateImages.php` | Hooks `wp_after_insert_post`; auto-generates featured images when none exists (per-post opt-out `_aimg_disable_auto`) |
| `RestAPI` | `includes/RestAPI.php` | `aimg/v1/generate`, `/templates`, `/templates/{id}/preview`, `/prompt`, `/status/{post}`, `/featured/{post}` |
| `Templates\RestController` | `includes/Templates/RestController.php` | Template CRUD (`POST /templates`, `GET/PUT/PATCH/DELETE /templates/{id}`), `POST /templates/preview` (unsaved document → data URI, 60/min per user), `GET /capabilities`; capability filter `aimg_manage_templates_capability` (default `manage_options`) |
| `Admin\Admin` | `includes/Admin/Admin.php` | Admin menu, page routing (list / add / edit), script enqueuing; `sidebar()` prints `views/sidebar.php` (layout `.aimg-layout` in `admin.scss`) on Templates, Bulk and Settings; `sidebar_counts()` (transient `aimg_sidebar_counts`); `pro_prompt_url( $id )` for the dismissible Pro tips (`PRO_PROMPTS`, user meta `aimg_dismissed_prompts`, `POST /prompts/{id}/dismiss`, JS `components/pro-tip.js`) |
| `Admin\Notices` / `Admin\ReviewRequest` | `includes/Admin/` | Notice framework (filter `aimg_admin_notices`; keys `screens`, `condition`, `hide_with_offers`…; per-user dismissal in user meta `aimg_notice_*`); review request after 10 generated images or a bulk run of 5, not in the first 7 days (`aimg_installed_time`) |
| `Abilities` | `includes/Abilities.php` | WP 6.9+ Abilities API: `image-generator/list-templates`, `render-template`, `generate-featured-image` (shares `RestAPI::generate_featured()` / `can_generate_featured()`) |
| `Admin\Settings` | `includes/Admin/Settings.php` | Settings app: `schema()` (tabs + fields, `show_if`, filter `aimg_settings_schema`), `values()` (API keys never included), `save()`, `sanitize_settings()` (still the `register_setting` sanitizer) |
| `Admin\SettingsController` | `includes/Admin/SettingsController.php` | `GET/POST aimg/v1/settings` (`manage_options`); empty API key fields keep the key, `remove_{id}` clears it |
| `Admin\Actions` | `includes/Admin/Actions.php` | Template list actions (duplicate, set default, export, delete) via `admin_post_aimg_template_action` |
| `Admin\Editor` | `includes/Admin/Editor.php` | Enqueues the block editor integration |
| `Admin\MediaLibrary` | `includes/Admin/MediaLibrary.php` | Enqueues the generator modal on `upload.php` / `media-new.php`; "Made by Image Generator" filter (`aimg_generated`, list + grid) and Made by field |
| `Templates\Starters` | `includes/Templates/Starters.php` | Starter designs for new templates (`aimg_template_starters`) |
| `Templates\Schema` | `includes/Templates/Schema.php` | Template document v2 and its sanitizer; layer type registry (`aimg_template_layers`) |
| `Templates\Repository` | `includes/Templates/Repository.php` | v2 document in `_aimg_template_data`, the only thing templates render from; a template without one is migrated when read |
| `Templates\Migration` | `includes/Templates/Migration.php` | Builds v2 documents from 1.x meta (`from_template`) or render args (`from_render_args`, the bridge `aimg_generate_thumbnail()` uses) |
| `Rendering\GdRenderer` | `includes/Rendering/GdRenderer.php` | Draws a document layer by layer; `save()` writes PNG/JPEG/WebP into uploads |
| `Rendering\Layers\*` | `includes/Rendering/Layers/` | One class per layer type (`sanitize()` + `draw()`): `Background`, `Image`, `Overlay`, `Text`, `Shape`, `Pattern`, `Frame` |
| `Rendering\Paint` / `Rendering\Images` | `includes/Rendering/` | Gradients, supersampled shapes, masks, opacity, rotated compositing, adjustments / image sources (incl. post, logo, local avatar), loading and fitting |
| `Templates\MergeTags` | `includes/Templates/MergeTags.php` | `{title}` … `{custom_field:key}` (protected meta excluded), one-pass replace, `showIf` conditions; filter `aimg_merge_tags` |
| `Rendering\TextLayout` | `includes/Rendering/TextLayout.php` | `wrap()` (the 1.x title wrapping) and `fit()` (shrink to a box, max lines, ellipsis) |

### Data Model

Templates are stored as the hidden CPT `aimg_template`. A template saved in the Template Studio holds a
v2 document in `_aimg_template_data` (`Templates\Repository`). The Studio is the only editor (the
classic form was removed in 1.7.1). Since 2.0.0 templates render only from that document: 1.x templates
are migrated in the background on upgrade and on first read (`Templates\Migrator`), and their 1.x meta is
kept for downgrades (Settings → General can remove it from templates that draw the same, `Migrator::remove_legacy()`) but only `Migration::from_template()` reads it. The 1.x meta on each
template post: `_aimg_bg_colors` (comma separated list, one picked at random per render),
`_aimg_width`, `_aimg_height`, `_aimg_title_font_size`, `_aimg_is_overlay_image`,
`_aimg_overlay_images` (JSON array of attachment IDs), `_aimg_overlay_position`, and
`_aimg_preview_image_url`.

1.x templates have **no text color of their own**: they use the site-wide `default_text_color` (and
`default_bg_color` when they have no colors). Building a v2 document (Studio save, duplicate, 1.8.0
migration) writes the current values into it, so afterwards those settings only seed new templates.

Generated attachments are stamped with `_aimg_generated` (`'1'`, queryable) and
`_aimg_generated_data` (source, template ID, prompt, provider, model, plugin version, timestamp).

### Image Generation Pipeline

1. `GenerateImages` catches `wp_after_insert_post` (not `save_post`: the block editor sets the chosen
   featured image after `save_post`) for items of turned-on post types that have no featured image and
   no `_aimg_disable_auto` opt-out. Removing a generated featured image sets that opt-out.
   Post types come from `Generator::get_post_types()` (types with thumbnails, filter `aimg_post_types`);
   `Generator::get_post_type_rule()` reads `auto_post_types` ({ type: { enabled yes|no, method, template } }),
   falling back to the 1.x `is_post_thumbnail` / `is_page_thumbnail` for post/page until that is saved;
   saving mirrors post/page back into those keys for downgrades. A type's method / template override
   `generation_method` / `default_template_id` (`get_method_for_post()`, `get_template_id_for_post()`),
   which are used everywhere a post's image is made (auto, editor button, post list, `generate_for_post()`).
   The method then decides what happens: `template` (default) renders inline, as
   before; `ai` / `ai_template` / `stock` / `stock_template` queue a background job via `Queue` (only for
   published/scheduled posts); `template_ai` renders inline and queues AI when no template exists.
   A template with a `stock`/`ai` layer source is queued too (`Generator::runs_in_background_for_post()`). Jobs run
   `Generator::generate_for_post()`, which also backs the editor's Generate button.
2. `Generator::get_template_id_for_post()` takes the first published template of: the post's matching
   template rules (`template_rules`, [{ type term|author, taxonomy, term, author, template }], in order;
   `get_rule_templates_for_post()`, taxonomies from `get_rule_taxonomies()` / `aimg_rule_taxonomies`),
   its post type's template, `default_template_id`; else a random published template. A fresh install
   gets one published starter (`Templates\Installer`, once, only with no templates, filter
   `aimg_install_starter`). `Generator::get_render_args()`
   gives a template in the 1.x render-argument shape, built from its document (kept for add-ons; it no
   longer changes rendering); it returns `false` for templates that are not published.
3. `Generator::render()` renders a template's v2 document (`Repository`). `aimg_generate_thumbnail()`
   still turns 1.x render args into a v2 document (`Migration::from_render_args()`) and draws it with
   `Rendering\GdRenderer`; `Migration::from_template()` builds the same layer stack. The 1.x look:
   - Fill background with one of the template's colors, chosen at random
   - Composite an optional PNG overlay at the chosen position
   - Tint the whole canvas with the same background colour at ~70% opacity (GD alpha 38), so
     overlays show through at ~30%. Keep this value: changing it changes every existing image
   - Render the post title using the bundled Roboto Bold font (`assets/fonts/`)

   **Golden tests** (`tests/test-renderer-parity.php`) compare the migration path and `aimg_generate_thumbnail()`
   byte-for-byte with the frozen 1.6.0 renderer in `tests/legacy/` (excluded from phpcs; never edit it). Text `size` in
   documents uses the template font size field's unit (GD size, ≈ 96/72 CSS px) so v1 values map 1:1.
4. `Generator::create_attachment()` imports the file, sets alt text, stamps provenance meta, and
   fires `aimg_generated_image`. `GenerateImages` then sets it as the post thumbnail.

AI images: `PromptBuilder::build()` → `Providers\Registry::get()->generate()` (size and quality keys
are provider-neutral: square/landscape/portrait, auto/low/medium/high) → `Generator::sideload_*()` →
provenance. With default settings the OpenAI request body keeps the 1.5.x shape (`model`, `prompt`, `n`, `size`);
only the model changed. Models in `Providers\OpenAI::get_models()` must be current per OpenAI's
deprecations page (https://developers.openai.com/api/docs/deprecations); saved models that are no longer
listed fall back to `get_default_model()` at runtime. The same goes for `Providers\Gemini::get_models()`:
only models without an announced shutdown on https://ai.google.dev/gemini-api/docs/deprecations (Imagen shut down
on 17 Aug 2026).

`Templates\Repository::update_preview()` renders a template's list preview with its own title, and
deletes the preview file it replaces.

**Windows note:** file paths handed to `wp_insert_attachment()` must come from `aimg_uploads_path()`.
`wp_upload_dir()` mixes separators there, so a `wp_normalize_path()`ed path fails the `strpos()`
check in `_wp_relative_upload_path()` and WordPress stores an unusable absolute `_wp_attached_file`.

### Build Pipeline

Webpack is configured in `webpack.config.js` extending `@wordpress/scripts`:
- **Entry:** `src/css/admin.scss` → `assets/css/admin.css` (+ RTL)
- **Fonts:** `CopyWebpackPlugin` copies `src/fonts/` → `assets/fonts/`. Bundled fonts (static TTFs from Google Fonts with extended subsets, OFL/Apache licences in `src/fonts/licenses/`) are listed in `Rendering\Fonts::bundled()`; uploads go to `uploads/aimg-fonts/` (option `aimg_uploaded_fonts`, checked by file signature and a FreeType test render). Variable fonts cannot pick a weight in GD — bundle static instances only
- `RemoveEmptyScriptsPlugin` strips empty `.js` stubs from CSS-only entries
- **Template Studio** (`src/js/template-studio/` → `assets/js/template-studio.js`, plus
  `src/css/template-studio.scss`): loaded on the template add/edit screens with data inlined as
  `window.aimgStudio` (`Admin::enqueue_studio()`). Uses the `wp.*` globals plus bundled **Konva**
  (not react-konva: react-konva is pinned to one React major, WordPress ships 17–19). It mounts on
  `#aimg-template-studio`, replacing a server-rendered "Loading…" notice that stays if it cannot start.
  `canvas/text-layout.js` and `canvas/draw.js` mirror the PHP renderer; keep them in step.
  Layer types come from `registry.js` (core definitions in `layers.js`); other plugins add types
  with the JS filter `aimg.studio.layerTypes` from a script enqueued on `aimg_enqueue_template_studio`,
  plus the PHP filter `aimg_template_layers`. `canvas/konva.js` bundles only Rect, Ellipse, Line, Image,
  Text and Transformer, so add-on drawers must build other shapes from those (e.g. stars as closed Lines).
  Sample values for `{custom_field:key}` come from `aimg_studio_sample_tags` keys named `custom_field:key`. Layers of an unregistered type are kept
  (`Schema::sanitize()` cleans them generically) but not drawn.
- **Image modal** (`src/js/components/aimg-modal.js`, used by `block-editor.js` and `media-library.js`):
  tabs come from the JS filter `aimgModal.tabs` (core: Templates, Custom Prompt, one per stock library in
  `stock-panel.js`); add-ons enqueue on `aimg_enqueue_modal`. A tab's payload `{ endpoint, data }` is POSTed
  and must return `{ id, url, alt }`.
- **Bulk Generate app** (`src/js/bulk/` → `assets/js/bulk.js`, plus `src/css/bulk.scss`): React on the `wp.*` globals, polls `GET aimg/v1/bulk` every 3 s while a run is active.
- **Settings app** (`src/js/settings/` → `assets/js/settings.js`, plus `src/css/settings.scss`): React on the
  `wp.*` globals (no `@wordpress/*` imports; dependencies are listed in `Settings::enqueue_scripts()`), mounts on
  `#aimg-settings`; tabbed card + sidebar modelled on Forming's settings. Add-ons render extra controls with the JS
  filter `aimg.settings.tab` from a script enqueued on `aimg_enqueue_settings`.
- **Header**: `views/header.php`, printed on `in_admin_header` for every plugin page (`Admin::current_page()`),
  nav filter `aimg_admin_nav`; styles in `admin.scss`.

Built assets are versioned with `aimg_asset_version()` (file time), so a rebuilt file is never served from cache.

The `assets/` directory is **built output** — do not edit files there directly.

### Admin UI Structure

- **Image Generator** (top-level menu, `dashicons-format-image`)
  - **Image Templates** — card grid, add, and edit templates; bulk delete; search by title (no list table, no Screen Options)
  - **Bulk Generate** — filters, dry-run preview (AI request count), background run with progress, pause/resume/cancel
  - **Optimize Images** — convert, watermark, clean up unused images, restore originals
  - **Settings** — tabs: General (default colors, uninstall), Automatic Images, AI Service, Stock Photos (keys, Test Connection), Image SEO, Optimize, Log
  - **Upgrade to Pro** — external link, only while `AIMG_PRO_VERSION` is undefined (also a "Go Pro" plugin action link)

Templates are saved through the REST API (`Templates\RestController`); list actions use
`admin_post_aimg_template_action` with per-action nonces.

### Key Helper Functions (`includes/functions.php`)

- `aimg_get_template($data)` — fetch a single template post
- `aimg_get_templates($args, $count)` — paginated template query
- `aimg_get_settings($option, $default)` — retrieve plugin options
- `aimg_get_js_data()` — REST endpoints, nonce and settings passed to the editor scripts
- `aimg_generate_thumbnail($args)` — GD image generation (background → overlay → scrim → text).
  Takes `template_id`; the legacy `post_id` key is still accepted
- `aimg_uploads_path($path)` — rewrite an uploads path into the separator style WordPress expects
- `aimg_upload_url($path)` — URL of a file inside uploads ('' outside it)
- `aimg_delete_upload_by_url($url)` — delete a file inside uploads, given its URL
- `aimg_get_plain_title($post_id)` — post title without entities; use it for anything drawn or used as alt text
- `aimg_plain_text($text)` — the same for any text (REST `title` params use it as their sanitizer)
- `aimg_wrap_title(...)` — title line wrapping; shrinks the font only when a single word is too wide
- `aimg_can_render()` — GD + FreeType available; the renderer returns `false` without them
- `aimg_user_can_use_ai()` / `aimg_consume_ai_quota()` — AI access setting (`ai_access`) and per-user
  hourly limit (`ai_hourly_limit`, default 20); filters `aimg_can_generate_from_prompt`,
  `aimg_ai_hourly_limit`, `aimg_generate_timeout`
