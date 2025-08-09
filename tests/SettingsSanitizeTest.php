<?php

use WP_UnitTestCase as TestCase;
use SocialWatermarkPro\Admin\SettingsPage;
use SocialWatermarkPro\Utilities\CacheManager;

final class SettingsSanitizeTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // Make current user admin for capability checks
        $user_id = self::factory()->user->create(['role' => 'administrator']);
        wp_set_current_user($user_id);

        // Ensure upload dir safe
        add_filter('upload_dir', function ($dirs) {
            $base = sys_get_temp_dir() . '/swp-settings-tests';
            if (!is_dir($base)) {
                mkdir($base, 0777, true);
            }
            $dirs['basedir'] = $base;
            $dirs['baseurl'] = 'http://example.org/uploads';
            return $dirs;
        });
    }

    public function test_invalid_position_is_rejected(): void
    {
        $sp = new SettingsPage(new CacheManager());
        $san = $sp->sanitize_settings([
            'swp_watermark_position' => 'not-a-pos',
        ]);
        $this->assertArrayNotHasKey('swp_watermark_position', $san);
    }

    public function test_numbers_are_clamped_and_sanitized(): void
    {
        $sp = new SettingsPage(new CacheManager());
        $san = $sp->sanitize_settings([
            'swp_watermark_opacity' => 200,
            'swp_watermark_margin'  => -5,
            'swp_jpeg_quality'      => 101,
        ]);
        $this->assertSame(100, $san['swp_watermark_opacity']);
        $this->assertSame(0, $san['swp_watermark_margin']);
        $this->assertSame(100, $san['swp_jpeg_quality']);
    }

    public function test_post_types_are_intersected_with_public(): void
    {
        register_post_type('private_type', ['public' => false]);
        register_post_type('public_type', ['public' => true, 'label' => 'Public Type']);
        $sp = new SettingsPage(new CacheManager());
        $san = $sp->sanitize_settings([
            'swp_post_types' => ['public_type', 'private_type', 'unknown'],
        ]);
        $this->assertSame(['public_type'], $san['swp_post_types']);
    }
}
