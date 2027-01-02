<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PHPUnit\TestFixture\ParallelInProcessUnitWorkerIdentity;

use function getenv;
use PHPUnit\Framework\Attributes\DependsOnClass;
use PHPUnit\Framework\TestCase;

final class MainProcessTest extends TestCase
{
    #[DependsOnClass(IsolatedTest::class)]
    public function testRunsInTheMainProcessWithoutAWorkerIdentity(): void
    {
        $this->assertFalse(getenv('PHPUNIT_WORKER_ID'));
        $this->assertMatchesRegularExpression('/^main_[0-9a-f]{32}$/', (string) getenv('PHPUNIT_PROCESS_TOKEN'));
    }
}
