<?php

namespace vocweb\UpgradePilot\Tests\Unit;

use PHPUnit\Framework\TestCase;
use vocweb\UpgradePilot\CodeScanner\CodeScanner;

class CodeScannerTest extends TestCase
{
    protected string $fixturesPath;

    protected function setUp(): void
    {
        parent::setUp();

        // Create temp fixtures
        $this->fixturesPath = sys_get_temp_dir() . '/upgrade-pilot-test-' . uniqid();
        mkdir($this->fixturesPath . '/app/Models', 0755, true);
        mkdir($this->fixturesPath . '/config', 0755, true);

        // Sample model with HasUuids
        file_put_contents($this->fixturesPath . '/app/Models/User.php', <<<'PHP'
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Foundation\Auth\User as Authenticatable;

class User extends Authenticatable
{
    use HasUuids;

    protected $dates = ['last_login_at', 'verified_at'];

    public function doSomething()
    {
        $request->mergeIfMissing(['settings.theme' => 'dark']);
    }
}
PHP);

        // Sample model with dispatchNow
        file_put_contents($this->fixturesPath . '/app/Models/Order.php', <<<'PHP'
<?php

namespace App\Models;

class Order
{
    public function process()
    {
        ProcessOrder::dispatchNow($this);
        SyncInventory::dispatchNow($this);
    }
}
PHP);

        // Sample config
        file_put_contents($this->fixturesPath . '/config/app.php', '<?php return [];');
    }

    protected function tearDown(): void
    {
        // Clean up fixtures
        $this->removeDir($this->fixturesPath);
        parent::tearDown();
    }

    public function test_scan_finds_code_patterns(): void
    {
        $scanner = new CodeScanner(['app'], []);

        $changes = collect([
            [
                'id' => 'has-uuids-v7',
                'severity' => 'medium',
                'title' => 'HasUuids test',
                'detection' => [
                    'type' => 'code_pattern',
                    'pattern' => 'use HasUuids;',
                ],
            ],
        ]);

        $results = $scanner->scan($changes, $this->fixturesPath);

        $this->assertCount(1, $results);
        $matched = $results->first();
        $this->assertEquals('has-uuids-v7', $matched['id']);
        $this->assertGreaterThan(0, $matched['match_count']);
    }

    public function test_scan_finds_multiple_occurrences(): void
    {
        $scanner = new CodeScanner(['app'], []);

        $changes = collect([
            [
                'id' => 'dispatch-now',
                'severity' => 'medium',
                'title' => 'dispatchNow test',
                'detection' => [
                    'type' => 'code_pattern',
                    'pattern' => 'dispatchNow(',
                ],
            ],
        ]);

        $results = $scanner->scan($changes, $this->fixturesPath);

        $matched = $results->firstWhere('id', 'dispatch-now');
        $this->assertNotNull($matched);
        $this->assertEquals(2, $matched['match_count']); // 2 dispatchNow calls
    }

    public function test_scan_respects_exclude_pattern(): void
    {
        $scanner = new CodeScanner(['app'], []);

        $changes = collect([
            [
                'id' => 'has-uuids-v7',
                'severity' => 'medium',
                'title' => 'HasUuids with exclude',
                'detection' => [
                    'type' => 'code_pattern',
                    'pattern' => 'use HasUuids;',
                    'exclude' => 'HasVersion4Uuids',
                ],
            ],
        ]);

        $results = $scanner->scan($changes, $this->fixturesPath);

        // Should find it since User.php doesn't contain HasVersion4Uuids
        $this->assertCount(1, $results);
    }

    public function test_scan_without_detection_is_advisory(): void
    {
        $scanner = new CodeScanner(['app'], []);

        $changes = collect([
            [
                'id' => 'advisory-only',
                'severity' => 'low',
                'title' => 'Advisory change',
                // No 'detection' key
            ],
        ]);

        $results = $scanner->scan($changes, $this->fixturesPath);

        $matched = $results->firstWhere('id', 'advisory-only');
        $this->assertNotNull($matched);
        $this->assertEquals('advisory', $matched['detection_type']);
        $this->assertEquals(0, $matched['match_count']);
    }

    public function test_scan_no_match_returns_empty(): void
    {
        $scanner = new CodeScanner(['app'], []);

        $changes = collect([
            [
                'id' => 'no-match',
                'severity' => 'low',
                'title' => 'Should not match',
                'detection' => [
                    'type' => 'code_pattern',
                    'pattern' => 'THIS_PATTERN_DOES_NOT_EXIST_ANYWHERE',
                ],
            ],
        ]);

        $results = $scanner->scan($changes, $this->fixturesPath);

        $this->assertEmpty($results);
    }

    public function test_scan_reports_correct_line_numbers(): void
    {
        $scanner = new CodeScanner(['app'], []);

        $changes = collect([
            [
                'id' => 'dates-property',
                'severity' => 'high',
                'title' => '$dates property',
                'detection' => [
                    'type' => 'code_pattern',
                    'pattern' => 'protected $dates',
                ],
            ],
        ]);

        $results = $scanner->scan($changes, $this->fixturesPath);

        $matched = $results->firstWhere('id', 'dates-property');
        $this->assertNotNull($matched);

        $fileMatch = $matched['matched_files'][0] ?? null;
        $this->assertNotNull($fileMatch);
        $this->assertStringContainsString('User.php', $fileMatch['file']);

        $lineMatch = $fileMatch['matches'][0] ?? null;
        $this->assertNotNull($lineMatch);
        $this->assertGreaterThan(0, $lineMatch['line']);
    }

    public function test_scan_with_search_patterns(): void
    {
        $scanner = new CodeScanner(['app'], []);

        $changes = collect([
            [
                'id' => 'merge-if-missing',
                'severity' => 'medium',
                'title' => 'mergeIfMissing test',
                'detection' => [
                    'type' => 'code_pattern',
                    'search_patterns' => [
                        '->mergeIfMissing(',
                    ],
                ],
            ],
        ]);

        $results = $scanner->scan($changes, $this->fixturesPath);

        $matched = $results->firstWhere('id', 'merge-if-missing');
        $this->assertNotNull($matched);
        $this->assertEquals(1, $matched['match_count']);
    }

    protected function removeDir(string $dir): void
    {
        if (! is_dir($dir)) {
            return;
        }
        $items = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \RecursiveDirectoryIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($items as $item) {
            $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }
        rmdir($dir);
    }
}
