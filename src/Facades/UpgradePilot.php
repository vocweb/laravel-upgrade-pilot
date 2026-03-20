<?php

declare(strict_types=1);

namespace vocweb\UpgradePilot\Facades;

use Illuminate\Support\Facades\Facade;
use vocweb\UpgradePilot\Contracts\RuleProviderInterface;
use vocweb\UpgradePilot\Support\PluginManager;

/**
 * @method static void registerRuleProvider(class-string<RuleProviderInterface>|RuleProviderInterface $provider)
 * @method static array<int, RuleProviderInterface> getProviders()
 * @method static array<int, array<string, mixed>> getRules(?string $upgradeStep = null)
 * @method static bool hasProviders()
 *
 * @see \vocweb\UpgradePilot\Support\PluginManager
 */
class UpgradePilot extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return PluginManager::class;
    }

    /**
     * Convenience alias for registerRuleProvider.
     */
    public static function register(string|RuleProviderInterface $provider): void
    {
        static::registerRuleProvider($provider);
    }

    /**
     * Forward registerRuleProvider to PluginManager::register.
     */
    public static function registerRuleProvider(string|RuleProviderInterface $provider): void
    {
        /** @var PluginManager $manager */
        $manager = static::getFacadeRoot();
        $manager->register($provider);
    }
}
