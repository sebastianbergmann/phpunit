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
use PhpParser\Node\PropertyHook;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * Reports the use of property hooks.
 *
 * @implements Rule<PropertyHook>
 */
final readonly class NoPropertyHookRule implements Rule
{
    public function getNodeType(): string
    {
        return PropertyHook::class;
    }

    public function processNode(Node $node, Scope $scope): array
    {
        return [
            RuleErrorBuilder::message('Property hook is not allowed, use a method instead.')
                ->identifier('propertyHook.notAllowed')
                ->build(),
        ];
    }
}
