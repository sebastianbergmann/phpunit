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
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

#[RunTestsInSeparateProcesses]
final class IsolatedTest extends TestCase
{
    /**
     * The data provider is invoked by the main process.
     *
     * @return non-empty-list<array{false|string}>
     */
    public static function tokenOfMainProcess(): array
    {
        return [[getenv('PHPUNIT_PROCESS_TOKEN')]];
    }

    #[DataProvider('tokenOfMainProcess')]
    public function testRunsInASeparateProcessOfTheMainProcessWithoutAWorkerIdentity(false|string $tokenOfMainProcess): void
    {
        $this->assertFalse(getenv('PHPUNIT_WORKER_ID'));
        $this->assertSame($tokenOfMainProcess, getenv('PHPUNIT_PROCESS_TOKEN'));
    }
}
