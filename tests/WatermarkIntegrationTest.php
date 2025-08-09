<?php

use WP_UnitTestCase as TestCase;
use SocialWatermarkPro\Image\Watermarker;

final class WatermarkIntegrationTest extends TestCase
{
    private $base;
    private $wm;

    protected function setUp(): void
    {
        parent::setUp();
        // Generate images
        $this->base = imagecreatetruecolor(1200, 630);
        $bg = imagecolorallocate($this->base, 220, 230, 240);
        imagefilledrectangle($this->base, 0, 0, 1200, 630, $bg);
        $this->wm   = imagecreatetruecolor(300, 150);
        imagesavealpha($this->wm, true);
        $trans = imagecolorallocatealpha($this->wm, 0, 0, 0, 127);
        imagefilledrectangle($this->wm, 0, 0, 300, 150, $trans);
        $blue = imagecolorallocatealpha($this->wm, 0, 0, 255, 40);
        imagefilledellipse($this->wm, 150, 75, 220, 110, $blue);

        $upload = wp_upload_dir();
        $dir = rtrim($upload['basedir'], '/\\') . '/swp-int-tests';
        if (!is_dir($dir)) { wp_mkdir_p($dir); }
        $this->base = $dir . '/base.jpg';
        $this->wm   = $dir . '/wm.png';
        imagejpeg($GLOBALS['swp_base'] = imagecreatetruecolor(1,1)); // no-op to ensure GD available
    }

    public function test_generate_with_gd_under_target_time(): void
    {
        // Save images
        $upload = wp_upload_dir();
        $dir = rtrim($upload['basedir'], '/\\') . '/swp-int-tests';
        $basePath = $dir . '/base.jpg';
        $wmPath = $dir . '/wm.png';
        $b = imagecreatetruecolor(1200, 630);
        $bg = imagecolorallocate($b, 220, 230, 240);
        imagefilledrectangle($b, 0, 0, 1200, 630, $bg);
        imagejpeg($b, $basePath, 92);
        imagedestroy($b);

        $w = imagecreatetruecolor(300, 150);
        imagesavealpha($w, true);
        $trans = imagecolorallocatealpha($w, 0, 0, 0, 127);
        imagefilledrectangle($w, 0, 0, 300, 150, $trans);
        $blue = imagecolorallocatealpha($w, 0, 0, 255, 40);
        imagefilledellipse($w, 150, 75, 220, 110, $blue);
        imagepng($w, $wmPath, 4);
        imagedestroy($w);

        add_filter('get_attached_file', function ($ret, $id) use ($wmPath) { return (int)$id === 12345 ? $wmPath : $ret; }, 10, 2);
        add_filter('upload_dir', function ($dirs) {
            $base = sys_get_temp_dir() . '/swp-int-uploads';
            if (!is_dir($base)) { mkdir($base, 0777, true); }
            $dirs['basedir'] = $base; $dirs['baseurl'] = 'http://example.org/uploads';
            return $dirs;
        });
        add_filter('wp_image_editors', function ($editors) { return ['WP_Image_Editor_GD']; });

        $wm = new Watermarker();
        $settings = [
            'watermark_id' => 12345,
            'position'     => 'bottom-right',
            'opacity'      => 75,
            'margin'       => 10,
            'format'       => 'jpeg',
            'quality'      => 90,
        ];
        $start = microtime(true);
        $url = $wm->create_watermarked_image($basePath, $settings);
        $elapsed = (microtime(true) - $start) * 1000.0; // ms
        $this->assertNotSame('', $url);
        // Target: < 120 ms for GD
        $this->assertLessThan(120.0, $elapsed, 'GD generation exceeded time budget: ' . $elapsed . ' ms');
    }

    public function test_generate_with_imagick_under_target_time(): void
    {
        if (!class_exists('Imagick')) {
            $this->markTestSkipped('Imagick not available in this environment');
        }
        $upload = wp_upload_dir();
        $dir = rtrim($upload['basedir'], '/\\') . '/swp-int-tests';
        $basePath = $dir . '/base.jpg';
        $wmPath = $dir . '/wm.png';
        if (!file_exists($basePath) || !file_exists($wmPath)) {
            // create if missing
            $b = imagecreatetruecolor(1200, 630);
            $bg = imagecolorallocate($b, 220, 230, 240);
            imagefilledrectangle($b, 0, 0, 1200, 630, $bg);
            imagejpeg($b, $basePath, 92);
            imagedestroy($b);

            $w = imagecreatetruecolor(300, 150);
            imagesavealpha($w, true);
            $trans = imagecolorallocatealpha($w, 0, 0, 0, 127);
            imagefilledrectangle($w, 0, 0, 300, 150, $trans);
            $blue = imagecolorallocatealpha($w, 0, 0, 255, 40);
            imagefilledellipse($w, 150, 75, 220, 110, $blue);
            imagepng($w, $wmPath, 4);
            imagedestroy($w);
        }

        add_filter('get_attached_file', function ($ret, $id) use ($wmPath) { return (int)$id === 12345 ? $wmPath : $ret; }, 10, 2);
        add_filter('upload_dir', function ($dirs) {
            $base = sys_get_temp_dir() . '/swp-int-uploads';
            if (!is_dir($base)) { mkdir($base, 0777, true); }
            $dirs['basedir'] = $base; $dirs['baseurl'] = 'http://example.org/uploads';
            return $dirs;
        });
        add_filter('wp_image_editors', function ($editors) { return ['WP_Image_Editor_Imagick']; });

        $wm = new Watermarker();
        $settings = [
            'watermark_id' => 12345,
            'position'     => 'bottom-right',
            'opacity'      => 75,
            'margin'       => 10,
            'format'       => 'jpeg',
            'quality'      => 90,
        ];
        $start = microtime(true);
        $url = $wm->create_watermarked_image($basePath, $settings);
        $elapsed = (microtime(true) - $start) * 1000.0; // ms
        $this->assertNotSame('', $url);
        // Target: < 60 ms for Imagick
        $this->assertLessThan(60.0, $elapsed, 'Imagick generation exceeded time budget: ' . $elapsed . ' ms');
    }
}
