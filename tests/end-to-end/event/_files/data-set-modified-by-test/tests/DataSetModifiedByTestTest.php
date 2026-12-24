<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PHPUnit\TestFixture\Event\DataSetModifiedByTest;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use stdClass;

final class DataSetModifiedByTestTest extends TestCase
{
    public static function provider(): iterable
    {
        yield [new stdClass];
    }

    #[DataProvider('provider')]
    public function testModifiesObjectInDataSet(stdClass $object): void
    {
        $object->property = 'value';

        $this->assertSame('value', $object->property);
    }
}
