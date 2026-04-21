=== Smart Image Optimizer ===
Contributors: rohitbhatt1998
Tags: image optimization, tinypng, compress images, alt tags, seo
Requires at least: 5.8
Tested up to: 6.8
Stable tag: 1.0.0
Requires PHP: 7.4
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Optimize your WordPress images with TinyPNG/TinyJPG, manage ALT tags for SEO, rename files, and convert to WebP.

== Description ==

**Smart Image Optimizer** helps you compress, organize, and SEO-optimize every image in your WordPress Media Library — all from a single, intuitive dashboard.

= Key Features =

**Image Compression**
* Compress JPEG, PNG, and WebP images via the Tinify (TinyPNG/TinyJPG) API
* Up to 80% file size reduction with no visible quality loss
* Bulk optimization — process your entire library with one click
* Auto-optimize on upload (optional)
* Backup originals before replacing

**SEO Tools**
* Add/edit ALT tags from the image table
* Auto-generate ALT tags from filenames and titles
* Bulk ALT tag generation for images missing them
* Rename image files to SEO-friendly slugs
* Automatic URL update in post content after rename

**Before / After Comparison**
* Side-by-side file size comparison (original vs optimized)
* Percentage savings displayed per image
* Running totals in the stats bar

**WebP Conversion**
* Convert images to modern WebP format for maximum performance
* Uses Tinify's output transform endpoint

**Restore Originals**
* Backup directory created before each optimization
* One-click restore from backup

= Requirements =

* A free API key from [TinyPNG](https://tinypng.com/developers) (500 compressions/month free)
* WordPress 5.8+, PHP 7.4+

= Privacy =

Images are sent to the Tinify API (api.tinify.com) for compression. Tinify's [privacy policy](https://tinypng.com/privacy) applies. Optimized images are returned and the API does not retain uploaded images beyond the compression process.

== Installation ==

1. Upload the `smart-image-optimizer` folder to `/wp-content/plugins/`
2. Activate the plugin from the **Plugins** menu
3. Go to **Media → Image Optimizer**
4. Enter your Tinify API key in **API Settings**
5. Click **Validate Key**, then **Save Settings**
6. Start optimizing!

= Obtaining a Free API Key =

1. Visit [https://tinypng.com/developers](https://tinypng.com/developers)
2. Enter your name and email address
3. Check your email for the API key
4. You get 500 free compressions per month

== Frequently Asked Questions ==

= Do I need a paid Tinify account? =

No. Tinify offers 500 free compressions per month. Paid plans are available for higher volumes.

= Will optimization affect image quality? =

Tinify uses smart lossy compression. Most users cannot tell the difference visually, but file sizes typically shrink by 40–80%.

= Is a backup created before optimizing? =

Yes. A backup is created in `wp-content/uploads/sio-backups/` before every optimization. You can restore originals at any time from the image table.

= Does renaming a file break existing links? =

The plugin automatically updates image references in post content and post meta after renaming. It is still recommended to clear any caching plugins after bulk renames.

= What image types are supported? =

JPEG, PNG, and WebP. GIF and SVG files are not supported by the Tinify API.

= Is the API key stored securely? =

Yes. The API key is stored using the WordPress Options API (`update_option`). We recommend hosting with SSL enabled to protect all admin data in transit.

== Screenshots ==

1. Main dashboard with stats bar and image table
2. Bulk optimization progress bar
3. API Settings panel with usage meter
4. Before/after size comparison in the image table

== Changelog ==

= 1.0.0 =
* Initial release
* Image compression via Tinify API
* Bulk optimization with progress bar
* ALT tag management (individual and bulk)
* SEO file renaming with automatic content URL updates
* WebP conversion support
* Backup and restore originals
* Optimization log with before/after comparison

== Upgrade Notice ==

= 1.0.0 =
Initial release.

== Third Party Services ==

This plugin relies on the Tinify API service (https://api.tinify.com) to compress images.

**What data is sent:** The binary contents of image files you choose to optimize are uploaded to Tinify's servers.

**Why it's required:** Tinify performs the actual lossy compression algorithm. The compression is performed server-side and the optimized binary is returned to your WordPress site.

**Terms and Privacy:**
* Terms of Service: https://tinypng.com/terms
* Privacy Policy: https://tinypng.com/privacy

You must have a valid Tinify API key (free at https://tinypng.com/developers) to use compression features. ALT tag management, file renaming, and other SEO features work without an API key.
