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
use function base64_encode;
use function file_put_contents;
use function glob;
use function serialize;
use function str_repeat;
use function sys_get_temp_dir;
use PHPUnit\Framework\TestCase;

/**
 * Does what another user can do in a directory for temporary files that is
 * shared between users: list its entries, and create files that do not exist
 * yet next to them.
 */
final class PlantsFilesTest extends TestCase
{
    public function testPlantsFilesNextToEveryTemporaryFile(): void
    {
        $irrelevant = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'irrelevant';

        $command = base64_encode(
            serialize(
                [
                    'command'                       => 'runUnit',
                    'file'                          => __DIR__ . '/executed-by-planted-command.php',
                    'className'                     => 'DoesNotExist',
                    'tests'                         => [],
                    'isPart'                        => false,
                    'offsetSeconds'                 => 0,
                    'offsetNanoseconds'             => 0,
                    'eventsRequiredByParentProcess' => null,
                    'resultFile'                    => $irrelevant,
                    'doneFile'                      => $irrelevant,
                    'streamFile'                    => $irrelevant,
                    'haltFile'                      => $irrelevant,
                    'nonce'                         => str_repeat('0', 32),
                ],
            ),
        );

        $paths = glob(sys_get_temp_dir() . DIRECTORY_SEPARATOR . '*');

        $this->assertIsArray($paths);
        $this->assertNotEmpty($paths);

        foreach ($paths as $path) {
            file_put_contents($path . '.command', $command);
            file_put_contents($path . '.halt', '');
        }
    }

    public function testIsRunNonetheless(): void
    {
        $this->assertTrue(true);
    }
}
