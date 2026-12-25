<!--
Title: Optimize Images
Slug: optimize-images
Parent: Image Generator Documentation (https://beautifulplugins.com/docs/image-generator/)
Permalink: https://beautifulplugins.com/docs/image-generator/optimize-images/
SEO Title: Convert to WebP & AVIF, Crop and Watermark WordPress Images — Image Generator
Meta Description: Convert WordPress images to WebP or AVIF, crop and resize them, set a focal point, add a watermark, and delete unused generated images. Originals are always kept. Free in Image Generator.
Focus Keyword: convert images to WebP WordPress
-->

# Optimize Images

Since version 2.2.0, Image Generator can make image files smaller, crop and resize them, add a watermark, and find generated images you no longer use. It works on images made by the plugin and on everything else in your Media Library.

**Your originals are always kept.** Every change is drawn from the original into a new file, so you can change your mind later and get back exactly what you uploaded. Your posts aren't edited: when a page is shown, the plugin puts the new file in place of the old one. Links to the original keep working. If you deactivate the plugin, your posts show the originals again.

Keeping originals uses extra disk space. That's the price of being able to undo everything.

## Convert many images

1. Go to **Image Generator → Optimize Images**.
2. Under **Convert and compress**, choose **WebP** or **AVIF**, the images (**Made by Image Generator** or **All images**) and the quality. 82 is hard to tell from the original.
3. Click **Convert images** and keep the page open. Click **Stop** whenever you like; the next run continues where this one ended.

An image that wouldn't get smaller is left as it is. Animated images are skipped, because converting would keep only their first frame.

**WebP or AVIF?** WebP is the safe choice: every current browser and social network can show it. AVIF files are often smaller, but some social networks and older email apps can't show them. AVIF is offered only when your server's GD library can write it.

If another plugin or your CDN already converts images, use one of them, not both.

## Edit one image

Open an image in **Media → Library** and click **Crop, convert or watermark**.

- **Crop and resize** — drag the corners, or choose a shape such as 16:9 or 1200 × 630. **Largest width** makes a big photo smaller; images are never made larger.
- **Focal point** — WordPress cuts some sizes, such as thumbnails, from the middle of an image. Click what should stay in view, and those sizes are cut around it.
- **Format** — keep the format, compress it again, or change it.
- **Watermark** — add your watermark to this image, or take it off.

Click **Save**. The image is replaced everywhere it's used, including posts, and gets the label **Edited, original kept**. Click **Restore original** to undo everything.

## Watermark

Set it up once under **Settings → Optimize**: your text (or site name) or a logo from the Media Library, its position, width and opacity. A PNG logo with a transparent background looks best.

Then add it to one image in the Media Library, or to many under **Optimize Images → Watermark**. When you change the watermark later, run it again: images with the old one are updated, never marked twice. Your site logo, site icon and the watermark logo itself are left out.

The original without a watermark stays in your uploads folder. Someone who knows its address can still open it.

## Convert and watermark automatically (Pro)

With [Image Generator Pro](https://beautifulplugins.com/plugins/image-generator-pro/), new images are handled shortly after they are added, without opening the page. Everything is off until you turn it on, under **Settings → Optimize**:

- **Convert new images automatically** — new JPEG and PNG images are converted to your chosen format and quality.
- **Convert older images in the background** — works through the Media Library a few images at a time.
- **Images to convert automatically** — all images, only those uploaded to a post type such as products, or only images made by Image Generator.
- **Only convert images at least this wide** and **Also make images smaller when they are wider than** — skip small icons, and bring large camera photos down to, for example, 1920 pixels.
- **Add the watermark to new images automatically**, with its own choice of images. By default that is every image uploaded to a post, page or product, so logos and design images you add straight to the Media Library stay clean.

Originals are kept, exactly as when you do it by hand. An image you restore is left alone from then on.

## Edit images with AI (Pro)

Pro adds an **AI edit** tab to the image editor: remove a background, extend an image to a new shape, replace an area or make an image larger. See [Edit Images with AI](https://beautifulplugins.com/docs/image-generator/edit-images-with-ai/).

## Clean up unused images

Every new featured image leaves the old one behind. **Clean up unused images** finds images made by the plugin that nothing on your site uses.

1. Click **Find unused images**. Posts of every type and status, custom fields, menus, widgets, categories, users and settings are searched. Images made in the last 24 hours are left out.
2. Look through the list and select what you want to delete.
3. Click **Delete** and confirm.

Images you uploaded yourself are never listed, and each image is checked once more right before it's deleted. The search can't see an image that's linked from another website, an email or a theme file, so check the list first. Deleting can't be undone.

## Restore originals

**Restore originals** at the bottom of the page undoes every conversion, crop, resize and watermark on the site. To restore one image, open it in the Media Library.

If you delete the plugin, converted images stay as they are in the Media Library. Restore the originals first if you want them back.

## Related

- [Edit Images with AI (Pro)](https://beautifulplugins.com/docs/image-generator/edit-images-with-ai/)
- [Settings](https://beautifulplugins.com/docs/image-generator/settings/)
- [Image SEO & Social Images](https://beautifulplugins.com/docs/image-generator/image-seo/)
- [FAQ & Troubleshooting](https://beautifulplugins.com/docs/image-generator/faq/)
