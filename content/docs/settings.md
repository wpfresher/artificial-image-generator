<!--
Title: Settings
Slug: settings
Parent: Image Generator Documentation (https://beautifulplugins.com/docs/image-generator/)
Permalink: https://beautifulplugins.com/docs/image-generator/settings/
SEO Title: Image Generator Settings Explained — Featured Images, AI & Stock Photos
Meta Description: Every Image Generator setting explained — default colors, automatic featured images, the AI service (OpenAI or Gemini key, model, shape, quality, limits), stock photo libraries and the generation log.
Focus Keyword: Image Generator settings
-->

# Settings

All settings live under **Image Generator → Settings**, in six tabs. Click **Save settings** at the bottom to save them. The **Log** tab has nothing to save.

## General Settings

- **Default Background Color** — the background color new templates start with. Existing templates keep the colors they were saved with; change those in the Template Studio.
- **Default Text Color** — the title color new templates start with.
- **Remove Data on Uninstall** — delete your templates and settings when the plugin is deleted. Off by default, so a reinstall keeps everything. Images already in the Media Library are never removed.
- **Data from version 1** — shown only when converted templates still keep their version 1 settings. Those settings let the templates work if you go back to a version before 2.0; nothing else reads them. **Remove version 1 data** deletes them after you confirm. Your templates keep working and look the same, but older versions of the plugin can no longer draw them. Templates that Site Health lists as possibly looking different keep theirs until you save them in the Template Studio.

## Automatic Featured Images

When a post or page is saved without a featured image, one is generated for it. See [Automatic Featured Images](https://beautifulplugins.com/docs/image-generator/automatic-featured-images/).

- **Enable Post Thumbnails / Enable Page Thumbnails** — turn automatic generation on for posts and for pages.
- **Generate With** — the method:
  - *Image template* (default) — instant and free.
  - *AI image* — created in the background with your OpenAI or Gemini key.
  - *Image template, AI if no template is available*
  - *AI image, template if AI fails*
  - *Stock photo (Unsplash, Pexels or Pixabay)* — found with keywords from the post title.
  - *Stock photo, template if none is found*
- **Image Template** — the template automatic images use, or *A random template* from your published templates. You can also set it with **Set as default** on the templates list.
- **AI Image Shape** — square, landscape or portrait for automatic AI images.
- **AI Prompt** — the prompt template for automatic AI images. Leave it empty to use the default (*A featured image for an article titled "{title}". The article is about: {excerpt}*). Available tags are listed below the field — see [Merge Tags](https://beautifulplugins.com/docs/image-generator/merge-tags/).
- **AI Style** — a style added to the prompt: None, Photorealistic, Flat illustration, 3D render, Watercolor, Minimal line art, Cinematic or Isometric.
- **AI Instructions** — added to the end of every automatic AI prompt. The default asks for no text, letters, logos or watermarks, because AI models often draw garbled text.
## AI Service

The AI service used for prompts in the editor and the Media Library, and for automatic AI featured images. See [AI Images](https://beautifulplugins.com/docs/image-generator/ai-images/).

- **AI Service** — OpenAI (default) or Google Gemini. The key and model fields below follow your choice.
- **OpenAI API key** / **Gemini API key** — your key for the chosen service. After saving, only the last 4 characters are shown; leave the field empty to keep your key, or tick **Remove the saved API key**. If `AIMG_API_KEY` (OpenAI) or `AIMG_GEMINI_KEY` (Gemini) is defined in `wp-config.php`, the field is disabled and the constant is used.
- **Image Model** — OpenAI: GPT Image 2.5 Flare (default, fast, suited to everyday images), GPT Image 2.5 Sunburst (OpenAI's most capable), GPT Image 2.6 Flare or Sunburst. Gemini: Nano Banana 3 (default), Nano Banana 2.1, Nano Banana 2 Lite or Nano Banana Pro.
- **Default Image Shape** — the shape the editor's Custom Prompt tab starts with; it can be changed per image.
- **Image Quality** — Automatic, Low (cheapest), Medium, High, Extra high or Maximum (most expensive). With OpenAI, Extra high and Maximum need GPT Image 2.5 (GPT Image 2.6 uses High). With Gemini, quality is the resolution: Low 1K, Medium and High 2K, Extra high and Maximum 4K.
- **Who Can Generate AI Images** — Authors and above (default), Editors and above, or Administrators only. Templates and stock photos stay available to everyone who can upload files.
- **Hourly Limit per User** — the maximum number of AI images each user can generate per hour (default 20; 0 for no limit).

## Stock Photos

Search free photos from Unsplash, Pexels and Pixabay in the editor and the Media Library, or use them for automatic featured images. See [Stock Photos](https://beautifulplugins.com/docs/image-generator/stock-photos/).

- **Unsplash / Pexels / Pixabay API Key** — one field per library, each with a **Test Connection** button. Keys can also be defined as `AIMG_UNSPLASH_KEY`, `AIMG_PEXELS_KEY` and `AIMG_PIXABAY_KEY` in `wp-config.php`.
- **Library for Automatic Images** — which library automatic stock featured images come from, or *The first library with a key*.
- **Photo Orientation** — Landscape (default), Portrait or Square, for automatic stock images.
- **Import Size** — Regular (about 1080–1900 px wide), Large (up to 2400 px wide, default) or Original (largest file).
- **Credit** — add the photographer credit to the image caption. The credit is always saved with the image, even when this is off.
- **Openverse API key (optional)**, **Licenses for Openverse and Wikimedia Commons** and **Smart keywords** (Pro) — see [Stock Photos](https://beautifulplugins.com/docs/image-generator/stock-photos/).

## Image SEO

Alt text, social sharing images, archive images and file names. See [Image SEO & Social Images](https://beautifulplugins.com/docs/image-generator/image-seo/).

- **File name pattern** and **Image title pattern** — names for new images, with tags such as `{title}` and `{site_name}`. Empty keeps the standard names.
- **Create a social sharing image for every post** — a 1200 × 630 image used as `og:image` and `twitter:image`. Off by default.
- **Social image template** — the template it is drawn from. No social images are made until you choose one.
- **Archive image template** — for category, tag and author images.
- **Show a category image for products without an image** — shown when WooCommerce is active.
- **Write alt text for every new image** and **Older images to write alt text for, per day** (Pro) — see [Automatic alt text](https://beautifulplugins.com/docs/image-generator/image-seo/).

## Optimize

Conversion and the watermark. Nothing is changed until you start it. See [Optimize Images](https://beautifulplugins.com/docs/image-generator/optimize-images/).

- **Convert images to** — WebP or AVIF, preselected on the Optimize Images page.
- **Quality** — 1–100, 82 by default.
- **Watermark** — none, a text or a logo, with its position, width (in percent of the image) and opacity.
- **Convert new images automatically**, **Convert older images in the background** and **Add the watermark to new images automatically**, with their rules (Pro) — see [Optimize Images](https://beautifulplugins.com/docs/image-generator/optimize-images/).

## Log

The **Log** tab lists the last 500 attempts to make an image — automatic, Bulk Generate, the editor buttons and AI agents — newest first. Each row shows when it happened, the post, the source (template, AI or stock photo), the service and model, and the result: a thumbnail of the image that was made, or the reason it failed (for example a missing API key, the hourly AI limit or an error from the service).

Use **Show** to list only failed or only successful attempts. **Clear log** empties it; images are not touched.

When an AI service or stock library is busy (it answers "too many requests" or has a temporary error), the plugin waits and tries again up to two more times before it logs a failure. Bulk Generate pauses and continues by itself when a service keeps saying it is busy.

## Keeping keys out of the database

For maximum security, define your keys in `wp-config.php` instead of saving them on this page:

```php
define( 'AIMG_API_KEY', 'sk-your-key-here' );
define( 'AIMG_UNSPLASH_KEY', 'your-unsplash-access-key' );
define( 'AIMG_PEXELS_KEY', 'your-pexels-key' );
define( 'AIMG_PIXABAY_KEY', 'your-pixabay-key' );
```

The settings page detects each constant and disables its field.

## Related

- [Getting Started](https://beautifulplugins.com/docs/image-generator/getting-started/)
- [Automatic Featured Images](https://beautifulplugins.com/docs/image-generator/automatic-featured-images/)
