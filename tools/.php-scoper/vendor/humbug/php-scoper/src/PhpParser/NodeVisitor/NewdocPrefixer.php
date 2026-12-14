<?php

declare(strict_types=1);

/*
 * This file is part of the humbug/php-scoper package.
 *
 * Copyright (c) 2017 Théo FIDRY <theo.fidry@gmail.com>,
 *                    Pádraic Brady <padraic.brady@gmail.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Humbug\PhpScoper\PhpParser\NodeVisitor;

use Humbug\PhpScoper\PhpParser\Framework\EnterNodeVisitor;
use Humbug\PhpScoper\PhpParser\StringNodePrefixer;
use PhpParser\Node;
use PhpParser\Node\Scalar\String_;
use PhpParser\NodeVisitorAbstract;
use function ltrim;
use function str_starts_with;
use function substr;

/**
 * @internal
 */
final class NewdocPrefixer extends NodeVisitorAbstract implements EnterNodeVisitor
{
    public function __construct(private readonly StringNodePrefixer $stringPrefixer)
    {
    }

    public static function getEnterNodeTypes(): array
    {
        return [String_::class];
    }

    public function enterNode(Node $node): null
    {
        if ($node instanceof String_ && $this->isPhpNowdoc($node)) {
            $this->stringPrefixer->prefixNowdoc($node);
        }

        return null;
    }

    private function isPhpNowdoc(String_ $node): bool
    {
        if (String_::KIND_NOWDOC !== $node->getAttribute('kind')) {
            return false;
        }

        return str_starts_with(
            substr(
                ltrim($node->value),
                0,
                5,
            ),
            '<?php',
        );
    }
}
