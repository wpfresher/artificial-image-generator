<!--
Title: Image SEO & Social Images
Slug: image-seo
Parent: Image Generator Documentation (https://beautifulplugins.com/docs/image-generator/)
Permalink: https://beautifulplugins.com/docs/image-generator/image-seo/
SEO Title: AI Alt Text, Open Graph Images & Category Images for WordPress — Image Generator
Meta Description: Write missing alt text with AI, give every WordPress post a 1200 × 630 social sharing image, make category, tag and author images, and set file name patterns — free in Image Generator.
Focus Keyword: AI alt text WordPress
-->

# Image SEO & Social Images

Since version 2.1.0, Image Generator also looks after how your images are found and shared: alt text, social sharing images, category and author images, and file names. Everything on this page is free, except the parts marked (Pro). The settings are under **Image Generator → Settings → Image SEO**.

## AI alt text

Alt text describes an image to people who can't see it and to search engines. The plugin can look at an image and write it for you, in your site's language.

You need an OpenAI or Gemini API key under **Settings → AI Service**. Each image is one small request to that service, billed to your key, and counts towards the hourly AI limit.

**For one image** — open it in **Media → Library** and click **Write alt text** next to its details. If the image already has alt text, the button says **Replace alt text**.

**For every image without alt text** — open **Image Generator → Bulk Generate** and scroll to **Missing alt text**. It shows how many images have none. Click **Write missing alt text** and keep the page open while it runs; click **Stop** whenever you like. Alt text you wrote is never changed.

To see which images still need it, choose **Missing alt text** in the Media Library's filter.

JPEG, PNG, WebP and GIF images are supported. A copy of the image and the title of the published post it belongs to are sent to the AI service. Read the result before you rely on it: AI can misread an image.

### Automatic alt text (Pro)

With [Image Generator Pro](https://beautifulplugins.com/plugins/image-generator-pro/), alt text writes itself. Both options are off until you turn them on, under **Settings → Image SEO**:

- **Write alt text for every new image** — each image added to the Media Library without alt text gets some shortly after the upload, so uploading stays as fast as before.
- **Older images to write alt text for, per day** — works through the images you already have in the background, for example 50 a day. 0 turns it off.

Each image is a small paid request with your own key. When the hourly AI limit or the monthly AI image limit is reached, the plugin waits and goes on later.

## Social sharing images

When someone shares a post on Facebook, X, LinkedIn or WhatsApp, the site shows the post's `og:image`. Turn on **Create a social sharing image for every post** and pick a **Social image template**, and every post gets its own 1200 × 630 image drawn from that template.

- **With an SEO plugin** — Yoast SEO, Rank Math, All in One SEO and SEOPress print the image in their own tags. If you chose a social image for a post in the SEO plugin, yours is kept.
- **Without one** — the plugin prints the `og:image` and `twitter:image` tags itself.
- **New and updated posts** get their image in the background when they are published or updated. Older posts get theirs after their next visit.
- **Any template works.** One that isn't 1200 × 630 is fitted in, with soft sides from the same image, so nothing is cut off. Templates with a stock photo or AI layer aren't offered, because each image would be a request.

The files are kept in `uploads/aimg-social/`, not in the Media Library, and are deleted with their post.

Facebook, X and LinkedIn remember the image they saw first. After a change, refresh it with [Facebook's Sharing Debugger](https://developers.facebook.com/tools/debug/) or [LinkedIn's Post Inspector](https://www.linkedin.com/post-inspector/).

## Category, tag and author images

Draw an image for a category, tag, product category or author with your template: `{title}` becomes its name and `{excerpt}` its description.

1. Choose an **Archive image template**, or leave it on the default template.
2. Open the category, tag or user and click **Generate image**. On the **Categories**, **Tags** and **Users** lists you can also select several and choose **Generate archive images** from **Bulk actions**.

To show the image on the archive page:

- **Block themes** — edit the archive template in the Site Editor and insert the **Archive image** pattern.
- **Classic themes** — use the shortcode `[aimg_archive_image]`, or `aimg_get_archive_image_id()` in a theme file.

## WooCommerce products without an image

Turn on **Show a category image for products without an image** to replace WooCommerce's grey placeholder in your shop with an image of the product's category. The product itself isn't changed: add a product image and it takes over.

To give the products their own images instead, turn on **Products** under **Settings → Automatic Images** or use [Bulk Generate](https://beautifulplugins.com/docs/image-generator/bulk-generate/).

## File name and title patterns

New images can be named after their post instead of a standard name:

- **File name pattern** — for example `{title}-{site_name}` gives `balcony-tomatoes-my-garden.png`.
- **Image title pattern** — the title in the Media Library, for example `{title} | {site_name}`.

Tags: `{title}`, `{category}`, `{tags}`, `{author}`, `{site_name}` and `{custom_field:key}`. Leave a field empty to keep the standard names. Images you already have are never renamed, so no links break.

## Related

- [Settings](https://beautifulplugins.com/docs/image-generator/settings/)
- [Bulk Generate](https://beautifulplugins.com/docs/image-generator/bulk-generate/)
- [Merge Tags](https://beautifulplugins.com/docs/image-generator/merge-tags/)
