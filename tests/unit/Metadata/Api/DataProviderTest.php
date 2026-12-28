<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PHPUnit\Metadata\Api;

use PHPUnit\Event\Code\TestMethod;
use PHPUnit\Event\Emitter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Small;
use PHPUnit\Framework\InvalidDataProviderException;
use PHPUnit\Framework\TestCase;
use PHPUnit\TestFixture\DataProviderAndTestWithMixedTest;
use PHPUnit\TestFixture\DuplicateKeyDataProvidersTest;
use PHPUnit\TestFixture\DuplicateKeyDataProviderTest;
use PHPUnit\TestFixture\EmptyStringKeyDataProviderClosureTest;
use PHPUnit\TestFixture\EmptyStringKeyDataProviderTest;
use PHPUnit\TestFixture\MultipleDataProviderTest;
use PHPUnit\TestFixture\TestWithAttributeDataProviderTest;
use PHPUnit\TestFixture\VariousIterableDataProviderTest;

#[CoversClass(DataProvider::class)]
#[Small]
#[Group('metadata')]
#[Group('metadata/api')]
final class DataProviderTest extends TestCase
{
    /**
     * Check if all data providers are being merged.
     */
    public function testMultipleDataProviders(): void
    {
        $dataSets = $this->getRawDataFromProvidedData(
            new DataProvider($this->createStub(Emitter::class))->providedData(MultipleDataProviderTest::class, 'testOne'),
        );

        $this->assertCount(9, $dataSets);

        $aCount = 0;
        $bCount = 0;
        $cCount = 0;

        for ($i = 0; $i < 9; $i++) {
            if ($dataSets[$i][0] !== null) {
                $aCount++;
            }

            if ($dataSets[$i][1] !== null) {
                $bCount++;
            }

            if ($dataSets[$i][2] !== null) {
                $cCount++;
            }
        }

        $this->assertEquals(3, $aCount);
        $this->assertEquals(3, $bCount);
        $this->assertEquals(3, $cCount);
    }

    public function testMultipleYieldIteratorDataProviders(): void
    {
        $dataSets = $this->getRawDataFromProvidedData(
            new DataProvider($this->createStub(Emitter::class))->providedData(MultipleDataProviderTest::class, 'testTwo'),
        );

        $this->assertCount(9, $dataSets);

        $aCount = 0;
        $bCount = 0;
        $cCount = 0;

        for ($i = 0; $i < 9; $i++) {
            if ($dataSets[$i][0] !== null) {
                $aCount++;
            }

            if ($dataSets[$i][1] !== null) {
                $bCount++;
            }

            if ($dataSets[$i][2] !== null) {
                $cCount++;
            }
        }

        $this->assertEquals(3, $aCount);
        $this->assertEquals(3, $bCount);
        $this->assertEquals(3, $cCount);
    }

    public function testWithVariousIterableDataProvidersFromParent(): void
    {
        $dataSets = $this->getRawDataFromProvidedData(
            new DataProvider($this->createStub(Emitter::class))->providedData(VariousIterableDataProviderTest::class, 'testFromParent'),
        );

        $this->assertEquals([
            ['J'],
            ['K'],
            ['L'],
            ['M'],
            ['N'],
            ['O'],
            ['P'],
            ['Q'],
            ['R'],
        ], $dataSets);
    }

    public function testWithVariousIterableDataProvidersInParent(): void
    {
        $dataSets = $this->getRawDataFromProvidedData(
            new DataProvider($this->createStub(Emitter::class))->providedData(VariousIterableDataProviderTest::class, 'testInParent'),
        );

        $this->assertEquals([
            ['J'],
            ['K'],
            ['L'],
            ['M'],
            ['N'],
            ['O'],
            ['P'],
            ['Q'],
            ['R'],
        ], $dataSets);
    }

    public function testWithVariousIterableAbstractDataProviders(): void
    {
        $dataSets = $this->getRawDataFromProvidedData(
            new DataProvider($this->createStub(Emitter::class))->providedData(VariousIterableDataProviderTest::class, 'testAbstract'),
        );

        $this->assertEquals([
            ['S'],
            ['T'],
            ['U'],
            ['V'],
            ['W'],
            ['X'],
            ['Y'],
            ['Z'],
            ['P'],
        ], $dataSets);
    }

    public function testWithVariousIterableStaticDataProviders(): void
    {
        $dataSets = $this->getRawDataFromProvidedData(
            new DataProvider($this->createStub(Emitter::class))->providedData(VariousIterableDataProviderTest::class, 'testStatic'),
        );

        $this->assertEquals([
            ['A'],
            ['B'],
            ['C'],
            ['D'],
            ['E'],
            ['F'],
            ['G'],
            ['H'],
            ['I'],
        ], $dataSets);
    }

    public function testWithVariousIterableNonStaticDataProviders(): void
    {
        $dataSets = $this->getRawDataFromProvidedData(
            new DataProvider($this->createStub(Emitter::class))->providedData(VariousIterableDataProviderTest::class, 'testNonStatic'),
        );

        $this->assertEquals([
            ['S'],
            ['T'],
            ['U'],
            ['V'],
            ['W'],
            ['X'],
            ['Y'],
            ['Z'],
            ['P'],
        ], $dataSets);
    }

    public function testWithDuplicateKeyDataProvider(): void
    {
        $this->expectException(InvalidDataProviderException::class);
        $this->expectExceptionMessageIs('The key "foo" has already been defined by provider PHPUnit\TestFixture\DuplicateKeyDataProviderTest::dataProvider');

        /* @noinspection UnusedFunctionResultInspection */
        new DataProvider($this->createStub(Emitter::class))->providedData(DuplicateKeyDataProviderTest::class, 'test');
    }

    public function testWithEmptyStringKeyDataProvider(): void
    {
        $this->expectException(InvalidDataProviderException::class);
        $this->expectExceptionMessageIs('The key must not be an empty string');

        /* @noinspection UnusedFunctionResultInspection */
        new DataProvider($this->createStub(Emitter::class))->providedData(EmptyStringKeyDataProviderTest::class, 'test');
    }

    public function testWithEmptyStringKeyDataProviderClosure(): void
    {
        $this->expectException(InvalidDataProviderException::class);
        $this->expectExceptionMessageIs('The key must not be an empty string');

        /* @noinspection UnusedFunctionResultInspection */
        new DataProvider($this->createStub(Emitter::class))->providedData(EmptyStringKeyDataProviderClosureTest::class, 'test');
    }

    public function testTestWithAttribute(): void
    {
        $dataSets = $this->getRawDataFromProvidedData(
            new DataProvider($this->createStub(Emitter::class))->providedData(TestWithAttributeDataProviderTest::class, 'testWithAttribute'),
        );

        $this->assertSame([
            'foo' => ['a', 'b'],
            'bar' => ['c', 'd'],
            0     => ['e', 'f'],
            1     => ['g', 'h'],
        ], $dataSets);
    }

    public function testTestWithAttributeWithDuplicateKey(): void
    {
        $this->expectException(InvalidDataProviderException::class);
        $this->expectExceptionMessageIs('The key "foo" has already been defined by TestWith#0 attribute');

        /* @noinspection UnusedFunctionResultInspection */
        new DataProvider($this->createStub(Emitter::class))->providedData(TestWithAttributeDataProviderTest::class, 'testWithDuplicateName');
    }

    public function testWithDuplicateKeyDataProviders(): void
    {
        $this->expectException(InvalidDataProviderException::class);
        $this->expectExceptionMessageIs('The key "bar" has already been defined by provider PHPUnit\TestFixture\DuplicateKeyDataProvidersTest::dataProvider1');

        /* @noinspection UnusedFunctionResultInspection */
        new DataProvider($this->createStub(Emitter::class))->providedData(DuplicateKeyDataProvidersTest::class, 'test');
    }

    public function testWarnsWhenDataProviderAndTestWithAttributesAreMixed(): void
    {
        $emitter = $this->createMock(Emitter::class);

        $emitter
            ->expects($this->once())
            ->method('dataProviderMethodCalled');

        $emitter
            ->expects($this->once())
            ->method('dataProviderMethodFinished');

        $emitter
            ->expects($this->once())
            ->method('testTriggeredPhpunitWarning')
            ->with(
                $this->isInstanceOf(TestMethod::class),
                'Mixing #[DataProvider*] and #[TestWith*] attributes is not supported, only the data provided by #[DataProvider*] will be used',
            )
            ->seal();

        $data = new DataProvider($emitter)->providedData(DataProviderAndTestWithMixedTest::class, 'testOne');

        $this->assertCount(1, $data);
        $this->assertSame([1], $data[0]->value());
    }

    /**
     * @param array<ProvidedData> $providedData
     *
     * @return array<mixed>
     */
    private function getRawDataFromProvidedData(array $providedData): array
    {
        $raw = [];

        foreach ($providedData as $key => $data) {
            $raw[$key] = $data->value();
        }

        return $raw;
    }
}
