<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PHPUnit\TestFixture\DataProvider;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/ThrowingHelper.php';

final class ExceptionInHelperTest extends TestCase
{
    public static function providerThatReturns(): array
    {
        return [[ThrowingHelper::throwException()]];
    }

    public static function providerThatYields(): iterable
    {
        yield [true];

        ThrowingHelper::throwException();
    }

    public static function providerWithPreviousException(): array
    {
        return [[ThrowingHelper::throwExceptionWithPrevious()]];
    }

    public static function providerWithFailedAssertion(): array
    {
        return [[ThrowingHelper::failAssertion()]];
    }

    #[DataProvider('providerThatReturns')]
    public function testWithProviderThatReturns(bool $value): void
    {
        $this->assertTrue($value);
    }

    #[DataProvider('providerThatYields')]
    public function testWithProviderThatYields(bool $value): void
    {
        $this->assertTrue($value);
    }

    #[DataProvider('providerWithPreviousException')]
    public function testWithPreviousException(bool $value): void
    {
        $this->assertTrue($value);
    }

    #[DataProvider('providerWithFailedAssertion')]
    public function testWithFailedAssertion(bool $value): void
    {
        $this->assertTrue($value);
    }

    public function testWithoutDataProvider(): void
    {
        $this->assertTrue(true);
    }
}
