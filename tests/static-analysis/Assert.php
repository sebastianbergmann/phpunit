<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PHPUnit\StaticAnalysis;

use function PHPStan\Testing\assertType;
use PHPUnit\Framework\Assert;
use stdClass;

/**
 * @param array<mixed> $expected
 * @param array<mixed> $actual
 */
function assertArraysAreIdentical(array $expected, array $actual): void
{
    Assert::assertArraysAreIdentical($expected, $actual);
    assertType('array<mixed>', $actual);
}

function assertContains(mixed $needle, iterable $haystack): void
{
    Assert::assertContains($needle, $haystack);
    assertType('iterable', $haystack);
}

function assertContainsEquals(mixed $needle, iterable $haystack): void
{
    Assert::assertContainsEquals($needle, $haystack);
    assertType('iterable', $haystack);
}

function assertContainsOnlyArray(iterable $haystack): void
{
    Assert::assertContainsOnlyArray($haystack);
    assertType('iterable<array<mixed>>', $haystack);
}

function assertContainsOnlyBool(iterable $haystack): void
{
    Assert::assertContainsOnlyBool($haystack);
    assertType('iterable<bool>', $haystack);
}

function assertContainsOnlyCallable(iterable $haystack): void
{
    Assert::assertContainsOnlyCallable($haystack);
    assertType('iterable<callable(): mixed>', $haystack);
}

function assertContainsOnlyClosedResource(iterable $haystack): void
{
    Assert::assertContainsOnlyClosedResource($haystack);
    assertType('iterable<resource>', $haystack);
}

function assertContainsOnlyFloat(iterable $haystack): void
{
    Assert::assertContainsOnlyFloat($haystack);
    assertType('iterable<float>', $haystack);
}

/**
 * @param class-string<object> $className
 */
function assertContainsOnlyInstancesOf(string $className, iterable $haystack): void
{
    Assert::assertContainsOnlyInstancesOf($className, $haystack);
    assertType('iterable<object>', $haystack);
}

function assertContainsOnlyInt(iterable $haystack): void
{
    Assert::assertContainsOnlyInt($haystack);
    assertType('iterable<int>', $haystack);
}

function assertContainsOnlyIterable(iterable $haystack): void
{
    Assert::assertContainsOnlyIterable($haystack);
    assertType('iterable<iterable>', $haystack);
}

function assertContainsOnlyNull(iterable $haystack): void
{
    Assert::assertContainsOnlyNull($haystack);
    assertType('iterable<null>', $haystack);
}

function assertContainsOnlyNumeric(iterable $haystack): void
{
    Assert::assertContainsOnlyNumeric($haystack);
    assertType('iterable<float|int|numeric-string>', $haystack);
}

function assertContainsOnlyObject(iterable $haystack): void
{
    Assert::assertContainsOnlyObject($haystack);
    assertType('iterable<object>', $haystack);
}

function assertContainsOnlyResource(iterable $haystack): void
{
    Assert::assertContainsOnlyResource($haystack);
    assertType('iterable<resource>', $haystack);
}

function assertContainsOnlyScalar(iterable $haystack): void
{
    Assert::assertContainsOnlyScalar($haystack);
    assertType('iterable<bool|float|int|string>', $haystack);
}

function assertContainsOnlyString(iterable $haystack): void
{
    Assert::assertContainsOnlyString($haystack);
    assertType('iterable<string>', $haystack);
}

function assertEmpty(mixed $actual): void
{
    Assert::assertEmpty($actual);
    assertType("0|0.0|''|'0'|array{}|Countable|EmptyIterator|false|null", $actual);
}

function assertFalse(mixed $actual): void
{
    Assert::assertFalse($actual);
    assertType('false', $actual);
}

function assertFinite(float|int $actual): void
{
    Assert::assertFinite($actual);
    assertType('float<-1.7976931348623157E+308, 1.7976931348623157E+308>|int', $actual);
}

function assertInfinite(mixed $actual): void
{
    Assert::assertInfinite($actual);
    assertType('float', $actual);
}

/**
 * @param class-string<object> $className
 */
function assertInstanceOf(string $className, mixed $actual): void
{
    Assert::assertInstanceOf($className, $actual);
    assertType('object', $actual);
}

function assertIsArray(mixed $actual): void
{
    Assert::assertIsArray($actual);
    assertType('array<mixed>', $actual);
}

function assertIsBool(mixed $actual): void
{
    Assert::assertIsBool($actual);
    assertType('bool', $actual);
}

function assertIsCallable(mixed $actual): void
{
    Assert::assertIsCallable($actual);
    assertType('callable(): mixed', $actual);
}

function assertIsClosedResource(mixed $actual): void
{
    Assert::assertIsClosedResource($actual);
    assertType('resource', $actual);
}

function assertIsFloat(mixed $actual): void
{
    Assert::assertIsFloat($actual);
    assertType('float', $actual);
}

function assertIsInt(mixed $actual): void
{
    Assert::assertIsInt($actual);
    assertType('int', $actual);
}

function assertIsIterable(mixed $actual): void
{
    Assert::assertIsIterable($actual);
    assertType('iterable', $actual);
}

function assertIsList(mixed $actual): void
{
    Assert::assertIsList($actual);
    assertType('list<mixed>', $actual);
}

function assertIsNotArray(mixed $actual): void
{
    Assert::assertIsNotArray($actual);
    assertType('mixed~array<mixed>', $actual);
}

function assertIsNotBool(mixed $actual): void
{
    Assert::assertIsNotBool($actual);
    assertType('mixed~bool', $actual);
}

function assertIsNotCallable(mixed $actual): void
{
    Assert::assertIsNotCallable($actual);
    assertType('mixed~callable(): mixed', $actual);
}

function assertIsNotFloat(mixed $actual): void
{
    Assert::assertIsNotFloat($actual);
    assertType('mixed~float', $actual);
}

function assertIsNotInt(mixed $actual): void
{
    Assert::assertIsNotInt($actual);
    assertType('mixed~int', $actual);
}

function assertIsNotIterable(mixed $actual): void
{
    Assert::assertIsNotIterable($actual);
    assertType('mixed~iterable', $actual);
}

function assertIsNotNumeric(mixed $actual): void
{
    Assert::assertIsNotNumeric($actual);
    assertType('mixed~(float|int|numeric-string)', $actual);
}

function assertIsNotObject(mixed $actual): void
{
    Assert::assertIsNotObject($actual);
    assertType('mixed~object', $actual);
}

function assertIsNotResource(mixed $actual): void
{
    Assert::assertIsNotResource($actual);
    assertType('mixed~resource', $actual);
}

function assertIsNotScalar(mixed $actual): void
{
    Assert::assertIsNotScalar($actual);
    assertType('mixed~(bool|float|int|string)', $actual);
}

function assertIsNotString(mixed $actual): void
{
    Assert::assertIsNotString($actual);
    assertType('mixed~string', $actual);
}

function assertIsNumeric(mixed $actual): void
{
    Assert::assertIsNumeric($actual);
    assertType('float|int|numeric-string', $actual);
}

function assertIsObject(mixed $actual): void
{
    Assert::assertIsObject($actual);
    assertType('object', $actual);
}

function assertIsResource(mixed $actual): void
{
    Assert::assertIsResource($actual);
    assertType('resource', $actual);
}

function assertIsScalar(mixed $actual): void
{
    Assert::assertIsScalar($actual);
    assertType('bool|float|int|string', $actual);
}

function assertIsString(mixed $actual): void
{
    Assert::assertIsString($actual);
    assertType('string', $actual);
}

function assertJson(string $actual): void
{
    Assert::assertJson($actual);
    assertType('non-empty-string', $actual);
}

function assertNan(mixed $actual): void
{
    Assert::assertNan($actual);
    assertType('float', $actual);
}

function assertNotEmpty(mixed $actual): void
{
    Assert::assertNotEmpty($actual);
    assertType("mixed~(0|0.0|''|'0'|array{}|false|null)", $actual);
}

function assertNotFalse(mixed $actual): void
{
    Assert::assertNotFalse($actual);
    assertType('mixed~false', $actual);
}

function assertNotInstanceOf(mixed $actual): void
{
    Assert::assertNotInstanceOf(stdClass::class, $actual);
    assertType('mixed~stdClass', $actual);
}

function assertNotNull(mixed $actual): void
{
    Assert::assertNotNull($actual);
    assertType('mixed~null', $actual);
}

function assertNotTrue(mixed $actual): void
{
    Assert::assertNotTrue($actual);
    assertType('mixed~true', $actual);
}

function assertNull(mixed $actual): void
{
    Assert::assertNull($actual);
    assertType('null', $actual);
}

function assertSame(mixed $expected, mixed $actual): void
{
    Assert::assertSame($expected, $actual);
    assertType('mixed', $actual);
}

/**
 * @param non-empty-string $needle
 */
function assertStringContainsStringWithNonEmptyNeedle(string $needle, string $haystack): void
{
    Assert::assertStringContainsString($needle, $haystack);
    assertType('non-empty-string', $haystack);
}

function assertStringContainsStringWithEmptyNeedle(string $needle, string $haystack): void
{
    Assert::assertStringContainsString($needle, $haystack);
    assertType('string', $haystack);
}

/**
 * @param non-empty-string $needle
 */
function assertStringContainsStringIgnoringCaseWithNonEmptyNeedle(string $needle, string $haystack): void
{
    Assert::assertStringContainsStringIgnoringCase($needle, $haystack);
    assertType('non-empty-string', $haystack);
}

function assertStringContainsStringIgnoringCaseWithEmptyNeedle(string $needle, string $haystack): void
{
    Assert::assertStringContainsStringIgnoringCase($needle, $haystack);
    assertType('string', $haystack);
}

function assertStringContainsStringIgnoringLineEndings(string $needle, string $haystack): void
{
    Assert::assertStringContainsStringIgnoringLineEndings($needle, $haystack);
    assertType('string', $haystack);
}

/**
 * @param non-empty-string $prefix
 */
function assertStringStartsWith(string $prefix, string $string): void
{
    Assert::assertStringStartsWith($prefix, $string);
    assertType('non-empty-string', $string);
}

/**
 * @param non-empty-string $suffix
 */
function assertStringEndsWith(string $suffix, string $string): void
{
    Assert::assertStringEndsWith($suffix, $string);
    assertType('non-empty-string', $string);
}

function assertTrue(mixed $actual): void
{
    Assert::assertTrue($actual);
    assertType('true', $actual);
}
