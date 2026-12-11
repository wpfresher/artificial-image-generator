<!--
Title: Bulk Generate
Slug: bulk-generate
Parent: Image Generator Documentation (https://beautifulplugins.com/docs/image-generator/)
Permalink: https://beautifulplugins.com/docs/image-generator/bulk-generate/
SEO Title: Bulk Generate Featured Images for Existing WordPress Posts — Image Generator
Meta Description: Add featured images to the posts you already have: filter by post type, status, category and date, preview the posts and AI requests, then generate in the background with pause, resume and cancel.
Focus Keyword: bulk generate featured images WordPress
-->

# Bulk Generate

Automatic featured images cover new posts. **Bulk Generate** fills in the posts you already have: it finds the ones without a featured image and makes one for each, in the background.

Open it from **Image Generator → Bulk Generate**.

## Choose the posts

- **Post types**: posts, pages, products or any post type with featured images.
- **Post status**: published, scheduled, private, draft or pending.
- **Method**: how the images are made, like the [automatic methods](https://beautifulplugins.com/docs/image-generator/automatic-featured-images/): a template, an AI image, a stock photo, or one of them with a fallback. Templates follow your [template rules](https://beautifulplugins.com/docs/image-generator/automatic-featured-images/), so each post gets the template it would get when saved.
- **Category** and **Published after / before**: narrow the run down.
- **Replace existing featured images**: off by default, so only posts without a featured image are included, and posts where an author removed a generated image are left out. Turn it on to make new images for every matching post. The old images stay in the Media Library; nothing is ever deleted.

## Preview first

Click **Preview** to see how many posts will get a new image and the first of them. Nothing is generated yet.

With an AI method, the preview also shows how many paid requests the run can make to your AI service. You have to tick **I understand this uses my AI service credits** before you can start.

A run covers up to 10,000 posts.

## Let it run

Click **Generate** and the run starts in the background. You can leave the page, close the browser or keep working: the run goes on with Action Scheduler (included with WooCommerce and many plugins) or WP-Cron, in short batches, so it never times out.

While the page is open you see the progress: **Generated**, **Skipped**, **Failed** and **Remaining**, with the latest images. You can:

- **Pause** and **Resume** the run.
- **Cancel run**: posts done so far keep their new images.

Posts that got a featured image while the run was going are skipped. Only one run happens at a time.

## AI limits

Each AI image counts against its post author's [hourly limit](https://beautifulplugins.com/docs/image-generator/ai-images/). When the limit is reached, the run shows **Waiting** and continues on its own when the limit allows. To go faster, raise the limit under **Settings → AI Service → Hourly limit per user** (0 means no limit).

## From the post list

On any post list, select posts and choose **Regenerate featured images** from **Bulk actions**. This starts a Bulk Generate run for just those posts, replacing their images with new ones (the old ones stay in the Media Library).

## Schedules (Pro)

With [Image Generator Pro](https://beautifulplugins.com/plugins/image-generator-pro/), click **Save as schedule** next to **Preview** to run the same filters and method daily or weekly, at an hour you pick (site time zone). Schedules only fill in posts without a featured image unless you turned on **Replace existing featured images**. They never start while another run is going, and can email a summary to the site admin after each run. The **Schedules** panel below the filters has **Run now**, **Pause** and **Delete**. Hosts can also use `wp aimg schedule list|run|pause|resume`.

## For developers

Filters `aimg_bulk_post_types`, `aimg_bulk_query_args`, `aimg_bulk_capability` and `aimg_bulk_start_args`, the action `aimg_bulk_finished`, and the REST endpoints under `aimg/v1/bulk`. See the [Developer Reference](https://beautifulplugins.com/docs/image-generator/developers/).

## Related

- [Automatic Featured Images](https://beautifulplugins.com/docs/image-generator/automatic-featured-images/)
- [AI Images](https://beautifulplugins.com/docs/image-generator/ai-images/)
- [Settings](https://beautifulplugins.com/docs/image-generator/settings/)
