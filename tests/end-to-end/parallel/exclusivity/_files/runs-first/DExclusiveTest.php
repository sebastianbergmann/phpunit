<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PHPUnit\TestFixture\ParallelExclusivity\RunsFirst;

use PHPUnit\Framework\Attributes\DoNotRunInParallel;
use PHPUnit\Framework\Attributes\Property;
use PHPUnit\Framework\Attributes\Retry;
use PHPUnit\Framework\TestCase;
use PHPUnit\TestFixture\ParallelExclusivity\Log;

require_once __DIR__ . '/../Log.php';

#[DoNotRunInParallel]
final class DExclusiveTest extends TestCase
{
    private static int $attempts = 0;

    public static function setUpBeforeClass(): void
    {
        Log::write('start DExclusiveTest');
    }

    public static function tearDownAfterClass(): void
    {
        Log::write('end DExclusiveTest');
    }

    #[Retry(2)]
    public function testThatIsRetried(): void
    {
        self::$attempts++;

        $this->assertSame(2, self::$attempts);
    }

    #[Property(10)]
    public function testThatIsProperty(int $value): void
    {
        $this->assertIsInt($value);
    }
}
