<?php declare(strict_types=1);
/*
 * This file is part of sebastian/phpstan-rules.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace SebastianBergmann\PHPStanRules;

use PhpParser\Node;
use PhpParser\Node\Expr\AssignOp\Coalesce;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * Reports the use of the null coalescing assignment operator.
 *
 * @implements Rule<Coalesce>
 */
final readonly class NoNullCoalescingAssignmentOperatorRule implements Rule
{
    public function getNodeType(): string
    {
        return Coalesce::class;
    }

    public function processNode(Node $node, Scope $scope): array
    {
        return [
            RuleErrorBuilder::message('Null coalescing assignment operator is not allowed, use an if statement instead.')
                ->identifier('nullCoalescingAssignment.notAllowed')
                ->build(),
        ];
    }
}
