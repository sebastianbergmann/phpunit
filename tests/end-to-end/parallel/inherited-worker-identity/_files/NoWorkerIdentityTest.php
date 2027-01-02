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

use const PHPUNIT_PROCESS_TOKEN_IN_BOOTSTRAP_SCRIPT;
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
        $this->assertArrayNotHasKey('PHPUNIT_WORKER_ID', $_SERVER);
        $this->assertArrayNotHasKey('PHPUNIT_WORKER_ID', $_ENV);
    }

    public function testTokenOfTheWorkerIsReplacedWithTheTokenOfTheMainProcess(): void
    {
        $token = getenv('PHPUNIT_PROCESS_TOKEN');

        $this->assertIsString($token);
        $this->assertMatchesRegularExpression('/^main_[0-9a-f]{32}$/', $token);

        $this->assertSame($token, PHPUNIT_PROCESS_TOKEN_IN_BOOTSTRAP_SCRIPT);
        $this->assertSame($token, $_SERVER['PHPUNIT_PROCESS_TOKEN']);
        $this->assertSame($token, $_ENV['PHPUNIT_PROCESS_TOKEN']);
    }
}
