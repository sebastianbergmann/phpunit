<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PHPUnit\TestFixture\ParallelDividedTestClass;

use function getenv;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunTestsInParallel;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * With two workers, the second worker runs the second, and last, part.
 */
#[RunTestsInParallel]
final class ErrorBeforeFirstTestOfLastPartTest extends TestCase
{
    /**
     * @return array<string, array{int}>
     */
    public static function provider(): array
    {
        return [
            'one'   => [1],
            'two'   => [2],
            'three' => [3],
        ];
    }

    public static function setUpBeforeClass(): void
    {
        if (getenv('PHPUNIT_WORKER_ID') === '1') {
            throw new RuntimeException('message');
        }
    }

    #[DataProvider('provider')]
    public function testProvided(int $value): void
    {
        $this->assertGreaterThan(0, $value);
    }

    public function testLast(): void
    {
        $this->assertTrue(true);
    }
}
