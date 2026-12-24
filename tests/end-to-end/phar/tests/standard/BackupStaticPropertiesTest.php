<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PHPUnit\TestFixture\Phar;

use function realpath;
use function spl_autoload_functions;
use Composer\Autoload\ClassLoader;
use PHPUnit\Framework\Attributes\BackupStaticProperties;
use PHPUnit\Framework\TestCase;

#[BackupStaticProperties(true)]
final class BackupStaticPropertiesTest extends TestCase
{
    private const string VENDOR_DIRECTORY = __DIR__ . '/../../../../../build/scripts/phar-set-timestamps/vendor';

    public static function setUpBeforeClass(): void
    {
        require_once self::VENDOR_DIRECTORY . '/autoload.php';
    }

    public function testClassLoaderOfComposerIsRegistered(): void
    {
        $this->assertClassLoaderOfComposerIsRegistered();
    }

    public function testClassLoaderOfComposerIsNotReplacedWithCopyAfterTest(): void
    {
        $this->assertClassLoaderOfComposerIsRegistered();
    }

    private function assertClassLoaderOfComposerIsRegistered(): void
    {
        $this->assertContains(
            [require self::VENDOR_DIRECTORY . '/autoload.php', 'loadClass'],
            spl_autoload_functions(),
        );

        $this->assertContains(
            [ClassLoader::getRegisteredLoaders()[realpath(self::VENDOR_DIRECTORY)], 'loadClass'],
            spl_autoload_functions(),
        );
    }
}
