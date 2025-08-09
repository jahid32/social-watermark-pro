<?php

namespace SocialWatermarkPro\Image;

defined( 'ABSPATH' ) || exit;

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
        $opacity      = isset( $settings['opacity'] ) ? (int) $settings['opacity'] : 100;
        $margin       = isset( $settings['margin'] ) ? (int) $settings['margin'] : 0;

        $output_format = isset( $settings['format'] ) ? strtolower( (string) $settings['format'] ) : 'png'; // 'png' or 'jpeg'
        $quality       = isset( $settings['quality'] ) ? (int) $settings['quality'] : 85; // 0-100
        $quality       = max( 0, min( 100, $quality ) );

        $watermark_path = get_attached_file( $watermark_id );

        if ( ! file_exists( $original_image_path ) ) {
            error_log( 'Social Watermark Pro: Original image not found at ' . $original_image_path );
            return '';
        }

        if ( ! file_exists( $watermark_path ) ) {
            error_log( 'Social Watermark Pro: Watermark image not found at ' . $watermark_path );
            return '';
        }

        // Determine extension and mime based on requested format
        $ext  = $output_format === 'jpeg' || $output_format === 'jpg' ? 'jpg' : 'png';
        $mime = $ext === 'jpg' ? 'image/jpeg' : 'image/png';

        // Compute a robust cache key including all settings and plugin version
        $settings_for_key = [
            'watermark_id' => (int) $watermark_id,
            'position'     => (string) $position,
            'opacity'      => (int) $opacity,
            'margin'       => (int) $margin,
            'format'       => (string) $ext,
            'quality'      => (int) $quality,
            'preview'      => ! empty( $settings['preview'] ) && is_admin(),
        ];
        ksort( $settings_for_key );
        $cache_key = md5( json_encode( $settings_for_key ) . '|' . ( defined( 'SWP_VERSION' ) ? SWP_VERSION : '0' ) . '|' . $original_image_path );
        $filename = $cache_key . '.' . $ext;

        $is_preview         = ! empty( $settings['preview'] ) && is_admin();
        $cached_image_path  = $this->cache_manager->get_cache_path( $is_preview ) . $filename;
        $cached_image_url   = $this->cache_manager->get_cache_url( $is_preview ) . $filename;

        if ( file_exists( $cached_image_path ) ) {
            return $cached_image_url;
        }

        // Load base image with WP_Image_Editor
        $editor = wp_get_image_editor( $original_image_path );
        if ( is_wp_error( $editor ) ) {
            error_log( 'Social Watermark Pro: Failed to load image editor for original: ' . $original_image_path . ' - ' . $editor->get_error_message() );
            return '';
        }

        // Fix EXIF orientation if needed
        if ( method_exists( $editor, 'maybe_exif_rotate' ) ) {
            $editor->maybe_exif_rotate();
        }

        // Load watermark in a separate editor
        $wm_editor = wp_get_image_editor( $watermark_path );
        if ( is_wp_error( $wm_editor ) ) {
            error_log( 'Social Watermark Pro: Failed to load image editor for watermark: ' . $watermark_path . ' - ' . $wm_editor->get_error_message() );
            return '';
        }

        // Compute sizes
        $base_size = $editor->get_size();
        $wm_size   = $wm_editor->get_size();
        if ( empty( $base_size['width'] ) || empty( $base_size['height'] ) || empty( $wm_size['width'] ) || empty( $wm_size['height'] ) ) {
            error_log( 'Social Watermark Pro: Could not determine image sizes.' );
            return '';
        }

        $base_w = (int) $base_size['width'];
        $base_h = (int) $base_size['height'];

        // Scale watermark: default 20% of base width, filterable
        $scale = apply_filters( 'social_watermark_pro_watermark_scale', 0.20, $original_image_path, $settings );
        if ( ! is_numeric( $scale ) || $scale <= 0 ) {
            $scale = 0.20;
        }
        $target_w = max( 1, (int) round( $base_w * $scale ) );
        $wm_editor->resize( $target_w, null );
        $wm_size = $wm_editor->get_size();
        $wm_w    = (int) $wm_size['width'];
        $wm_h    = (int) $wm_size['height'];

        // Calculate position
        list( $x, $y ) = $this->calculate_position( $base_w, $base_h, $wm_w, $wm_h, $position, $margin );

        // Composite watermark onto base image depending on editor backend
        $composited = false;
        if ( $editor instanceof \WP_Image_Editor_Imagick && $wm_editor instanceof \WP_Image_Editor_Imagick ) {
            error_log( 'SWP debug: Using Imagick->Imagick compositing.' );
            $composited = $this->composite_with_imagick( $editor, $wm_editor, $x, $y, $opacity );
        } elseif ( $editor instanceof \WP_Image_Editor_GD && $wm_editor instanceof \WP_Image_Editor_GD ) {
            error_log( 'SWP debug: Using GD->GD compositing.' );
            $composited = $this->composite_with_gd( $editor, $wm_editor, $x, $y, $opacity );
        } else {
            error_log( 'SWP debug: Using mixed-backend bridge compositing.' );
            // Mixed backends: export watermark to a temporary PNG and load into the base editor's backend
            $tmp = wp_tempnam( 'swp-wm' );
            if ( $tmp ) {
                // Ensure a .png extension is used for compatibility
                $tmp_png = $tmp . '.png';
                // Always save watermark as PNG to preserve alpha
                $saved = $wm_editor->save( $tmp_png, 'image/png' );
                if ( is_wp_error( $saved ) ) {
                    error_log( 'SWP debug: Failed saving temp watermark PNG: ' . $saved->get_error_message() );
                } else {
                    if ( $editor instanceof \WP_Image_Editor_Imagick && method_exists( $editor, 'get_image' ) ) {
                        $base_img = $editor->get_image();
                        if ( $base_img instanceof \Imagick ) {
                            try {
                                $wm_img = new \Imagick( $tmp_png );
                                $this->ensure_truecolor_alpha_imagick( $wm_img );
                                // Ensure base has alpha enabled
                                $this->ensure_truecolor_alpha_imagick( $base_img );
                                $composited = $this->composite_with_imagick_resources( $base_img, $wm_img, $x, $y, $opacity );
                                $wm_img->clear();
                                $wm_img->destroy();
                            } catch ( \Exception $e ) {
                                error_log( 'SWP debug: Exception creating Imagick from temp PNG: ' . $e->getMessage() );
                            }
                        } else {
                            error_log( 'SWP debug: Base image is not Imagick instance in mixed path.' );
                        }
                    } elseif ( $editor instanceof \WP_Image_Editor_GD && method_exists( $editor, 'get_image' ) ) {
                        $base_img = $editor->get_image();
                        if ( is_resource( $base_img ) || ( class_exists( '\\GdImage' ) && $base_img instanceof \GdImage ) ) {
                            $wm_img = @imagecreatefrompng( $tmp_png );
                            if ( $wm_img ) {
                                $composited = $this->composite_with_gd_resources( $base_img, $wm_img, $x, $y, $opacity );
                                imagedestroy( $wm_img );
                            } else {
                                error_log( 'SWP debug: imagecreatefrompng failed for temp watermark.' );
                            }
                        } else {
                            error_log( 'SWP debug: Base image is not GD resource in mixed path.' );
                        }
                    }
                }
                @unlink( $tmp_png );
                @unlink( $tmp );
            } else {
                error_log( 'SWP debug: wp_tempnam failed to create temp file.' );
            }
        }

        if ( ! $composited ) {
            error_log( 'Social Watermark Pro: Failed to composite watermark onto base image.' );
            return '';
        }

        // Set save quality
        if ( method_exists( $editor, 'set_quality' ) ) {
            $editor->set_quality( $quality );
        }

        // Preserve PNG alpha; flatten for JPEG
        if ( $mime === 'image/png' ) {
            // Ensure alpha channel is preserved on save
            if ( $editor instanceof \WP_Image_Editor_Imagick && method_exists( $editor, 'get_image' ) ) {
                $img = $editor->get_image();
                if ( $img instanceof \Imagick ) {
                    $this->ensure_truecolor_alpha_imagick( $img );
                    if ( method_exists( $img, 'setImageFormat' ) ) {
                        $img->setImageFormat( 'png' );
                    }
                }
            } elseif ( $editor instanceof \WP_Image_Editor_GD && method_exists( $editor, 'get_image' ) ) {
                $img = $editor->get_image();
                if ( is_resource( $img ) || ( class_exists( '\\GdImage' ) && $img instanceof \GdImage ) ) {
                    $this->ensure_truecolor_alpha_gd( $img );
                }
            }
        } elseif ( $mime === 'image/jpeg' ) {
            // When saving as JPEG, flatten transparency to white background
            $this->maybe_flatten_for_jpeg( $editor );
        }

        // Use a lock file to prevent race conditions during write
        $lock_path = $cached_image_path . '.lock';
        $lock_handle = @fopen( $lock_path, 'c' );
        if ( $lock_handle ) {
            @flock( $lock_handle, LOCK_EX );
        }

        // Double-check cache after acquiring lock
        if ( file_exists( $cached_image_path ) ) {
            if ( $lock_handle ) {
                @flock( $lock_handle, LOCK_UN );
                @fclose( $lock_handle );
            }
            return $cached_image_url;
        }

        $saved = $editor->save( $cached_image_path, $mime );
        if ( is_wp_error( $saved ) ) {
            if ( $lock_handle ) {
                @flock( $lock_handle, LOCK_UN );
                @fclose( $lock_handle );
            }
            error_log( 'Social Watermark Pro: Failed to save watermarked image to ' . $cached_image_path . ' - ' . $saved->get_error_message() );
            return '';
        }
        // Ensure permissions are sane (best-effort)
        @chmod( $cached_image_path, 0644 );

        if ( $lock_handle ) {
            @flock( $lock_handle, LOCK_UN );
            @fclose( $lock_handle );
            // Best-effort cleanup of the lock file
            @unlink( $lock_path );
        }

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
     * Composite using Imagick editors.
     */
    private function composite_with_imagick( \WP_Image_Editor_Imagick $base_editor, \WP_Image_Editor_Imagick $wm_editor, int $x, int $y, int $opacity ): bool {
        if ( ! method_exists( $base_editor, 'get_image' ) || ! method_exists( $wm_editor, 'get_image' ) ) {
            return false;
        }
        $base = $base_editor->get_image();
        $wm   = $wm_editor->get_image();
        if ( ! ( $base instanceof \Imagick ) || ! ( $wm instanceof \Imagick ) ) {
            return false;
        }
        // Ensure base and watermark are true-color with alpha
        $this->ensure_truecolor_alpha_imagick( $base );
        $this->ensure_truecolor_alpha_imagick( $wm );
        // Apply opacity to watermark alpha channel
        $opacity = max( 0, min( 100, (int) $opacity ) ) / 100;
        $wm->evaluateImage( \Imagick::EVALUATE_MULTIPLY, $opacity, \Imagick::CHANNEL_ALPHA );
        // Ensure proper alpha handling
        if ( method_exists( $wm, 'setImageAlphaChannel' ) ) {
            $wm->setImageAlphaChannel( \Imagick::ALPHACHANNEL_ACTIVATE );
        }
        // Ensure colorspaces are compatible for compositing.
        if ( method_exists( $base, 'getImageColorspace' ) && method_exists( $wm, 'getImageColorspace' ) ) {
            if ( $base->getImageColorspace() !== $wm->getImageColorspace() ) {
                try {
                    $wm->transformImageColorspace( $base->getImageColorspace() );
                } catch ( \ImagickException $e ) {
                    error_log( 'Social Watermark Pro: Failed to transform watermark colorspace: ' . $e->getMessage() );
                    return false;
                }
            }
        }
        return $base->compositeImage( $wm, \Imagick::COMPOSITE_OVER, $x, $y );
    }

    /**
     * Composite using GD editors.
     */
    private function composite_with_gd( \WP_Image_Editor_GD $base_editor, \WP_Image_Editor_GD $wm_editor, int $x, int $y, int $opacity ): bool {
        if ( ! method_exists( $base_editor, 'get_image' ) || ! method_exists( $wm_editor, 'get_image' ) ) {
            return false;
        }
        $base = $base_editor->get_image();
        $wm   = $wm_editor->get_image();
        // Ensure watermark is true-color with alpha before compositing
        $this->ensure_truecolor_alpha_gd( $wm );
        return $this->composite_with_gd_resources( $base, $wm, $x, $y, $opacity );
    }

    /**
     * Composite Imagick resources directly.
     */
    private function composite_with_imagick_resources( \Imagick $base, \Imagick $wm, int $x, int $y, int $opacity ): bool {
        // Ensure base and watermark are true-color with alpha
        $this->ensure_truecolor_alpha_imagick( $base );
        $this->ensure_truecolor_alpha_imagick( $wm );
        $opacity = max( 0, min( 100, (int) $opacity ) ) / 100;
        $wm->evaluateImage( \Imagick::EVALUATE_MULTIPLY, $opacity, \Imagick::CHANNEL_ALPHA );
        if ( method_exists( $wm, 'setImageAlphaChannel' ) ) {
            $wm->setImageAlphaChannel( \Imagick::ALPHACHANNEL_ACTIVATE );
        }
        // Ensure colorspaces are compatible for compositing.
        if ( method_exists( $base, 'getImageColorspace' ) && method_exists( $wm, 'getImageColorspace' ) ) {
            if ( $base->getImageColorspace() !== $wm->getImageColorspace() ) {
                try {
                    $wm->transformImageColorspace( $base->getImageColorspace() );
                } catch ( \ImagickException $e ) {
                    error_log( 'Social Watermark Pro: Failed to transform watermark colorspace: ' . $e->getMessage() );
                    return false;
                }
            }
        }
        return $base->compositeImage( $wm, \Imagick::COMPOSITE_OVER, $x, $y );
    }

    /**
     * Composite GD resources directly.
     *
     * @param resource|\GdImage $base
     * @param resource|\GdImage $wm
     */
    private function composite_with_gd_resources( $base, $wm, int $x, int $y, int $opacity ): bool {
        if ( ! $base || ! $wm ) {
            return false;
        }
        // Ensure resources are ready for alpha compositing
        $this->ensure_truecolor_alpha_gd( $base );
        $this->ensure_truecolor_alpha_gd( $wm );
        if ( function_exists( 'imagealphablending' ) ) {
            imagealphablending( $base, true );
            imagealphablending( $wm, false );
        }
        if ( function_exists( 'imagesavealpha' ) ) {
            imagesavealpha( $base, true );
            imagesavealpha( $wm, true );
        }
        // Apply opacity to watermark
        $this->apply_opacity_gd( $wm, $opacity );

        $wm_w = imagesx( $wm );
        $wm_h = imagesy( $wm );
        return imagecopy( $base, $wm, $x, $y, 0, 0, $wm_w, $wm_h );
    }

    /**
     * Applies opacity to a GD image watermark.
     *
     * @param resource|\GdImage $image
     * @param int               $opacity Percent 0-100
     */
    private function apply_opacity_gd( $image, int $opacity ): void {
        // Convert percentage to GD alpha scale (0 opaque .. 127 fully transparent)
        $alpha = (int) round( ( 100 - max( 0, min( 100, $opacity ) ) ) * 1.27 );
        imagefilter( $image, IMG_FILTER_COLORIZE, 0, 0, 0, $alpha );
    }

    /**
     * Flatten transparency when saving to JPEG.
     */
    private function maybe_flatten_for_jpeg( $editor ): void {
        // For Imagick: flatten with white background
        if ( $editor instanceof \WP_Image_Editor_Imagick && method_exists( $editor, 'get_image' ) ) {
            $img = $editor->get_image();
            if ( $img instanceof \Imagick ) {
                $img->setImageBackgroundColor( 'white' );
                if ( method_exists( $img, 'mergeImageLayers' ) ) {
                    $flattened = $img->mergeImageLayers( \Imagick::LAYERMETHOD_FLATTEN );
                    if ( $flattened instanceof \Imagick ) {
                        // Replace the image content
                        $img->clear();
                        $img->addImage( $flattened );
                    }
                } else if ( method_exists( $img, 'setImageAlphaChannel' ) ) {
                    $img->setImageAlphaChannel( \Imagick::ALPHACHANNEL_REMOVE );
                }
            }
            return;
        }
        // For GD: let WP handle save; most JPEG bases don't have alpha. If needed, WP core will discard alpha.
    }

    /**
     * Ensure a GD image resource is true-color with alpha channel preserved.
     *
     * @param resource|\GdImage $img
     */
    private function ensure_truecolor_alpha_gd( $img ): void {
        if ( ! $img ) {
            return;
        }
        // Convert palette images to true color
        if ( function_exists( 'imageistruecolor' ) && function_exists( 'imagepalettetotruecolor' ) ) {
            if ( ! imageistruecolor( $img ) ) {
                imagepalettetotruecolor( $img );
            }
        }
        if ( function_exists( 'imagesavealpha' ) ) {
            imagesavealpha( $img, true );
        }
        // Ensure a fully transparent background is preserved for new pixels
        if ( function_exists( 'imagefill' ) && function_exists( 'imagecolorallocatealpha' ) ) {
            $transparent = imagecolorallocatealpha( $img, 0, 0, 0, 127 );
            @imagefill( $img, 0, 0, $transparent );
        }
    }

    /**
     * Ensure an Imagick image is true-color with alpha channel active.
     */
    private function ensure_truecolor_alpha_imagick( \Imagick $img ): void {
        if ( method_exists( $img, 'getImageColorspace' ) && $img->getImageColorspace() !== \Imagick::COLORSPACE_SRGB ) {
            try {
                $img->transformImageColorspace( \Imagick::COLORSPACE_SRGB );
            } catch ( \ImagickException $e ) {
                // Log error if colorspace conversion fails
                error_log( 'Social Watermark Pro: Failed to transform image to sRGB colorspace: ' . $e->getMessage() );
            }
        }
        if ( method_exists( $img, 'setImageType' ) ) {
            // TRUECOLORALPHA ensures 32-bit RGBA
            $img->setImageType( \Imagick::IMGTYPE_TRUECOLORTA );
        }
        if ( method_exists( $img, 'setImageAlphaChannel' ) ) {
            $img->setImageAlphaChannel( \Imagick::ALPHACHANNEL_ACTIVATE );
        }
    }
}
