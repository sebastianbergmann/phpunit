<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PHPUnit\Runner;

use function bin2hex;
use function putenv;
use function random_bytes;

/**
 * The identity of a process that runs tests is made available to these tests
 * through environment variables (see PersistentWorker).
 *
 * @no-named-arguments Parameter names are not covered by the backward compatibility promise for PHPUnit
 *
 * @internal This class is not covered by the backward compatibility promise for PHPUnit
 */
final readonly class ProcessIdentity
{
    /**
     * The main process is not a worker. It inherits the identity of one,
     * however, when PHPUnit is started by a test that is run by a worker of
     * another test run. What the main process executes, the bootstrap script
     * for instance, must not mistake this process for that worker.
     *
     * The separate processes that the main process starts to run tests inherit
     * its token: it waits for each of them, so that their tests do not run
     * alongside tests that use the same token. This is different for PHPT
     * tests, which have a token of their own (see Phpt\TestCase).
     */
    public static function initializeForMainProcess(): void
    {
        putenv('PHPUNIT_WORKER_ID');

        unset($_ENV['PHPUNIT_WORKER_ID'], $_SERVER['PHPUNIT_WORKER_ID']);

        self::setToken(self::newToken('main'));
    }

    /**
     * @param non-empty-string $prefix
     *
     * @return non-empty-string
     */
    public static function newToken(string $prefix): string
    {
        return $prefix . '_' . bin2hex(random_bytes(16));
    }

    public static function setToken(string $token): void
    {
        putenv('PHPUNIT_PROCESS_TOKEN=' . $token);

        $_ENV['PHPUNIT_PROCESS_TOKEN']    = $token;
        $_SERVER['PHPUNIT_PROCESS_TOKEN'] = $token;
    }
}
