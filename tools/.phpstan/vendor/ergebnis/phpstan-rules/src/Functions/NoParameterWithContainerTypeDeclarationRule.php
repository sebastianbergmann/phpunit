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

namespace Ergebnis\PHPStan\Rules\Functions;

use Ergebnis\PHPStan\Rules\Analyzer;
use Ergebnis\PHPStan\Rules\Documentation;
use Ergebnis\PHPStan\Rules\ErrorIdentifier;
use PhpParser\Node;
use PHPStan\Analyser;
use PHPStan\Reflection;
use PHPStan\Rules;

/**
 * @implements Rules\Rule<Node\Stmt\Function_>
 */
final class NoParameterWithContainerTypeDeclarationRule implements
    Documentation\HasRuleDefinition,
    Rules\Rule
{
    private Analyzer $analyzer;
    private Reflection\ReflectionProvider $reflectionProvider;

    /**
     * @var list<string>
     */
    private array $interfacesImplementedByContainers;
    private Documentation\RuleDefinition $ruleDefinition;

    /**
     * @param list<string> $interfacesImplementedByContainers
     */
    public function __construct(
        Analyzer $analyzer,
        Reflection\ReflectionProvider $reflectionProvider,
        array $interfacesImplementedByContainers
    ) {
        $this->analyzer = $analyzer;
        $this->reflectionProvider = $reflectionProvider;
        $this->interfacesImplementedByContainers = \array_values(\array_filter(
            $interfacesImplementedByContainers,
            static function (string $interfaceImplementedByContainer): bool {
                return \interface_exists($interfaceImplementedByContainer);
            },
        ));

        $this->ruleDefinition = Documentation\RuleDefinition::create(
            Documentation\ConfigurationKey::fromString('noParameterWithContainerTypeDeclaration'),
            Documentation\Description::fromString('This rule reports an error when a function has a parameter with a type declaration for a known dependency injection container or service locator.'),
            Documentation\Rationale::fromString('A function that receives a dependency injection container or service locator hides its actual dependencies. Pass the dependencies directly instead.'),
            Documentation\Tip::fromString('Pass the dependencies directly instead.'),
            Documentation\ParameterList::create(Documentation\Parameter::create(
                Documentation\ParameterName::fromString('interfacesImplementedByContainers'),
                Documentation\Description::fromString(<<<'MARKDOWN'
                    By default, this rule disallows the use of type declarations indicating an implementation of

                    - [`Psr\Container\ContainerInterface`](https://github.com/php-fig/container/blob/1.0.0/src/ContainerInterface.php)

                    is expected to be passed to a function.

                    You can set the `interfacesImplementedByContainers` parameter to a list of interface names of additional containers and service locators.
                    MARKDOWN),
                Documentation\ParameterExample::fromStrings(
                    'Fancy\\DependencyInjection\\ContainerInterface',
                    'Other\\ServiceLocatorInterface',
                ),
            )),
            Documentation\CodeSampleList::create(
                Documentation\CodeSample::reported(<<<'PHP'
                    <?php

                    declare(strict_types=1);

                    namespace Example;

                    use Psr\Container;

                    function greet(Container\ContainerInterface $container): string
                    {
                        return $container->get('salutation');
                    }
                    PHP),
                Documentation\CodeSample::notReported(<<<'PHP'
                    <?php

                    declare(strict_types=1);

                    namespace Example;

                    final class Salutation
                    {
                        public function toString(): string
                        {
                            return 'Hello';
                        }
                    }

                    function greet(Salutation $salutation): string
                    {
                        return $salutation->toString();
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
        return Node\Stmt\Function_::class;
    }

    public function processNode(
        Node $node,
        Analyser\Scope $scope
    ): array {
        if (0 === \count($this->interfacesImplementedByContainers)) {
            return [];
        }

        if (0 === \count($node->params)) {
            return [];
        }

        $functionName = $node->namespacedName;

        $errors = [];

        foreach ($node->params as $parameter) {
            foreach ($this->analyzer->namesInTypeDeclaration($parameter->type) as $name) {
                $className = $scope->resolveName($name);

                if (!$this->reflectionProvider->hasClass($className)) {
                    continue;
                }

                $classUsedInTypeDeclaration = $this->reflectionProvider->getClass($className);

                if (!$this->analyzer->isContainer($classUsedInTypeDeclaration, $this->interfacesImplementedByContainers)) {
                    continue;
                }

                /** @var Node\Expr\Variable $variable */
                $variable = $parameter->var;

                /** @var string $parameterName */
                $parameterName = $variable->name;

                $message = \sprintf(
                    'Function %s() has parameter $%s with a type declaration of %s, but containers should not be injected.',
                    $functionName,
                    $parameterName,
                    $classUsedInTypeDeclaration->getName(),
                );

                $errors[] = Rules\RuleErrorBuilder::message($message)
                    ->identifier(ErrorIdentifier::noParameterWithContainerTypeDeclaration()->toString())
                    ->tip(Documentation\ErrorTip::for($this))
                    ->line($parameter->getStartLine())
                    ->build();

                break;
            }
        }

        return $errors;
    }
}
