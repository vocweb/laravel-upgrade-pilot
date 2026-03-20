<?php

declare(strict_types=1);

namespace vocweb\UpgradePilot\Tests\Unit;

use PHPUnit\Framework\TestCase;
use vocweb\UpgradePilot\Widgets\UpgradeStatusWidget;

class UpgradeStatusWidgetTest extends TestCase
{
    public function test_to_html_returns_html_string(): void
    {
        $widget = new UpgradeStatusWidget();

        // Without Laravel app container, getData() will return 'not available'
        $html = $widget->toHtml();

        $this->assertStringContainsString('Upgrade Pilot', $html);
        $this->assertStringContainsString('Unable to analyze', $html);
    }
}
