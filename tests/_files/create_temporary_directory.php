<?php declare(strict_types=1);

/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
require_once __DIR__ . '/delete_directory.php';

/**
 * Creates an empty directory that is shared neither with other tests nor with
 * another run of the same test, and that is deleted when the process ends.
 *
 * The --CLEAN-- section of a PHPT test cannot delete the directory, because it
 * may be run in a process of its own and does not know the directory's name.
 */
function create_temporary_directory(): string
{
    $directory = \sys_get_temp_dir() . \DIRECTORY_SEPARATOR . 'phpunit-' . \bin2hex(\random_bytes(8));

    \mkdir($directory);

    $delete = static function () use ($directory): void
    {
        // The current working directory cannot be deleted on Windows
        \chdir(\dirname($directory));

        delete_directory($directory);
    };

    // A function that is registered while the shutdown functions are run is run
    // after all others, which may still need the directory
    \register_shutdown_function(
        static function () use ($delete): void
        {
            \register_shutdown_function($delete);
        },
    );

    return $directory;
}
