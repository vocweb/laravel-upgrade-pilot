<?php

declare(strict_types=1);

namespace vocweb\UpgradePilot\Tests\Unit\Assistant;

use PHPUnit\Framework\TestCase;
use vocweb\UpgradePilot\Assistant\Contracts\TransformerInterface;
use vocweb\UpgradePilot\Assistant\Contracts\TransformerProviderInterface;
use vocweb\UpgradePilot\Assistant\TransformerRegistry;

class TransformerRegistryTest extends TestCase
{
    public function test_register_and_get(): void
    {
        $registry = new TransformerRegistry();

        $transformer = $this->createMock(TransformerInterface::class);
        $transformer->method('id')->willReturn('kernel-bootstrap');

        $registry->register($transformer);

        $this->assertSame($transformer, $registry->get('kernel-bootstrap'));
        $this->assertNull($registry->get('non-existent'));
    }

    public function test_for_upgrade_step(): void
    {
        $registry = new TransformerRegistry();

        $t1 = $this->createMock(TransformerInterface::class);
        $t1->method('id')->willReturn('t1');
        $t1->method('upgradeStep')->willReturn('update-dependencies');

        $t2 = $this->createMock(TransformerInterface::class);
        $t2->method('id')->willReturn('t2');
        $t2->method('upgradeStep')->willReturn('update-dependencies');

        $t3 = $this->createMock(TransformerInterface::class);
        $t3->method('id')->willReturn('t3');
        $t3->method('upgradeStep')->willReturn('kernel-to-bootstrap');

        $registry->register($t1);
        $registry->register($t2);
        $registry->register($t3);

        $result = $registry->forUpgradeStep('update-dependencies');

        $this->assertCount(2, $result);
        $this->assertSame($t1, $result[0]);
        $this->assertSame($t2, $result[1]);

        $result2 = $registry->forUpgradeStep('kernel-to-bootstrap');
        $this->assertCount(1, $result2);
        $this->assertSame($t3, $result2[0]);
    }

    public function test_applicable_filters_by_project(): void
    {
        $registry = new TransformerRegistry();

        $applicable = $this->createMock(TransformerInterface::class);
        $applicable->method('id')->willReturn('applicable-one');
        $applicable->method('upgradeStep')->willReturn('update-dependencies');
        $applicable->method('applicable')->with('/tmp/project')->willReturn(true);

        $notApplicable = $this->createMock(TransformerInterface::class);
        $notApplicable->method('id')->willReturn('not-applicable');
        $notApplicable->method('upgradeStep')->willReturn('update-dependencies');
        $notApplicable->method('applicable')->with('/tmp/project')->willReturn(false);

        $registry->register($applicable);
        $registry->register($notApplicable);

        $result = $registry->applicable('update-dependencies', '/tmp/project');

        $this->assertCount(1, $result);
        $this->assertSame($applicable, $result[0]);
    }

    public function test_register_provider(): void
    {
        $registry = new TransformerRegistry();

        $t1 = $this->createMock(TransformerInterface::class);
        $t1->method('id')->willReturn('provider-t1');

        $t2 = $this->createMock(TransformerInterface::class);
        $t2->method('id')->willReturn('provider-t2');

        $provider = $this->createMock(TransformerProviderInterface::class);
        $provider->method('transformers')->willReturn([$t1, $t2]);

        $registry->registerProvider($provider);

        $this->assertSame($t1, $registry->get('provider-t1'));
        $this->assertSame($t2, $registry->get('provider-t2'));
        $this->assertCount(2, $registry->all());
    }
}
