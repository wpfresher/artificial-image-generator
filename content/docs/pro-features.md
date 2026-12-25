<!--
Title: Pro Features
Slug: pro-features
Parent: Image Generator Documentation (https://beautifulplugins.com/docs/image-generator/)
Permalink: https://beautifulplugins.com/docs/image-generator/pro-features/
SEO Title: Image Generator Pro Features — Scheduled Runs, AI Spend Cap, Rating & Badge Layers
Meta Description: Everything in Image Generator Pro — AI photo editing, automatic alt text and WebP, scheduled bulk runs, a monthly AI limit and usage report, Rating, Progress bar and Badge layers, WooCommerce tags and premium designs.
Focus Keyword: Image Generator Pro
-->

# Pro Features

[Image Generator Pro](https://beautifulplugins.com/plugins/image-generator-pro/) is an add-on that extends the free plugin (v2.2.0+ required, both plugins active). It runs the free plugin for you, keeps AI costs in check, and adds new building blocks to the [Template Studio](https://beautifulplugins.com/docs/image-generator/template-studio/). Everything in the free plugin stays free.

## More AI services

Pro adds **FLUX** through Replicate (FLUX.2 Pro, Max and Klein, FLUX 1.1 Pro) and **Ideogram** (4.5 and 4.0, strong at text inside images) to **Settings → AI Service**. Choose one as your AI service and add its API key there, or define `AIMG_REPLICATE_KEY` or `AIMG_IDEOGRAM_KEY` in `wp-config.php`. Each service bills you directly.

## Backup services

**If the AI service fails, try** and **If that fails too, try** name up to two other services. When your main service returns an error or stays busy, the next one with a key makes the image instead, and each failure is listed in **Settings → Log**.

## Smart prompts

Turn on **Smart prompts** and, before an AI featured image is made, GPT-6 Luna reads the post and writes a prompt about what it is actually about: one concrete scene, keeping your style preset and negative prompt. It uses your OpenAI key and costs a fraction of a cent per post; the result is kept until the post's title or content changes. The post's title and up to 6,000 characters of its text are sent to OpenAI for this.

## Prompt library and comparing services

The **Prompt library (Pro)** tab of the image window (editor and Media Library) saves prompts by name for everyone on the site, so a house style is one click away. Tick up to four services to get one image from each and pick the best.

## More stock libraries

**Openverse** and **Wikimedia Commons** join Unsplash, Pexels and Pixabay, both usable without a key, and **All libraries** searches every one of them at once. Choose public domain photos only, or allow CC BY with its credit added for you. **Smart keywords** picks a search from what the post is about. See [Stock Photos](https://beautifulplugins.com/docs/image-generator/stock-photos/).

## Photo effects

**Soft focus**, **Gradient map** and **Match a color** on background and image layers make photos from different sources look like one set. See [Photo Templates](https://beautifulplugins.com/docs/image-generator/photo-templates/).

## Images for sections

In the block editor, **Images for sections (Pro)** in the post sidebar adds an AI image under every H2 heading that has none yet, from the heading and the start of its section. Each image is one AI request; save the post to keep them.

## Edit images with AI

An **AI edit** tab in the Media Library's image editor removes a background, extends an image to a new shape, replaces an area you paint over, and enlarges images 2× or 4×. Results are saved as new images. Uses your Replicate key. See [Edit Images with AI](https://beautifulplugins.com/docs/image-generator/edit-images-with-ai/).

## Automatic alt text

AI writes alt text for every new image, and for a set number of older ones per day. See [Image SEO](https://beautifulplugins.com/docs/image-generator/image-seo/).

## Automatic conversion and watermarks

New images are converted to WebP or AVIF, made smaller and watermarked by your rules: which post type, how wide. Older images are converted in the background. Originals are kept. See [Optimize Images](https://beautifulplugins.com/docs/image-generator/optimize-images/).

## Scheduled bulk runs

Save [Bulk Generate](https://beautifulplugins.com/docs/image-generator/bulk-generate/) filters and a method as a daily or weekly schedule, with an optional email summary after each run. Schedules never start on top of a run in progress. WP-CLI: `wp aimg schedule list`, `run <id>`, `pause <id>` and `resume <id>`.

## Regenerate on title change

Per post type: when a post's title changes, the image the plugin made for it is made again with the new title. Template images by default; AI and stock images only if you allow it. The old image stays in the Media Library. See [Automatic Featured Images](https://beautifulplugins.com/docs/image-generator/automatic-featured-images/).

## Images after imports

Opt-in: during a WP All Import run, automatic images are held back, and the imported posts get theirs in one background bulk run when the import ends. Other importers can call the `aimgp_import_started` and `aimgp_import_finished` actions.

## Cost control

On **Settings → AI Service**:

- **Monthly AI image limit** — AI images stop for the rest of the month at this number; a bulk run pauses and resumes by itself next month or when you raise the limit.
- **Hourly limit per role** — administrators, editors, authors and contributors each get their own hourly limit.
- **Usage report** — images per month by source (AI, template, stock), AI service and user, with an estimated cost and CSV export. Counting starts when Pro 1.1 is installed.

See [AI Images](https://beautifulplugins.com/docs/image-generator/ai-images/).

## Rating layer

Draw a rating on any template — for reviews, product roundups and recipes.

- **Value** — a number like `4.5`, or a tag such as `{rating}` or `{custom_field:rating}` so each post shows its own score.
- **Out of** — the scale, up to 10.
- **Shape** — Stars or Dots; values like 4.5 are drawn with a partly filled shape.
- **Align**, **Spacing**, **Color**, **Empty color** and **Empty opacity**.

## Progress bar layer

Show progress — "Part 3 of 8" in a course or series, a goal reached, a challenge day.

- **Value** and **Out of** — numbers, or tags such as `{custom_field:part}` and `{custom_field:parts}`.
- **Rounded ends**, **Color**, **Track color** and **Track opacity**.

## Badge layer

A shape with text that sizes itself to fit — for "NEW", "-30%", "Best pick" or "Free".

- **Shape** — Circle, Starburst, Pill or Rectangle.
- **Text** — plain text or tags like `{sale_percent}`, with its own **Font** and colors.

## WooCommerce tags

On WooCommerce products, four extra [merge tags](https://beautifulplugins.com/docs/image-generator/merge-tags/) put live product data on your images:

| Tag | Replaced with |
|---|---|
| `{price}` | The current price, in your store's currency format |
| `{regular_price}` | The regular price |
| `{sale_percent}` | The discount, e.g. "-33%" — empty when the product isn't on sale |
| `{rating}` | The average customer rating, e.g. "4.5" — empty when the product has no reviews |

Combine them with **Show only when**: show a sale badge only when `{sale_percent}` is not empty.

## Premium starter designs

Ten more ready-made designs appear under **Start from a design**:

- **Product review with rating**
- **Sale announcement**
- **Course or series part**
- **Recipe card**
- **Product price tag**
- **Event announcement** — date and location from `{custom_field:event_date}` and `{custom_field:event_location}`
- **Podcast episode** — episode number from `{custom_field:episode}`
- **Quote with author** — the excerpt as the quote
- **Listicle with big number** — the number from `{custom_field:list_count}`
- **Product spotlight** — product image, rating and price

## Templates never break

Pro layers and tags keep rendering even when your license expires or isn't active — templates that use them keep producing the same images. The monthly AI limit and role limits keep working too, so a lapse never lifts a cap. Scheduled runs, automatic alt text, conversion and watermarks pause, AI edit is hidden; the Studio tools, premium designs, title-change and import images, and updates need an active license. If you deactivate Pro, its layers are kept in your templates (shown as unavailable in the Studio) and come back when you reactivate it.

## Related

- [License Activation](https://beautifulplugins.com/docs/image-generator/license-activation/)
- [Template Studio](https://beautifulplugins.com/docs/image-generator/template-studio/)
