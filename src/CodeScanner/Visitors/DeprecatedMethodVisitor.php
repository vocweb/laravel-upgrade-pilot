<?php

declare(strict_types=1);

namespace vocweb\UpgradePilot\CodeScanner\Visitors;

use PhpParser\Node;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\NodeVisitorAbstract;

class DeprecatedMethodVisitor extends NodeVisitorAbstract
{
    protected array $matches = [];

    /**
     * @param array<int, array{class: string|null, method: string, replacement: string|null}> $deprecatedMethods
     */
    public function __construct(
        protected readonly array $deprecatedMethods = [],
    ) {}

    public function enterNode(Node $node): ?int
    {
        if ($node instanceof MethodCall || $node instanceof StaticCall) {
            $methodName = $node->name instanceof Node\Identifier ? $node->name->toString() : null;
            if ($methodName === null) {
                return null;
            }

            foreach ($this->deprecatedMethods as $deprecated) {
                if ($methodName === $deprecated['method']) {
                    $this->matches[] = [
                        'type' => 'deprecated_method',
                        'method' => $methodName,
                        'replacement' => $deprecated['replacement'] ?? null,
                        'line' => $node->getStartLine(),
                        'class' => $deprecated['class'] ?? null,
                    ];
                }
            }
        }

        return null;
    }

    /**
     * @return array<int, array{type: string, method: string, replacement: string|null, line: int, class: string|null}>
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
