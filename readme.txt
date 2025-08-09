=== Social Watermark Pro ===
Contributors: your-wporg-username
Donate link: https://example.com/
Tags: images, social, watermark, opengraph, twitter, seo, branding
Requires at least: 5.2
Tested up to: 6.8
Requires PHP: 7.4
Stable tag: 1.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Adds a customizable watermark to your featured images as they are shared on social media (Open Graph/Twitter). Keep your brand visible without editing images by hand.

== Description ==

Social Watermark Pro automatically composites your chosen watermark onto the featured image used in Open Graph and Twitter Card meta tags. It integrates with leading SEO plugins and falls back to adding og:image when none are active.

Highlights:

- Works with Yoast SEO, Rank Math, and SEOPress (or adds its own og:image tag when no SEO plugin is active)
- Choose watermark position (9 positions), opacity, and margin
- JPEG quality control; PNG alpha preserved automatically
- Smart caching with automatic purging when settings change
- Live preview from the settings screen
- Developer hooks to customize scale, position, and quality programmatically
- WP-CLI commands to clear cache and test integration

== Installation ==

1. Upload the plugin to /wp-content/plugins/social-watermark-pro or install via Plugins → Add New.
2. Activate via Plugins.
3. Go to Settings → Social Watermark to choose:
   - Watermark image (upload/select from Media Library)
   - Position, opacity, and margins
   - Post types to enable
   - JPEG quality
4. Save, then use the Live Preview to verify the result.

== Screenshots ==

1. Settings screen with position, opacity, margin, and preview.
2. Example of a watermarked Open Graph image in a social share.

== Languages ==

This plugin is translation-ready.

- English (United States) – default

A POT file is provided at languages/social-watermark-pro.pot for translators.

== Frequently Asked Questions ==

= Which SEO plugins are supported? =
Yoast SEO, Rank Math, and SEOPress are supported out of the box. If none are active, the plugin adds its own og:image tag.

= Does this modify my original images? =
No. Watermarked images are generated to a cache directory and referenced from Open Graph/Twitter tags.

= My site uses a CDN or cache plugin. Anything special to do? =
If your CDN/page cache is aggressive, clear it after changing watermark settings so the new og:image URL is picked up.

= PNG transparency looks odd when saved as JPEG. =
If you output JPEG, fully transparent areas must be flattened to a background (white). Keeping PNG output preserves transparency.

= What image editor backends are supported? =
Both GD and Imagick. PNG alpha is preserved, and JPEG output uses your configured quality.

= How do I preview the watermark? =
There’s a Live Preview on the settings page. It uses a recent featured image or a bundled sample (if present).

== Developer Filters ==

Add these snippets to a site-specific plugin or your theme’s functions.php.

= Scale watermark relative to base image width =

By default, the watermark scales to 20% of the image width. Override it:

function my_swp_scale( $scale, $original_image_path, $settings ) {
    // e.g., 15% of the base width
    return 0.15;
}
add_filter( 'social_watermark_pro_watermark_scale', 'my_swp_scale', 10, 3 );

= Force JPEG quality programmatically =

If you want to enforce a site-wide quality independent of settings, filter the stored option:

function my_swp_force_quality( $options ) {
    if ( is_array( $options ) ) {
        $options['swp_jpeg_quality'] = 92; // 0..100
    }
    return $options;
}
add_filter( 'option_swp_settings', 'my_swp_force_quality' );

= Override watermark position programmatically =

function my_swp_force_position( $options ) {
    if ( is_array( $options ) ) {
        $options['swp_watermark_position'] = 'bottom-center';
    }
    return $options;
}
add_filter( 'option_swp_settings', 'my_swp_force_position' );

Tip: You can combine the above two filters into one callback if preferred.

== Changelog ==

= 1.1.0 =
- Initial public release
- Open Graph integration for Yoast, Rank Math, SEOPress, or core
- Smart cache with purge on settings change
- Settings UI with live preview, JPEG quality slider, and PNG alpha preservation
- Developer scale filter: social_watermark_pro_watermark_scale
- WP-CLI commands for cache and diagnostics

== Upgrade Notice ==

= 1.1.0 =
Initial public release with SEO integrations, caching, preview, and developer hooks.

