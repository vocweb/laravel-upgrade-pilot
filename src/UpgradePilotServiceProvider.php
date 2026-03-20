<?php

namespace vocweb\UpgradePilot;

use Illuminate\Support\ServiceProvider;
use vocweb\UpgradePilot\Analysis\ProjectAnalyzer;
use vocweb\UpgradePilot\Analysis\RiskCalculator;
use vocweb\UpgradePilot\Analysis\VersionDetector;
use vocweb\UpgradePilot\BreakingChanges\ChangeDatabase;
use vocweb\UpgradePilot\Commands\AnalyzeCommand;
use vocweb\UpgradePilot\Commands\AssistCommand;
use vocweb\UpgradePilot\Commands\CheckPackagesCommand;
use vocweb\UpgradePilot\Commands\CiCommand;
use vocweb\UpgradePilot\Commands\FixCommand;
use vocweb\UpgradePilot\Commands\ReportCommand;
use vocweb\UpgradePilot\Commands\WizardCommand;
use vocweb\UpgradePilot\ConfigDiff\ConfigComparator;
use vocweb\UpgradePilot\ConfigDiff\DiffFormatter;
use vocweb\UpgradePilot\ConfigDiff\SkeletonFetcher;
use vocweb\UpgradePilot\Contracts\RuleProviderInterface;
use vocweb\UpgradePilot\Fixer\FixerEngine;
use vocweb\UpgradePilot\PackageScanner\PackagistClient;
use vocweb\UpgradePilot\Assistant\PlanBuilder;
use vocweb\UpgradePilot\Assistant\SessionManager;
use vocweb\UpgradePilot\Assistant\TransformerRegistry;
use vocweb\UpgradePilot\Assistant\TransformerSandbox;
use vocweb\UpgradePilot\Assistant\UpgradeAssistant;
use vocweb\UpgradePilot\Support\PluginManager;

class UpgradePilotServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/upgrade-pilot.php', 'upgrade-pilot');

        // Plugin Manager
        $this->app->singleton(PluginManager::class);

        $this->app->singleton(ChangeDatabase::class, function ($app) {
            $db = new ChangeDatabase(
                $app['config']->get('upgrade-pilot.rules_path') ?? __DIR__ . '/../resources/breaking-changes'
            );

            // Wire plugin manager into ChangeDatabase
            $db->setPluginManager($app->make(PluginManager::class));

            return $db;
        });

        $this->app->singleton(VersionDetector::class);
        $this->app->singleton(RiskCalculator::class);
        $this->app->singleton(PackagistClient::class);
        $this->app->singleton(FixerEngine::class);
        $this->app->singleton(DiffFormatter::class);
        $this->app->singleton(SkeletonFetcher::class);

        $this->app->singleton(ConfigComparator::class, function ($app) {
            return new ConfigComparator(
                $app->make(SkeletonFetcher::class),
                $app->make(DiffFormatter::class),
            );
        });

        $this->app->singleton(ProjectAnalyzer::class, function ($app) {
            return new ProjectAnalyzer(
                $app->make(VersionDetector::class),
                $app->make(ChangeDatabase::class),
                $app->make(RiskCalculator::class),
                $app->make(PackagistClient::class),
                $app['config']->get('upgrade-pilot') ?? []
            );
        });

        $this->app->singleton(TransformerRegistry::class, function ($app) {
            $registry = new TransformerRegistry();

            // Register built-in transformers
            $registry->register(new \vocweb\UpgradePilot\Assistant\Transformers\KernelToBootstrapTransformer());
            $registry->register(new \vocweb\UpgradePilot\Assistant\Transformers\ConsoleKernelToBootstrapTransformer());
            $registry->register(new \vocweb\UpgradePilot\Assistant\Transformers\ExceptionHandlerTransformer());
            $registry->register(new \vocweb\UpgradePilot\Assistant\Transformers\ServiceProviderConsolidationTransformer());
            $registry->register(new \vocweb\UpgradePilot\Assistant\Transformers\MiddlewareTrustProxiesTransformer());
            $registry->register(new \vocweb\UpgradePilot\Assistant\Transformers\SlimSkeletonTransformer());

            return $registry;
        });
        $this->app->singleton(TransformerSandbox::class);

        $this->app->singleton(SessionManager::class, function ($app) {
            return new SessionManager(
                $app['config']->get('upgrade-pilot.assistant.session_dir') ?? '.upgrade-pilot'
            );
        });

        $this->app->singleton(PlanBuilder::class, function ($app) {
            return new PlanBuilder(
                $app->make(TransformerRegistry::class),
            );
        });

        $this->app->singleton(UpgradeAssistant::class, function ($app) {
            return new UpgradeAssistant(
                $app->make(SessionManager::class),
                $app->make(PlanBuilder::class),
                $app->make(TransformerSandbox::class),
            );
        });
    }

    public function boot(): void
    {
        // Register custom rule providers from config
        $this->registerCustomRuleProviders();

        // Register custom transformer providers from config
        $this->registerCustomTransformerProviders();

        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__ . '/../config/upgrade-pilot.php' => config_path('upgrade-pilot.php'),
            ], 'upgrade-pilot-config');

            $this->publishes([
                __DIR__ . '/../resources/breaking-changes' => resource_path('upgrade-pilot/breaking-changes'),
            ], 'upgrade-pilot-rules');

            $commands = [
                AnalyzeCommand::class,
                AssistCommand::class,
                CheckPackagesCommand::class,
                CiCommand::class,
                FixCommand::class,
                ReportCommand::class,
            ];

            // WizardCommand requires Laravel Prompts (Laravel 10+)
            if (function_exists('Laravel\Prompts\select')) {
                $commands[] = WizardCommand::class;
            }

            $this->commands($commands);
        }

        // Load views for Filament widget
        $this->loadViewsFrom(__DIR__ . '/../resources/views', 'upgrade-pilot');
    }

    /**
     * Register custom rule providers from config.
     */
    protected function registerCustomRuleProviders(): void
    {
        $providers = $this->app['config']->get('upgrade-pilot.custom_rule_providers') ?? [];

        if (empty($providers)) {
            return;
        }

        /** @var PluginManager $manager */
        $manager = $this->app->make(PluginManager::class);

        foreach ($providers as $providerClass) {
            if (is_string($providerClass) && class_exists($providerClass)) {
                $provider = $this->app->make($providerClass);
                if ($provider instanceof RuleProviderInterface) {
                    $manager->register($provider);
                }
            }
        }
    }

    /**
     * Register custom transformer providers from config.
     */
    protected function registerCustomTransformerProviders(): void
    {
        $providers = $this->app['config']->get('upgrade-pilot.custom_transformer_providers') ?? [];

        if (empty($providers)) {
            return;
        }

        $registry = $this->app->make(TransformerRegistry::class);

        foreach ($providers as $providerClass) {
            if (is_string($providerClass) && class_exists($providerClass)) {
                $provider = $this->app->make($providerClass);
                if ($provider instanceof \vocweb\UpgradePilot\Assistant\Contracts\TransformerProviderInterface) {
                    $registry->registerProvider($provider);
                }
            }
        }
    }
}
