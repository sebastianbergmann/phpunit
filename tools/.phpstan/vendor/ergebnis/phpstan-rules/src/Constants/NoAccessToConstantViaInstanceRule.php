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

namespace Ergebnis\PHPStan\Rules\Constants;

use Ergebnis\PHPStan\Rules\Documentation;
use Ergebnis\PHPStan\Rules\ErrorIdentifier;
use PhpParser\Node;
use PHPStan\Analyser;
use PHPStan\Reflection;
use PHPStan\Rules;
use PHPStan\Type;

/**
 * @implements Rules\Rule<Node\Expr\ClassConstFetch>
 */
final class NoAccessToConstantViaInstanceRule implements
    Documentation\HasRuleDefinition,
    Rules\Rule
{
    private Documentation\RuleDefinition $ruleDefinition;

    public function __construct()
    {
        $this->ruleDefinition = Documentation\RuleDefinition::create(
            Documentation\ConfigurationKey::fromString('noAccessToStaticMemberViaInstance'),
            Documentation\Description::fromString('This rule reports an error when a class constant is accessed via an instance, for example `$foo::BAR`, instead of via a class name, for example `Foo::BAR`, `self::BAR`, `static::BAR`, or `parent::BAR`. It does not report `$foo::class`, which returns the name of the class of an object.'),
            Documentation\Rationale::fromString('Accessing a constant via an instance reads like an access to the object, but resolves the constant on the class of the object at runtime. Accessing the constant via a class name states which class is meant.'),
            Documentation\Tip::fromString('Access the constant via a class name, or via `static::` to resolve it on the class of the object at runtime, instead.'),
            Documentation\ParameterList::create(),
            Documentation\CodeSampleList::create(
                Documentation\CodeSample::reported(<<<'PHP'
                    <?php

                    declare(strict_types=1);

                    final class Foo
                    {
                        public const BAR = 'bar';
                    }

                    $foo = new Foo();

                    $bar = $foo::BAR;
                    PHP),
                Documentation\CodeSample::notReported(<<<'PHP'
                    <?php

                    declare(strict_types=1);

                    final class Foo
                    {
                        public const BAR = 'bar';
                    }

                    $foo = new Foo();

                    $bar = Foo::BAR;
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
        return Node\Expr\ClassConstFetch::class;
    }

    public function processNode(
        Node $node,
        Analyser\Scope $scope
    ): array {
        if ($node->class instanceof Node\Name) {
            return [];
        }

        if (!$node->name instanceof Node\Identifier) {
            return [];
        }

        if ('class' === $node->name->toLowerString()) {
            return [];
        }

        $type = Type\TypeCombinator::removeNull($scope->getType($node->class));

        if ([] === $type->getObjectClassNames()) {
            return [];
        }

        if (
            !$node->class instanceof Node\Expr\Variable
            || 'this' !== $node->class->name
        ) {
            if (self::containsAnonymousClass(...$type->getObjectClassReflections())) {
                return [];
            }
        }

        $message = \sprintf(
            'Constant %s is accessed via instance.',
            $node->name->toString(),
        );

        return [
            Rules\RuleErrorBuilder::message($message)
                ->identifier(ErrorIdentifier::noAccessToStaticMemberViaInstance()->toString())
                ->tip(Documentation\ErrorTip::for($this))
                ->build(),
        ];
    }

    private static function containsAnonymousClass(Reflection\ClassReflection ...$classReflections): bool
    {
        foreach ($classReflections as $classReflection) {
            if ($classReflection->isAnonymous()) {
                return true;
            }
        }

        return false;
    }
}
