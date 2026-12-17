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
 * @implements Rules\Rule<Node\Expr\FuncCall>
 */
final class NoExtractRule implements
    Documentation\HasRuleDefinition,
    Rules\Rule
{
    private Documentation\RuleDefinition $ruleDefinition;

    public function __construct()
    {
        $this->ruleDefinition = Documentation\RuleDefinition::create(
            Documentation\ConfigurationKey::fromString('noExtract'),
            Documentation\Description::fromString('This rule reports an error when the function [`extract()`](https://www.php.net/extract) is used.'),
            Documentation\Rationale::fromString('The function `extract()` creates variables from the keys of an array, which static analysis and automated refactoring cannot follow, and it can overwrite variables that already exist. Read the values from the array explicitly instead.'),
            Documentation\Tip::fromString('Read the values from the array explicitly instead.'),
            Documentation\ParameterList::create(),
            Documentation\CodeSampleList::create(
                Documentation\CodeSample::reported(<<<'PHP'
                    <?php

                    declare(strict_types=1);

                    $context = [
                        'name' => 'Jane',
                    ];

                    \extract($context);

                    echo $name;
                    PHP),
                Documentation\CodeSample::notReported(<<<'PHP'
                    <?php

                    declare(strict_types=1);

                    $context = [
                        'name' => 'Jane',
                    ];

                    $name = $context['name'];

                    echo $name;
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
        return Node\Expr\FuncCall::class;
    }

    public function processNode(
        Node $node,
        Analyser\Scope $scope
    ): array {
        if (!$node->name instanceof Node\Name) {
            return [];
        }

        if ('extract' !== \mb_strtolower($scope->resolveName($node->name))) {
            return [];
        }

        return [
            Rules\RuleErrorBuilder::message('Function extract() should not be used.')
                ->identifier(ErrorIdentifier::noExtract()->toString())
                ->tip(Documentation\ErrorTip::for($this))
                ->build(),
        ];
    }
}
