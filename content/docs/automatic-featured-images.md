<!--
Title: Automatic Featured Images
Slug: automatic-featured-images
Parent: Image Generator Documentation (https://beautifulplugins.com/docs/image-generator/)
Permalink: https://beautifulplugins.com/docs/image-generator/automatic-featured-images/
SEO Title: Automatic Featured Images for WordPress Posts — Templates, AI or Stock Photos
Meta Description: Automatically generate a featured image for every WordPress post or page saved without one — from an image template, an AI image or a stock photo, with fallbacks and background processing.
Focus Keyword: automatically generate featured images WordPress
-->

# Automatic Featured Images

When a post, page, product or any other item of a turned-on post type is saved without a featured image, Image Generator creates one, saves it to your Media Library and sets it as the featured image. Posts that already have a featured image are never touched.

## Turning it on

Go to **Image Generator → Settings → Automatic Featured Images**:

1. Under **Post types**, turn on each type that should get images: posts, pages, WooCommerce products and any custom post type with featured images.
2. Leave a type's method and template on **Default method** and **Default template**, or give it its own.
3. Choose the **Default method** (below) and **Default template**.
4. Click **Save settings**.

New installs can do this from the setup screen too: **Settings → Run setup**.

It works with every editor — block editor, Classic Editor, Elementor, Divi, Beaver Builder, Bricks — and with posts created by other plugins, the REST API or WP-CLI, because it runs whenever WordPress saves a post.

## Methods

| Method | What happens | Cost |
|---|---|---|
| **Image template** (default) | The post is drawn with a template, right away. | Free |
| **AI image** | An AI image is made from your **AI prompt** in the background. | AI service usage |
| **Image template, AI if no template is available** | Template; AI only when you have no active template. | Free / AI service usage |
| **AI image, template if AI fails** | AI first; if it fails (no key, an error, the hourly limit), a template is used. | AI service usage |
| **Stock photo (Unsplash, Pexels or Pixabay)** | A stock photo is found with keywords from the post title, in the background. | Free |
| **Stock photo, template if none is found** | Stock photo; a template when no photo matches. | Free |

### Which template is used?

The first of these that applies:

1. **Template rules**: the first rule the post matches. A rule matches a category, a tag, a term of any other taxonomy, or an author, and picks a template. Drag rules to change their order.
2. The template set for the post's type under **Post types**.
3. The **Default template** (also marked **Default** on the templates list).
4. With **A random template**, one of your published templates at random. Build a few so your archive has variety.

## Background generation

Template images are drawn instantly while the post saves. AI images, stock photos, and templates with a [stock or AI photo layer](https://beautifulplugins.com/docs/image-generator/photo-templates/) depend on an outside service, so they're made in a **background job** instead — saving a post never waits on one.

- The job starts right after the save. Action Scheduler (included with WooCommerce and many other plugins) or WP-Cron is used as a backup, so jobs finish even if the first attempt is interrupted.
- When many posts are published at once, their images are made one after another.
- In the block editor, the **AI Featured Image** panel shows *Generating featured image…* and the image appears when it's ready — no reload needed.

## When AI images are made

AI images cost money, so they're only made for posts that are **published**, **scheduled** or **private** — never for drafts. Write and save drafts freely; the image is created when you publish. Each automatic AI image counts against the post author's [hourly limit](https://beautifulplugins.com/docs/image-generator/ai-images/).

A failed AI image is **not retried on every save** (each retry would be a paid request). The AI Featured Image panel shows what went wrong, with a **Try again** button.

## Removing a generated image

If you remove a generated featured image from a post, the plugin remembers that and won't add a new one on the next save. You can still generate one on demand from the AI Featured Image panel.

## When the title changes (Pro)

With [Image Generator Pro](https://beautifulplugins.com/plugins/image-generator-pro/), turn on **Regenerate the featured image when the title changes** per post type under **Settings → Automatic Images**. Only images the plugin made for that post are replaced, and the old image stays in the Media Library. Template images are remade by default; AI images and stock photos only when you also turn on **Also replace AI images and stock photos on a title change**, because each AI image is a paid request.

## Imported posts (Pro)

Pro's **Make featured images after an import finishes** holds back the automatic image while a WP All Import run imports posts, then gives all imported posts their images in one background [Bulk Generate](https://beautifulplugins.com/docs/image-generator/bulk-generate/) run. Developers can do the same for other importers with the `aimgp_import_started` and `aimgp_import_finished` actions.

## Existing posts

Automatic generation runs when a post is saved. For posts you already have, use [Bulk Generate](https://beautifulplugins.com/docs/image-generator/bulk-generate/), or the post list (below).

## The post list

On the list of every post type with featured images:

- The **Image** column shows the featured image, with a **Template**, **AI** or **Stock** badge when the plugin made it, or *Generating…* / *Failed* while a background job runs.
- Hover a row and click **Generate image** (or **Regenerate image**) to make one for that post with its method and template.
- Select posts and choose **Regenerate featured images** from **Bulk actions** to start a Bulk Generate run for them. The old images stay in the Media Library.


## What's saved

Each generated image is a normal Media Library attachment, attached to its post, with the post title as alt text. You can set file name and title patterns, or write alt text with AI, under [Image SEO & Social Images](https://beautifulplugins.com/docs/image-generator/image-seo/). SEO plugins (Yoast SEO, Rank Math, AIOSEO), image optimizers and CDNs treat it like any other image. The plugin also records how each image was made (template, AI or stock, the prompt and model) — see the [Developer Reference](https://beautifulplugins.com/docs/image-generator/developers/).

## Related

- [Settings](https://beautifulplugins.com/docs/image-generator/settings/)
- [Bulk Generate](https://beautifulplugins.com/docs/image-generator/bulk-generate/)
- [AI Images](https://beautifulplugins.com/docs/image-generator/ai-images/)
- [Stock Photos](https://beautifulplugins.com/docs/image-generator/stock-photos/)
