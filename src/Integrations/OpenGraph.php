<?php

namespace SocialWatermarkPro\Integrations;

defined( 'ABSPATH' ) || exit;

use SocialWatermarkPro\Image\Watermarker;

/**
 * Class OpenGraph
 * Handles all integrations with SEO plugins and WordPress core for the og:image tag.
 * @package SocialWatermarkPro\Integrations
 */
class OpenGraph {

    /**
     * The watermarker instance.
     *
     * @var Watermarker
     */
    private $watermarker;

    /**
     * OpenGraph constructor.
     * Determines which SEO plugins are active and applies the correct filters.
     */
    public function __construct() {
        $this->watermarker = new Watermarker();

        // Ensure is_plugin_active() is available.
        include_once( ABSPATH . 'wp-admin/includes/plugin.php' );

        $is_yoast_active = is_plugin_active( 'wordpress-seo/wp-seo.php' );
        $is_rankmath_active = is_plugin_active( 'seo-by-rank-math/rank-math.php' );
        $is_seopress_active = is_plugin_active( 'wp-seopress/seopress.php' );

        if ( $is_yoast_active ) {
            // Yoast may pass a string or an array of image URLs; handle both and run after Yoast.
            add_filter( 'wpseo_opengraph_image', [ $this, 'filter_yoast_opengraph_image' ], 99 );
        }

        if ( $is_rankmath_active ) {
            // Ensure we run after Rank Math and affect both Facebook and Twitter graphs.
            add_filter( 'rank_math/opengraph/facebook/image', [ $this, 'filter_opengraph_url' ], 99 );
            add_filter( 'rank_math/opengraph/twitter/image', [ $this, 'filter_opengraph_url' ], 99 );
        }

        if ( $is_seopress_active ) {
            // SEOPress expects a full meta tag; run after SEOPress.
            add_filter( 'seopress_social_og_thumb', [ $this, 'filter_seopress_og_thumb' ], 99 );
        }

        // If no major SEO plugin is active, add our own tag.
        if ( ! $is_yoast_active && ! $is_rankmath_active && ! $is_seopress_active ) {
            add_action( 'wp_head', [ $this, 'add_og_image_tag' ] );
        }
    }

    /**
     * Adds the og:image meta tag to the head when no SEO plugin is active.
     */
    public function add_og_image_tag() {
        if ( ! is_singular() ) {
            return;
        }

        $image_url = $this->get_watermarked_image_url();

        if ( $image_url ) {
            echo '<meta property="og:image" content="' . esc_url( $image_url ) . '" />\n';
        }
    }

    /**
     * Filters the Open Graph image for Yoast, which may provide a string or an array.
     * Returns the same type it receives, updated with the watermarked image if available.
     *
     * @param mixed $value Original Yoast value (string URL or string[] of URLs).
     * @return mixed Same type as input with our watermarked URL applied when possible.
     */
    public function filter_yoast_opengraph_image( $value ) {
        $watermarked_url = $this->get_watermarked_image_url();
        if ( ! $watermarked_url ) {
            return $value;
        }

        if ( is_array( $value ) ) {
            // Replace the primary image (index 0) or start a new array if empty.
            if ( empty( $value ) ) {
                return [ $watermarked_url ];
            }
            $value[0] = $watermarked_url;
            return $value;
        }

        if ( is_string( $value ) || empty( $value ) ) {
            return $watermarked_url ?: $value;
        }

        // Fallback: return original if type is unexpected.
        return $value;
    }

    /**
     * Filters the Open Graph image URL for plugins that expect a URL (Rank Math).
     *
     * @param string $url The original image URL.
     * @return string The new watermarked URL or the original URL.
     */
    public function filter_opengraph_url( $url ) : string {
        $watermarked_url = $this->get_watermarked_image_url();
        return $watermarked_url ?: ( is_string( $url ) ? $url : '' );
    }

    /**
     * Filters the Open Graph image HTML for plugins that expect a full meta tag (SEOPress).
     *
     * @param string $html The original HTML meta tag.
     * @return string The new meta tag with the watermarked URL or the original HTML.
     */
    public function filter_seopress_og_thumb( $html ) : string {
        $watermarked_url = $this->get_watermarked_image_url();
        if ( $watermarked_url ) {
            return '<meta property="og:image" content="' . esc_url( $watermarked_url ) . '" />';
        }
        return is_string( $html ) ? $html : '';
    }

    /**
     * Gets the watermarked image URL. This is the core logic used by all filters.
     *
     * @return string The URL of the watermarked image, or an empty string on failure.
     */
    private function get_watermarked_image_url(): string {
        $post_id = get_the_ID();

        if ( ! $post_id || ! is_singular() ) {
            return '';
        }

        $options = get_option( 'swp_settings' );
        $enabled_post_types = $options['swp_post_types'] ?? [];

        if ( ! in_array( get_post_type( $post_id ), $enabled_post_types, true ) ) {
            return '';
        }

        if ( ! has_post_thumbnail( $post_id ) ) {
            return '';
        }

        $watermark_id = $options['swp_watermark_image'] ?? null;

        if ( ! $watermark_id ) {
            return '';
        }

        $original_image_path = get_attached_file( get_post_thumbnail_id( $post_id ) );
        
        if(!$original_image_path){
             return '';
        }

        $settings = [
            'watermark_id' => $watermark_id,
            'position'     => $options['swp_watermark_position'] ?? 'bottom-right',
            'opacity'      => $options['swp_watermark_opacity'] ?? 75,
            'margin'       => $options['swp_watermark_margin'] ?? 10,
            'quality'      => isset( $options['swp_jpeg_quality'] ) ? (int) $options['swp_jpeg_quality'] : 85,
        ];

        return $this->watermarker->create_watermarked_image( $original_image_path, $settings );
    }
}
