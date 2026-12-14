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

use Humbug\PhpScoper\PhpParser\Framework\LeaveNodeVisitor;
use PhpParser\Node;
use PhpParser\NodeVisitorAbstract;

/**
 * Unsets the original node of the nodes replaced by a node of another type,
 * e.g. a `const` statement replaced by a `define()` call, as the
 * format-preserving printer expects both to be of the same type.
 *
 * @private
 */
final class MismatchingOriginalNodeRemover extends NodeVisitorAbstract implements LeaveNodeVisitor
{
    public function leaveNode(Node $node): null
    {
        $originalNode = $node->getAttribute('origNode');

        if ($originalNode instanceof Node && $originalNode::class !== $node::class) {
            // Tested by the specs, see CONTRIBUTING.md#mutation-testing.
            // @infection-ignore MethodCallRemoval
            $node->setAttribute('origNode', null);
        }

        return null;
    }
}
