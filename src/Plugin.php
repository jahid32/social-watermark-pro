<?php

namespace SocialWatermarkPro;

defined( 'ABSPATH' ) || exit;

use SocialWatermarkPro\Admin\SettingsPage;
use SocialWatermarkPro\Integrations\OpenGraph;
use SocialWatermarkPro\Utilities\CacheManager;

/**
 * Class Plugin
 * @package SocialWatermarkPro
 */
class Plugin {

    /**
     * The cache manager instance.
     *
     * @var CacheManager
     */
    private $cache_manager;

    /**
     * Plugin constructor.
     */
    public function __construct() {
        $this->cache_manager = new CacheManager();

        // Purge caches when settings change
        add_action( 'update_option_swp_settings', [ $this->cache_manager, 'purge_on_settings_change' ], 10, 3 );

        // Hooks are registered in the main plugin file so WP can reach them.
        new SettingsPage( $this->cache_manager );
        new OpenGraph();
    }
}
