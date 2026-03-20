<?php

declare(strict_types=1);

namespace vocweb\UpgradePilot\Tests\Unit;

use PHPUnit\Framework\TestCase;
use vocweb\UpgradePilot\CodeScanner\AstAnalyzer;
use vocweb\UpgradePilot\CodeScanner\AstPatternMatcher;

class AstAnalyzerTest extends TestCase
{
    protected AstPatternMatcher $matcher;

    protected function setUp(): void
    {
        parent::setUp();
        $this->matcher = new AstPatternMatcher();
    }

    public function test_detects_deprecated_method_calls(): void
    {
        $code = <<<'PHP'
<?php
class Order {
    public function process() {
        ProcessOrder::dispatchNow($this);
    }
}
PHP;

        $visitor = new \vocweb\UpgradePilot\CodeScanner\Visitors\DeprecatedMethodVisitor([
            ['method' => 'dispatchNow', 'class' => null, 'replacement' => 'dispatchSync'],
        ]);

        $matches = $this->matcher->analyze($code, [$visitor]);

        $this->assertCount(1, $matches);
        $this->assertEquals('dispatchNow', $matches[0]['method']);
        $this->assertEquals('dispatchSync', $matches[0]['replacement']);
        $this->assertGreaterThan(0, $matches[0]['line']);
    }

    public function test_detects_removed_class_usage(): void
    {
        $code = <<<'PHP'
<?php
use App\Http\Kernel;
use Illuminate\Foundation\Http\Kernel as HttpKernel;

class MyKernel extends HttpKernel {}
PHP;

        $visitor = new \vocweb\UpgradePilot\CodeScanner\Visitors\RemovedClassVisitor([
            ['class' => 'Illuminate\Foundation\Http\Kernel', 'replacement' => null],
        ]);

        $matches = $this->matcher->analyze($code, [$visitor]);
        $this->assertNotEmpty($matches);
    }

    public function test_detects_trait_usage(): void
    {
        $code = <<<'PHP'
<?php
use Illuminate\Database\Eloquent\Concerns\HasUuids;

class User {
    use HasUuids;
}
PHP;

        $visitor = new \vocweb\UpgradePilot\CodeScanner\Visitors\TraitUsageVisitor([
            ['trait' => 'HasUuids', 'fqcn' => 'Illuminate\Database\Eloquent\Concerns\HasUuids', 'message' => 'Now uses UUIDv7'],
        ]);

        $matches = $this->matcher->analyze($code, [$visitor]);

        $this->assertCount(1, $matches);
        $this->assertEquals('HasUuids', $matches[0]['trait']);
    }

    public function test_handles_unparseable_code(): void
    {
        $code = '<?php this is not valid php {{{{';

        $visitor = new \vocweb\UpgradePilot\CodeScanner\Visitors\DeprecatedMethodVisitor([
            ['method' => 'test', 'class' => null, 'replacement' => null],
        ]);

        $matches = $this->matcher->analyze($code, [$visitor]);
        $this->assertEmpty($matches);
    }

    public function test_no_false_positives_in_comments(): void
    {
        $code = <<<'PHP'
<?php
class Order {
    // This used to call dispatchNow
    /* dispatchNow is deprecated */
    public function process() {
        ProcessOrder::dispatchSync($this);
    }
}
PHP;

        $visitor = new \vocweb\UpgradePilot\CodeScanner\Visitors\DeprecatedMethodVisitor([
            ['method' => 'dispatchNow', 'class' => null, 'replacement' => 'dispatchSync'],
        ]);

        $matches = $this->matcher->analyze($code, [$visitor]);
        // AST should NOT match comments — only actual method calls
        $this->assertCount(0, $matches);
    }

    public function test_multiple_visitors(): void
    {
        $code = <<<'PHP'
<?php
use Illuminate\Database\Eloquent\Concerns\HasUuids;

class User {
    use HasUuids;

    public function process() {
        ProcessOrder::dispatchNow($this);
    }
}
PHP;

        $methodVisitor = new \vocweb\UpgradePilot\CodeScanner\Visitors\DeprecatedMethodVisitor([
            ['method' => 'dispatchNow', 'class' => null, 'replacement' => 'dispatchSync'],
        ]);
        $traitVisitor = new \vocweb\UpgradePilot\CodeScanner\Visitors\TraitUsageVisitor([
            ['trait' => 'HasUuids', 'fqcn' => null, 'message' => 'UUIDv7'],
        ]);

        $matches = $this->matcher->analyze($code, [$methodVisitor, $traitVisitor]);
        $this->assertCount(2, $matches);
    }
}
