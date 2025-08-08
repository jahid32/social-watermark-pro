<?php

namespace SocialWatermarkPro\Utilities;

/**
 * Class CacheManager
 * @package SocialWatermarkPro\Utilities
 */
class CacheManager {

    /**
     * The path to the cache directory.
     *
     * @var string
     */
    private $cache_dir_path;

    /**
     * The URL of the cache directory.
     *
     * @var string
     */
    private $cache_dir_url;

    /**
     * CacheManager constructor.
     */
    public function __construct() {
        $upload_dir = wp_upload_dir();
        $this->cache_dir_path = $upload_dir['basedir'] . '/social-watermarks/';
        $this->cache_dir_url = $upload_dir['baseurl'] . '/social-watermarks/';
    }

    /**
     * Ensures the cache directory exists and is protected.
     */
    public function ensure_directory_exists(): bool {
        if ( ! is_dir( $this->cache_dir_path ) ) {
            if ( ! wp_mkdir_p( $this->cache_dir_path ) ) {
                error_log( 'Social Watermark Pro: Unable to create cache directory at ' . $this->cache_dir_path . '. Please check file permissions.' );
                return false;
            }
        }

        // Create .htaccess file for security
        $htaccess_file = $this->cache_dir_path . '.htaccess';
        if ( ! file_exists( $htaccess_file ) ) {
            $htaccess_content = '# Disable direct access to files
<Files *.*>
    Deny from all
</Files>';
            if ( ! @file_put_contents( $htaccess_file, $htaccess_content ) ) {
                error_log( 'Social Watermark Pro: Unable to create .htaccess file in cache directory. Please check file permissions.' );
            }
        }
        return true;
    }

    /**
     * Clears the watermark cache.
     */
    public function clear_cache() {
        if ( ! isset( $_POST['_wpnonce'] ) || ! wp_verify_nonce( $_POST['_wpnonce'], 'swp_clear_cache' ) ) {
            wp_die( __( 'Invalid nonce.', 'social-watermark-pro' ) );
        }

        $files = glob( $this->cache_dir_path . '*' );
        foreach ( $files as $file ) {
            if ( is_file( $file ) ) {
                unlink( $file );
            }
        }

        wp_redirect( add_query_arg( 'swp_cache_cleared', 'true', admin_url( 'options-general.php?page=social-watermark-pro' ) ) );
        exit;
    }

    /**
     * Gets the cache directory path.
     *
     * @return string
     */
    public function get_cache_path() {
        return $this->cache_dir_path;
    }

    /**
     * Gets the cache directory URL.
     *
     * @return string
     */
    public function get_cache_url() {
        return $this->cache_dir_url;
    }
}
