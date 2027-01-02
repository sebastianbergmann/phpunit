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

use function putenv;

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
     */
    public static function initializeForMainProcess(): void
    {
        foreach (['PHPUNIT_WORKER_ID', 'PHPUNIT_PROCESS_TOKEN'] as $name) {
            putenv($name);

            unset($_ENV[$name], $_SERVER[$name]);
        }
    }
}
