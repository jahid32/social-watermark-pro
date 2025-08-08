<?php
use PHPUnit\Framework\TestCase;

final class PluginSmokeTest extends TestCase
{
    public function test_plugin_class_exists(): void
    {
        require_once dirname(__DIR__) . '/social-watermark-pro.php';
        $this->assertTrue(class_exists('SocialWatermarkPro\\Plugin'));
    }
}

