<?php

declare(strict_types=1);

namespace vocweb\UpgradePilot\Tests\Unit;

use PHPUnit\Framework\TestCase;
use vocweb\UpgradePilot\Contracts\RuleProviderInterface;
use vocweb\UpgradePilot\Support\PluginManager;

class PluginManagerTest extends TestCase
{
    public function test_register_provider_instance(): void
    {
        $manager = new PluginManager();
        $provider = new class implements RuleProviderInterface {
            public function rules(): array
            {
                return [
                    [
                        'id' => 'custom-rule-1',
                        'severity' => 'high',
                        'title' => 'Custom Rule',
                        'detection' => ['type' => 'code_pattern', 'pattern' => 'oldFunction('],
                    ],
                ];
            }
            public function upgradeStep(): ?string
            {
                return '11-to-12';
            }
        };

        $manager->register($provider);

        $this->assertTrue($manager->hasProviders());
        $this->assertCount(1, $manager->getProviders());
    }

    public function test_get_rules_returns_all(): void
    {
        $manager = new PluginManager();
        $provider = new class implements RuleProviderInterface {
            public function rules(): array
            {
                return [
                    ['id' => 'rule-a', 'severity' => 'high', 'title' => 'Rule A'],
                    ['id' => 'rule-b', 'severity' => 'low', 'title' => 'Rule B'],
                ];
            }
            public function upgradeStep(): ?string { return null; }
        };

        $manager->register($provider);
        $rules = $manager->getRules();

        $this->assertCount(2, $rules);
        $this->assertEquals('rule-a', $rules[0]['id']);
        $this->assertEquals('rule-b', $rules[1]['id']);
    }

    public function test_get_rules_filters_by_upgrade_step(): void
    {
        $manager = new PluginManager();

        $provider11to12 = new class implements RuleProviderInterface {
            public function rules(): array
            {
                return [['id' => 'rule-11-12', 'severity' => 'high', 'title' => 'For 11→12']];
            }
            public function upgradeStep(): ?string { return '11-to-12'; }
        };

        $provider12to13 = new class implements RuleProviderInterface {
            public function rules(): array
            {
                return [['id' => 'rule-12-13', 'severity' => 'medium', 'title' => 'For 12→13']];
            }
            public function upgradeStep(): ?string { return '12-to-13'; }
        };

        $manager->register($provider11to12);
        $manager->register($provider12to13);

        $rules11to12 = $manager->getRules('11-to-12');
        $this->assertCount(1, $rules11to12);
        $this->assertEquals('rule-11-12', $rules11to12[0]['id']);

        $rules12to13 = $manager->getRules('12-to-13');
        $this->assertCount(1, $rules12to13);
        $this->assertEquals('rule-12-13', $rules12to13[0]['id']);

        $allRules = $manager->getRules();
        $this->assertCount(2, $allRules);
    }

    public function test_global_provider_included_in_all_steps(): void
    {
        $manager = new PluginManager();

        $globalProvider = new class implements RuleProviderInterface {
            public function rules(): array
            {
                return [['id' => 'global-rule', 'severity' => 'low', 'title' => 'Global']];
            }
            public function upgradeStep(): ?string { return null; }
        };

        $specificProvider = new class implements RuleProviderInterface {
            public function rules(): array
            {
                return [['id' => 'specific-rule', 'severity' => 'high', 'title' => 'Specific']];
            }
            public function upgradeStep(): ?string { return '11-to-12'; }
        };

        $manager->register($globalProvider);
        $manager->register($specificProvider);

        $rules = $manager->getRules('11-to-12');
        $this->assertCount(2, $rules);

        $rules = $manager->getRules('10-to-11');
        $this->assertCount(1, $rules); // Only global
        $this->assertEquals('global-rule', $rules[0]['id']);
    }

    public function test_empty_manager_has_no_providers(): void
    {
        $manager = new PluginManager();
        $this->assertFalse($manager->hasProviders());
        $this->assertEmpty($manager->getRules());
    }

    public function test_multiple_providers_merge_rules(): void
    {
        $manager = new PluginManager();

        $provider1 = new class implements RuleProviderInterface {
            public function rules(): array
            {
                return [['id' => 'p1-rule', 'severity' => 'high', 'title' => 'P1']];
            }
            public function upgradeStep(): ?string { return null; }
        };

        $provider2 = new class implements RuleProviderInterface {
            public function rules(): array
            {
                return [
                    ['id' => 'p2-rule-a', 'severity' => 'medium', 'title' => 'P2A'],
                    ['id' => 'p2-rule-b', 'severity' => 'low', 'title' => 'P2B'],
                ];
            }
            public function upgradeStep(): ?string { return null; }
        };

        $manager->register($provider1);
        $manager->register($provider2);

        $rules = $manager->getRules();
        $this->assertCount(3, $rules);
    }
}
