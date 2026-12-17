<?php

declare(strict_types=1);

/**
 * Copyright (c) 2018-2026 Andreas Möller
 *
 * For the full copyright and license information, please view
 * the LICENSE.md file that was distributed with this source code.
 *
 * @see https://github.com/ergebnis/phpstan-rules
 */

namespace Ergebnis\PHPStan\Rules\Expressions;

use Ergebnis\PHPStan\Rules\Documentation;
use Ergebnis\PHPStan\Rules\ErrorIdentifier;
use PhpParser\Node;
use PHPStan\Analyser;
use PHPStan\Rules;

/**
 * @implements Rules\Rule<Node\Expr\Ternary>
 */
final class NoTernaryRule implements
    Documentation\HasRuleDefinition,
    Rules\Rule
{
    private Documentation\RuleDefinition $ruleDefinition;

    public function __construct()
    {
        $this->ruleDefinition = Documentation\RuleDefinition::create(
            Documentation\ConfigurationKey::fromString('noTernary'),
            Documentation\Description::fromString('This rule reports an error when the [ternary operator](https://www.php.net/manual/en/language.operators.comparison.php#language.operators.comparison.ternary) is used in its full form `$a ? $b : $c`. For the short form `$a ?: $c`, enable the `disallowedShortTernary` rule of [`phpstan/phpstan-strict-rules`](https://github.com/phpstan/phpstan-strict-rules).'),
            Documentation\Rationale::fromString('The ternary operator puts a condition and two branches into a single expression, which is harder to read, to extend, and to step through with a debugger than an `if` statement.'),
            Documentation\Tip::fromString('Use an `if` statement with an explicit assignment or an early return instead.'),
            Documentation\ParameterList::create(),
            Documentation\CodeSampleList::create(
                Documentation\CodeSample::reported(<<<'PHP'
                    <?php

                    declare(strict_types=1);

                    function greeting(string $name): string
                    {
                        return '' === $name ? 'Hello, stranger!' : sprintf('Hello, %s!', $name);
                    }
                    PHP),
                Documentation\CodeSample::notReported(<<<'PHP'
                    <?php

                    declare(strict_types=1);

                    function greeting(string $name): string
                    {
                        if ('' === $name) {
                            return 'Hello, stranger!';
                        }

                        return sprintf('Hello, %s!', $name);
                    }
                    PHP),
            ),
        );
    }

    public function ruleDefinition(): Documentation\RuleDefinition
    {
        return $this->ruleDefinition;
    }

    public function getNodeType(): string
    {
        return Node\Expr\Ternary::class;
    }

    public function processNode(
        Node $node,
        Analyser\Scope $scope
    ): array {
        if (null === $node->if) {
            return [];
        }

        return [
            Rules\RuleErrorBuilder::message('Ternary operator "? :" should not be used.')
                ->identifier(ErrorIdentifier::noTernary()->toString())
                ->tip(Documentation\ErrorTip::for($this))
                ->build(),
        ];
    }
}
