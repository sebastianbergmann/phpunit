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

use Exception;
use PHPUnit\Event\Code\TestMethod;
use PHPUnit\Event\Emitter;
use PHPUnit\Framework\AssertionFailedError;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Small;
use PHPUnit\Framework\MarkedIncompleteOrSkippedInAfterHookMethodException;
use PHPUnit\Framework\SkippedWithMessageException;
use PHPUnit\Framework\TestCase;
use PHPUnit\Runner\HookMethod;
use PHPUnit\Runner\HookMethodCollection;
use PHPUnit\TestFixture\HookFixture;
use PHPUnit\TestFixture\HookInvocationRecordingFixture;
use PHPUnit\TestFixture\StaticHookFixture;

#[CoversClass(HookMethodInvoker::class)]
#[Small]
final class HookMethodInvokerTest extends TestCase
{
    public function testHookMethodsDeclaredOnBaseTestCaseAreFiltered(): void
    {
        $emitter = $this->createMock(Emitter::class);

        $emitter
            ->expects($this->never())
            ->method($this->anything());

        HookMethodInvoker::invokeBeforeTest(
            new HookFixture('testOne'),
            $this->hookMethods(HookMethodCollection::defaultBefore()),
            $emitter,
        );
    }

    public function testEmitsCalledAndFinishedForSuccessfulHook(): void
    {
        $emitter = $this->createMock(Emitter::class);

        $emitter
            ->expects($this->once())
            ->method('beforeTestMethodCalled')
            ->with($this->isInstanceOf(TestMethod::class), 'successfulHook');

        $emitter
            ->expects($this->once())
            ->method('beforeTestMethodFinished')
            ->with($this->isInstanceOf(TestMethod::class), 'successfulHook')
            ->seal();

        HookMethodInvoker::invokeBeforeTest(
            new HookFixture('testOne'),
            $this->hookMethods(
                HookMethodCollection::defaultBefore()->add(new HookMethod('successfulHook', 100)),
            ),
            $emitter,
        );
    }

    public function testEmitsCalledBeforeHookIsInvoked(): void
    {
        $test                               = new HookInvocationRecordingFixture('testOne');
        $hookWasInvokedWhenCalledWasEmitted = null;

        $emitter = $this->createMock(Emitter::class);

        $emitter
            ->expects($this->once())
            ->method('beforeTestMethodCalled')
            ->willReturnCallback(
                static function () use ($test, &$hookWasInvokedWhenCalledWasEmitted): void
                {
                    $hookWasInvokedWhenCalledWasEmitted = $test->hookWasInvoked;
                },
            );

        $emitter
            ->expects($this->once())
            ->method('beforeTestMethodFinished')
            ->seal();

        HookMethodInvoker::invokeBeforeTest(
            $test,
            $this->hookMethods(
                HookMethodCollection::defaultBefore()->add(new HookMethod('recordingHook', 100)),
            ),
            $emitter,
        );

        $this->assertFalse($hookWasInvokedWhenCalledWasEmitted);
        $this->assertTrue($test->hookWasInvoked);
    }

    public function testEmitsCalledErroredAndFinishedAndRethrowsForUnexpectedException(): void
    {
        $emitter = $this->createMock(Emitter::class);

        $emitter
            ->expects($this->once())
            ->method('beforeTestMethodCalled');

        $emitter
            ->expects($this->once())
            ->method('beforeTestMethodErrored')
            ->with(
                $this->isInstanceOf(TestMethod::class),
                'throwingHook',
                $this->isInstanceOf(Exception::class),
            );

        $emitter
            ->expects($this->once())
            ->method('beforeTestMethodFinished')
            ->seal();

        $this->expectException(Exception::class);
        $this->expectExceptionMessageIs('hook errored');

        HookMethodInvoker::invokeBeforeTest(
            new HookFixture('testOne'),
            $this->hookMethods(
                HookMethodCollection::defaultBefore()->add(new HookMethod('throwingHook', 100)),
            ),
            $emitter,
        );
    }

    public function testEmitsCalledFailedAndFinishedAndRethrowsForAssertionFailedError(): void
    {
        $emitter = $this->createMock(Emitter::class);

        $emitter
            ->expects($this->once())
            ->method('beforeTestMethodCalled');

        $emitter
            ->expects($this->once())
            ->method('beforeTestMethodFailed');

        $emitter
            ->expects($this->once())
            ->method('beforeTestMethodFinished')
            ->seal();

        $this->expectException(AssertionFailedError::class);
        $this->expectExceptionMessageIs('hook failed');

        HookMethodInvoker::invokeBeforeTest(
            new HookFixture('testOne'),
            $this->hookMethods(
                HookMethodCollection::defaultBefore()->add(new HookMethod('failingHook', 100)),
            ),
            $emitter,
        );
    }

    public function testEmitsCalledAndFinishedAndRethrowsForSkippedTestWithoutErroredEvent(): void
    {
        $emitter = $this->createMock(Emitter::class);

        $emitter
            ->expects($this->once())
            ->method('beforeTestMethodCalled');

        $emitter
            ->expects($this->once())
            ->method('beforeTestMethodFinished')
            ->seal();

        $this->expectException(SkippedWithMessageException::class);
        $this->expectExceptionMessageIs('hook skipped');

        HookMethodInvoker::invokeBeforeTest(
            new HookFixture('testOne'),
            $this->hookMethods(
                HookMethodCollection::defaultBefore()->add(new HookMethod('skippingHook', 100)),
            ),
            $emitter,
        );
    }

    public function testEmitsCalledErroredAndFinishedAndThrowsWhenAfterTestMethodSkipsTest(): void
    {
        $emitter = $this->createMock(Emitter::class);

        $emitter
            ->expects($this->once())
            ->method('afterTestMethodCalled');

        $emitter
            ->expects($this->once())
            ->method('afterTestMethodErrored');

        $emitter
            ->expects($this->once())
            ->method('afterTestMethodFinished')
            ->seal();

        $this->expectException(MarkedIncompleteOrSkippedInAfterHookMethodException::class);
        $this->expectExceptionMessageIs('markTestSkipped() must not be called in after-test method PHPUnit\TestFixture\HookFixture::skippingHook()');

        HookMethodInvoker::invokeAfterTest(
            new HookFixture('testOne'),
            $this->hookMethods(
                HookMethodCollection::defaultBefore(),
                HookMethodCollection::defaultAfter()->add(new HookMethod('skippingHook', 100)),
            ),
            $emitter,
        );
    }

    public function testEmitsCalledErroredAndFinishedAndThrowsWhenAfterTestMethodMarksTestAsIncomplete(): void
    {
        $emitter = $this->createMock(Emitter::class);

        $emitter
            ->expects($this->once())
            ->method('afterTestMethodCalled');

        $emitter
            ->expects($this->once())
            ->method('afterTestMethodErrored');

        $emitter
            ->expects($this->once())
            ->method('afterTestMethodFinished')
            ->seal();

        $this->expectException(MarkedIncompleteOrSkippedInAfterHookMethodException::class);
        $this->expectExceptionMessageIs('markTestIncomplete() must not be called in after-test method PHPUnit\TestFixture\HookFixture::markingIncompleteHook()');

        HookMethodInvoker::invokeAfterTest(
            new HookFixture('testOne'),
            $this->hookMethods(
                HookMethodCollection::defaultBefore(),
                HookMethodCollection::defaultAfter()->add(new HookMethod('markingIncompleteHook', 100)),
            ),
            $emitter,
        );
    }

    public function testStopsInvokingFurtherHooksAfterUnexpectedException(): void
    {
        $emitter = $this->createMock(Emitter::class);

        $emitter
            ->expects($this->once())
            ->method('beforeTestMethodCalled');

        $emitter
            ->expects($this->once())
            ->method('beforeTestMethodErrored');

        $emitter
            ->expects($this->once())
            ->method('beforeTestMethodFinished')
            ->seal();

        $this->expectException(Exception::class);

        HookMethodInvoker::invokeBeforeTest(
            new HookFixture('testOne'),
            $this->hookMethods(
                HookMethodCollection::defaultBefore()
                    ->add(new HookMethod('throwingHook', 100))
                    ->add(new HookMethod('secondSuccessfulHook', 50)),
            ),
            $emitter,
        );
    }

    public function testStopsInvokingFurtherHooksAfterSkippedTest(): void
    {
        $emitter = $this->createMock(Emitter::class);

        $emitter
            ->expects($this->once())
            ->method('beforeTestMethodCalled');

        $emitter
            ->expects($this->once())
            ->method('beforeTestMethodFinished')
            ->seal();

        $this->expectException(SkippedWithMessageException::class);

        HookMethodInvoker::invokeBeforeTest(
            new HookFixture('testOne'),
            $this->hookMethods(
                HookMethodCollection::defaultBefore()
                    ->add(new HookMethod('skippingHook', 100))
                    ->add(new HookMethod('secondSuccessfulHook', 50)),
            ),
            $emitter,
        );
    }

    public function testInvokesStaticHookMethodStatically(): void
    {
        $emitter = $this->createMock(Emitter::class);

        $emitter
            ->expects($this->once())
            ->method('beforeTestMethodCalled');

        $emitter
            ->expects($this->once())
            ->method('beforeTestMethodErrored');

        $emitter
            ->expects($this->once())
            ->method('beforeTestMethodFinished')
            ->seal();

        $this->expectException(Exception::class);
        $this->expectExceptionMessageIs('the static hook was invoked');

        HookMethodInvoker::invokeBeforeTest(
            new StaticHookFixture('testOne'),
            $this->hookMethods(
                HookMethodCollection::defaultBefore()->add(new HookMethod('staticHook', 100)),
            ),
            $emitter,
        );
    }

    /**
     * @return array{beforeClass: HookMethodCollection, before: HookMethodCollection, preCondition: HookMethodCollection, postCondition: HookMethodCollection, after: HookMethodCollection, afterClass: HookMethodCollection}
     */
    private function hookMethods(HookMethodCollection $before, ?HookMethodCollection $after = null): array
    {
        if ($after === null) {
            $after = HookMethodCollection::defaultAfter();
        }

        return [
            'beforeClass'   => HookMethodCollection::defaultBeforeClass(),
            'before'        => $before,
            'preCondition'  => HookMethodCollection::defaultPreCondition(),
            'postCondition' => HookMethodCollection::defaultPostCondition(),
            'after'         => $after,
            'afterClass'    => HookMethodCollection::defaultAfterClass(),
        ];
    }
}
