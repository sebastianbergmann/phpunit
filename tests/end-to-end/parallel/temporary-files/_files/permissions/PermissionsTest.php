<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PHPUnit\TestFixture\ParallelTemporaryFiles;

use const DIRECTORY_SEPARATOR;
use function basename;
use function clearstatcache;
use function fileperms;
use function glob;
use function sprintf;
use function sys_get_temp_dir;
use PHPUnit\Framework\TestCase;

final class PermissionsTest extends TestCase
{
    public function testFinishesSoThatTheWorkerHasStreamedEvents(): void
    {
        $this->assertTrue(true);
    }

    public function testNoTemporaryFileCanBeAccessedByOtherUsers(): void
    {
        $paths = glob(sys_get_temp_dir() . DIRECTORY_SEPARATOR . '*');

        $this->assertIsArray($paths);
        $this->assertNotEmpty($paths);

        clearstatcache();

        $accessibleByOtherUsers = [];

        foreach ($paths as $path) {
            // the main process may have deleted the file in the meantime
            $permissions = @fileperms($path);

            if ($permissions !== false && ($permissions & 0o077) !== 0) {
                $accessibleByOtherUsers[] = sprintf('%s (%o)', basename($path), $permissions & 0o777);
            }
        }

        $this->assertSame([], $accessibleByOtherUsers);
    }
}
