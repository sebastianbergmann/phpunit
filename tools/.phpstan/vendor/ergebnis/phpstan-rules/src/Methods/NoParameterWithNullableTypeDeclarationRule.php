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

use Ergebnis\PHPStan\Rules\Analyzer;
use Ergebnis\PHPStan\Rules\Documentation;
use Ergebnis\PHPStan\Rules\ErrorIdentifier;
use PhpParser\Node;
use PHPStan\Analyser;
use PHPStan\Reflection;
use PHPStan\Rules;

/**
 * @implements Rules\Rule<Node\Stmt\ClassMethod>
 */
final class NoParameterWithNullableTypeDeclarationRule implements
    Documentation\HasRuleDefinition,
    Rules\Rule
{
    private Analyzer $analyzer;
    private Documentation\RuleDefinition $ruleDefinition;

    public function __construct(Analyzer $analyzer)
    {
        $this->analyzer = $analyzer;

        $this->ruleDefinition = Documentation\RuleDefinition::create(
            Documentation\ConfigurationKey::fromString('noParameterWithNullableTypeDeclaration'),
            Documentation\Description::fromString('This rule reports an error when a method has a parameter with a nullable type declaration, unless a parent class or an implemented interface declares the parameter with a nullable type declaration as well. A method that implements an abstract method declared by a trait is still reported, because PHPStan does not report the abstract method of the trait itself.'),
            Documentation\Rationale::fromString('A parameter with a nullable type declaration makes the method handle two cases: a value and `null`. Separate methods or a null object make each case explicit.'),
            Documentation\Tip::fromString('Use separate methods or a null object instead.'),
            Documentation\ParameterList::create(),
            Documentation\CodeSampleList::create(
                Documentation\CodeSample::reported(<<<'PHP'
                    <?php

                    declare(strict_types=1);

                    namespace Example;

                    final class Greeting
                    {
                        public function greet(?string $name): string
                        {
                            return \sprintf(
                                'Hello, %s!',
                                (string) $name,
                            );
                        }
                    }
                    PHP),
                Documentation\CodeSample::notReported(<<<'PHP'
                    <?php

                    declare(strict_types=1);

                    namespace Example;

                    final class Greeting
                    {
                        public function greet(string $name): string
                        {
                            return \sprintf(
                                'Hello, %s!',
                                $name,
                            );
                        }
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
        return Node\Stmt\ClassMethod::class;
    }

    public function processNode(
        Node $node,
        Analyser\Scope $scope
    ): array {
        if (0 === \count($node->params)) {
            return [];
        }

        $methodName = $node->name->toString();

        /** @var Reflection\ClassReflection $classReflection */
        $classReflection = $scope->getClassReflection();

        $parametersWithNullableTypeDeclaration = \array_values(\array_filter(
            $node->params,
            function (Node\Param $parameter, int $position) use ($classReflection, $methodName): bool {
                if (!$this->analyzer->isNullableTypeDeclaration($parameter->type)) {
                    return false;
                }

                return !self::isNullableInMethodDeclaredByAncestor(
                    $classReflection,
                    $methodName,
                    $position,
                );
            },
            \ARRAY_FILTER_USE_BOTH,
        ));

        if (0 === \count($parametersWithNullableTypeDeclaration)) {
            return [];
        }

        if ($classReflection->isAnonymous()) {
            return \array_map(function (Node\Param $parameterWithNullableTypeDeclaration) use ($methodName): Rules\RuleError {
                /** @var Node\Expr\Variable $variable */
                $variable = $parameterWithNullableTypeDeclaration->var;

                /** @var string $parameterName */
                $parameterName = $variable->name;

                $message = \sprintf(
                    'Method %s() in anonymous class has parameter $%s with a nullable type declaration.',
                    $methodName,
                    $parameterName,
                );

                return Rules\RuleErrorBuilder::message($message)
                    ->identifier(ErrorIdentifier::noParameterWithNullableTypeDeclaration()->toString())
                    ->tip(Documentation\ErrorTip::for($this))
                    ->build();
            }, $parametersWithNullableTypeDeclaration);
        }

        $className = $classReflection->getName();

        return \array_map(function (Node\Param $parameterWithNullableTypeDeclaration) use ($className, $methodName): Rules\RuleError {
            /** @var Node\Expr\Variable $variable */
            $variable = $parameterWithNullableTypeDeclaration->var;

            /** @var string $parameterName */
            $parameterName = $variable->name;

            $message = \sprintf(
                'Method %s::%s() has parameter $%s with a nullable type declaration.',
                $className,
                $methodName,
                $parameterName,
            );

            return Rules\RuleErrorBuilder::message($message)
                ->identifier(ErrorIdentifier::noParameterWithNullableTypeDeclaration()->toString())
                ->tip(Documentation\ErrorTip::for($this))
                ->build();
        }, $parametersWithNullableTypeDeclaration);
    }

    private static function isNullableInMethodDeclaredByAncestor(
        Reflection\ClassReflection $classReflection,
        string $methodName,
        int $position
    ): bool {
        $ancestors = \array_merge(
            $classReflection->getParents(),
            $classReflection->getInterfaces(),
        );

        foreach ($ancestors as $ancestor) {
            $nativeReflection = $ancestor->getNativeReflection();

            if (!$nativeReflection->hasMethod($methodName)) {
                continue;
            }

            $method = $nativeReflection->getMethod($methodName);

            if ($method->isPrivate()) {
                continue;
            }

            $parameters = $method->getParameters();

            if (!\array_key_exists($position, $parameters)) {
                continue;
            }

            if ($parameters[$position]->allowsNull()) {
                return true;
            }
        }

        return false;
    }
}
