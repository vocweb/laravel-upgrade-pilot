<?php

declare(strict_types=1);

namespace vocweb\UpgradePilot\CodeScanner\Visitors;

use PhpParser\Node;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt\UseUse;
use PhpParser\NodeVisitorAbstract;

class RemovedClassVisitor extends NodeVisitorAbstract
{
    protected array $matches = [];

    /**
     * @param array<int, array{class: string, replacement: string|null}> $removedClasses
     */
    public function __construct(
        protected readonly array $removedClasses = [],
    ) {}

    public function enterNode(Node $node): ?int
    {
        if ($node instanceof UseUse) {
            $this->checkClassName($node->name->toString(), $node->getStartLine());
        }

        if ($node instanceof New_ && $node->class instanceof Name) {
            $this->checkClassName($node->class->toString(), $node->getStartLine());
        }

        return null;
    }

    /**
     * Check if a fully qualified class name matches any removed class.
     */
    protected function checkClassName(string $className, int $line): void
    {
        $normalizedName = ltrim($className, '\\');

        foreach ($this->removedClasses as $removed) {
            $removedName = ltrim($removed['class'], '\\');

            if ($normalizedName === $removedName || str_ends_with($normalizedName, '\\' . $removedName)) {
                $this->matches[] = [
                    'type' => 'removed_class',
                    'class' => $normalizedName,
                    'replacement' => $removed['replacement'] ?? null,
                    'line' => $line,
                ];

                break;
            }
        }
    }

    /**
     * @return array<int, array{type: string, class: string, replacement: string|null, line: int}>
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
