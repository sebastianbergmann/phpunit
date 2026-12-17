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

namespace Ergebnis\PHPStan\Rules\Methods;

use Ergebnis\PHPStan\Rules\Documentation;
use Ergebnis\PHPStan\Rules\ErrorIdentifier;
use PhpParser\Node;
use PHPStan\Analyser;
use PHPStan\Reflection;
use PHPStan\Rules;
use PHPStan\Type;

/**
 * @implements Rules\Rule<Node\Expr\StaticCall>
 */
final class NoAccessToStaticMethodViaInstanceRule implements
    Documentation\HasRuleDefinition,
    Rules\Rule
{
    private Reflection\ReflectionProvider $reflectionProvider;
    private Documentation\RuleDefinition $ruleDefinition;

    public function __construct(Reflection\ReflectionProvider $reflectionProvider)
    {
        $this->reflectionProvider = $reflectionProvider;

        $this->ruleDefinition = Documentation\RuleDefinition::create(
            Documentation\ConfigurationKey::fromString('noAccessToStaticMemberViaInstance'),
            Documentation\Description::fromString('This rule reports an error when a static method is called via an instance, for example `$foo::bar()`, instead of via a class name, for example `Foo::bar()`, `self::bar()`, `static::bar()`, or `parent::bar()`.'),
            Documentation\Rationale::fromString('Calling a static method via an instance reads like a call on the object, but resolves the method on the class of the object at runtime. Calling the method via a class name states which class is meant.'),
            Documentation\Tip::fromString('Call the method via a class name, or via `static::` to resolve it on the class of the object at runtime, instead.'),
            Documentation\ParameterList::create(),
            Documentation\CodeSampleList::create(
                Documentation\CodeSample::reported(<<<'PHP'
                    <?php

                    declare(strict_types=1);

                    final class Foo
                    {
                        public static function bar(): string
                        {
                            return 'bar';
                        }
                    }

                    $foo = new Foo();

                    $bar = $foo::bar();
                    PHP),
                Documentation\CodeSample::notReported(<<<'PHP'
                    <?php

                    declare(strict_types=1);

                    final class Foo
                    {
                        public static function bar(): string
                        {
                            return 'bar';
                        }
                    }

                    $foo = new Foo();

                    $bar = Foo::bar();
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
        return Node\Expr\StaticCall::class;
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

        $type = Type\TypeCombinator::removeNull($scope->getType($node->class));

        $classNames = $type->getObjectClassNames();

        if ([] === $classNames) {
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

        if ($this->hasNonStaticMethod(
            $node->name->toString(),
            ...$classNames,
        )) {
            return [];
        }

        $message = \sprintf(
            'Static method %s() is called via instance.',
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

    private function hasNonStaticMethod(
        string $methodName,
        string ...$classNames
    ): bool {
        foreach ($classNames as $className) {
            if (!$this->reflectionProvider->hasClass($className)) {
                continue;
            }

            $classReflection = $this->reflectionProvider->getClass($className);

            if (!$classReflection->hasNativeMethod($methodName)) {
                continue;
            }

            if (!$classReflection->getNativeMethod($methodName)->isStatic()) {
                return true;
            }
        }

        return false;
    }
}
