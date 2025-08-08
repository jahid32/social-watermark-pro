<?php
/**
 * Plugin Name:       Social Watermark Pro
 * Plugin URI:        https://example.com/plugins/the-basics/
 * Description:       Adds a customizable watermark to featured images for social media sharing.
 * Version:           1.1.0
 * Requires at least: 5.2
 * Requires PHP:      7.2
 * Author:            Gemini
 * Author URI:        https://gemini.google.com/
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       social-watermark-pro
 * Domain Path:       /languages
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit; // Exit if accessed directly.
}

/**
 * Load plugin text domain for translations.
 */
add_action( 'plugins_loaded', function() {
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

// Initialize the plugin
new \SocialWatermarkPro\Plugin();
