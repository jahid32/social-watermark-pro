<?php

use WP_UnitTestCase as TestCase;
use SocialWatermarkPro\Integrations\OpenGraph;
use SocialWatermarkPro\Image\Watermarker;

final class OpenGraphTest extends TestCase
{
    protected function setUp(): void
    {
parent::setUp();
        if (!function_exists('imagecreatetruecolor')) {
            $this->markTestSkipped('GD not available');
        }
        // Set up a singular post with thumbnail
        $post_id = self::factory()->post->create(['post_type' => 'post', 'post_status' => 'publish']);
        // Create a fake attachment ID and map to temp path
        $upload = wp_upload_dir();
        $base = rtrim($upload['basedir'], '/\\') . '/swp-og-tests';
        if (!is_dir($base)) { wp_mkdir_p($base); }
        $thumb = $base . '/thumb.jpg';
        $im = imagecreatetruecolor(1200, 630);
        $bg = imagecolorallocate($im, 200, 200, 200);
        imagefilledrectangle($im, 0, 0, 1200, 630, $bg);
        imagejpeg($im, $thumb, 90);
        imagedestroy($im);
        $thumb_id = 321000; // arbitrary
        add_filter('get_attached_file', function ($ret, $id) use ($thumb) { return (int)$id === 321000 ? $thumb : $ret; }, 10, 2);

        update_option('swp_settings', [
            'swp_post_types' => ['post'],
            'swp_watermark_image' => 321000,
            'swp_watermark_position' => 'bottom-right',
            'swp_watermark_opacity' => 75,
            'swp_watermark_margin' => 10,
            'swp_jpeg_quality' => 85,
        ]);

        // Force the loop context
        global $post; $post = get_post($post_id);
        setup_postdata($post);
    }

    public function test_yoast_filter_returns_single_url(): void
    {
        // Simulate Yoast active: filter directly
        $og = new OpenGraph();
        // Directly call method; ensure it returns a string and not array duplication
        $result = $og->filter_yoast_opengraph_image('');
        $this->assertIsString($result);
        $this->assertNotSame('', $result);
    }

    public function test_rankmath_url_filter_returns_single_url(): void
    {
        $og = new OpenGraph();
        $result = $og->filter_opengraph_url('http://original');
        $this->assertIsString($result);
        $this->assertNotSame('', $result);
    }

    public function test_seopress_meta_tag_contains_single_tag(): void
    {
        $og = new OpenGraph();
        $html = $og->filter_seopress_og_thumb('');
        $this->assertStringContainsString('<meta property="og:image"', $html);
        // Ensure exactly one meta tag by a naive count
        $this->assertSame(1, substr_count($html, '<meta'));
    }
}
