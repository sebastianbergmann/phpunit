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

require_once __DIR__ . '/../src/ObjectWhoseCopyCannotBeSerialized.php';

final class ObjectWhoseCopyCannotBeSerializedTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        ObjectWhoseCopyCannotBeSerialized::$instance = new ObjectWhoseCopyCannotBeSerialized;
    }

    public function testModifiesStaticProperty(): void
    {
        ObjectWhoseCopyCannotBeSerialized::$value = 'modified';

        $this->assertSame('modified', ObjectWhoseCopyCannotBeSerialized::$value);
    }

    public function testStaticPropertyWasRestored(): void
    {
        $this->assertSame('original', ObjectWhoseCopyCannotBeSerialized::$value);
    }
}
