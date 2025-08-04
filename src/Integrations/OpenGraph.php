<?php

namespace SocialWatermarkPro\Integrations;

use SocialWatermarkPro\Image\Watermarker;

/**
 * Class OpenGraph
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
     */
    public function __construct() {
        $this->watermarker = new Watermarker();

        add_filter( 'wpseo_opengraph_image', [ $this, 'filter_opengraph_image' ], 10, 1 );
        add_filter( 'rank_math/opengraph/facebook/image', [ $this, 'filter_opengraph_image' ], 10, 1 );
        add_filter( 'rank_math/opengraph/twitter/image', [ $this, 'filter_opengraph_image' ], 10, 1 );
        add_action( 'wp_head', [ $this, 'add_core_og_image_hooks' ], 1 );
    }

    /**
     * Adds the necessary hooks for core OG image filtering.
     */
    public function add_core_og_image_hooks() {
        if ( ! is_singular() ) {
            return;
        }

        // Remove default image tag
        remove_action( 'wp_head', 'wp_oembed_add_host_js' );
        add_filter( 'wp_get_attachment_url', [ $this, 'filter_opengraph_image' ], 10, 2 );
    }

    /**
     * Filters the Open Graph image for core WordPress.
     *
     * @param string $title
     *
     * @return string
     */
    public function filter_core_og_image( $title ) {
        if ( ! is_singular() ) {
            return $title;
        }

        add_filter( 'wp_get_attachment_url', [ $this, 'filter_opengraph_image' ], 10, 2 );

        return $title;
    }

    /**
     * Filters the Open Graph image URL.
     *
     * @param string $url
     *
     * @return string
     */
    public function filter_opengraph_image( string $url ): string {
        $post_id = get_the_ID();

        if ( ! $post_id ) {
            return $url;
        }

        $options = get_option( 'swp_settings' );
        $enabled_post_types = isset( $options['swp_post_types'] ) ? $options['swp_post_types'] : [];

        if ( ! in_array( get_post_type( $post_id ), $enabled_post_types ) ) {
            return $url;
        }

        if ( ! has_post_thumbnail( $post_id ) ) {
            return $url;
        }

        $watermark_id = isset( $options['swp_watermark_image'] ) ? $options['swp_watermark_image'] : null;

        if ( ! $watermark_id ) {
            return $url;
        }

        $original_image_path = get_attached_file( get_post_thumbnail_id( $post_id ) );

        $settings = [
            'watermark_id' => $watermark_id,
            'position'     => isset( $options['swp_watermark_position'] ) ? $options['swp_watermark_position'] : 'bottom-right',
            'opacity'      => isset( $options['swp_watermark_opacity'] ) ? $options['swp_watermark_opacity'] : 75,
            'margin'       => isset( $options['swp_watermark_margin'] ) ? $options['swp_watermark_margin'] : 10,
        ];

        $watermarked_image_url = $this->watermarker->create_watermarked_image( $original_image_path, $settings );

        return $watermarked_image_url ?: $url;
    }
}
