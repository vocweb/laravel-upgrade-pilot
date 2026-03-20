# Laravel Upgrade Pilot

**Pre-upgrade analysis, risk assessment, and upgrade assistance for Laravel applications.**

An open-source alternative to paid upgrade services. Analyze your project locally before upgrading — no need to push code to external services.

## Features

- **Risk Assessment** — Get a risk score (0-10) before upgrading
- **Breaking Change Detection** — Scans your codebase for known breaking changes with file-by-file impact
- **Package Compatibility** — Checks all Composer packages against Packagist for target version support
- **PHP Compatibility** — Validates PHP version and required extensions
- **Structure Changes** — Detects when your app structure needs updating (e.g., Kernel removal in L11)
- **Beautiful Reports** — HTML, JSON, and Markdown report generation
- **100% Local** — Everything runs on your machine. No code leaves your project.
- **Community-Driven Rules** — Breaking changes defined in YAML, easy to contribute

## Requirements

- PHP 8.2+
- Laravel 11, 12, or 13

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
php artisan upgrade:analyze --target=13

# Output as JSON (for CI/CD integration)
php artisan upgrade:analyze --json
```

### Check package compatibility

```bash
php artisan upgrade:packages --target=13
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

## Programmatic Usage

```php
use vocweb\UpgradePilot\Facades\Upgrade;

$result = Upgrade::analyze(target: 13);

$result->riskScore;         // 4.2
$result->riskLevel;         // 'medium'
$result->breakingChanges;   // Collection
$result->packageIssues;     // Collection
$result->autoFixablePercent; // 62.0
$result->estimatedEffort;   // '2-5 hours'
```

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

## Comparison with Laravel Shift

| Feature | Laravel Shift | Upgrade Pilot |
|---------|--------------|---------------|
| Price | $9-39/shift | **Free (MIT)** |
| Runs locally | No (cloud) | **Yes** |
| Pre-upgrade analysis | No | **Yes** |
| Risk scoring | No | **Yes** |
| Package check | Basic | **Detailed + alternatives** |
| Auto-fix code | Yes (black box) | Planned (transparent) |
| Open source | No | **Yes** |

> **Note:** Upgrade Pilot complements Laravel Shift. Use Pilot for analysis and risk assessment, then Shift (or manual upgrade) for the actual code changes.

## Supported Upgrade Paths

- Laravel 10 → 11
- Laravel 11 → 12
- Laravel 12 → 13 (coming with L13 release)
- Multi-version jumps (e.g., 10 → 12)

## Contributing

Contributions are welcome! The most impactful way to contribute:

1. **Add breaking change rules** for new Laravel versions in `resources/breaking-changes/`
2. **Report false positives/negatives** in detection patterns
3. **Improve package compatibility checking** logic

## License

MIT License. See [LICENSE](LICENSE) for details.
