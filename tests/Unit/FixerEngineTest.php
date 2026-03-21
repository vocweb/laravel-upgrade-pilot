<?php

declare(strict_types=1);

namespace vocweb\UpgradePilot\Tests\Unit;

use PHPUnit\Framework\TestCase;
use vocweb\UpgradePilot\Fixer\FixerEngine;
use vocweb\UpgradePilot\Fixer\FixResult;

class FixerEngineTest extends TestCase
{
    protected string $fixturesPath;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fixturesPath = sys_get_temp_dir() . '/upgrade-pilot-fixer-' . uniqid();
        mkdir($this->fixturesPath . '/app/Models', 0755, true);

        // Create a sample PHP file with known patterns
        file_put_contents($this->fixturesPath . '/app/Models/User.php', <<<'PHP'
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;

class User
{
    use HasUuids;

    public function process()
    {
        ProcessOrder::dispatchNow($this);
    }
}
PHP);

        // Create a composer.json
        file_put_contents($this->fixturesPath . '/composer.json', json_encode([
            'require' => [
                'php' => '^8.2',
                'laravel/framework' => '^11.0',
                'nesbot/carbon' => '^2.0',
                'spatie/once' => '^3.0',
            ],
        ], JSON_PRETTY_PRINT));
    }

    protected function tearDown(): void
    {
        $this->removeDir($this->fixturesPath);
        parent::tearDown();
    }

    public function test_preview_code_replace(): void
    {
        $engine = new FixerEngine();

        $changes = collect([
            [
                'id' => 'dispatch-now',
                'severity' => 'medium',
                'title' => 'dispatchNow removed',
                'auto_fix' => [
                    'type' => 'code_replace',
                    'search' => 'dispatchNow(',
                    'replace' => 'dispatchSync(',
                ],
                'matched_files' => [
                    [
                        'file' => 'app/Models/User.php',
                        'matches' => [['line' => 13, 'pattern' => 'dispatchNow(', 'match' => 'dispatchNow(']],
                    ],
                ],
                'match_count' => 1,
            ],
        ]);

        $results = $engine->preview($changes, $this->fixturesPath);

        $this->assertCount(1, $results);
        $result = $results->first();
        $this->assertInstanceOf(FixResult::class, $result);
        $this->assertFalse($result->applied);
        $this->assertNotNull($result->diff);
        $this->assertStringContainsString('dispatchNow', $result->diff);
    }

    public function test_apply_code_replace(): void
    {
        $engine = new FixerEngine();

        $changes = collect([
            [
                'id' => 'dispatch-now',
                'severity' => 'medium',
                'title' => 'dispatchNow removed',
                'auto_fix' => [
                    'type' => 'code_replace',
                    'search' => 'dispatchNow(',
                    'replace' => 'dispatchSync(',
                ],
                'matched_files' => [
                    [
                        'file' => 'app/Models/User.php',
                        'matches' => [['line' => 13, 'pattern' => 'dispatchNow(', 'match' => 'dispatchNow(']],
                    ],
                ],
                'match_count' => 1,
            ],
        ]);

        $results = $engine->apply($changes, $this->fixturesPath);

        $this->assertCount(1, $results);
        $result = $results->first();
        $this->assertTrue($result->applied);

        // Verify file was modified
        $content = file_get_contents($this->fixturesPath . '/app/Models/User.php');
        $this->assertStringContainsString('dispatchSync(', $content);
        $this->assertStringNotContainsString('dispatchNow(', $content);
    }

    public function test_preview_composer_update(): void
    {
        $engine = new FixerEngine();

        $changes = collect([
            [
                'id' => 'carbon-3',
                'severity' => 'high',
                'title' => 'Carbon 3 required',
                'auto_fix' => [
                    'type' => 'composer_update',
                    'package' => 'nesbot/carbon',
                    'constraint' => '^3.0',
                ],
                'matched_files' => [],
                'match_count' => 1,
            ],
        ]);

        $results = $engine->preview($changes, $this->fixturesPath);

        $this->assertCount(1, $results);
        $result = $results->first();
        $this->assertFalse($result->applied);
        $this->assertStringContainsString('carbon', $result->description);
    }

    public function test_apply_composer_update_runs_composer_require(): void
    {
        $engine = new FixerEngine();

        $changes = collect([
            [
                'id' => 'carbon-3',
                'severity' => 'high',
                'title' => 'Carbon 3 required',
                'auto_fix' => [
                    'type' => 'composer_update',
                    'package' => 'nesbot/carbon',
                    'constraint' => '^3.0',
                ],
                'matched_files' => [],
                'match_count' => 1,
            ],
        ]);

        $results = $engine->apply($changes, $this->fixturesPath);

        $this->assertCount(1, $results);
        $result = $results->first();
        // In a temp dir without full composer setup, the command may fail,
        // but the description should show the composer require command that was attempted
        $this->assertStringContainsString('composer require', $result->description);
        $this->assertStringContainsString('nesbot/carbon', $result->description);
    }

    public function test_apply_composer_remove_runs_composer_remove(): void
    {
        $engine = new FixerEngine();

        $changes = collect([
            [
                'id' => 'remove-spatie-once',
                'severity' => 'medium',
                'title' => 'Remove spatie/once',
                'auto_fix' => [
                    'type' => 'composer_remove',
                    'package' => 'spatie/once',
                ],
                'matched_files' => [],
                'match_count' => 1,
            ],
        ]);

        $results = $engine->apply($changes, $this->fixturesPath);

        $this->assertCount(1, $results);
        $result = $results->first();
        // In a temp dir without full composer setup, the command may fail,
        // but the description should show the composer remove command that was attempted
        $this->assertStringContainsString('composer remove', $result->description);
        $this->assertStringContainsString('spatie/once', $result->description);
    }

    public function test_skips_changes_without_auto_fix(): void
    {
        $engine = new FixerEngine();

        $changes = collect([
            [
                'id' => 'no-fix',
                'severity' => 'high',
                'title' => 'No auto fix',
                'matched_files' => [],
                'match_count' => 1,
            ],
            [
                'id' => 'manual-fix',
                'severity' => 'medium',
                'title' => 'Manual fix only',
                'auto_fix' => ['type' => 'manual'],
                'matched_files' => [],
                'match_count' => 1,
            ],
        ]);

        $results = $engine->preview($changes, $this->fixturesPath);
        $this->assertCount(0, $results);
    }

    public function test_multiple_fixes_applied_sequentially(): void
    {
        $engine = new FixerEngine();

        $changes = collect([
            [
                'id' => 'dispatch-now',
                'severity' => 'medium',
                'title' => 'dispatchNow removed',
                'auto_fix' => [
                    'type' => 'code_replace',
                    'search' => 'dispatchNow(',
                    'replace' => 'dispatchSync(',
                ],
                'matched_files' => [
                    [
                        'file' => 'app/Models/User.php',
                        'matches' => [['line' => 13, 'pattern' => 'dispatchNow(', 'match' => 'dispatchNow(']],
                    ],
                ],
                'match_count' => 1,
            ],
            [
                'id' => 'carbon-3',
                'severity' => 'high',
                'title' => 'Carbon 3 required',
                'auto_fix' => [
                    'type' => 'composer_update',
                    'package' => 'nesbot/carbon',
                    'constraint' => '^3.0',
                ],
                'matched_files' => [],
                'match_count' => 1,
            ],
        ]);

        $results = $engine->apply($changes, $this->fixturesPath);
        $this->assertCount(2, $results);
        $this->assertTrue($results[0]->applied);
        $this->assertTrue($results[1]->applied);
    }

    protected function removeDir(string $dir): void
    {
        if (!is_dir($dir)) {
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
