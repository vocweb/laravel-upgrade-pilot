<?php

namespace vocweb\UpgradePilot\BreakingChanges;

use Illuminate\Support\Collection;
use Symfony\Component\Yaml\Yaml;
use vocweb\UpgradePilot\Support\PluginManager;

class ChangeDatabase
{
    /** @var array<string, array> */
    protected array $rules = [];

    protected bool $loaded = false;

    protected ?PluginManager $pluginManager = null;

    public function __construct(
        protected string $rulesPath,
    ) {}

    /**
     * Set the plugin manager for custom rule providers.
     */
    public function setPluginManager(PluginManager $pluginManager): void
    {
        $this->pluginManager = $pluginManager;
    }

    /**
     * Get all breaking changes for upgrading from one major to another.
     */
    public function getChanges(int $fromMajor, int $toMajor): Collection
    {
        $this->loadRules();

        $changes = collect();

        // Collect changes for each step (e.g., 11→12, 12→13 if going 11→13)
        for ($v = $fromMajor; $v < $toMajor; $v++) {
            $key = "{$v}-to-" . ($v + 1);
            if (isset($this->rules[$key])) {
                $changes = $changes->merge(
                    collect($this->rules[$key]['breaking_changes'] ?? [])
                        ->map(fn ($change) => array_merge($change, ['upgrade_step' => $key]))
                );
            }

            // Merge custom rules from plugin providers
            if ($this->pluginManager?->hasProviders()) {
                $customRules = $this->pluginManager->getRules($key);
                foreach ($customRules as $rule) {
                    $changes->push(array_merge($rule, ['upgrade_step' => $key, 'source' => 'plugin']));
                }
            }
        }

        return $changes;
    }

    /**
     * Get PHP requirements for a target major version.
     */
    public function getPhpRequirement(int $fromMajor, int $toMajor): ?string
    {
        $this->loadRules();

        // Return the requirement for the final target
        $key = ($toMajor - 1) . "-to-{$toMajor}";

        return $this->rules[$key]['version']['php_min'] ?? null;
    }

    /**
     * Get required PHP extensions for a target version.
     */
    public function getRequiredExtensions(int $fromMajor, int $toMajor): array
    {
        $this->loadRules();

        $extensions = [];
        for ($v = $fromMajor; $v < $toMajor; $v++) {
            $key = "{$v}-to-" . ($v + 1);
            if (isset($this->rules[$key]['version']['php_extensions'])) {
                $extensions = array_merge($extensions, $this->rules[$key]['version']['php_extensions']);
            }
        }

        return array_unique($extensions);
    }

    /**
     * Get all available upgrade paths.
     *
     * @return array<string>
     */
    public function getAvailablePaths(): array
    {
        $this->loadRules();

        return array_keys($this->rules);
    }

    /**
     * Get the highest target version available.
     */
    public function getLatestTargetVersion(): int
    {
        $this->loadRules();

        $max = 0;
        foreach (array_keys($this->rules) as $key) {
            if (preg_match('/\d+-to-(\d+)/', $key, $m)) {
                $max = max($max, (int) $m[1]);
            }
        }

        return $max;
    }

    /**
     * Add custom rules from an external path (e.g., published resources).
     */
    public function addRulesPath(string $path): void
    {
        if (is_dir($path)) {
            foreach (glob($path . '/*.yaml') as $file) {
                $this->loadFile($file);
            }
            foreach (glob($path . '/*.yml') as $file) {
                $this->loadFile($file);
            }
        }
    }

    protected function loadRules(): void
    {
        if ($this->loaded) {
            return;
        }

        // Load built-in rules
        $builtInPath = __DIR__ . '/../../resources/breaking-changes';
        if (is_dir($builtInPath)) {
            foreach (glob($builtInPath . '/*.yaml') as $file) {
                $this->loadFile($file);
            }
        }

        // Load custom rules (override built-in)
        if ($this->rulesPath && is_dir($this->rulesPath)) {
            foreach (glob($this->rulesPath . '/*.yaml') as $file) {
                $this->loadFile($file);
            }
        }

        $this->loaded = true;
    }

    protected function loadFile(string $file): void
    {
        $content = Yaml::parseFile($file);

        if (! $content || ! isset($content['version'])) {
            return;
        }

        $from = $content['version']['from'] ?? null;
        $to = $content['version']['to'] ?? null;

        if (! $from || ! $to) {
            return;
        }

        // Extract major versions: "12.x" → 12
        $fromMajor = (int) $from;
        $toMajor = (int) $to;

        $key = "{$fromMajor}-to-{$toMajor}";
        $this->rules[$key] = $content;
    }
}
