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

namespace Humbug\PhpScoper\PhpParser\Framework;

use PhpParser\Node;

/**
 * @private
 */
interface EnterNodeVisitor
{
    /**
     * @return non-empty-list<class-string<Node>>
     */
    public static function getEnterNodeTypes(): array;

    /**
     * @return null|Node
     */
    public function enterNode(Node $node);
}
