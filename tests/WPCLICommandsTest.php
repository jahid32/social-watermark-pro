<?php

use WP_UnitTestCase as TestCase;
use SocialWatermarkPro\CLI\Commands;

// Minimal stubs for WP_CLI in unit context
if (!class_exists('WP_CLI')) {
    class WP_CLI {
        public static $messages = [];
        public static function error($message) { throw new RuntimeException((string)$message); }
        public static function success($message) { self::$messages[] = ['success', (string)$message]; }
        public static function confirm($message) { /* no-op for tests */ }
    }
}
namespace WP_CLI { // provide Utils class in WP_CLI namespace
    if (!class_exists('WP_CLI\\Utils')) {
        class Utils {
            public static function get_flag_value($assoc_args, $key, $default = false) {
                return isset($assoc_args[$key]) ? (bool)$assoc_args[$key] : $default;
            }
            public static function make_progress_bar($label, $count) {
                return new class {
                    public function tick() {}
                    public function finish() {}
                };
            }
        }
    }
}

namespace { // back to global namespace

final class WPCLICommandsTest extends TestCase
{
    private $cacheDir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->cacheDir = sys_get_temp_dir() . '/swp-cli-tests-' . uniqid();
        // point uploads to temp dir so CacheManager uses it
        add_filter('upload_dir', function ($dirs) {
            $base = sys_get_temp_dir() . '/swp-cli-tests';
            if (!is_dir($base)) {
                mkdir($base, 0777, true);
            }
            $dirs['basedir'] = $base;
            $dirs['baseurl'] = 'http://example.org/uploads';
            return $dirs;
        });
        // Ensure directory and create some fake cache files
        $upload = wp_upload_dir();
        $dir = rtrim($upload['basedir'], '/\\') . '/social-watermarks/';
        if (!is_dir($dir)) { wp_mkdir_p($dir); }
        file_put_contents($dir . 'foo.jpg', 'x');
        file_put_contents($dir . 'index.html', '');
        $preview = $dir . 'preview/';
        if (!is_dir($preview)) { wp_mkdir_p($preview); }
        file_put_contents($preview . 'bar.jpg', 'x');
    }

    public function test_flags_conflict_is_reported(): void
    {
        $cmd = new Commands();
        $this->expectException(\RuntimeException::class);
        $cmd->clear_cache([], ['preview' => true, 'regular' => true, 'force' => true]);
    }

    public function test_clear_cache_deletes_files(): void
    {
        $cmd = new Commands();
        \WP_CLI::$messages = [];
        $cmd->clear_cache([], ['force' => true]);
        $upload = wp_upload_dir();
        $dir = rtrim($upload['basedir'], '/\\') . '/social-watermarks/';
        $files = glob($dir . '*');
        $previewFiles = glob($dir . 'preview/*');
        // Only index.html should remain in root, and preview dir may be empty
        $this->assertSame(['index.html'], array_values(array_map('basename', array_filter($files, 'is_file'))));
        $this->assertSame([], array_values(array_map('basename', array_filter($previewFiles ?: [], 'is_file'))));
    }
}
}
