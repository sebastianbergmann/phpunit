<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PHPUnit\TestFixture\ParallelExclusivity\TestSuites\One;

use function usleep;
use PHPUnit\Framework\Attributes\DoNotRunInParallel;
use PHPUnit\Framework\TestCase;
use PHPUnit\TestFixture\ParallelExclusivity\Log;

require_once __DIR__ . '/../../Log.php';

#[DoNotRunInParallel]
final class XExclusiveTest extends TestCase
{
    public function testOne(): void
    {
        Log::write('start XExclusiveTest in test suite one');

        usleep(100000);

        Log::write('end XExclusiveTest in test suite one');

        $this->assertTrue(true);
    }
}
