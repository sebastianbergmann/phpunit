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

require_once __DIR__ . '/../src/Registry.php';

final class ObjectTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        Registry::$instance  = new Registry;
        $GLOBALS['registry'] = new Registry;
    }

    public function testDoesNotModifyObject(): void
    {
        $this->assertNull(Registry::$instance->value);
        $this->assertNull($GLOBALS['registry']->value);
    }

    public function testModifiesObjectInStaticProperty(): void
    {
        Registry::$instance->value = false;

        $this->assertFalse(Registry::$instance->value);
    }

    public function testModifiesObjectInGlobalVariable(): void
    {
        $GLOBALS['registry']->value = false;

        $this->assertFalse($GLOBALS['registry']->value);
    }
}
