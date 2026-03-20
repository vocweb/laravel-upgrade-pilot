<?php

declare(strict_types=1);

namespace vocweb\UpgradePilot\CodeScanner\Visitors;

use PhpParser\Node;
use PhpParser\Node\ComplexType;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\NodeVisitorAbstract;

class TypeChangeVisitor extends NodeVisitorAbstract
{
    protected array $matches = [];

    /**
     * @param array<int, array{method: string, old_return?: string|null, new_return?: string|null, old_param?: string|null, new_param?: string|null, param_index?: int|null}> $typeChanges
     */
    public function __construct(
        protected readonly array $typeChanges = [],
    ) {}

    public function enterNode(Node $node): ?int
    {
        if ($node instanceof ClassMethod) {
            $methodName = $node->name->toString();

            foreach ($this->typeChanges as $change) {
                if ($methodName !== $change['method']) {
                    continue;
                }

                // Check return type changes
                if (isset($change['old_return'])) {
                    $currentReturnType = $this->resolveType($node->returnType);

                    if ($currentReturnType === $change['old_return']) {
                        $this->matches[] = [
                            'type' => 'type_change',
                            'method' => $methodName,
                            'change' => 'return_type',
                            'old_type' => $change['old_return'],
                            'new_type' => $change['new_return'] ?? null,
                            'line' => $node->getStartLine(),
                        ];
                    }
                }

                // Check parameter type changes
                if (isset($change['old_param'])) {
                    $paramIndex = $change['param_index'] ?? 0;

                    if (isset($node->params[$paramIndex])) {
                        $currentParamType = $this->resolveType($node->params[$paramIndex]->type);

                        if ($currentParamType === $change['old_param']) {
                            $this->matches[] = [
                                'type' => 'type_change',
                                'method' => $methodName,
                                'change' => 'param_type',
                                'param_index' => $paramIndex,
                                'old_type' => $change['old_param'],
                                'new_type' => $change['new_param'] ?? null,
                                'line' => $node->params[$paramIndex]->getStartLine(),
                            ];
                        }
                    }
                }
            }
        }

        return null;
    }

    /**
     * Resolve a type node to its string representation.
     */
    protected function resolveType(Identifier|Name|ComplexType|null $typeNode): ?string
    {
        if ($typeNode === null) {
            return null;
        }

        if ($typeNode instanceof Identifier) {
            return $typeNode->toString();
        }

        if ($typeNode instanceof Name) {
            return $typeNode->toString();
        }

        if ($typeNode instanceof Node\NullableType) {
            return '?' . $this->resolveType($typeNode->type);
        }

        if ($typeNode instanceof Node\UnionType) {
            $types = array_map(
                fn (Identifier|Name $type): string => $this->resolveType($type) ?? '',
                $typeNode->types,
            );

            return implode('|', $types);
        }

        if ($typeNode instanceof Node\IntersectionType) {
            $types = array_map(
                fn (Identifier|Name $type): string => $this->resolveType($type) ?? '',
                $typeNode->types,
            );

            return implode('&', $types);
        }

        return null;
    }

    /**
     * @return array<int, array{type: string, method: string, change: string, old_type: string|null, new_type: string|null, line: int}>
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
