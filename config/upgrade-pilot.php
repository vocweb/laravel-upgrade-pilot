<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Rules Path
    |--------------------------------------------------------------------------
    |
    | Path to breaking changes YAML files. Publish and customize if needed.
    |
    */
    'rules_path' => env('UPGRADE_PILOT_RULES_PATH', null), // null = use built-in rules

    /*
    |--------------------------------------------------------------------------
    | Scan Directories
    |--------------------------------------------------------------------------
    |
    | Directories to scan for breaking changes in your codebase.
    |
    */
    'scan_directories' => [
        'app',
        'config',
        'database',
        'routes',
        'resources/views',
        'tests',
    ],

    /*
    |--------------------------------------------------------------------------
    | Exclude Patterns
    |--------------------------------------------------------------------------
    |
    | File patterns to exclude from scanning.
    |
    */
    'exclude_patterns' => [
        'vendor/*',
        'node_modules/*',
        'storage/*',
        '.git/*',
    ],

    /*
    |--------------------------------------------------------------------------
    | Packagist API
    |--------------------------------------------------------------------------
    |
    | Settings for Packagist API queries (package compatibility check).
    |
    */
    'packagist' => [
        'api_url' => 'https://repo.packagist.org/p2/',
        'timeout' => 15,
        'cache_ttl' => 3600, // 1 hour
    ],

    /*
    |--------------------------------------------------------------------------
    | Report Output
    |--------------------------------------------------------------------------
    |
    | Default path for generated reports.
    |
    */
    'report' => [
        'output_path' => storage_path('upgrade-pilot'),
        'default_format' => 'html', // 'html', 'json', 'markdown'
    ],

    /*
    |--------------------------------------------------------------------------
    | Risk Thresholds
    |--------------------------------------------------------------------------
    |
    | Define risk level boundaries (0-10 scale).
    |
    */
    'risk_thresholds' => [
        'low' => 3.0,
        'medium' => 6.0,
        'high' => 8.0,
        // above 8.0 = critical
    ],

    /*
    |--------------------------------------------------------------------------
    | Custom Rule Providers
    |--------------------------------------------------------------------------
    |
    | Register custom rule provider classes that implement RuleProviderInterface.
    | These providers can add project-specific or organization-specific rules.
    |
    | Example: \App\UpgradeRules\MyCustomRuleProvider::class
    |
    */
    'custom_rule_providers' => [
        // \App\UpgradeRules\MyCustomRuleProvider::class,
    ],

    /*
    |--------------------------------------------------------------------------
    | Custom Transformer Providers
    |--------------------------------------------------------------------------
    |
    | Register custom transformer provider classes for complex upgrade transformations.
    | These providers can add package-specific or organization-specific transformers.
    |
    */
    'custom_transformer_providers' => [
        // \App\UpgradeTransformers\MyTransformerProvider::class,
    ],

    /*
    |--------------------------------------------------------------------------
    | Upgrade Assistant
    |--------------------------------------------------------------------------
    |
    | Settings for the interactive upgrade assistant.
    |
    */
    'assistant' => [
        'session_dir' => '.upgrade-pilot',
        'auto_verify' => true,
        'auto_rollback_on_verify_fail' => true,
        'squash_commits_on_complete' => false,
    ],
];
