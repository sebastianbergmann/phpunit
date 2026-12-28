<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PHPUnit\Runner\Filter;

use function assert;
use function iterator_to_array;
use Iterator;
use PHPUnit\Event\Emitter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Small;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\TestSuite;
use PHPUnit\Framework\TestSuiteIterator;
use PHPUnit\TestFixture\BankAccountTest;
use PHPUnit\TestFixture\TestThatIsNeitherTestCaseNorPhptTestCase;
use RecursiveArrayIterator;

#[CoversClass(TestIdFilterIterator::class)]
#[CoversClass(TestSuiteIterator::class)]
#[Small]
#[Group('test-runner')]
#[Group('test-runner/filter')]
final class TestIdFilterIteratorTest extends TestCase
{
    /**
     * @return non-empty-array<non-empty-string, array{0: non-empty-string}>
     */
    public static function idWithControlCharacterProvider(): array
    {
        return [
            'as it is'                            => ["PHPUnit\TestFixture\BankAccountTest::testBalanceIsInitiallyZero#control \x1b character"],
            'as it is printed by --list-test-ids' => ['PHPUnit\TestFixture\BankAccountTest::testBalanceIsInitiallyZero#control \u{001B} character'],
        ];
    }

    public function testAcceptsTestsBasedOnTheirId(): void
    {
        $id = 'PHPUnit\TestFixture\BankAccountTest::testBalanceCannotBecomeNegative';

        foreach ($this->testSuiteIterator([$id]) as $test) {
            assert($test instanceof TestCase);

            $this->assertSame($id, $test->valueObjectForEvents()->id());
        }
    }

    #[DataProvider('idWithControlCharacterProvider')]
    public function testAcceptsTestWithControlCharacterInNameOfDataSet(string $id): void
    {
        $test = new BankAccountTest('testBalanceIsInitiallyZero');
        $test->setData("control \x1b character", [1]);

        $anotherTest = new BankAccountTest('testBalanceIsInitiallyZero');
        $anotherTest->setData("control \x07 character", [1]);

        $iterator = new TestIdFilterIterator(new RecursiveArrayIterator([$test, $anotherTest]), [$id]);

        $this->assertSame([$test], iterator_to_array($iterator, false));
    }

    public function testRejectsTestThatIsNeitherTestCaseNorPhptTestCase(): void
    {
        $iterator = new TestIdFilterIterator(
            new RecursiveArrayIterator([new TestThatIsNeitherTestCaseNorPhptTestCase]),
            ['PHPUnit\TestFixture\BankAccountTest::testBalanceIsInitiallyZero'],
        );

        $this->assertSame([], iterator_to_array($iterator));
    }

    /**
     * @param list<non-empty-string> $testIds
     */
    private function testSuiteIterator(array $testIds): Iterator
    {
        $factory = new Factory;

        $factory->addTestIdFilter($testIds);

        $testSuite = $this->testSuite();

        $testSuite->injectFilter($factory);

        return $testSuite->getIterator();
    }

    private function testSuite(): TestSuite
    {
        $suite = TestSuite::empty('test suite name', $this->createStub(Emitter::class));

        $suite->addTest(new BankAccountTest('testBalanceIsInitiallyZero'));
        $suite->addTest(new BankAccountTest('testBalanceCannotBecomeNegative'));
        $suite->addTest(new BankAccountTest('testBalanceCannotBecomeNegative2'));

        return $suite;
    }
}
