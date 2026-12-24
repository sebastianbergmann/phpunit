<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PHPUnit\TestFixture\Event;

use const E_USER_DEPRECATED;
use const E_USER_WARNING;
use function spl_autoload_functions;
use function spl_autoload_register;
use function spl_autoload_unregister;
use function trigger_error;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

final class IssueTriggeredWhileCodeCannotBeAutoloadedTest extends TestCase
{
    #[RunInSeparateProcess]
    public function testOne(): void
    {
        $this->assertTrue(true);

        // the code that handles an issue is loaded when the first one is triggered
        trigger_error('deprecation', E_USER_DEPRECATED);

        $autoloaders = spl_autoload_functions();

        foreach ($autoloaders as $autoloader) {
            spl_autoload_unregister($autoloader);
        }

        trigger_error('warning', E_USER_WARNING);

        foreach ($autoloaders as $autoloader) {
            spl_autoload_register($autoloader);
        }
    }
}
