<?php

use WP_UnitTestCase as TestCase;
use SocialWatermarkPro\Image\Watermarker;

/**
 * Ensures cache key hashing is stable and sensitive to settings changes.
 */
final class WatermarkerCacheKeyTest extends TestCase
{
    private $tmpDir;
    private $origImg;
    private $wmImg;

    protected function setUp(): void
    {
parent::setUp();
        if (!function_exists('imagecreatetruecolor')) {
            $this->markTestSkipped('GD not available');
        }
        // Create a temporary directory for our fake uploads cache if needed.
        $this->tmpDir = sys_get_temp_dir() . '/swp-tests-' . uniqid();
        if (!is_dir($this->tmpDir)) {
            mkdir($this->tmpDir, 0777, true);
        }

        // Generate a base 1200x630 JPEG image and a small watermark PNG.
        $this->origImg = $this->tmpDir . '/base-1200x630.jpg';
        $im = imagecreatetruecolor(1200, 630);
        $bg = imagecolorallocate($im, 240, 240, 240);
        imagefilledrectangle($im, 0, 0, 1200, 630, $bg);
        imagejpeg($im, $this->origImg, 90);
        imagedestroy($im);

        $this->wmImg = $this->tmpDir . '/watermark.png';
        $wm = imagecreatetruecolor(200, 100);
        imagesavealpha($wm, true);
        $transparent = imagecolorallocatealpha($wm, 0, 0, 0, 127);
        imagefilledrectangle($wm, 0, 0, 200, 100, $transparent);
        $red = imagecolorallocatealpha($wm, 255, 0, 0, 40);
        imagefilledellipse($wm, 100, 50, 160, 80, $red);
        imagepng($wm, $this->wmImg, 4);
        imagedestroy($wm);

        // Stub get_attached_file to resolve a numeric ID to our watermark path.
        add_filter('get_attached_file', function ($return, $attachment_id) {
            if ((int) $attachment_id === 555999) {
                return $this->wmImg;
            }
            return $return;
        }, 10, 2);

        // Ensure uploads dir is available for CacheManager
        add_filter('upload_dir', function ($dirs) {
            // Force uploads to our tmp dir to avoid permission issues
            $base = $this->tmpDir . '/uploads';
            if (!is_dir($base)) {
                mkdir($base, 0777, true);
            }
            $dirs['basedir'] = $base;
            $dirs['baseurl'] = 'http://example.org/uploads';
            return $dirs;
        });
    }

    protected function tearDown(): void
    {
        // Clean up temp files
        if (is_dir($this->tmpDir)) {
            $it = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($this->tmpDir, FilesystemIterator::SKIP_DOTS),
                RecursiveIteratorIterator::CHILD_FIRST
            );
            foreach ($it as $file) {
                $file->isDir() ? rmdir($file->getPathname()) : @unlink($file->getPathname());
            }
            @rmdir($this->tmpDir);
        }
        parent::tearDown();
    }

    public function test_same_settings_produce_same_url(): void
    {
        $wm = new Watermarker();
        $settings = [
            'watermark_id' => 555999,
            'position'     => 'bottom-right',
            'opacity'      => 75,
            'margin'       => 10,
            'quality'      => 85,
            'format'       => 'jpeg',
        ];
        $url1 = $wm->create_watermarked_image($this->origImg, $settings);
        $this->assertNotSame('', $url1, 'First watermark URL should not be empty');
        $url2 = $wm->create_watermarked_image($this->origImg, $settings);
        $this->assertSame($url1, $url2, 'URLs must be identical for same inputs (cache hit)');
    }

    public function test_changing_settings_changes_url(): void
    {
        $wm = new Watermarker();
        $base = [
            'watermark_id' => 555999,
            'position'     => 'bottom-right',
            'opacity'      => 75,
            'margin'       => 10,
            'quality'      => 85,
            'format'       => 'jpeg',
        ];
        $urlA = $wm->create_watermarked_image($this->origImg, $base);
        $this->assertNotSame('', $urlA);

        // Change opacity should yield new cache key and different filename
        $changed = $base;
        $changed['opacity'] = 60;
        $urlB = $wm->create_watermarked_image($this->origImg, $changed);
        $this->assertNotSame($urlA, $urlB, 'Changing settings should alter cache key/URL');
    }
}
