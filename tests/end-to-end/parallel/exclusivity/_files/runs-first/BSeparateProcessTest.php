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

use function usleep;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;
use PHPUnit\TestFixture\ParallelExclusivity\Log;

require_once __DIR__ . '/../Log.php';

#[RunTestsInSeparateProcesses]
final class BSeparateProcessTest extends TestCase
{
    public function testOne(): void
    {
        Log::write('start BSeparateProcessTest');

        usleep(100000);

        Log::write('end BSeparateProcessTest');

        $this->assertTrue(true);
    }
}
