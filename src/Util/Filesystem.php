<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PHPUnit\Util;

use const DIRECTORY_SEPARATOR;
use function basename;
use function bin2hex;
use function dirname;
use function fclose;
use function fileowner;
use function fileperms;
use function fopen;
use function fstat;
use function is_dir;
use function is_file;
use function is_link;
use function mkdir;
use function random_bytes;
use function realpath;
use function rmdir;
use function scandir;
use function str_starts_with;
use function strlen;
use function substr;
use function sys_get_temp_dir;
use function tmpfile;
use function unlink;

/**
 * @no-named-arguments Parameter names are not covered by the backward compatibility promise for PHPUnit
 *
 * @internal This class is not covered by the backward compatibility promise for PHPUnit
 */
final readonly class Filesystem
{
    public static function createDirectory(string $directory): bool
    {
        return !(!is_dir($directory) && !@mkdir($directory, 0o777, true) && !is_dir($directory));
    }

    /**
     * Whether the directory exists and a file can be created in it.
     *
     * This is found out by creating a file and deleting it again: what the
     * permissions of a directory say is not the last word on whether it can
     * be written to, for instance when its filesystem is mounted read-only.
     */
    public static function isWritableDirectory(string $directory): bool
    {
        if (!is_dir($directory)) {
            return false;
        }

        $file   = $directory . DIRECTORY_SEPARATOR . '.phpunit-' . bin2hex(random_bytes(8));
        $handle = @fopen($file, 'x');

        if ($handle === false) {
            return false;
        }

        fclose($handle);

        @unlink($file);

        return true;
    }

    /**
     * Returns the path relative to the directory when the path is inside the
     * directory, and the path as it is otherwise.
     *
     * The paths are compared as strings and are not resolved using the
     * filesystem: the file does not have to exist.
     */
    public static function pathRelativeToDirectory(string $path, string $directory): string
    {
        if ($directory === '' || !str_starts_with($path, $directory)) {
            return $path;
        }

        $relativePath = substr($path, strlen($directory));

        if (!self::isDirectorySeparator(substr($directory, -1))) {
            // /path/to/project-two is not inside /path/to/project
            if (!self::isDirectorySeparator(substr($relativePath, 0, 1))) {
                return $path;
            }

            $relativePath = substr($relativePath, 1);
        }

        if ($relativePath === '') {
            return $path;
        }

        return $relativePath;
    }

    /**
     * Creates a directory that only the user with the given ID can access.
     *
     * A directory that already exists is only accepted when it is not a
     * symbolic link, is owned by the user with the given ID, and cannot be
     * written to by other users. Otherwise, another user could have created
     * it to control what is read from it.
     */
    public static function createPrivateDirectory(string $directory, int $userId): bool
    {
        @mkdir($directory, 0o700);

        if (is_link($directory) || !is_dir($directory)) {
            return false;
        }

        if (@fileowner($directory) !== $userId) {
            return false;
        }

        $permissions = @fileperms($directory);

        return $permissions !== false && ($permissions & 0o022) === 0;
    }

    /**
     * Creates a directory below the operating system's path used for temporary
     * files that only the current user can access, and returns its path.
     *
     * The path used for temporary files can be shared between users, for
     * instance /tmp on Linux. tempnam() only protects the file that it creates:
     * a file whose name is derived from the name of that file can be created
     * by another user first. Files that belong together are therefore put into
     * a directory of their own.
     *
     * mkdir() fails when the path already exists, also when it is a symbolic
     * link. The directory was therefore not created by another user when it
     * succeeds. The permissions have no effect on Windows, where the path used
     * for temporary files is specific to the current user by default.
     *
     * The path that is returned is absolute, also when the path used for
     * temporary files is configured as a relative path, so that it remains
     * valid when the current working directory is changed.
     *
     * @return false|non-empty-string
     */
    public static function createPrivateTemporaryDirectory(): false|string
    {
        $directory = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'phpunit_' . bin2hex(random_bytes(16));

        if (!@mkdir($directory, 0o700)) {
            // @codeCoverageIgnoreStart
            return false;
            // @codeCoverageIgnoreEnd
        }

        return realpath($directory);
    }

    /**
     * Deletes a directory and the files in it, but no directories in it.
     *
     * What does not exist is not an error: files are checked for before they
     * are deleted, because an error handler is called for a suppressed error,
     * too. The directory remains when it is not empty, for instance because a
     * file in it is still opened by another process on Windows.
     */
    public static function deleteDirectoryWithFiles(string $directory): void
    {
        if (!is_dir($directory)) {
            return;
        }

        $entries = scandir($directory);

        if ($entries === false) {
            // @codeCoverageIgnoreStart
            return;
            // @codeCoverageIgnoreEnd
        }

        foreach ($entries as $entry) {
            $path = $directory . DIRECTORY_SEPARATOR . $entry;

            if (is_file($path)) {
                unlink($path);
            }
        }

        @rmdir($directory);
    }

    /**
     * Returns the ID of the user that owns the files that the current process
     * creates in the operating system's path used for temporary files.
     *
     * This is determined by creating a temporary file instead of by calling
     * posix_geteuid() so that it does not require the POSIX extension.
     */
    public static function currentUserId(): false|int
    {
        $handle = @tmpfile();

        if ($handle === false) {
            // @codeCoverageIgnoreStart
            return false;
            // @codeCoverageIgnoreEnd
        }

        $status = fstat($handle);

        fclose($handle);

        if ($status === false) {
            // @codeCoverageIgnoreStart
            return false;
            // @codeCoverageIgnoreEnd
        }

        return $status['uid'];
    }

    /**
     * @param non-empty-string $path
     *
     * @return false|non-empty-string
     */
    public static function resolveStreamOrFile(string $path): false|string
    {
        if (str_starts_with($path, 'php://') || str_starts_with($path, 'socket://')) {
            return $path;
        }

        $directory = dirname($path);

        if (is_dir($directory)) {
            return realpath($directory) . DIRECTORY_SEPARATOR . basename($path);
        }

        return false;
    }

    private static function isDirectorySeparator(string $character): bool
    {
        return $character === '/' || $character === DIRECTORY_SEPARATOR;
    }
}
