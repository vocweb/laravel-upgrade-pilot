<?php

declare(strict_types=1);

namespace vocweb\UpgradePilot\Tests\Unit;

use PHPUnit\Framework\TestCase;
use vocweb\UpgradePilot\Analysis\VersionDetector;

class VersionDetectorTest extends TestCase
{
    protected VersionDetector $detector;

    protected function setUp(): void
    {
        parent::setUp();
        $this->detector = new VersionDetector();
    }

    public function test_detect_laravel_version_from_lock(): void
    {
        $basePath = __DIR__ . '/../Fixtures/sample-project';
        $version = $this->detector->detectLaravelVersion($basePath);

        $this->assertNotNull($version);
        $this->assertEquals('11.0.0', $version);
    }

    public function test_get_major_version(): void
    {
        $this->assertEquals(11, $this->detector->getMajorVersion('11.0.0'));
        $this->assertEquals(12, $this->detector->getMajorVersion('v12.3.1'));
        $this->assertEquals(9, $this->detector->getMajorVersion('9.52.16'));
    }

    public function test_detect_php_version(): void
    {
        $version = $this->detector->detectPhpVersion();
        $this->assertNotEmpty($version);
        $this->assertMatchesRegularExpression('/^\d+\.\d+\.\d+$/', $version);
    }

    public function test_get_required_php_version(): void
    {
        $this->assertEquals('8.0', $this->detector->getRequiredPhpVersion(9));
        $this->assertEquals('8.1', $this->detector->getRequiredPhpVersion(10));
        $this->assertEquals('8.2', $this->detector->getRequiredPhpVersion(11));
        $this->assertEquals('8.2', $this->detector->getRequiredPhpVersion(12));
        $this->assertEquals('8.3', $this->detector->getRequiredPhpVersion(13));
    }

    public function test_get_installed_packages(): void
    {
        $basePath = __DIR__ . '/../Fixtures/sample-project';
        $packages = $this->detector->getInstalledPackages($basePath);

        $this->assertArrayHasKey('laravel/framework', $packages);
        $this->assertArrayHasKey('nesbot/carbon', $packages);
        $this->assertEquals('11.0.0', $packages['laravel/framework']['version']);
    }

    public function test_returns_null_or_fallback_for_missing_lock_file(): void
    {
        $version = $this->detector->detectLaravelVersion('/nonexistent/path');
        // May return null or the Application::VERSION constant as fallback
        if ($version !== null) {
            $this->assertMatchesRegularExpression('/^\d+\.\d+\.\d+/', $version);
        } else {
            $this->assertNull($version);
        }
    }

    public function test_get_php_extensions(): void
    {
        $extensions = $this->detector->getPhpExtensions();
        $this->assertIsArray($extensions);
        $this->assertNotEmpty($extensions);
    }
}
