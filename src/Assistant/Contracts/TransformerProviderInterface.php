<?php

declare(strict_types=1);

namespace vocweb\UpgradePilot\Assistant\Contracts;

interface TransformerProviderInterface
{
    /** @return TransformerInterface[] */
    public function transformers(): array;

    /** @return string[] */
    public function upgradeSteps(): array;
}
