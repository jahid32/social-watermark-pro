<?php

namespace SocialWatermarkPro\Image;

use SocialWatermarkPro\Utilities\CacheManager;

/**
 * Class Watermarker
 * @package SocialWatermarkPro\Image
 */
class Watermarker {

    /**
     * The cache manager instance.
     *
     * @var CacheManager
     */
    private $cache_manager;

    /**
     * Watermarker constructor.
     */
    public function __construct() {
        $this->cache_manager = new CacheManager();
    }

    /**
     * Creates a watermarked image.
     *
     * @param string $original_image_path
     * @param array  $settings
     *
     * @return string The URL of the watermarked image.
     */
    public function create_watermarked_image( string $original_image_path, array $settings ): string {
        if ( ! $this->cache_manager->ensure_directory_exists() ) {
            return '';
        }

        $watermark_id = $settings['watermark_id'];
        $position     = $settings['position'];
        $opacity      = $settings['opacity'];
        $margin       = $settings['margin'];

        $watermark_path = get_attached_file( $watermark_id );

        if ( ! file_exists( $original_image_path ) ) {
            error_log( 'Social Watermark Pro: Original image not found at ' . $original_image_path );
            return '';
        }

        if ( ! file_exists( $watermark_path ) ) {
            error_log( 'Social Watermark Pro: Watermark image not found at ' . $watermark_path );
            return '';
        }

        // Create a unique filename for the cached image
        $filename = md5( $original_image_path . $watermark_id . $position . $opacity . $margin ) . '.png';
        $cached_image_path = $this->cache_manager->get_cache_path() . $filename;
        $cached_image_url = $this->cache_manager->get_cache_url() . $filename;

        if ( file_exists( $cached_image_path ) ) {
            return $cached_image_url;
        }

        $original_image = imagecreatefromstring( file_get_contents( $original_image_path ) );
        if ( ! $original_image ) {
            error_log( 'Social Watermark Pro: Failed to create image from original: ' . $original_image_path );
            return '';
        }

        $watermark_type = exif_imagetype( $watermark_path );
        $watermark = null;
        switch ( $watermark_type ) {
            case IMAGETYPE_GIF:
                $watermark = imagecreatefromgif( $watermark_path );
                break;
            case IMAGETYPE_JPEG:
                $watermark = imagecreatefromjpeg( $watermark_path );
                break;
            case IMAGETYPE_PNG:
                $watermark = imagecreatefrompng( $watermark_path );
                break;
            case IMAGETYPE_AVIF:
                 if (function_exists('imagecreatefromavif')) {
                    $watermark = imagecreatefromavif( $watermark_path );
                } else {
                    error_log( 'Social Watermark Pro: AVIF support is not enabled in this PHP environment.' );
                }
                break;
        }

        if ( ! $watermark ) {
            error_log( 'Social Watermark Pro: Failed to create image from watermark: ' . $watermark_path . ' (type: ' . $watermark_type . ')' );
            imagedestroy($original_image);
            return '';
        }

        $original_width  = imagesx( $original_image );
        $original_height = imagesy( $original_image );
        $watermark_width  = imagesx( $watermark );
        $watermark_height = imagesy( $watermark );

        // Calculate watermark position
        list( $x, $y ) = $this->calculate_position( $original_width, $original_height, $watermark_width, $watermark_height, $position, $margin );

        // Apply opacity
        imagealphablending( $watermark, false );
        imagesavealpha( $watermark, true );
        $this->apply_opacity( $watermark, $opacity );

        // Merge the images
        imagecopy(
            $original_image,
            $watermark,
            $x,
            $y,
            0,
            0,
            $watermark_width,
            $watermark_height
        );

        // Save the watermarked image
        $saved = imagepng( $original_image, $cached_image_path );
        if ( ! $saved ) {
            error_log( 'Social Watermark Pro: Failed to save watermarked image to ' . $cached_image_path . '. Check file permissions.' );
            imagedestroy( $original_image );
            imagedestroy( $watermark );
            return '';
        }

        // Free up memory
        imagedestroy( $original_image );
        imagedestroy( $watermark );

        return $cached_image_url;
    }

    /**
     * Calculates the X and Y coordinates for the watermark.
     *
     * @param int    $original_width
     * @param int    $original_height
     * @param int    $watermark_width
     * @param int    $watermark_height
     * @param string $position
     * @param int    $margin
     *
     * @return array
     */
    private function calculate_position( int $original_width, int $original_height, int $watermark_width, int $watermark_height, string $position, int $margin ): array {
        switch ( $position ) {
            case 'top-left':
                $x = $margin;
                $y = $margin;
                break;
            case 'top-center':
                $x = ( $original_width / 2 ) - ( $watermark_width / 2 );
                $y = $margin;
                break;
            case 'top-right':
                $x = $original_width - $watermark_width - $margin;
                $y = $margin;
                break;
            case 'middle-left':
                $x = $margin;
                $y = ( $original_height / 2 ) - ( $watermark_height / 2 );
                break;
            case 'center':
                $x = ( $original_width / 2 ) - ( $watermark_width / 2 );
                $y = ( $original_height / 2 ) - ( $watermark_height / 2 );
                break;
            case 'middle-right':
                $x = $original_width - $watermark_width - $margin;
                $y = ( $original_height / 2 ) - ( $watermark_height / 2 );
                break;
            case 'bottom-left':
                $x = $margin;
                $y = $original_height - $watermark_height - $margin;
                break;
            case 'bottom-center':
                $x = ( $original_width / 2 ) - ( $watermark_width / 2 );
                $y = $original_height - $watermark_height - $margin;
                break;
            case 'bottom-right':
            default:
                $x = $original_width - $watermark_width - $margin;
                $y = $original_height - $watermark_height - $margin;
                break;
        }

        return [ (int) $x, (int) $y ];
    }

    /**
     * Applies opacity to the watermark image.
     *
     * @param \GdImage $image
     * @param int    $opacity
     */
    private function apply_opacity( &$image, int $opacity ) {
        $opacity = (int) ( ( 100 - $opacity ) * 1.27 );
        imagefilter( $image, IMG_FILTER_COLORIZE, 0, 0, 0, $opacity );
    }
}