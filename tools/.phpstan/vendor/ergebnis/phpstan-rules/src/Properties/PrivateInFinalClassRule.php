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

namespace Ergebnis\PHPStan\Rules\Properties;

use Ergebnis\PHPStan\Rules\Documentation;
use Ergebnis\PHPStan\Rules\ErrorIdentifier;
use Ergebnis\PHPStan\Rules\ParentClassAccessAnalyzer;
use PhpParser\Node;
use PHPStan\Analyser;
use PHPStan\Node\ClassPropertyNode;
use PHPStan\Reflection;
use PHPStan\Rules;

/**
 * @implements Rules\Rule<ClassPropertyNode>
 */
final class PrivateInFinalClassRule implements
    Documentation\HasRuleDefinition,
    Rules\Rule
{
    private ParentClassAccessAnalyzer $parentClassAccessAnalyzer;
    private Documentation\RuleDefinition $ruleDefinition;

    public function __construct(ParentClassAccessAnalyzer $parentClassAccessAnalyzer)
    {
        $this->parentClassAccessAnalyzer = $parentClassAccessAnalyzer;

        $this->ruleDefinition = Documentation\RuleDefinition::create(
            Documentation\ConfigurationKey::fromString('privateInFinalClass'),
            Documentation\Description::fromString('This rule reports an error when a property in a `final` class is `protected` but could be `private`.'),
            Documentation\Rationale::fromString('A `final` class cannot be extended, so a `protected` property in it can only be used like a `private` property, unless a parent class accesses it. Declaring the property `private` makes that explicit.'),
            Documentation\Tip::fromString('Declare the property `private` instead.'),
            Documentation\ParameterList::create(),
            Documentation\CodeSampleList::create(
                Documentation\CodeSample::reported(<<<'PHP'
                    <?php

                    declare(strict_types=1);

                    namespace Example;

                    final class Greeting
                    {
                        protected string $salutation = 'Hello';
                    }
                    PHP),
                Documentation\CodeSample::notReported(<<<'PHP'
                    <?php

                    declare(strict_types=1);

                    namespace Example;

                    final class Greeting
                    {
                        private string $salutation = 'Hello';
                    }
                    PHP),
                Documentation\CodeSample::notReported(<<<'PHP'
                    <?php

                    declare(strict_types=1);

                    namespace Example;

                    abstract class Greeter
                    {
                        public static function greet(): string
                        {
                            return static::$salutation;
                        }
                    }

                    final class Greeting extends Greeter
                    {
                        protected static string $salutation = 'Hello';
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
        return ClassPropertyNode::class;
    }

    public function processNode(
        Node $node,
        Analyser\Scope $scope
    ): array {
        $containingClass = $node->getClassReflection();

        if (!$containingClass->isFinal()) {
            return [];
        }

        if (!$node->isProtected()) {
            return [];
        }

        $propertyName = $node->getName();

        if (self::isDeclaredByParentClass($containingClass, $propertyName)) {
            return [];
        }

        if (self::isDeclaredByTrait($containingClass, $propertyName)) {
            return [];
        }

        if ($this->parentClassAccessAnalyzer->isPropertyAccessedByParentClass($containingClass, $propertyName)) {
            return [];
        }

        if ($containingClass->isAnonymous()) {
            $message = \sprintf(
                'Property $%s in anonymous class is protected, but since the containing class is final, it can be private.',
                $propertyName,
            );

            return [
                Rules\RuleErrorBuilder::message($message)
                    ->identifier(ErrorIdentifier::privateInFinalClass()->toString())
                    ->tip(Documentation\ErrorTip::for($this))
                    ->build(),
            ];
        }

        $message = \sprintf(
            'Property %s::$%s is protected, but since the containing class is final, it can be private.',
            $containingClass->getName(),
            $propertyName,
        );

        return [
            Rules\RuleErrorBuilder::message($message)
                ->identifier(ErrorIdentifier::privateInFinalClass()->toString())
                ->tip(Documentation\ErrorTip::for($this))
                ->build(),
        ];
    }

    private static function isDeclaredByParentClass(
        Reflection\ClassReflection $containingClass,
        string $propertyName
    ): bool {
        $parentClass = $containingClass->getNativeReflection()->getParentClass();

        if (!$parentClass instanceof \ReflectionClass) {
            return false;
        }

        if (!$parentClass->hasProperty($propertyName)) {
            return false;
        }

        return !$parentClass->getProperty($propertyName)->isPrivate();
    }

    private static function isDeclaredByTrait(
        Reflection\ClassReflection $containingClass,
        string $propertyName
    ): bool {
        foreach ($containingClass->getTraits() as $trait) {
            if ($trait->getNativeReflection()->hasProperty($propertyName)) {
                return true;
            }
        }

        return false;
    }
}
