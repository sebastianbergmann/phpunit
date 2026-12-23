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
use Ergebnis\PHPStan\Rules\ParentClassAccessAnalyzer;
use PhpParser\Node;
use PHPStan\Analyser;
use PHPStan\Reflection;
use PHPStan\Rules;

/**
 * @implements Rules\Rule<Node\Stmt\ClassConst>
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
            Documentation\Description::fromString('This rule reports an error when a constant in a `final` class is `protected` but could be `private`.'),
            Documentation\Rationale::fromString('A `final` class cannot be extended, so a `protected` constant in it can only be used like a `private` constant, unless a parent class accesses it. Declaring the constant `private` makes that explicit.'),
            Documentation\Tip::fromString('Declare the constant `private` instead.'),
            Documentation\ParameterList::create(),
            Documentation\CodeSampleList::create(
                Documentation\CodeSample::reported(<<<'PHP'
                    <?php

                    declare(strict_types=1);

                    namespace Example;

                    final class Greeting
                    {
                        protected const SALUTATION = 'Hello';
                    }
                    PHP),
                Documentation\CodeSample::notReported(<<<'PHP'
                    <?php

                    declare(strict_types=1);

                    namespace Example;

                    final class Greeting
                    {
                        private const SALUTATION = 'Hello';
                    }
                    PHP),
                Documentation\CodeSample::notReported(<<<'PHP'
                    <?php

                    declare(strict_types=1);

                    namespace Example;

                    abstract class Greeter
                    {
                        public function greet(): string
                        {
                            return static::SALUTATION;
                        }
                    }

                    final class Greeting extends Greeter
                    {
                        protected const SALUTATION = 'Hello';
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
        return Node\Stmt\ClassConst::class;
    }

    public function processNode(
        Node $node,
        Analyser\Scope $scope
    ): array {
        /** @var Reflection\ClassReflection $containingClass */
        $containingClass = $scope->getClassReflection();

        if (!$containingClass->isFinal()) {
            return [];
        }

        if (!$node->isProtected()) {
            return [];
        }

        $errors = [];

        foreach ($node->consts as $constant) {
            $constantName = $constant->name->toString();

            if (self::isDeclaredByParentClass($containingClass, $constantName)) {
                continue;
            }

            if (self::isDeclaredByTrait($containingClass, $constantName)) {
                continue;
            }

            if ($this->parentClassAccessAnalyzer->isConstantAccessedByParentClass($containingClass, $constantName)) {
                continue;
            }

            if ($containingClass->isAnonymous()) {
                $message = \sprintf(
                    'Constant %s in anonymous class is protected, but since the containing class is final, it can be private.',
                    $constantName,
                );
            } else {
                $message = \sprintf(
                    'Constant %s::%s is protected, but since the containing class is final, it can be private.',
                    $containingClass->getName(),
                    $constantName,
                );
            }

            $errors[] = Rules\RuleErrorBuilder::message($message)
                ->identifier(ErrorIdentifier::privateInFinalClass()->toString())
                ->tip(Documentation\ErrorTip::for($this))
                ->line($constant->getStartLine())
                ->build();
        }

        return $errors;
    }

    private static function isDeclaredByParentClass(
        Reflection\ClassReflection $containingClass,
        string $constantName
    ): bool {
        $parentClass = $containingClass->getNativeReflection()->getParentClass();

        if (!$parentClass instanceof \ReflectionClass) {
            return false;
        }

        $parentConstant = $parentClass->getReflectionConstant($constantName);

        if (!$parentConstant instanceof \ReflectionClassConstant) {
            return false;
        }

        return !$parentConstant->isPrivate();
    }

    private static function isDeclaredByTrait(
        Reflection\ClassReflection $containingClass,
        string $constantName
    ): bool {
        foreach ($containingClass->getTraits() as $trait) {
            if ($trait->getNativeReflection()->hasConstant($constantName)) {
                return true;
            }
        }

        return false;
    }
}
