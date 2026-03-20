<?php

declare(strict_types=1);

namespace vocweb\UpgradePilot\CodeScanner;

use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor;
use PhpParser\Parser;
use PhpParser\ParserFactory;

class AstPatternMatcher
{
    protected Parser $parser;

    public function __construct()
    {
        $this->parser = (new ParserFactory())->createForNewestSupportedVersion();
    }

    /**
     * Parse a PHP file and run visitors against its AST.
     *
     * @param string $code PHP source code
     * @param NodeVisitor[] $visitors
     * @return array Collected matches from all visitors
     */
    public function analyze(string $code, array $visitors): array
    {
        try {
            $stmts = $this->parser->parse($code);
            if ($stmts === null) {
                return [];
            }

            $traverser = new NodeTraverser();
            foreach ($visitors as $visitor) {
                $traverser->addVisitor($visitor);
            }
            $traverser->traverse($stmts);

            $matches = [];
            foreach ($visitors as $visitor) {
                if (method_exists($visitor, 'getMatches')) {
                    $matches = array_merge($matches, $visitor->getMatches());
                }
            }

            return $matches;
        } catch (\PhpParser\Error) {
            return [];
        }
    }
}
