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
use const PHP_OS_FAMILY;
use function array_diff;
use function array_values;
use function bin2hex;
use function chmod;
use function dirname;
use function fileowner;
use function fileperms;
use function is_dir;
use function is_file;
use function is_link;
use function mkdir;
use function random_bytes;
use function realpath;
use function rmdir;
use function scandir;
use function symlink;
use function sys_get_temp_dir;
use function touch;
use function unlink;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Small;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[CoversClass(Filesystem::class)]
#[Small]
final class FilesystemTest extends TestCase
{
    private string $temporaryDirectory;
    private string $directory;
    private string $target;

    /**
     * @return non-empty-array<non-empty-string, array{string, string, string}>
     */
    public static function pathRelativeToDirectoryProvider(): array
    {
        return [
            'path inside directory'                     => ['/path/to/project/tests/ExampleTest.php', '/path/to/project', 'tests/ExampleTest.php'],
            'directory with trailing separator'         => ['/path/to/project/tests/ExampleTest.php', '/path/to/project/', 'tests/ExampleTest.php'],
            'directory is root directory'               => ['/project/ExampleTest.php', '/', 'project/ExampleTest.php'],
            'sibling directory with longer name'        => ['/path/to/project-two/ExampleTest.php', '/path/to/project', '/path/to/project-two/ExampleTest.php'],
            'another directory'                         => ['/path/to/another/ExampleTest.php', '/path/to/project', '/path/to/another/ExampleTest.php'],
            'path is directory'                         => ['/path/to/project', '/path/to/project', '/path/to/project'],
            'path is directory with trailing separator' => ['/path/to/project/', '/path/to/project', '/path/to/project/'],
            'no directory'                              => ['/path/to/project/ExampleTest.php', '', '/path/to/project/ExampleTest.php'],
            'relative path'                             => ['tests/ExampleTest.php', '/path/to/project', 'tests/ExampleTest.php'],
            'path with scheme'                          => ['phar:///path/to/project/phpunit.phar/src/Example.php', '/path/to/project', 'phar:///path/to/project/phpunit.phar/src/Example.php'],
        ];
    }

    protected function setUp(): void
    {
        $this->temporaryDirectory = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'phpunit-filesystem-test-' . bin2hex(random_bytes(8));
        $this->directory          = $this->temporaryDirectory . DIRECTORY_SEPARATOR . 'directory';
        $this->target             = $this->temporaryDirectory . DIRECTORY_SEPARATOR . 'target';

        mkdir($this->temporaryDirectory);
    }

    protected function tearDown(): void
    {
        foreach ([$this->directory, $this->target] as $path) {
            if (is_link($path) || is_file($path)) {
                unlink($path);
            } elseif (is_dir($path)) {
                rmdir($path);
            }
        }

        rmdir($this->temporaryDirectory);
    }

    public function testCanResolveStreamOrFile(): void
    {
        $this->assertSame('php://stdout', Filesystem::resolveStreamOrFile('php://stdout'));
        $this->assertSame('socket://hostname:port', Filesystem::resolveStreamOrFile('socket://hostname:port'));
        $this->assertSame(__FILE__, Filesystem::resolveStreamOrFile(__FILE__));
        $this->assertSame(__DIR__ . DIRECTORY_SEPARATOR . 'does-not-exist', Filesystem::resolveStreamOrFile(__DIR__ . '/does-not-exist'));
        $this->assertFalse(Filesystem::resolveStreamOrFile(__DIR__ . '/does-not-exist/does-not-exist'));
    }

    public function testDeterminesIdOfUserThatOwnsFilesCreatedByCurrentProcess(): void
    {
        touch($this->directory);

        $this->assertSame(fileowner($this->directory), Filesystem::currentUserId());
    }

    public function testCreatesPrivateDirectory(): void
    {
        if (PHP_OS_FAMILY === 'Windows') {
            $this->markTestSkipped('Cannot test this behaviour on Windows');
        }

        $this->assertTrue(Filesystem::createPrivateDirectory($this->directory, Filesystem::currentUserId()));
        $this->assertDirectoryExists($this->directory);
        $this->assertSame(0, fileperms($this->directory) & 0o077);
    }

    public function testAcceptsExistingPrivateDirectory(): void
    {
        if (PHP_OS_FAMILY === 'Windows') {
            $this->markTestSkipped('Cannot test this behaviour on Windows');
        }

        mkdir($this->directory, 0o700);

        $this->assertTrue(Filesystem::createPrivateDirectory($this->directory, Filesystem::currentUserId()));
    }

    public function testRejectsExistingDirectoryThatIsOwnedByAnotherUser(): void
    {
        if (PHP_OS_FAMILY === 'Windows') {
            $this->markTestSkipped('Cannot test this behaviour on Windows');
        }

        mkdir($this->directory, 0o700);

        $this->assertFalse(Filesystem::createPrivateDirectory($this->directory, Filesystem::currentUserId() + 1));
    }

    #[TestWith([0o720])]
    #[TestWith([0o702])]
    public function testRejectsExistingDirectoryThatOtherUsersCanWriteTo(int $permissions): void
    {
        if (PHP_OS_FAMILY === 'Windows') {
            $this->markTestSkipped('Cannot test this behaviour on Windows');
        }

        mkdir($this->directory, 0o700);
        chmod($this->directory, $permissions);

        $this->assertFalse(Filesystem::createPrivateDirectory($this->directory, Filesystem::currentUserId()));
    }

    public function testRejectsSymbolicLinkToPrivateDirectory(): void
    {
        if (PHP_OS_FAMILY === 'Windows') {
            $this->markTestSkipped('Cannot test this behaviour on Windows');
        }

        mkdir($this->target, 0o700);
        symlink($this->target, $this->directory);

        $this->assertFalse(Filesystem::createPrivateDirectory($this->directory, Filesystem::currentUserId()));
    }

    public function testCreatesPrivateTemporaryDirectory(): void
    {
        $directory = Filesystem::createPrivateTemporaryDirectory();

        $this->assertIsString($directory);

        try {
            $this->assertDirectoryExists($directory);
            $this->assertSame(realpath(sys_get_temp_dir()), dirname($directory));
            $this->assertSame([], array_values(array_diff((array) scandir($directory), ['.', '..'])));

            if (PHP_OS_FAMILY !== 'Windows') {
                $this->assertSame(0o700, fileperms($directory) & 0o777);
            }
        } finally {
            rmdir($directory);
        }
    }

    public function testCreatesAnotherPrivateTemporaryDirectoryEachTime(): void
    {
        $first  = Filesystem::createPrivateTemporaryDirectory();
        $second = Filesystem::createPrivateTemporaryDirectory();

        $this->assertIsString($first);
        $this->assertIsString($second);

        rmdir($first);

        $this->assertDirectoryExists($second);

        rmdir($second);
    }

    public function testDeletesDirectoryWithFiles(): void
    {
        mkdir($this->directory);
        touch($this->directory . DIRECTORY_SEPARATOR . 'file');
        touch($this->directory . DIRECTORY_SEPARATOR . '.hidden-file');

        Filesystem::deleteDirectoryWithFiles($this->directory);

        $this->assertDirectoryDoesNotExist($this->directory);
    }

    public function testDoesNotDeleteDirectoryThatContainsDirectory(): void
    {
        $directory = $this->directory . DIRECTORY_SEPARATOR . 'directory';

        mkdir($this->directory);
        mkdir($directory);

        Filesystem::deleteDirectoryWithFiles($this->directory);

        $this->assertDirectoryExists($directory);

        rmdir($directory);
    }

    public function testDeletingDirectoryThatDoesNotExistIsNotAnError(): void
    {
        Filesystem::deleteDirectoryWithFiles($this->directory);

        $this->assertDirectoryDoesNotExist($this->directory);
    }

    public function testDirectoryInWhichFileCanBeCreatedIsWritable(): void
    {
        mkdir($this->directory);

        $this->assertTrue(Filesystem::isWritableDirectory($this->directory));
        $this->assertSame([], array_values(array_diff(scandir($this->directory), ['.', '..'])));
    }

    public function testDirectoryThatDoesNotExistIsNotWritable(): void
    {
        $this->assertFalse(Filesystem::isWritableDirectory($this->directory));
    }

    public function testFileIsNotWritableDirectory(): void
    {
        touch($this->directory);

        $this->assertFalse(Filesystem::isWritableDirectory($this->directory));
    }

    public function testDirectoryInWhichFileCannotBeCreatedIsNotWritable(): void
    {
        if (PHP_OS_FAMILY === 'Windows') {
            $this->markTestSkipped('The permissions of a directory do not prevent writing to it on Windows');
        }

        if (Filesystem::currentUserId() === 0) {
            $this->markTestSkipped('The superuser can write to any directory');
        }

        mkdir($this->directory, 0o555);

        $this->assertFalse(Filesystem::isWritableDirectory($this->directory));
    }

    public function testRejectsExistingFile(): void
    {
        if (PHP_OS_FAMILY === 'Windows') {
            $this->markTestSkipped('Cannot test this behaviour on Windows');
        }

        touch($this->directory);

        $this->assertFalse(Filesystem::createPrivateDirectory($this->directory, Filesystem::currentUserId()));
    }

    #[DataProvider('pathRelativeToDirectoryProvider')]
    public function testReturnsPathRelativeToDirectoryWhenPathIsInsideDirectory(string $path, string $directory, string $expected): void
    {
        $this->assertSame($expected, Filesystem::pathRelativeToDirectory($path, $directory));
    }
}
