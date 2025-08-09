<?php

namespace SocialWatermarkPro\Utilities;

defined( 'ABSPATH' ) || exit;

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
     * Path to preview subdirectory.
     *
     * @var string
     */
    private $preview_dir_path;

    /**
     * URL to preview subdirectory.
     *
     * @var string
     */
    private $preview_dir_url;

    /**
     * Preview cache TTL in seconds.
     *
     * @var int
     */
    private $preview_ttl = 3600; // 1 hour

    /**
     * CacheManager constructor.
     */
    public function __construct() {
        $upload_dir            = wp_upload_dir();
        $this->cache_dir_path  = rtrim( $upload_dir['basedir'], '/\\' ) . '/social-watermarks/';
        $this->cache_dir_url   = rtrim( $upload_dir['baseurl'], '/\\' ) . '/social-watermarks/';
        $this->preview_dir_path = $this->cache_dir_path . 'preview/';
        $this->preview_dir_url  = $this->cache_dir_url . 'preview/';
    }

    /**
     * Initialize the WP_Filesystem and return it or null on failure.
     *
     * @return \WP_Filesystem_Base|null
     */
    private function get_filesystem() {
        global $wp_filesystem;
        if ( ! function_exists( 'request_filesystem_credentials' ) ) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
        }
        if ( ! $wp_filesystem ) {
            WP_Filesystem();
        }
        return $wp_filesystem ?: null;
    }

    /**
     * Ensures the cache directory exists and is protected by blank index.html files.
     */
    public function ensure_directory_exists(): bool {
        $fs = $this->get_filesystem();

        // Create directories (root and preview)
        foreach ( [ $this->cache_dir_path, $this->preview_dir_path ] as $dir ) {
            if ( ! is_dir( $dir ) && ! wp_mkdir_p( $dir ) ) {
                error_log( 'Social Watermark Pro: Unable to create cache directory at ' . $dir . '. Please check file permissions.' );
                return false;
            }
        }

        // Remove any restrictive .htaccess if it exists (we avoid server-specific directives)
        foreach ( [ $this->cache_dir_path, $this->preview_dir_path ] as $dir ) {
            $ht = trailingslashit( $dir ) . '.htaccess';
            if ( file_exists( $ht ) ) {
                if ( $fs ) {
                    $fs->delete( $ht );
                } else {
                    @unlink( $ht );
                }
            }
        }

        // Write blank index.html files to prevent directory listing (portable across hosts)
        $index_files = [
            trailingslashit( $this->cache_dir_path ) . 'index.html',
            trailingslashit( $this->preview_dir_path ) . 'index.html',
        ];

        foreach ( $index_files as $index_file ) {
            if ( ! file_exists( $index_file ) ) {
                if ( $fs ) {
                    $fs->put_contents( $index_file, '', FS_CHMOD_FILE );
                } else {
                    @file_put_contents( $index_file, '' );
                }
            }
        }

        return true;
    }

    /**
     * Handle admin request to clear cache with nonce and redirect.
     */
    public function handle_clear_cache_request() {
        // Capability check: only allow administrators/options managers
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( __( 'You do not have sufficient permissions to perform this action.', 'social-watermark-pro' ) );
        }

        // Verify nonce using WordPress helper
        check_admin_referer( 'swp_clear_cache' );

        $this->delete_cache_files();

        // Surface success message via settings errors so it appears on the settings page
        add_settings_error(
            'swp_settings',
            'swp_cache_cleared',
            __( 'Watermark cache cleared successfully.', 'social-watermark-pro' ),
            'updated'
        );
        // Persist the message across redirect
        set_transient( 'settings_errors', get_settings_errors(), 30 );

        wp_safe_redirect( add_query_arg( 'settings-updated', 'true', admin_url( 'options-general.php?page=social-watermark-pro' ) ) );
        exit;
    }

    /**
     * Delete cached watermark files. If $preview is null, purge both; otherwise purge that scope.
     */
    public function delete_cache_files( ?bool $preview = null ): void {
        $fs = $this->get_filesystem();
        $targets = [];
        if ( $preview === null ) {
            $targets = [ $this->cache_dir_path, $this->preview_dir_path ];
        } elseif ( $preview ) {
            $targets = [ $this->preview_dir_path ];
        } else {
            $targets = [ $this->cache_dir_path ];
        }

        foreach ( $targets as $dir ) {
            if ( is_dir( $dir ) ) {
                // Use WP_Filesystem when available for portability
                if ( $fs ) {
                    $list = $fs->dirlist( $dir );
                    if ( is_array( $list ) ) {
                        foreach ( array_keys( $list ) as $file ) {
                            $path = trailingslashit( $dir ) . $file;
                            // Don't delete placeholder index.html
                            if ( basename( $path ) === 'index.html' ) {
                                continue;
                            }
                            if ( ! $fs->is_dir( $path ) ) {
                                $fs->delete( $path );
                            }
                        }
                    }
                } else {
                    $files = glob( trailingslashit( $dir ) . '*' );
                    if ( is_array( $files ) ) {
                        foreach ( $files as $file ) {
                            if ( is_file( $file ) && basename( $file ) !== 'index.html' ) {
                                @unlink( $file );
                            }
                        }
                    }
                }
            }
        }
    }

    /**
     * Callback for update_option on our settings to purge caches when settings change.
     *
     * @param mixed  $old_value
     * @param mixed  $value
     * @param string $option
     */
    public function purge_on_settings_change( $old_value, $value, string $option ): void {
        if ( $option === 'swp_settings' ) {
            $this->delete_cache_files();
        }
    }

    /**
     * Activation callback: ensure cache directory exists.
     */
    public static function activate(): void {
        ( new self() )->ensure_directory_exists();
    }

    /**
     * Deactivation callback: purge cache files.
     */
    public static function deactivate(): void {
        ( new self() )->delete_cache_files();
    }

    /**
     * Uninstall callback: purge cache and delete options.
     */
    public static function uninstall(): void {
        ( new self() )->delete_cache_files();
        delete_option( 'swp_settings' );
    }

    /**
     * Gets the cache directory path.
     *
     * @param bool $preview Use preview subfolder.
     * @return string
     */
    public function get_cache_path( bool $preview = false ) {
        return $preview ? $this->preview_dir_path : $this->cache_dir_path;
    }

    /**
     * Gets the cache directory URL.
     *
     * @param bool $preview Use preview subfolder.
     * @return string
     */
    public function get_cache_url( bool $preview = false ) {
        return $preview ? $this->preview_dir_url : $this->cache_dir_url;
    }

    /**
     * Deletes preview files older than $ttl seconds (default 1 hour).
     */
    public function purge_expired_previews( ?int $ttl = null ): void {
        $ttl = $ttl !== null ? (int) $ttl : (int) $this->preview_ttl;
        $dir = $this->preview_dir_path;
        if ( ! is_dir( $dir ) ) {
            return;
        }
        $now = time();
        $fs = $this->get_filesystem();
        if ( $fs ) {
            $list = $fs->dirlist( $dir );
            if ( is_array( $list ) ) {
                foreach ( $list as $file => $info ) {
                    $path = trailingslashit( $dir ) . $file;
                    if ( $file === 'index.html' || $fs->is_dir( $path ) ) {
                        continue;
                    }
                    $mtime = isset( $info['lastmodunix'] ) ? (int) $info['lastmodunix'] : @filemtime( $path );
                    if ( $mtime && ( $now - $mtime ) > $ttl ) {
                        $fs->delete( $path );
                    }
                }
            }
        } else {
            foreach ( glob( trailingslashit( $dir ) . '*' ) as $path ) {
                if ( is_file( $path ) && basename( $path ) !== 'index.html' ) {
                    $mtime = @filemtime( $path );
                    if ( $mtime && ( $now - $mtime ) > $ttl ) {
                        @unlink( $path );
                    }
                }
            }
        }
    }
}
