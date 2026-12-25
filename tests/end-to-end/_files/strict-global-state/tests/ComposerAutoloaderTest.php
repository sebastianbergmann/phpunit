<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace TestFixture\StrictGlobalState;

use const PHPUNIT_COMPOSER_INSTALL;
use function class_exists;
use function spl_autoload_functions;
use Composer\Autoload\ClassLoader;
use PHPUnit\Framework\TestCase;

final class ComposerAutoloaderTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        $classLoader = new ClassLoader(__DIR__);

        $classLoader->register();
    }

    public function testClassLoaderRemembersClassThatDoesNotExist(): void
    {
        $this->assertFalse(class_exists('TestFixture\StrictGlobalState\DoesNotExist'));
    }

    public function testRegisteredClassLoaderIsNotReplacedWithCopy(): void
    {
        $this->assertContains(
            [ClassLoader::getRegisteredLoaders()[__DIR__], 'loadClass'],
            spl_autoload_functions(),
        );
    }

    public function testClassLoaderReturnedByAutoloadFileIsNotReplacedWithCopy(): void
    {
        $this->assertContains(
            [require PHPUNIT_COMPOSER_INSTALL, 'loadClass'],
            spl_autoload_functions(),
        );
    }
}
