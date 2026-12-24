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

final class ClassLoadedByTestTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once __DIR__ . '/../src/ParentClass.php';

        ParentClass::$value = 'modified before the first test';
    }

    public function testLoadsClass(): void
    {
        require_once __DIR__ . '/../src/UnmodifiedClass.php';

        $this->assertSame('default', UnmodifiedClass::$value);
    }

    public function testLoadsChildOfModifiedClass(): void
    {
        require_once __DIR__ . '/../src/ChildClass.php';

        $this->assertSame('modified before the first test', ChildClass::$value);
    }

    public function testLoadsAndModifiesClass(): void
    {
        require_once __DIR__ . '/../src/ModifiedClass.php';

        ModifiedClass::$modified       = 'modified';
        ModifiedClass::$withoutDefault = 'initialized';

        $this->assertSame('default', ModifiedClass::$unmodified);
    }
}
