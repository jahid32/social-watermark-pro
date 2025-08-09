<?php

namespace SocialWatermarkPro\CLI;

defined( 'ABSPATH' ) || exit;

use SocialWatermarkPro\Image\Watermarker;
use SocialWatermarkPro\Utilities\CacheManager;

/**
 * WP-CLI commands for Social Watermark Pro.
 */
class Commands extends \WP_CLI_Command {

    /**
     * Clear the Social Watermark cache directory.
     *
     * ## OPTIONS
     *
     * [--force]
     * : Skip confirmation prompt.
     *
     * [--preview]
     * : Only clear preview cache.
     *
     * [--regular]
     * : Only clear regular cache (non-preview).
     *
     * ## EXAMPLES
     *
     *     wp swp clear-cache
     *     wp social-watermark clear-cache --force
     *     wp swp clear-cache --preview
     *
     * @when after_wp_load
     */
    public function clear_cache( $args, $assoc_args ) {
        if ( ! class_exists( '\\WP_CLI' ) ) {
            return;
        }

        $only_preview = \WP_CLI\Utils\get_flag_value( $assoc_args, 'preview', false );
        $only_regular = \WP_CLI\Utils\get_flag_value( $assoc_args, 'regular', false );

        if ( $only_preview && $only_regular ) {
            \WP_CLI::error( __( 'You cannot pass both --preview and --regular.', 'social-watermark-pro' ) );
        }

        $cm = new CacheManager();
        $cm->ensure_directory_exists();

        $targets = [];
        if ( $only_preview ) {
            $targets = [ $cm->get_cache_path( true ) ];
        } elseif ( $only_regular ) {
            $targets = [ $cm->get_cache_path( false ) ];
        } else {
            $targets = [ $cm->get_cache_path( false ), $cm->get_cache_path( true ) ];
        }

        // Build list of files to delete (excluding index.html)
        $files = [];
        foreach ( $targets as $dir ) {
            if ( is_dir( $dir ) ) {
                foreach ( glob( trailingslashit( $dir ) . '*' ) as $path ) {
                    if ( is_file( $path ) && basename( $path ) !== 'index.html' ) {
                        $files[] = $path;
                    }
                }
            }
        }

        $count = count( $files );
        if ( $count === 0 ) {
            \WP_CLI::success( __( 'Nothing to clear. Cache is already empty.', 'social-watermark-pro' ) );
            return;
        }

        if ( ! \WP_CLI\Utils\get_flag_value( $assoc_args, 'force', false ) ) {
            /* translators: %d is the number of cached files that will be deleted */
            \WP_CLI::confirm( sprintf( __( 'This will delete %d cached file(s). Continue?', 'social-watermark-pro' ), $count ) );
        }

        $progress = \WP_CLI\Utils\make_progress_bar( __( 'Clearing cache', 'social-watermark-pro' ), $count );
        $deleted  = 0;

        // Batch delete in chunks of 25 to avoid spikes.
        $chunks = array_chunk( $files, 25 );
        foreach ( $chunks as $chunk ) {
            foreach ( $chunk as $path ) {
                @unlink( $path );
                $deleted++;
                $progress->tick();
            }
            // Free memory between chunks
            if ( function_exists( 'gc_collect_cycles' ) ) {
                gc_collect_cycles();
            }
        }
        $progress->finish();

        /* translators: %d is the number of cached files that were deleted */
        \WP_CLI::success( sprintf( __( 'Cleared %d cached file(s).', 'social-watermark-pro' ), $deleted ) );
    }

    /**
     * Regenerate watermarked images for posts.
     *
     * Iterates posts based on the provided filters, regenerates the watermarked
     * image using current settings, and displays progress.
     *
     * ## OPTIONS
     *
     * [--all]
     * : Process all public post types that are enabled in settings.
     *
     * [--post_type=<type1,type2>]
     * : Comma-separated list of post types to process.
     *
     * [--post_id=<id1,id2>]
     * : Comma-separated list of specific post IDs to process.
     *
     * ## EXAMPLES
     *
     *     wp swp regenerate --all
     *     wp swp regenerate --post_type=post,page
     *     wp swp regenerate --post_id=123,456
     *
     * @when after_wp_load
     */
    public function regenerate( $args, $assoc_args ) {
        if ( ! class_exists( '\\WP_CLI' ) ) {
            return;
        }

        $options = get_option( 'swp_settings', [] );
        $enabled_post_types = isset( $options['swp_post_types'] ) && is_array( $options['swp_post_types'] ) ? array_map( 'sanitize_key', $options['swp_post_types'] ) : [];

        $do_all   = \WP_CLI\Utils\get_flag_value( $assoc_args, 'all', false );
        $pt_arg   = isset( $assoc_args['post_type'] ) ? (string) $assoc_args['post_type'] : '';
        $id_arg   = isset( $assoc_args['post_id'] ) ? (string) $assoc_args['post_id'] : '';

        if ( ! $do_all && $pt_arg === '' && $id_arg === '' ) {
            \WP_CLI::error( __( 'You must pass one of: --all, --post_type=<types>, or --post_id=<ids>.', 'social-watermark-pro' ) );
        }

        $post_types = [];
        if ( $id_arg !== '' ) {
            // We'll compute post IDs directly; post type filter is ignored.
        } elseif ( $pt_arg !== '' ) {
            $post_types = array_values( array_filter( array_map( 'sanitize_key', array_map( 'trim', explode( ',', $pt_arg ) ) ) ) );
        } elseif ( $do_all ) {
            $post_types = $enabled_post_types ?: get_post_types( [ 'public' => true ] );
        }

        // Determine IDs to process and total count efficiently.
        $post_ids = [];
        $total    = 0;

        if ( $id_arg !== '' ) {
            $post_ids = array_values( array_unique( array_filter( array_map( 'absint', array_map( 'trim', explode( ',', $id_arg ) ) ) ) ) ) ;
            $total    = count( $post_ids );
        } else {
            // First query: get total using found_posts without loading all results.
            $q = new \WP_Query( [
                'post_type'      => $post_types,
                'post_status'    => 'any',
                'posts_per_page' => 1,
                'fields'         => 'ids',
                'no_found_rows'  => false,
            ] );
            $total = (int) $q->found_posts;
        }

        if ( $total === 0 ) {
            \WP_CLI::success( __( 'No posts matched the criteria.', 'social-watermark-pro' ) );
            return;
        }

        $progress = \WP_CLI\Utils\make_progress_bar( __( 'Regenerating', 'social-watermark-pro' ), $total );

        $watermarker = new Watermarker();
        $cm = new CacheManager();
        $cm->ensure_directory_exists();

        $regen_count = 0;

        $settings = [
            'watermark_id' => isset( $options['swp_watermark_image'] ) ? (int) $options['swp_watermark_image'] : 0,
            'position'     => $options['swp_watermark_position'] ?? 'bottom-right',
            'opacity'      => isset( $options['swp_watermark_opacity'] ) ? (int) $options['swp_watermark_opacity'] : 75,
            'margin'       => isset( $options['swp_watermark_margin'] ) ? (int) $options['swp_watermark_margin'] : 10,
            'quality'      => isset( $options['swp_jpeg_quality'] ) ? (int) $options['swp_jpeg_quality'] : 85,
            'format'       => 'jpeg',
        ];

        if ( empty( $settings['watermark_id'] ) ) {
            \WP_CLI::error( __( 'Watermark image is not configured. Set it in Settings -> Social Watermark.', 'social-watermark-pro' ) );
        }

        if ( $id_arg !== '' ) {
            // Process explicit IDs in chunks of 25
            foreach ( array_chunk( $post_ids, 25 ) as $chunk ) {
                foreach ( $chunk as $post_id ) {
                    $regen_count += $this->maybe_regenerate_for_post( $post_id, $watermarker, $settings );
                    $progress->tick();
                }
                if ( function_exists( 'gc_collect_cycles' ) ) {
                    gc_collect_cycles();
                }
            }
        } else {
            // Paginate over posts in chunks of 25
            $page = 1;
            do {
                $query = new \WP_Query( [
                    'post_type'      => $post_types,
                    'post_status'    => 'any',
                    'posts_per_page' => 25,
                    'paged'          => $page,
                    'fields'         => 'ids',
                    'no_found_rows'  => true,
                    'orderby'        => 'ID',
                    'order'          => 'ASC',
                ] );
                if ( ! $query->have_posts() ) {
                    break;
                }
                foreach ( $query->posts as $post_id ) {
                    $regen_count += $this->maybe_regenerate_for_post( $post_id, $watermarker, $settings );
                    $progress->tick();
                }
                wp_reset_postdata();
                $page++;
                if ( function_exists( 'gc_collect_cycles' ) ) {
                    gc_collect_cycles();
                }
            } while ( true );
        }

        $progress->finish();
        /* translators: %d is the number of items that were regenerated */
        \WP_CLI::success( sprintf( __( 'Regenerated %d item(s).', 'social-watermark-pro' ), $regen_count ) );
    }

    /**
     * Maybe regenerate watermark for a post if it has a featured image.
     *
     * @param int          $post_id
     * @param Watermarker  $watermarker
     * @param array        $settings
     * @return int 1 if regenerated, 0 otherwise
     */
    private function maybe_regenerate_for_post( int $post_id, Watermarker $watermarker, array $settings ): int {
        $thumb_id = get_post_thumbnail_id( $post_id );
        if ( ! $thumb_id ) {
            return 0;
        }
        $original_image_path = get_attached_file( $thumb_id );
        if ( ! $original_image_path || ! file_exists( $original_image_path ) ) {
            return 0;
        }
        $url = $watermarker->create_watermarked_image( $original_image_path, $settings );
        return $url ? 1 : 0;
    }
}
