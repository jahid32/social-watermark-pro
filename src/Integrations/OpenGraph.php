<?php

namespace SocialWatermarkPro\Integrations;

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
            add_filter( 'wpseo_opengraph_image', [ $this, 'filter_opengraph_url' ] );
        }

        if ( $is_rankmath_active ) {
            add_filter( 'rank_math/opengraph/facebook/image', [ $this, 'filter_opengraph_url' ] );
            add_filter( 'rank_math/opengraph/twitter/image', [ $this, 'filter_opengraph_url' ] );
        }

        if ( $is_seopress_active ) {
            add_filter( 'seopress_social_og_thumb', [ $this, 'filter_seopress_og_thumb' ] );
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
     * Filters the Open Graph image URL for plugins that expect a URL (Yoast, Rank Math).
     *
     * @param string $url The original image URL.
     * @return string The new watermarked URL or the original URL.
     */
    public function filter_opengraph_url( string $url ): string {
        $watermarked_url = $this->get_watermarked_image_url();
        return $watermarked_url ?: $url;
    }

    /**
     * Filters the Open Graph image HTML for plugins that expect a full meta tag (SEOPress).
     *
     * @param string $html The original HTML meta tag.
     * @return string The new meta tag with the watermarked URL or the original HTML.
     */
    public function filter_seopress_og_thumb( string $html ): string {
        $watermarked_url = $this->get_watermarked_image_url();
        if ( $watermarked_url ) {
            return '<meta property="og:image" content="' . esc_url( $watermarked_url ) . '" />';
        }
        return $html;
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
        ];

        return $this->watermarker->create_watermarked_image( $original_image_path, $settings );
    }
}