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

use function in_array;
use PhpParser\Node;
use PhpParser\Node\Expr\Ternary;
use PhpParser\Node\Scalar\String_;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * Reports the use of the ternary operator, except when it selects between the
 * singular and the plural form of a word: $count !== 1 ? 's' : ''.
 *
 * The short form of the ternary operator is reported by the
 * disallowedShortTernary rule of phpstan/phpstan-strict-rules.
 *
 * @implements Rule<Ternary>
 */
final readonly class NoTernaryOperatorRule implements Rule
{
    private const array SINGULAR_AND_PLURAL = [
        ['', 's'],
        ['', 'es'],
        ['was', 'were'],
        ['has', 'have'],
    ];

    public function getNodeType(): string
    {
        return Ternary::class;
    }

    public function processNode(Node $node, Scope $scope): array
    {
        if ($node->if === null) {
            return [];
        }

        if ($this->selectsSingularOrPlural($node->if, $node->else)) {
            return [];
        }

        return [
            RuleErrorBuilder::message('Ternary operator is not allowed, use an if statement instead.')
                ->identifier('ternary.notAllowed')
                ->build(),
        ];
    }

    private function selectsSingularOrPlural(Node $if, Node $else): bool
    {
        if (!$if instanceof String_) {
            return false;
        }

        if (!$else instanceof String_) {
            return false;
        }

        return in_array([$if->value, $else->value], self::SINGULAR_AND_PLURAL, true) ||
               in_array([$else->value, $if->value], self::SINGULAR_AND_PLURAL, true);
    }
}
