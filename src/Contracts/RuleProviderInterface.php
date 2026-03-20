<?php

declare(strict_types=1);

namespace vocweb\UpgradePilot\Contracts;

interface RuleProviderInterface
{
    /**
     * Return an array of breaking change rules.
     *
     * Each rule should follow the same format as YAML rules:
     * [
     *     'id' => 'my-custom-rule',
     *     'severity' => 'high', // high|medium|low|deprecation
     *     'title' => 'My Custom Rule',
     *     'description' => 'Description of the change',
     *     'detection' => [
     *         'type' => 'code_pattern', // code_pattern|file_exists|composer|config_value
     *         'pattern' => 'something',
     *     ],
     *     'auto_fix' => [...], // optional
     *     'manual_steps' => [...],
     *     'docs_url' => '...',
     * ]
     *
     * @return array<int, array<string, mixed>>
     */
    public function rules(): array;

    /**
     * The upgrade step this provider targets (e.g., '11-to-12').
     * Return null if rules apply to all upgrade paths.
     */
    public function upgradeStep(): ?string;
}
