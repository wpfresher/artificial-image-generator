<!--
Title: Edit Images with AI (Pro)
Slug: edit-images-with-ai
Parent: Image Generator Documentation (https://beautifulplugins.com/docs/image-generator/)
Permalink: https://beautifulplugins.com/docs/image-generator/edit-images-with-ai/
SEO Title: Remove Backgrounds, Extend & Upscale Images in WordPress — Image Generator Pro
Meta Description: Remove an image background, extend a photo to a new shape, replace an area or upscale 2x or 4x from the WordPress Media Library with Image Generator Pro.
Focus Keyword: remove image background WordPress
-->

# Edit Images with AI (Pro)

[Image Generator Pro](https://beautifulplugins.com/plugins/image-generator-pro/) 1.4.0 and later can edit the images in your Media Library with AI. Every result is saved as a new image. The one you started from isn't changed.

## Before you start

1. Create an API key at [Replicate](https://replicate.com/account/api-tokens).
2. Add it under **Image Generator → Settings → AI Service**, or define `AIMG_REPLICATE_KEY` in `wp-config.php`.

The tools use Bria's image models on Replicate, which bills you directly. Each edit counts as one AI image: the hourly limit and the monthly AI image limit apply, and it's listed in the usage report.

## Edit an image

1. Open an image in **Media → Library** and click **Crop, convert or watermark**.
2. Choose the **AI edit (Pro)** tab.
3. Pick what to do and click **Create new image**. It can take up to a minute.

### Remove the background

Cuts out the subject and saves it as a PNG with a transparent background. Turn on **Put a color behind the subject** for a plain background instead, for example white for product photos.

A cut-out works well as an **Image** layer in the [Template Studio](https://beautifulplugins.com/docs/image-generator/template-studio/): choose it from the Media Library, and the template's background shows around it.

### Extend to a new shape

Makes a portrait photo wide, or a wide one square, by adding to the scene instead of cropping it. Choose from 16:9, 3:2, 4:3, 5:4, 1:1, 4:5, 3:4, 2:3 and 9:16. You can describe what the new area should show, or leave it to the AI.

### Replace an area

Paint over the part you want to change, then describe what should be there instead, for example "a potted plant". Paint a little past the edges for a cleaner result.

### Make it larger

Enlarges an image 2× or 4×. The result can be up to 67 megapixels, about 8192 × 8192.

## Good to know

- JPEG, PNG, WebP and AVIF images up to 20 MB can be edited.
- The image, and your description if there is one, are sent to Replicate. The copy uploaded there is deleted as soon as the edit is done.
- Alt text is copied from the image you started from. Check that it still fits.
- If an edit fails, the reason is shown, and listed in **Settings → Log**.

## Related

- [Optimize Images](https://beautifulplugins.com/docs/image-generator/optimize-images/)
- [AI Images](https://beautifulplugins.com/docs/image-generator/ai-images/)
- [Pro Features](https://beautifulplugins.com/docs/image-generator/pro-features/)
