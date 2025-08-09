<?php
/**
 * Plugin Name:       Social Watermark Pro
 * Plugin URI:        https://example.com/plugins/the-basics/
 * Description:       Adds a customizable watermark to featured images for social media sharing.
 * Version:           1.1.0
 * Requires at least: 5.2
 * Requires PHP:      7.2
 * Author:            Md Mostafizur Rahman
 * Author URI:        https://github.com/jahid32
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       social-watermark-pro
 * Domain Path:       /languages
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit; // Exit if accessed directly.
}

// Define plugin version constant for cache keys and internal use
if ( ! defined( 'SWP_VERSION' ) ) {
    define( 'SWP_VERSION', '1.1.0' );
}

/**
 * Load plugin text domain for translations.
 * Note: Load on `init` to avoid "_load_textdomain_just_in_time called incorrectly" notices.
 */
add_action( 'init', function() {
    load_plugin_textdomain( 'social-watermark-pro', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );
} );

// Check for Composer's autoloader
$autoloader = __DIR__ . '/vendor/autoload.php';
if ( ! is_readable( $autoloader ) ) {
    add_action( 'admin_notices', function() {
        echo '<div class="notice notice-error"><p>';
        echo esc_html__( 'Social Watermark Pro: Composer autoloader not found. Please run "composer install".', 'social-watermark-pro' );
        echo '</p></div>';
    } );
    add_action( 'admin_init', function() {
        deactivate_plugins( plugin_basename( __FILE__ ) );
    } );
    return;
}

require $autoloader;

use SocialWatermarkPro\Utilities\CacheManager;

// Register plugin lifecycle hooks where WordPress can reach them.
register_activation_hook( __FILE__, [ CacheManager::class, 'activate' ] );
register_deactivation_hook( __FILE__, [ CacheManager::class, 'deactivate' ] );
register_uninstall_hook( __FILE__, [ CacheManager::class, 'uninstall' ] );

// Register WP-CLI commands if available
if ( defined( 'WP_CLI' ) && WP_CLI ) {
    \WP_CLI::add_command( 'swp', \SocialWatermarkPro\CLI\Commands::class );
    \WP_CLI::add_command( 'social-watermark', \SocialWatermarkPro\CLI\Commands::class );
}

// Initialize the plugin
new \SocialWatermarkPro\Plugin();
