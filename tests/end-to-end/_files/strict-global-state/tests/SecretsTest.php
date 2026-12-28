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

use PHPUnit\Framework\TestCase;

final class SecretsTest extends TestCase
{
    public function testModifiesEnvironment(): void
    {
        $_ENV['CHANGED']    = 'new-value';
        $_SERVER['CHANGED'] = 'new-value';
        $_SERVER['ADDED']   = 'new-value';

        unset($_SERVER['REMOVED']);

        $this->assertSame('new-value', $_ENV['CHANGED']);
    }

    public function testModifiesElementOfGlobalVariable(): void
    {
        $GLOBALS['configuration']['changed'] = 'after';

        $this->assertSame('after', $GLOBALS['configuration']['changed']);
    }

    public function testModifiesOtherSuperGlobalVariable(): void
    {
        $_GET['changed'] = 'after';

        $this->assertSame('after', $_GET['changed']);
    }
}
