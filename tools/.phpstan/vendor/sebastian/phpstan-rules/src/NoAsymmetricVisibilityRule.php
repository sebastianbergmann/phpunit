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

use PhpParser\Modifiers;
use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Node\ClassPropertyNode;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * Reports the use of asymmetric visibility.
 *
 * @implements Rule<ClassPropertyNode>
 */
final readonly class NoAsymmetricVisibilityRule implements Rule
{
    public function getNodeType(): string
    {
        return ClassPropertyNode::class;
    }

    public function processNode(Node $node, Scope $scope): array
    {
        if (($node->getFlags() & Modifiers::VISIBILITY_SET_MASK) === 0) {
            return [];
        }

        return [
            RuleErrorBuilder::message('Asymmetric visibility is not allowed, use a single visibility modifier instead.')
                ->identifier('asymmetricVisibility.notAllowed')
                ->build(),
        ];
    }
}
