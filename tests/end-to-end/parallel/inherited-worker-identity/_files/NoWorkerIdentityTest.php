<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PHPUnit\TestFixture\ParallelInheritedWorkerIdentity;

use const PHPUNIT_WORKER_ID_IN_BOOTSTRAP_SCRIPT;
use function getenv;
use PHPUnit\Framework\TestCase;

final class NoWorkerIdentityTest extends TestCase
{
    public function testWorkerIdentityIsNotAvailableToTheBootstrapScript(): void
    {
        $this->assertFalse(PHPUNIT_WORKER_ID_IN_BOOTSTRAP_SCRIPT);
    }

    public function testWorkerIdentityIsNotAvailableToTheTest(): void
    {
        $this->assertFalse(getenv('PHPUNIT_WORKER_ID'));
        $this->assertFalse(getenv('PHPUNIT_PROCESS_TOKEN'));

        $this->assertArrayNotHasKey('PHPUNIT_WORKER_ID', $_SERVER);
        $this->assertArrayNotHasKey('PHPUNIT_PROCESS_TOKEN', $_SERVER);

        $this->assertArrayNotHasKey('PHPUNIT_WORKER_ID', $_ENV);
        $this->assertArrayNotHasKey('PHPUNIT_PROCESS_TOKEN', $_ENV);
    }
}
