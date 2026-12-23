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
use PHPUnit\Framework\Attributes\DependsExternal;
use PHPUnit\Framework\Attributes\RunTestsInParallel;
use PHPUnit\Framework\TestCase;

#[RunTestsInParallel]
final class DependsOnOtherClassTest extends TestCase
{
    public function testOne(): void
    {
        $this->assertFalse(getenv('PHPUNIT_WORKER_ID'));
    }

    #[DependsExternal(OtherTest::class, 'testOne')]
    public function testTwo(): void
    {
        $this->assertFalse(getenv('PHPUNIT_WORKER_ID'));
    }
}
