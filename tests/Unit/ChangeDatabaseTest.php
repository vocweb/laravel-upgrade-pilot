<?php

namespace vocweb\UpgradePilot\Tests\Unit;

use PHPUnit\Framework\TestCase;
use vocweb\UpgradePilot\BreakingChanges\ChangeDatabase;

class ChangeDatabaseTest extends TestCase
{
    protected ChangeDatabase $db;

    protected function setUp(): void
    {
        parent::setUp();
        $this->db = new ChangeDatabase(__DIR__ . '/../../resources/breaking-changes');
    }

    public function test_loads_rules_from_yaml(): void
    {
        $paths = $this->db->getAvailablePaths();
        $this->assertNotEmpty($paths);
        $this->assertContains('11-to-12', $paths);
    }

    public function test_get_changes_for_single_step(): void
    {
        $changes = $this->db->getChanges(11, 12);
        $this->assertNotEmpty($changes);

        $ids = $changes->pluck('id')->toArray();
        $this->assertContains('carbon-3-required', $ids);
        $this->assertContains('has-uuids-v7', $ids);
    }

    public function test_get_changes_for_multi_step(): void
    {
        $changes = $this->db->getChanges(10, 12);
        $this->assertNotEmpty($changes);

        $ids = $changes->pluck('id')->toArray();
        // Should include both 10→11 and 11→12 changes
        $this->assertContains('carbon-3-required', $ids);    // 11→12
        $this->assertContains('app-structure-slimmed', $ids); // 10→11
    }

    public function test_get_changes_returns_empty_for_unknown_path(): void
    {
        $changes = $this->db->getChanges(99, 100);
        $this->assertEmpty($changes);
    }

    public function test_changes_include_upgrade_step(): void
    {
        $changes = $this->db->getChanges(10, 12);
        $steps = $changes->pluck('upgrade_step')->unique()->toArray();

        $this->assertContains('10-to-11', $steps);
        $this->assertContains('11-to-12', $steps);
    }

    public function test_get_latest_target_version(): void
    {
        $latest = $this->db->getLatestTargetVersion();
        $this->assertGreaterThanOrEqual(12, $latest);
    }

    public function test_get_required_extensions(): void
    {
        $extensions = $this->db->getRequiredExtensions(11, 12);
        $this->assertContains('mbstring', $extensions);
        $this->assertContains('openssl', $extensions);
    }

    public function test_each_change_has_required_fields(): void
    {
        $changes = $this->db->getChanges(11, 12);

        foreach ($changes as $change) {
            $this->assertArrayHasKey('id', $change, "Change missing 'id'");
            $this->assertArrayHasKey('severity', $change, "Change {$change['id']} missing 'severity'");
            $this->assertArrayHasKey('title', $change, "Change {$change['id']} missing 'title'");
            $this->assertContains(
                $change['severity'],
                ['high', 'medium', 'low', 'deprecation'],
                "Change {$change['id']} has invalid severity: {$change['severity']}"
            );
        }
    }
}
