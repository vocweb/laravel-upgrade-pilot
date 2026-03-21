# Laravel Upgrade Pilot

**Pre-upgrade analysis, risk assessment, and automated upgrade assistance for Laravel applications.**

An open-source alternative to paid upgrade services. Analyze your project locally, auto-fix breaking changes, and upgrade interactively — no need to push code to external services.

## Features

- **Risk Assessment** — Get a risk score (0-10) before upgrading
- **Breaking Change Detection** — Scans your codebase for known breaking changes with file-by-file impact
- **Package Compatibility** — Checks all Composer packages against Packagist for target version support
- **PHP Compatibility** — Validates PHP version and required extensions
- **Auto-Fix** — Automatically fix common breaking changes (composer updates, code replacements, AST transforms)
- **Upgrade Assistant** — Interactive step-by-step upgrade workflow with pause/resume, rollback, and verification
- **Smart Transformers** — Complex multi-file transformations (e.g., Kernel.php → bootstrap/app.php migration for L10→11)
- **Beautiful Reports** — HTML, JSON, and Markdown report generation
- **CI/CD Integration** — JSON output with configurable exit codes for pipelines
- **Plugin System** — Extensible via custom rules and transformer providers
- **100% Local** — Everything runs on your machine. No code leaves your project.
- **Community-Driven Rules** — Breaking changes defined in YAML, easy to contribute

## Requirements

- PHP 8.1+
- Laravel 8, 9, 10, 11, or 12

## Installation

```bash
composer require vocweb/laravel-upgrade-pilot
```

## Quick Start

### Analyze your project

```bash
# Analyze upgrade to the next major version
php artisan upgrade:analyze

# Analyze upgrade to a specific version
php artisan upgrade:analyze --target=12

# Output as JSON
php artisan upgrade:analyze --json
```

### Auto-fix breaking changes

```bash
# Preview fixes (dry-run)
php artisan upgrade:fix --target=12

# Apply fixes
php artisan upgrade:fix --target=12 --apply
```

### Interactive Upgrade Assistant

The upgrade assistant provides a guided, step-by-step upgrade workflow with session persistence, rollback, and verification.

```bash
# Start interactive upgrade to Laravel 11
php artisan upgrade:assist 11

# Non-interactive mode (apply all auto-fixable steps)
php artisan upgrade:assist 11 --auto

# Show upgrade plan without executing
php artisan upgrade:assist 11 --plan-only

# Resume a paused session
php artisan upgrade:assist --resume

# Check session status
php artisan upgrade:assist --status

# Rollback the last executed step
php artisan upgrade:assist --rollback-last

# Rollback a specific step
php artisan upgrade:assist --rollback=kernel-to-bootstrap

# Execute only a specific phase
php artisan upgrade:assist 11 --phase=simple_fix
```

The assistant runs in three phases:

1. **Simple Fixes** — Composer updates, code replacements (automated)
2. **Transformations** — Complex multi-file changes like Kernel migration (automated with verification)
3. **Manual Review** — Guidance for changes that require human judgment

Each step shows a preview before applying, and you can choose to **Apply**, **Skip**, **view Detail**, or **Quit & pause** at any time.

### Check package compatibility

```bash
php artisan upgrade:packages --target=12
```

### Generate detailed report

```bash
# HTML report (recommended)
php artisan upgrade:report --format=html

# Markdown report
php artisan upgrade:report --format=markdown

# JSON report
php artisan upgrade:report --format=json
```

### CI/CD integration

```bash
# Fail if risk score exceeds threshold (default: 8.0)
php artisan upgrade:ci --target=12

# Custom threshold
php artisan upgrade:ci --target=12 --max-risk=5.0

# JSON output for pipeline parsing
php artisan upgrade:ci --target=12 --json
```

### Interactive wizard (Laravel 10+)

```bash
php artisan upgrade:wizard
```

## Commands Reference

| Command | Description |
|---------|-------------|
| `upgrade:analyze` | Analyze project for upgrade readiness with risk score |
| `upgrade:assist` | Interactive upgrade assistant with auto-fix, rollback, and session persistence |
| `upgrade:fix` | Preview or apply auto-fixes for breaking changes |
| `upgrade:packages` | Check package compatibility against target version |
| `upgrade:report` | Generate HTML/JSON/Markdown upgrade report |
| `upgrade:ci` | CI/CD integration with configurable risk threshold |
| `upgrade:wizard` | Interactive guided wizard (requires Laravel 10+) |

## Example Output

```
Laravel Upgrade Pilot — Analyzing your project...

  Current Version ······· Laravel 11.34.2
  Target Version ········ Laravel 12.x
  Risk Score ············ ⚠️ 4.2/10 (MEDIUM)
  Estimated Effort ······ 2-5 hours
  Auto-fixable ·········· 62%

  PHP Compatibility
    PHP 8.3.14 ·········· ✓ Compatible (requires 8.2+)

  Package Compatibility — 3 issue(s)
    ✗ barryvdh/laravel-ide-helper 2.15 → 3.1 ... Needs upgrade
    ⚡ custom/legacy-pkg 1.0 ················· ... Abandoned
    ↑ spatie/laravel-permission 5.11 → 6.0 ·· ... Needs upgrade

  Breaking Changes — 5 found
    🔴 HIGH (1)
      • Carbon 2.x support removed (12 occurrences) [auto-fixable]
    🟡 MEDIUM (2)
      • HasUuids trait now uses UUIDv7 (3 occurrences) [auto-fixable]
      • mergeIfMissing() dot notation change (1 occurrence)
    🟢 LOW (2)
      • Schema getTableListing() qualified names (0 occurrences)
      • Blueprint constructor signature (0 occurrences)
```

### Upgrade Assistant Output

```
$ php artisan upgrade:assist 11

 ┌─ Upgrade Plan ──────────────────────────────────────────┐
 │  Phase 1 — Simple Fixes (6 steps, ~2 min)               │
 │    ● [HIGH]   Update laravel/framework to ^11.0          │
 │    ● [HIGH]   Update carbon to ^3.0                      │
 │    ● [MEDIUM] Replace HasVersion7Uuids → HasUuids        │
 │                                                          │
 │  Phase 2 — Transformations (4 steps, ~15 min)           │
 │    ◆ [HIGH]   Migrate HTTP Kernel → bootstrap/app.php    │
 │    ◆ [HIGH]   Migrate Console Kernel → bootstrap         │
 │    ◆ [HIGH]   Migrate Exception Handler → bootstrap      │
 │    ◆ [MEDIUM] Consolidate service providers              │
 │                                                          │
 │  Phase 3 — Manual Review (2 steps)                      │
 │    ○ [MEDIUM] Review SQLite 3.35.0+ requirement          │
 │    ○ [LOW]    Review optional config files               │
 │                                                          │
 │  Total: 12 steps │ Auto-fixable: 10 │ Est: 20-30 min   │
 └──────────────────────────────────────────────────────────┘

--- Next Step ---
  ID ················ kernel-to-bootstrap
  Title ············· HTTP Kernel removed — migrate to bootstrap/app.php
  Severity ·········· HIGH
  Category ·········· transformation
  Est. Effort ······· 5-10 min

  Action [Apply, Skip, Detail, Quit & pause]:
  > Apply

  [OK] kernel-to-bootstrap: Migrated HTTP Kernel to bootstrap/app.php
  Files modified:
    - bootstrap/app.php
  Verification:
    ✓ Syntax check passed
    ✓ All middleware migrated (16/16)
    ✓ Kernel.php removed
```

## Programmatic Usage

```php
use vocweb\UpgradePilot\Facades\Upgrade;

$result = Upgrade::analyze(target: 12);

$result->riskScore;          // 4.2
$result->riskLevel;          // 'medium'
$result->breakingChanges;    // Collection
$result->packageIssues;      // Collection
$result->autoFixablePercent; // 62.0
$result->estimatedEffort;    // '2-5 hours'
```

### Using the Upgrade Assistant programmatically

```php
use vocweb\UpgradePilot\Assistant\UpgradeAssistant;
use vocweb\UpgradePilot\Analysis\ProjectAnalyzer;

$analyzer = app(ProjectAnalyzer::class);
$assistant = app(UpgradeAssistant::class);

// Analyze and start
$result = $analyzer->analyze(11, base_path());
$session = $assistant->start($result, base_path());

// Execute steps
while ($stepResult = $assistant->executeNext($session)) {
    if (!$stepResult->success) {
        // Handle failure
        $assistant->rollbackLast($session);
        break;
    }
}

// Or resume a paused session
$session = $assistant->resume(base_path());
```

## Built-in Transformers (Laravel 10 → 11)

The upgrade assistant includes smart transformers for the most complex Laravel 10 → 11 changes:

| Transformer | What it does |
|-------------|-------------|
| `kernel-to-bootstrap` | Migrates `app/Http/Kernel.php` middleware to `bootstrap/app.php` |
| `console-kernel-to-bootstrap` | Migrates `app/Console/Kernel.php` schedule and commands |
| `exception-handler-to-bootstrap` | Migrates `app/Exceptions/Handler.php` to `bootstrap/app.php` |
| `service-provider-consolidation` | Removes auto-discovered providers, creates `bootstrap/providers.php` |
| `middleware-trust-proxies` | Migrates `TrustProxies.php` config to `bootstrap/app.php` |
| `slim-skeleton-cleanup` | Removes stock middleware files that Laravel 11 includes built-in |

Each transformer:
- Parses the existing file to extract custom logic
- Generates the new Laravel 11 equivalent
- Removes the old file
- Verifies the migration was successful
- Can be rolled back if something goes wrong

## Custom Breaking Change Rules

Publish and customize the rules:

```bash
php artisan vendor:publish --tag=upgrade-pilot-rules
```

Rules are defined in YAML format in `resources/upgrade-pilot/breaking-changes/`:

```yaml
version:
  from: "12.x"
  to: "13.x"
  php_min: "8.3"

breaking_changes:
  - id: my-custom-check
    severity: high
    title: "Custom check for our codebase"
    description: "We use a pattern that breaks in L13"
    detection:
      type: code_pattern
      pattern: "OurLegacyClass::method("
    auto_fix:
      type: code_replace
      search: "OurLegacyClass::method("
      replace: "OurNewClass::method("
```

### Custom Transformer Providers

For complex transformations that go beyond simple search/replace, create a custom transformer:

```php
use vocweb\UpgradePilot\Assistant\Contracts\TransformerInterface;
use vocweb\UpgradePilot\Assistant\Contracts\TransformerProviderInterface;

class MyTransformerProvider implements TransformerProviderInterface
{
    public function transformers(): array
    {
        return [new MyCustomTransformer()];
    }

    public function upgradeSteps(): array
    {
        return ['my-package-5-to-6'];
    }
}
```

Register in `config/upgrade-pilot.php`:

```php
'custom_transformer_providers' => [
    \App\UpgradeTransformers\MyTransformerProvider::class,
],
```

Or auto-discover via your package's `composer.json`:

```json
{
    "extra": {
        "upgrade-pilot": {
            "transformer-provider": "Vendor\\Package\\MyTransformerProvider"
        }
    }
}
```

## Configuration

Publish the config file:

```bash
php artisan vendor:publish --tag=upgrade-pilot-config
```

Key settings:

```php
return [
    'rules_path' => null,                    // null = use built-in rules
    'scan_directories' => ['app', 'config', 'database', 'routes', 'resources/views', 'tests'],
    'exclude_patterns' => ['vendor/*', 'node_modules/*', 'storage/*', '.git/*'],
    'packagist' => [
        'cache_ttl' => 3600,                 // 1 hour cache for API queries
    ],
    'risk_thresholds' => [
        'low' => 3.0,
        'medium' => 6.0,
        'high' => 8.0,
    ],
    'custom_rule_providers' => [],
    'custom_transformer_providers' => [],
    'assistant' => [
        'session_dir' => '.upgrade-pilot',   // Session state directory
        'auto_verify' => true,               // Run verification after each step
        'auto_rollback_on_verify_fail' => true,
    ],
];
```

## Supported Upgrade Paths

- Laravel 9 → 10
- Laravel 10 → 11 (with smart transformers for Kernel migration, slim skeleton, etc.)
- Laravel 11 → 12
- Multi-version jumps (e.g., 10 → 12)

## Comparison with Laravel Shift

| Feature | Laravel Shift | Upgrade Pilot |
|---------|--------------|---------------|
| Price | $9-39/shift | **Free (MIT)** |
| Runs locally | No (cloud) | **Yes** |
| Pre-upgrade analysis | No | **Yes** |
| Risk scoring | No | **Yes** |
| Package check | Basic | **Detailed + alternatives** |
| Auto-fix code | Yes (black box) | **Yes (transparent, with diffs)** |
| Rollback | No | **Yes (git or file backup)** |
| Pause/Resume | No | **Yes** |
| Plugin system | No | **Yes** |
| Open source | No | **Yes** |

> **Note:** Upgrade Pilot complements Laravel Shift. Use Pilot for analysis, auto-fix, and the interactive upgrade workflow — or combine with Shift for maximum coverage.

## Contributing

Contributions are welcome! The most impactful ways to contribute:

1. **Add breaking change rules** for new Laravel versions in `resources/breaking-changes/`
2. **Write transformers** for complex upgrade paths
3. **Report false positives/negatives** in detection patterns
4. **Improve package compatibility checking** logic

## License

MIT License. See [LICENSE](LICENSE) for details.
