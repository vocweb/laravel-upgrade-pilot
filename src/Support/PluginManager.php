<?php

declare(strict_types=1);

namespace vocweb\UpgradePilot\Support;

use vocweb\UpgradePilot\Contracts\RuleProviderInterface;

class PluginManager
{
    /** @var array<int, RuleProviderInterface> */
    protected array $providers = [];

    /**
     * Register a rule provider class or instance.
     *
     * @param class-string<RuleProviderInterface>|RuleProviderInterface $provider
     */
    public function register(string|RuleProviderInterface $provider): void
    {
        if (is_string($provider)) {
            $provider = new $provider();
        }

        $this->providers[] = $provider;
    }

    /**
     * Get all registered providers.
     *
     * @return array<int, RuleProviderInterface>
     */
    public function getProviders(): array
    {
        return $this->providers;
    }

    /**
     * Get all custom rules from all providers, optionally filtered by upgrade step.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getRules(?string $upgradeStep = null): array
    {
        $rules = [];

        foreach ($this->providers as $provider) {
            $providerStep = $provider->upgradeStep();

            // Include if provider has no step filter or matches requested step
            if ($providerStep === null || $upgradeStep === null || $providerStep === $upgradeStep) {
                foreach ($provider->rules() as $rule) {
                    $rules[] = $rule;
                }
            }
        }

        return $rules;
    }

    /**
     * Check if any providers are registered.
     */
    public function hasProviders(): bool
    {
        return !empty($this->providers);
    }
}
