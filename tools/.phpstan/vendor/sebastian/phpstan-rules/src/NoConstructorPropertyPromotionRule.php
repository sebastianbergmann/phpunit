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
use PhpParser\Node\Param;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * Reports the use of constructor property promotion.
 *
 * @implements Rule<Param>
 */
final readonly class NoConstructorPropertyPromotionRule implements Rule
{
    public function getNodeType(): string
    {
        return Param::class;
    }

    public function processNode(Node $node, Scope $scope): array
    {
        if (!$node->isPromoted()) {
            return [];
        }

        return [
            RuleErrorBuilder::message('Constructor property promotion is not allowed, declare the property and assign it in the constructor instead.')
                ->identifier('constructorPropertyPromotion.notAllowed')
                ->build(),
        ];
    }
}
