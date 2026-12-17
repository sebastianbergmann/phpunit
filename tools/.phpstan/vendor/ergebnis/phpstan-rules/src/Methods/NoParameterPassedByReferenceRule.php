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

/**
 * @implements Rules\Rule<Node\Stmt\ClassMethod>
 */
final class NoParameterPassedByReferenceRule implements
    Documentation\HasRuleDefinition,
    Rules\Rule
{
    private Documentation\RuleDefinition $ruleDefinition;

    public function __construct()
    {
        $this->ruleDefinition = Documentation\RuleDefinition::create(
            Documentation\ConfigurationKey::fromString('noParameterPassedByReference'),
            Documentation\Description::fromString('This rule reports an error when a method has a parameter that is [passed by reference](https://www.php.net/manual/en/language.references.pass.php), unless a parent class or an implemented interface declares the parameter as passed by reference as well. A method that implements an abstract method declared by a trait is still reported, because PHPStan does not report the abstract method of the trait itself.'),
            Documentation\Rationale::fromString('A parameter passed by reference lets a method change a variable of its caller as a side effect, which makes the code harder to follow. Return the new value instead.'),
            Documentation\Tip::fromString('Return the new value instead.'),
            Documentation\ParameterList::create(),
            Documentation\CodeSampleList::create(
                Documentation\CodeSample::reported(<<<'PHP'
                    <?php

                    declare(strict_types=1);

                    namespace Example;

                    final class Greeting
                    {
                        public function increment(int &$value): void
                        {
                            ++$value;
                        }
                    }
                    PHP),
                Documentation\CodeSample::notReported(<<<'PHP'
                    <?php

                    declare(strict_types=1);

                    namespace Example;

                    final class Greeting
                    {
                        public function increment(int $value): int
                        {
                            return $value + 1;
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

        $parametersExplicitlyPassedByReference = \array_values(\array_filter(
            $node->params,
            static function (Node\Param $parameter, int $position) use ($classReflection, $methodName): bool {
                if (!$parameter->byRef) {
                    return false;
                }

                return !self::isPassedByReferenceInMethodDeclaredByAncestor(
                    $classReflection,
                    $methodName,
                    $position,
                );
            },
            \ARRAY_FILTER_USE_BOTH,
        ));

        if (0 === \count($parametersExplicitlyPassedByReference)) {
            return [];
        }

        if ($classReflection->isAnonymous()) {
            return \array_map(function (Node\Param $parameterExplicitlyPassedByReference) use ($methodName): Rules\RuleError {
                /** @var Node\Expr\Variable $variable */
                $variable = $parameterExplicitlyPassedByReference->var;

                /** @var string $parameterName */
                $parameterName = $variable->name;

                $message = \sprintf(
                    'Method %s() in anonymous class has parameter $%s that is passed by reference.',
                    $methodName,
                    $parameterName,
                );

                return Rules\RuleErrorBuilder::message($message)
                    ->identifier(ErrorIdentifier::noParameterPassedByReference()->toString())
                    ->tip(Documentation\ErrorTip::for($this))
                    ->build();
            }, $parametersExplicitlyPassedByReference);
        }

        $className = $classReflection->getName();

        return \array_map(function (Node\Param $parameterExplicitlyPassedByReference) use ($className, $methodName): Rules\RuleError {
            /** @var Node\Expr\Variable $variable */
            $variable = $parameterExplicitlyPassedByReference->var;

            /** @var string $parameterName */
            $parameterName = $variable->name;

            $message = \sprintf(
                'Method %s::%s() has parameter $%s that is passed by reference.',
                $className,
                $methodName,
                $parameterName,
            );

            return Rules\RuleErrorBuilder::message($message)
                ->identifier(ErrorIdentifier::noParameterPassedByReference()->toString())
                ->tip(Documentation\ErrorTip::for($this))
                ->build();
        }, $parametersExplicitlyPassedByReference);
    }

    private static function isPassedByReferenceInMethodDeclaredByAncestor(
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

            if ($parameters[$position]->isPassedByReference()) {
                return true;
            }
        }

        return false;
    }
}
