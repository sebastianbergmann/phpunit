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
 * @implements Rules\Rule<Node>
 */
final class NoAssignByReferenceRule implements
    Documentation\HasRuleDefinition,
    Rules\Rule
{
    private Documentation\RuleDefinition $ruleDefinition;

    public function __construct()
    {
        $this->ruleDefinition = Documentation\RuleDefinition::create(
            Documentation\ConfigurationKey::fromString('noAssignByReference'),
            Documentation\Description::fromString('This rule reports an error when [a variable is assigned by reference](https://www.php.net/manual/en/language.references.whatdo.php#language.references.whatdo.assign), iterated over by reference with `foreach`, imported into a closure by reference, or used as an array item by reference.'),
            Documentation\Rationale::fromString('Assigning by reference makes two variables share one value, so changing one changes the other, which makes the code harder to follow.'),
            Documentation\Tip::fromString('Assign, iterate over, or import the value instead.'),
            Documentation\ParameterList::create(),
            Documentation\CodeSampleList::create(
                Documentation\CodeSample::reported(<<<'PHP'
                    <?php

                    declare(strict_types=1);

                    $values = [
                        'foo',
                    ];

                    $alias = &$values;

                    foreach ($values as &$value) {
                        $value = 'bar';
                    }

                    $closure = static function () use (&$values): void {
                        $values[] = 'baz';
                    };

                    $aliases = [
                        &$values,
                    ];
                    PHP),
                Documentation\CodeSample::notReported(<<<'PHP'
                    <?php

                    declare(strict_types=1);

                    $values = [
                        'foo',
                    ];

                    $copy = $values;

                    foreach ($values as $value) {
                        echo $value;
                    }

                    $closure = static function () use ($values): array {
                        return $values;
                    };

                    $copies = [
                        $values,
                    ];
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
        return Node::class;
    }

    public function processNode(
        Node $node,
        Analyser\Scope $scope
    ): array {
        if ($node instanceof Node\Expr\AssignRef) {
            return $this->errors('Assign by reference should not be used.');
        }

        if ($node instanceof Node\Stmt\Foreach_) {
            if ($node->byRef) {
                return $this->errors('Iterating by reference should not be used.');
            }

            $errors = [];

            foreach (self::arrayItemsByReference($node->valueVar) as $arrayItem) {
                $errors[] = Rules\RuleErrorBuilder::message('Array item by reference should not be used.')
                    ->identifier(ErrorIdentifier::noAssignByReference()->toString())
                    ->tip(Documentation\ErrorTip::for($this))
                    ->line($arrayItem->getStartLine())
                    ->build();
            }

            return $errors;
        }

        if ($node instanceof Node\Expr\Closure) {
            $errors = [];

            foreach ($node->uses as $use) {
                if (!$use->byRef) {
                    continue;
                }

                $errors[] = Rules\RuleErrorBuilder::message('Importing a variable into a closure by reference should not be used.')
                    ->identifier(ErrorIdentifier::noAssignByReference()->toString())
                    ->tip(Documentation\ErrorTip::for($this))
                    ->line($use->getStartLine())
                    ->build();
            }

            return $errors;
        }

        if (
            $node instanceof Node\ArrayItem
            && $node->byRef
        ) {
            return $this->errors('Array item by reference should not be used.');
        }

        return [];
    }

    /**
     * @return list<Node\ArrayItem>
     */
    private static function arrayItemsByReference(Node\Expr $expression): array
    {
        if (
            !$expression instanceof Node\Expr\Array_
            && !$expression instanceof Node\Expr\List_
        ) {
            return [];
        }

        $arrayItemsByReference = [];

        foreach ($expression->items as $arrayItem) {
            if (!$arrayItem instanceof Node\ArrayItem) {
                continue;
            }

            if ($arrayItem->byRef) {
                $arrayItemsByReference[] = $arrayItem;

                continue;
            }

            foreach (self::arrayItemsByReference($arrayItem->value) as $nestedArrayItem) {
                $arrayItemsByReference[] = $nestedArrayItem;
            }
        }

        return $arrayItemsByReference;
    }

    /**
     * @return list<Rules\IdentifierRuleError>
     */
    private function errors(string $message): array
    {
        return [
            Rules\RuleErrorBuilder::message($message)
                ->identifier(ErrorIdentifier::noAssignByReference()->toString())
                ->tip(Documentation\ErrorTip::for($this))
                ->build(),
        ];
    }
}
