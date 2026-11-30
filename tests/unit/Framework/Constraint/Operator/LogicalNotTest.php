<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PHPUnit\Framework\Constraint;

use PHPUnit\Framework\Assert;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Small;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\Attributes\Ticket;
use PHPUnit\Framework\ExpectationFailedException;
use PHPUnit\Framework\TestCase;

#[CoversClass(LogicalNot::class)]
#[CoversClass(UnaryOperator::class)]
#[CoversClass(Operator::class)]
#[CoversClass(Constraint::class)]
#[Small]
#[Group('framework')]
#[Group('framework/constraints')]
final class LogicalNotTest extends TestCase
{
    /**
     * @return non-empty-list<array{bool, string, LogicalNot, mixed}>
     */
    public static function provider(): array
    {
        return [
            [
                true,
                '',
                self::logicalNot(self::isTrue()),
                false,
            ],

            [
                false,
                'Failed asserting that true is not true.',
                self::logicalNot(self::isTrue()),
                true,
            ],

            [
                false,
                'Failed asserting that not( true is true or is true ).',
                self::logicalNot(
                    self::logicalOr(
                        self::isTrue(),
                        self::isTrue(),
                    ),
                ),
                true,
            ],
        ];
    }

    /**
     * @return non-empty-list<array{string, string}>
     */
    public static function negateProvider(): array
    {
        return [
            ['ocean contains water', 'ocean does not contain water'],
            [
                '\'this is water\' contains "water" and contains "is"',
                '\'this is water\' does not contain "water" and does not contain "is"',
            ],
            ['what it contains', 'what it contains'],
            ['life exists in outer space', 'life does not exist in outer space'],
            ['alien exists', 'alien does not exist'],
            ['it coexists', 'it coexists'],
            ['the dog has a bone', 'the dog does not have a bone'],
            ['whatever it has', 'whatever it has'],
            ['apple is red', 'apple is not red'],
            ['yes, it is', 'yes, it is'],
            ['this is clock', 'this is not clock'],
            ['how are you?', 'how are not you?'],
            ['how dare you!', 'how dare you!'],
            ['what they are', 'what they are'],
            ['that matches my preferences', 'that does not match my preferences'],
            ['dinner starts with desert', 'dinner starts not with desert'],
            ['it starts with', 'it starts with'],
            ['dinner ends with desert', 'dinner ends not with desert'],
            ['it ends with', 'it ends with'],
            ['you reference me', 'you don\'t reference me'],
            ['it\'s not not false', 'it\'s not false'],

            // The exported representation of an array or object contains
            // single-quoted keys and values. The constraint's wording, which
            // sits outside of those quotes, must still be negated while the
            // quoted segments are left untouched. See issue #6683.
            [
                "Array &0 [\n    'key' => 'value',\n] is equal to Array &0 [\n    'key' => 'value',\n]",
                "Array &0 [\n    'key' => 'value',\n] is not equal to Array &0 [\n    'key' => 'value',\n]",
            ],
            [
                "stdClass Object #1 (\n    'name' => 'foo',\n) is equal to stdClass Object #2 (\n    'name' => 'foo',\n)",
                "stdClass Object #1 (\n    'name' => 'foo',\n) is not equal to stdClass Object #2 (\n    'name' => 'foo',\n)",
            ],

            // A negatable word inside an exported string value must not be
            // rewritten, even when the description contains many quotes.
            [
                "Array &0 [\n    'note' => 'this contains water',\n] is equal to Array &0 [\n    'note' => 'this contains water',\n]",
                "Array &0 [\n    'note' => 'this contains water',\n] is not equal to Array &0 [\n    'note' => 'this contains water',\n]",
            ],
        ];
    }

    #[DataProvider('provider')]
    public function testCanBeEvaluated(bool $result, string $failureDescription, LogicalNot $constraint, mixed $actual): void
    {
        $this->assertSame($result, $constraint->evaluate($actual, returnResult: true));

        if ($result) {
            return;
        }

        $this->expectException(ExpectationFailedException::class);
        $this->expectExceptionMessageIs($failureDescription);

        $constraint->evaluate($actual);
    }

    #[DataProvider('negateProvider')]
    public function testCanNegateStatement(string $input, string $expected): void
    {
        $this->assertSame($expected, LogicalNot::negate($input));
    }

    public function testCanBeRepresentedAsString(): void
    {
        $constraint = $this->logicalNot(
            $this->logicalOr(
                $this->isTrue(),
                $this->isFalse(),
            ),
        );

        $this->assertSame('not( is true or is false )', $constraint->toString());
    }

    public function testIsCountable(): void
    {
        $constraint = $this->logicalNot(
            $this->logicalOr(
                $this->isTrue(),
                $this->isFalse(),
            ),
        );

        $this->assertCount(2, $constraint);
    }

    public function testHasArityOfOne(): void
    {
        $this->assertSame(1, $this->logicalNot($this->isTrue())->arity());
    }

    public function testToStringTransformsWrappedConstraintString(): void
    {
        $this->assertSame('is not true', $this->logicalNot($this->isTrue())->toString());
    }

    public function testToStringIsReducedThroughDoubleNegation(): void
    {
        $constraint = new LogicalNot(new LogicalNot(new IsTrue));

        $this->assertSame('is true', $constraint->toString());
    }

    public function testFailureDescriptionIsReducedThroughDoubleNegation(): void
    {
        $constraint = new LogicalNot(new LogicalNot(new IsTrue));

        $this->expectException(ExpectationFailedException::class);
        $this->expectExceptionMessageIs('Failed asserting that false is true.');

        $constraint->evaluate(false);
    }

    public function testDefaultTransformStringReturnsInputUnchanged(): void
    {
        $operator = new class(new IsTrue) extends UnaryOperator
        {
            public function operator(): string
            {
                return 'identity';
            }

            public function precedence(): int
            {
                return 1;
            }
        };

        $this->assertSame('is true', $operator->toString());
    }

    public function testDefaultOperandToStringUsesContextStringOfWrappedConstraint(): void
    {
        $constraint = new class extends Constraint
        {
            public function toString(): string
            {
                return 'fallback string';
            }

            public function toStringInContext(Operator $operator, mixed $role): string
            {
                return 'context-aware string';
            }
        };

        $operator = new class($constraint) extends UnaryOperator
        {
            public function operator(): string
            {
                return 'identity';
            }

            public function precedence(): int
            {
                return 1;
            }
        };

        $this->assertSame('context-aware string', $operator->toString());
    }

    public function testNegatesAffirmativeFailureDescriptionOfConstraintWithoutContextString(): void
    {
        $constraint = new LogicalNot(
            new class extends Constraint
            {
                public function toString(): string
                {
                    return 'is anything';
                }

                protected function matches(mixed $other): bool
                {
                    return true;
                }
            },
        );

        $this->expectException(ExpectationFailedException::class);
        $this->expectExceptionMessageIs("Failed asserting that 'value' is not anything.");

        $constraint->evaluate('value');
    }

    #[TestDox('LogicalNot(IsEqual(\'test contains something\')) is handled correctly')]
    #[Group('regression')]
    #[Group('regression/5516')]
    public function testForNotEqualsWithStringThatContainsContains(): void
    {
        $constraint = new LogicalNot(new IsEqual('test contains something'));

        $this->expectException(ExpectationFailedException::class);
        $this->expectExceptionMessageIs("Failed asserting that 'test contains something' is not equal to 'test contains something'.");

        Assert::assertThat('test contains something', $constraint);
    }

    #[TestDox('LogicalNot(IsEqual(object)) negates the description although the exported object contains quotes')]
    #[Ticket('https://github.com/sebastianbergmann/phpunit/issues/6683')]
    public function testForNotEqualsWithObjectThatIsExportedWithQuotes(): void
    {
        $expected = (object) ['name' => 'foo'];
        $actual   = (object) ['name' => 'foo'];

        $constraint = new LogicalNot(new IsEqual($expected));

        $this->expectException(ExpectationFailedException::class);
        $this->expectExceptionMessageMatches('/ is not equal to /');

        Assert::assertThat($actual, $constraint);
    }
}
