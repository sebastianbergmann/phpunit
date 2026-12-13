<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PHPUnit\Framework\TestCase;

use PHPUnit\Event\Code\TestMethodBuilder;
use PHPUnit\Event\Emitter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Small;
use PHPUnit\Framework\ExecutionOrderDependency;
use PHPUnit\Framework\TestCase;
use PHPUnit\TestFixture\DeepClone\ClassThatCannotBeCloned;
use PHPUnit\TestFixture\DeepClone\ClassWithCloneMethodThatThrowsException;
use PHPUnit\TestFixture\DependencyResolver\ArrayProviderTest;
use PHPUnit\TestFixture\DependencyResolver\LargeProviderTest;
use PHPUnit\TestFixture\DependencyResolver\ProviderTest;
use PHPUnit\TestFixture\DependencyResolver\SmallConsumerTest;
use PHPUnit\TestFixture\TestWithDifferentNames;
use PHPUnit\TestRunner\TestResult\PassedTests;
use ReflectionProperty;
use stdClass;

#[CoversClass(DependencyResolver::class)]
#[Small]
final class DependencyResolverTest extends TestCase
{
    private ?PassedTests $originalPassedTests;
    private PassedTests $passedTests;

    /**
     * @return non-empty-array<non-empty-string, array{bool, bool}>
     */
    public static function cloneProvider(): array
    {
        return [
            'deep clone'    => [true, false],
            'shallow clone' => [false, true],
        ];
    }

    protected function setUp(): void
    {
        $property = new ReflectionProperty(PassedTests::class, 'instance');

        $this->originalPassedTests = $property->getValue();
        $this->passedTests         = new PassedTests;

        $property->setValue(null, $this->passedTests);
    }

    protected function tearDown(): void
    {
        new ReflectionProperty(PassedTests::class, 'instance')->setValue(null, $this->originalPassedTests);
    }

    public function testTestWithoutDependenciesCanBeRun(): void
    {
        $test    = new TestWithDifferentNames('testWithName');
        $emitter = $this->createMock(Emitter::class);

        $emitter
            ->expects($this->never())
            ->method($this->anything());

        $this->assertTrue((new DependencyResolver)->resolve($test, [], $emitter));
        $this->assertFalse($test->hasDependencyInput());
    }

    public function testTestThatDependsOnClassThatDoesNotExistCannotBeRun(): void
    {
        $test    = new TestWithDifferentNames('testWithName');
        $emitter = $this->createMock(Emitter::class);

        $emitter
            ->expects($this->once())
            ->method('testErrored')
            ->seal();

        $result = (new DependencyResolver)->resolve(
            $test,
            [new ExecutionOrderDependency('PHPUnit\\TestFixture\\DoesNotExist')],
            $emitter,
        );

        $this->assertFalse($result);
        $this->assertTrue($test->status()->isError());
        $this->assertSame('This test depends on "PHPUnit\TestFixture\DoesNotExist" which does not exist', $test->status()->message());
    }

    public function testTestThatDependsOnClassThatDidNotPassCannotBeRun(): void
    {
        $test    = new TestWithDifferentNames('testWithName');
        $emitter = $this->createMock(Emitter::class);

        $emitter
            ->expects($this->once())
            ->method('testSkipped')
            ->seal();

        $result = (new DependencyResolver)->resolve(
            $test,
            [new ExecutionOrderDependency(ProviderTest::class)],
            $emitter,
        );

        $this->assertFalse($result);
        $this->assertTrue($test->status()->isSkipped());
        $this->assertSame('This test depends on "PHPUnit\TestFixture\DependencyResolver\ProviderTest::class" to pass', $test->status()->message());
    }

    public function testTestThatDependsOnClassThatPassedCanBeRun(): void
    {
        $test    = new TestWithDifferentNames('testWithName');
        $emitter = $this->createMock(Emitter::class);

        $emitter
            ->expects($this->never())
            ->method($this->anything());

        $this->passedTests->testClassPassed(ProviderTest::class);

        $result = (new DependencyResolver)->resolve(
            $test,
            [new ExecutionOrderDependency(ProviderTest::class)],
            $emitter,
        );

        $this->assertTrue($result);
        $this->assertFalse($test->hasDependencyInput());
    }

    public function testTestThatDependsOnMethodThatDoesNotExistCannotBeRun(): void
    {
        $test    = new TestWithDifferentNames('testWithName');
        $emitter = $this->createMock(Emitter::class);

        $emitter
            ->expects($this->once())
            ->method('testErrored')
            ->seal();

        $result = (new DependencyResolver)->resolve(
            $test,
            [new ExecutionOrderDependency(ProviderTest::class, 'testDoesNotExist')],
            $emitter,
        );

        $this->assertFalse($result);
        $this->assertTrue($test->status()->isError());
        $this->assertSame('This test depends on "PHPUnit\TestFixture\DependencyResolver\ProviderTest::testDoesNotExist" which does not exist', $test->status()->message());
    }

    public function testTestThatDependsOnMethodThatDidNotPassCannotBeRun(): void
    {
        $test    = new TestWithDifferentNames('testWithName');
        $emitter = $this->createMock(Emitter::class);

        $emitter
            ->expects($this->once())
            ->method('testSkipped')
            ->seal();

        $result = (new DependencyResolver)->resolve(
            $test,
            [new ExecutionOrderDependency(ProviderTest::class, 'testReturnsVoid')],
            $emitter,
        );

        $this->assertFalse($result);
        $this->assertTrue($test->status()->isSkipped());
        $this->assertSame('This test depends on "PHPUnit\TestFixture\DependencyResolver\ProviderTest::testReturnsVoid" to pass', $test->status()->message());
    }

    public function testTestThatDependsOnLargerTestIsConsideredRisky(): void
    {
        $test    = new SmallConsumerTest('testOne');
        $emitter = $this->createMock(Emitter::class);

        $emitter
            ->expects($this->once())
            ->method('testConsideredRisky')
            ->with($test->valueObjectForEvents(), 'This test depends on a test that is larger than itself')
            ->seal();

        $this->markAsPassed(new LargeProviderTest('testOne'), null);

        $result = (new DependencyResolver)->resolve(
            $test,
            [new ExecutionOrderDependency(LargeProviderTest::class, 'testOne')],
            $emitter,
        );

        $this->assertTrue($result);
        $this->assertFalse($test->hasDependencyInput());
    }

    public function testTestThatDependsOnMethodWithoutReturnValueCanBeRun(): void
    {
        $test    = new TestWithDifferentNames('testWithName');
        $emitter = $this->createMock(Emitter::class);

        $emitter
            ->expects($this->never())
            ->method($this->anything());

        $this->markAsPassed(new ProviderTest('testReturnsVoid'), null);

        $result = (new DependencyResolver)->resolve(
            $test,
            [new ExecutionOrderDependency(ProviderTest::class, 'testReturnsVoid')],
            $emitter,
        );

        $this->assertTrue($result);
        $this->assertFalse($test->hasDependencyInput());
    }

    public function testReturnValueOfDependencyIsPassedToTest(): void
    {
        $test        = new TestWithDifferentNames('testWithName');
        $emitter     = $this->createMock(Emitter::class);
        $returnValue = new stdClass;

        $emitter
            ->expects($this->never())
            ->method($this->anything());

        $this->markAsPassed(new ProviderTest('testReturnsObject'), $returnValue);

        $result = (new DependencyResolver)->resolve(
            $test,
            [new ExecutionOrderDependency(ProviderTest::class, 'testReturnsObject')],
            $emitter,
        );

        $this->assertTrue($result);
        $this->assertTrue($test->hasDependencyInput());
        $this->assertSame(
            [ProviderTest::class . '::testReturnsObject' => $returnValue],
            $test->dependencyInput(),
        );
    }

    public function testReturnValueOfDependencyIsShallowClonedWhenRequested(): void
    {
        $test               = new TestWithDifferentNames('testWithName');
        $emitter            = $this->createMock(Emitter::class);
        $returnValue        = new stdClass;
        $returnValue->child = new stdClass;

        $emitter
            ->expects($this->never())
            ->method($this->anything());

        $this->markAsPassed(new ProviderTest('testReturnsObject'), $returnValue);

        $result = (new DependencyResolver)->resolve(
            $test,
            [new ExecutionOrderDependency(ProviderTest::class, 'testReturnsObject', false, true)],
            $emitter,
        );

        $this->assertTrue($result);

        $input = $test->dependencyInput()[ProviderTest::class . '::testReturnsObject'];

        $this->assertInstanceOf(stdClass::class, $input);
        $this->assertNotSame($returnValue, $input);
        $this->assertSame($returnValue->child, $input->child);
    }

    public function testReturnValueOfDependencyIsDeepClonedWhenRequested(): void
    {
        $test               = new TestWithDifferentNames('testWithName');
        $emitter            = $this->createMock(Emitter::class);
        $returnValue        = new stdClass;
        $returnValue->child = new stdClass;

        $emitter
            ->expects($this->never())
            ->method($this->anything());

        $this->markAsPassed(new ProviderTest('testReturnsObject'), $returnValue);

        $result = (new DependencyResolver)->resolve(
            $test,
            [new ExecutionOrderDependency(ProviderTest::class, 'testReturnsObject', true)],
            $emitter,
        );

        $this->assertTrue($result);

        $input = $test->dependencyInput()[ProviderTest::class . '::testReturnsObject'];

        $this->assertInstanceOf(stdClass::class, $input);
        $this->assertNotSame($returnValue, $input);
        $this->assertNotSame($returnValue->child, $input->child);
        $this->assertEquals($returnValue, $input);
    }

    public function testReturnValueOfDependencyThatIsNotObjectIsNotShallowCloned(): void
    {
        $test        = new TestWithDifferentNames('testWithName');
        $emitter     = $this->createMock(Emitter::class);
        $returnValue = ['key' => 'value'];

        $emitter
            ->expects($this->never())
            ->method($this->anything());

        $this->markAsPassed(new ArrayProviderTest('testReturnsArray'), $returnValue);

        $result = (new DependencyResolver)->resolve(
            $test,
            [new ExecutionOrderDependency(ArrayProviderTest::class, 'testReturnsArray', false, true)],
            $emitter,
        );

        $this->assertTrue($result);
        $this->assertSame(
            [ArrayProviderTest::class . '::testReturnsArray' => $returnValue],
            $test->dependencyInput(),
        );
    }

    #[DataProvider('cloneProvider')]
    public function testTestThatDependsOnMethodThatReturnedObjectThatIsNotCloneableCannotBeRun(bool $deepClone, bool $shallowClone): void
    {
        $test    = new TestWithDifferentNames('testWithName');
        $emitter = $this->createMock(Emitter::class);

        $emitter
            ->expects($this->once())
            ->method('testErrored')
            ->seal();

        $this->markAsPassed(new ProviderTest('testReturnsObject'), new ClassThatCannotBeCloned);

        $result = (new DependencyResolver)->resolve(
            $test,
            [new ExecutionOrderDependency(ProviderTest::class, 'testReturnsObject', $deepClone, $shallowClone)],
            $emitter,
        );

        $this->assertFalse($result);
        $this->assertFalse($test->hasDependencyInput());
        $this->assertTrue($test->status()->isError());
        $this->assertSame('This test depends on "PHPUnit\TestFixture\DependencyResolver\ProviderTest::testReturnsObject" but the value returned by that test could not be cloned: Object of class PHPUnit\TestFixture\DeepClone\ClassThatCannotBeCloned is not cloneable', $test->status()->message());
    }

    #[DataProvider('cloneProvider')]
    public function testTestThatDependsOnMethodThatReturnedObjectWithCloneMethodThatThrowsExceptionCannotBeRun(bool $deepClone, bool $shallowClone): void
    {
        $test    = new TestWithDifferentNames('testWithName');
        $emitter = $this->createMock(Emitter::class);

        $emitter
            ->expects($this->once())
            ->method('testErrored')
            ->seal();

        $this->markAsPassed(new ProviderTest('testReturnsObject'), new ClassWithCloneMethodThatThrowsException);

        $result = (new DependencyResolver)->resolve(
            $test,
            [new ExecutionOrderDependency(ProviderTest::class, 'testReturnsObject', $deepClone, $shallowClone)],
            $emitter,
        );

        $this->assertFalse($result);
        $this->assertFalse($test->hasDependencyInput());
        $this->assertTrue($test->status()->isError());
        $this->assertSame('This test depends on "PHPUnit\TestFixture\DependencyResolver\ProviderTest::testReturnsObject" but the value returned by that test could not be cloned: message from __clone()', $test->status()->message());
    }

    private function markAsPassed(TestCase $test, mixed $returnValue): void
    {
        $this->passedTests->testMethodPassed(
            TestMethodBuilder::fromTestCase($test),
            $returnValue,
        );
    }
}
