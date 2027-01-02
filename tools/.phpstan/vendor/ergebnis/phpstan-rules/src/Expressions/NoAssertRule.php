<?php

declare(strict_types=1);

/**
 * Copyright (c) 2018 Andreas Möller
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
final class NoAssertRule implements
    Documentation\HasRuleDefinition,
    Rules\Rule
{
    private Documentation\RuleDefinition $ruleDefinition;

    public function __construct()
    {
        $this->ruleDefinition = Documentation\RuleDefinition::create(
            Documentation\ConfigurationKey::fromString('noAssert'),
            Documentation\Description::fromString('This rule reports an error when the function [`assert()`](https://www.php.net/assert) is used.'),
            Documentation\Rationale::fromString('With `zend.assertions` set to `-1`, the value in `php.ini-production`, PHP does not run calls to `assert()`, while static analysis still narrows types as if they had run. Throw an exception when a value can be wrong. In a test, use a PHPUnit assertion such as `self::assertInstanceOf()`, which PHPStan understands through `phpstan/phpstan-phpunit`. Use a `@var` annotation only when neither fits.'),
            Documentation\Tip::fromString('Throw an exception, or use a PHPUnit assertion in a test.'),
            Documentation\ParameterList::create(),
            Documentation\CodeSampleList::create(
                Documentation\CodeSample::reported(<<<'PHP'
                    <?php

                    declare(strict_types=1);

                    function length(?string $value): int
                    {
                        \assert(null !== $value);

                        return \strlen($value);
                    }
                    PHP),
                Documentation\CodeSample::notReported(<<<'PHP'
                    <?php

                    declare(strict_types=1);

                    function length(?string $value): int
                    {
                        if (null === $value) {
                            throw new \InvalidArgumentException('Value should not be null.');
                        }

                        return \strlen($value);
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
        return Node\Expr\FuncCall::class;
    }

    public function processNode(
        Node $node,
        Analyser\Scope $scope
    ): array {
        if (!$node->name instanceof Node\Name) {
            return [];
        }

        if (0 !== \strcasecmp($scope->resolveName($node->name), 'assert')) {
            return [];
        }

        return [
            Rules\RuleErrorBuilder::message('Function assert() should not be used.')
                ->identifier(ErrorIdentifier::noAssert()->toString())
                ->tip(Documentation\ErrorTip::for($this))
                ->build(),
        ];
    }
}
