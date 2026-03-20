<?php

declare(strict_types=1);

namespace vocweb\UpgradePilot\CodeScanner\Visitors;

use PhpParser\Node;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt\TraitUse;
use PhpParser\NodeVisitorAbstract;

class TraitUsageVisitor extends NodeVisitorAbstract
{
    protected array $matches = [];

    /**
     * @param array<int, array{trait: string, fqcn: string|null, message: string}> $traitChanges
     */
    public function __construct(
        protected readonly array $traitChanges = [],
    ) {}

    public function enterNode(Node $node): ?int
    {
        if ($node instanceof TraitUse) {
            foreach ($node->traits as $trait) {
                if ($trait instanceof Name) {
                    $this->checkTraitName($trait->toString(), $node->getStartLine());
                }
            }
        }

        return null;
    }

    /**
     * Check if a trait name matches any known trait change by short name or FQCN.
     */
    protected function checkTraitName(string $traitName, int $line): void
    {
        $normalizedName = ltrim($traitName, '\\');

        foreach ($this->traitChanges as $change) {
            $shortName = $change['trait'];
            $fqcn = isset($change['fqcn']) ? ltrim($change['fqcn'], '\\') : null;

            $matchesByShortName = $normalizedName === $shortName
                || str_ends_with($normalizedName, '\\' . $shortName);

            $matchesByFqcn = $fqcn !== null
                && ($normalizedName === $fqcn || str_ends_with($normalizedName, '\\' . $fqcn));

            if ($matchesByShortName || $matchesByFqcn) {
                $this->matches[] = [
                    'type' => 'trait_usage',
                    'trait' => $normalizedName,
                    'message' => $change['message'] ?? '',
                    'line' => $line,
                ];

                break;
            }
        }
    }

    /**
     * @return array<int, array{type: string, trait: string, message: string, line: int}>
     */
    public function getMatches(): array
    {
        return $this->matches;
    }

    public function reset(): void
    {
        $this->matches = [];
    }
}
