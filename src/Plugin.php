<?php

namespace SocialWatermarkPro;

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

        register_activation_hook( __FILE__, [ $this->cache_manager, 'ensure_directory_exists' ] );
        register_deactivation_hook( __FILE__, [ $this->cache_manager, 'clear_cache' ] );

        new SettingsPage( $this->cache_manager );
        new OpenGraph();
    }
}
