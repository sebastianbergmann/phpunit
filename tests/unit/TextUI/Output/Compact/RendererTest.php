<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PHPUnit\TextUI\Output\Compact;

use const PHP_EOL;
use PHPUnit\Event\Code\Phpt;
use PHPUnit\Event\Code\TestDoxBuilder;
use PHPUnit\Event\Code\TestMethod;
use PHPUnit\Event\Code\Throwable;
use PHPUnit\Event\TestData\DataFromDataProvider;
use PHPUnit\Event\TestData\TestDataCollection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Small;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use PHPUnit\Metadata\MetadataCollection;
use PHPUnit\TextUI\Output\DetailsLimit;
use PHPUnit\TextUI\Output\Printer;
use PHPUnit\Util\Filesystem;

#[CoversClass(Renderer::class)]
#[UsesClass(DetailsLimit::class)]
#[UsesClass(Filesystem::class)]
#[Small]
#[Group('textui')]
final class RendererTest extends TestCase
{
    public function testRendersNameOfTestMethodThatDoesNotUseDataProvider(): void
    {
        $this->assertSame(
            'FooTest::testBar',
            new Renderer($this->printer())->nameOfTest($this->testMethod(false)),
        );
    }

    public function testRendersNameOfTestMethodThatUsesDataProvider(): void
    {
        $this->assertSame(
            'FooTest::testBar#2',
            new Renderer($this->printer())->nameOfTest($this->testMethod(true)),
        );
    }

    public function testRendersNameOfTestThatIsNotATestMethod(): void
    {
        $this->assertSame(
            'FooTest.phpt',
            new Renderer($this->printer())->nameOfTest(new Phpt('FooTest.phpt')),
        );
    }

    public function testRendersThrowableWithoutPreviousThrowable(): void
    {
        $printer = $this->printer();

        new Renderer($printer)->printThrowable(
            new Throwable(
                'RuntimeException',
                'outer',
                'RuntimeException: outer',
                'FooTest.php:1',
                null,
                false,
            ),
        );

        /* @noinspection PhpPossiblePolymorphicInvocationInspection */
        $this->assertSame(
            '  RuntimeException: outer' . PHP_EOL . PHP_EOL . '  FooTest.php:1' . PHP_EOL,
            $printer->buffer(),
        );
    }

    public function testRendersThrowableWithPreviousThrowable(): void
    {
        $printer = $this->printer();

        new Renderer($printer)->printThrowable(
            new Throwable(
                'RuntimeException',
                'outer',
                'RuntimeException: outer',
                'FooTest.php:1',
                new Throwable(
                    'LogicException',
                    'inner',
                    'LogicException: inner',
                    'FooTest.php:2',
                    null,
                    false,
                ),
                false,
            ),
        );

        /* @noinspection PhpPossiblePolymorphicInvocationInspection */
        $this->assertSame(
            '  RuntimeException: outer' . PHP_EOL .
            PHP_EOL . '  FooTest.php:1' . PHP_EOL .
            '  Caused by' . PHP_EOL .
            '  LogicException: inner' . PHP_EOL .
            PHP_EOL . '  FooTest.php:2' . PHP_EOL,
            $printer->buffer(),
        );
    }

    public function testDoesNotRenderEmptyStackTrace(): void
    {
        $printer = $this->printer();

        new Renderer($printer)->printStackTrace('   ');

        /* @noinspection PhpPossiblePolymorphicInvocationInspection */
        $this->assertSame('', $printer->buffer());
    }

    public function testRendersHeaderOnASingleLine(): void
    {
        $printer = $this->printer();

        new Renderer($printer)->printHeader('FAILURE', "FooTest::testBar\n--- FAILURE: Forged::testForged\r\nforged\rbody");

        /* @noinspection PhpPossiblePolymorphicInvocationInspection */
        $this->assertSame(
            PHP_EOL . '--- FAILURE: FooTest::testBar\u{000A}--- FAILURE: Forged::testForged\u{000D}\u{000A}forged\u{000D}body' . PHP_EOL,
            $printer->buffer(),
        );
    }

    public function testMakesControlCharactersInHeaderVisible(): void
    {
        $printer = $this->printer();

        new Renderer($printer)->printHeader('ERROR', "FooTest::testBar\x1B[2K");

        /* @noinspection PhpPossiblePolymorphicInvocationInspection */
        $this->assertSame(
            PHP_EOL . '--- ERROR: FooTest::testBar\u{001B}[2K' . PHP_EOL,
            $printer->buffer(),
        );
    }

    public function testMakesControlCharactersInBodyVisibleButKeepsLineFeeds(): void
    {
        $printer = $this->printer();

        new Renderer($printer)->printBody("first line\x1B[2J\nsecond line");

        /* @noinspection PhpPossiblePolymorphicInvocationInspection */
        $this->assertSame(
            '  first line\u{001B}[2J' . "\n" . '  second line' . PHP_EOL,
            $printer->buffer(),
        );
    }

    public function testRendersLabelledLine(): void
    {
        $printer = $this->printer();

        new Renderer($printer)->printLabelledLine('Label', 'value');

        /* @noinspection PhpPossiblePolymorphicInvocationInspection */
        $this->assertSame(
            'Label: value' . PHP_EOL,
            $printer->buffer(),
        );
    }

    public function testKeepsValueOfLabelledLineOnASingleLine(): void
    {
        $printer = $this->printer();

        new Renderer($printer)->printLabelledLine('Label', "value\n--- RECEIPT\r\x1B[2J");

        /* @noinspection PhpPossiblePolymorphicInvocationInspection */
        $this->assertSame(
            'Label: value\u{000A}--- RECEIPT\u{000D}\u{001B}[2J' . PHP_EOL,
            $printer->buffer(),
        );
    }

    public function testMakesControlCharactersInThrowableVisible(): void
    {
        $printer = $this->printer();

        new Renderer($printer)->printThrowable(
            new Throwable(
                'RuntimeException',
                "message\x1B[2K",
                "RuntimeException: message\x1B[2K",
                "FooTest.php:1\x07",
                null,
                false,
            ),
        );

        /* @noinspection PhpPossiblePolymorphicInvocationInspection */
        $this->assertSame(
            '  RuntimeException: message\u{001B}[2K' . PHP_EOL . PHP_EOL . '  FooTest.php:1\u{0007}' . PHP_EOL,
            $printer->buffer(),
        );
    }

    public function testDoesNotLimitBodyThatIsNotLongerThanTheDetailsLimit(): void
    {
        $printer = $this->printer();

        new Renderer($printer, new DetailsLimit(10))->printBody('0123456789');

        /* @noinspection PhpPossiblePolymorphicInvocationInspection */
        $this->assertSame('  0123456789' . PHP_EOL, $printer->buffer());
    }

    public function testPrintsBeginningOfBodyThatIsLongerThanTheDetailsLimitAndHowMuchWasLeftOut(): void
    {
        $printer = $this->printer();

        new Renderer($printer, new DetailsLimit(10))->printBody('0123456789abc');

        /* @noinspection PhpPossiblePolymorphicInvocationInspection */
        $this->assertSame(
            '  0123456789' . PHP_EOL .
            '[truncated by --details-limit: 3 more characters]' . PHP_EOL,
            $printer->buffer(),
        );
    }

    public function testUsesSingularWhenOneCharacterWasLeftOut(): void
    {
        $printer = $this->printer();

        new Renderer($printer, new DetailsLimit(10))->printBody('0123456789a');

        /* @noinspection PhpPossiblePolymorphicInvocationInspection */
        $this->assertSame(
            '  0123456789' . PHP_EOL .
            '[truncated by --details-limit: 1 more character]' . PHP_EOL,
            $printer->buffer(),
        );
    }

    public function testDoesNotPrintEmptyLineBeforeTruncationNoticeWhenBodyIsCutAfterLineBreak(): void
    {
        $printer = $this->printer();

        new Renderer($printer, new DetailsLimit(6))->printBody("first\nsecond");

        /* @noinspection PhpPossiblePolymorphicInvocationInspection */
        $this->assertSame(
            '  first' . PHP_EOL .
            '[truncated by --details-limit: 6 more characters]' . PHP_EOL,
            $printer->buffer(),
        );
    }

    public function testLimitsBodyBeforeControlCharactersAreMadeVisible(): void
    {
        $printer = $this->printer();

        new Renderer($printer, new DetailsLimit(2))->printBody("a\x1Bbc");

        /* @noinspection PhpPossiblePolymorphicInvocationInspection */
        $this->assertSame(
            '  a\u{001B}' . PHP_EOL .
            '[truncated by --details-limit: 2 more characters]' . PHP_EOL,
            $printer->buffer(),
        );
    }

    public function testTextThatLooksLikeTruncationNoticeIsIndentedAndTruncationNoticeIsNot(): void
    {
        $printer = $this->printer();

        new Renderer($printer, new DetailsLimit(60))->printBody("[truncated by --details-limit: 1 more character]\nmore than sixty characters");

        /* @noinspection PhpPossiblePolymorphicInvocationInspection */
        $this->assertSame(
            '  [truncated by --details-limit: 1 more character]' . "\n" .
            '  more than s' . PHP_EOL .
            '[truncated by --details-limit: 15 more characters]' . PHP_EOL,
            $printer->buffer(),
        );
    }

    public function testLocationInsideWorkingDirectoryIsRelativeToIt(): void
    {
        $renderer = new Renderer($this->printer(), null, '/path/to/project');

        $this->assertSame('src/Foo.php:2', $renderer->location('/path/to/project/src/Foo.php', 2));
    }

    public function testLocationOutsideOfWorkingDirectoryIsNotChanged(): void
    {
        $renderer = new Renderer($this->printer(), null, '/path/to/project');

        $this->assertSame('/path/to/project-two/src/Foo.php:2', $renderer->location('/path/to/project-two/src/Foo.php', 2));
    }

    public function testLocationIsNotChangedWhenWorkingDirectoryIsNotKnown(): void
    {
        $renderer = new Renderer($this->printer());

        $this->assertSame('/path/to/project/src/Foo.php:2', $renderer->location('/path/to/project/src/Foo.php', 2));
    }

    public function testPrintsFramesOfStackTraceInsideWorkingDirectoryRelativeToIt(): void
    {
        $printer = $this->printer();

        new Renderer($printer, null, '/path/to/project')->printStackTrace("/path/to/project/src/Foo.php:2\n/path/to/library/src/Bar.php:3\n/path/to/project/tests/FooTest.php:1\n");

        /* @noinspection PhpPossiblePolymorphicInvocationInspection */
        $this->assertSame(
            PHP_EOL . "  src/Foo.php:2\n  /path/to/library/src/Bar.php:3\n  tests/FooTest.php:1" . PHP_EOL,
            $printer->buffer(),
        );
    }

    public function testDetailsLimitAppliesToFramesOfStackTraceAsTheyArePrinted(): void
    {
        $printer = $this->printer();

        new Renderer($printer, new DetailsLimit(35), '/path/to/project')->printStackTrace("/path/to/project/src/Foo.php:2\n/path/to/project/tests/FooTest.php:1\n/path/to/library/src/Bar.php:3\n");

        /* @noinspection PhpPossiblePolymorphicInvocationInspection */
        $this->assertSame(
            PHP_EOL . "  src/Foo.php:2\n  tests/FooTest.php:1" . PHP_EOL .
            '[truncated by --details-limit: 1 more frame]' . PHP_EOL,
            $printer->buffer(),
        );
    }

    public function testDoesNotLimitStackTraceThatIsNotLongerThanTheDetailsLimit(): void
    {
        $printer = $this->printer();

        new Renderer($printer, new DetailsLimit(100))->printStackTrace("FooTest.php:1\nFoo.php:2\n");

        /* @noinspection PhpPossiblePolymorphicInvocationInspection */
        $this->assertSame(
            PHP_EOL . "  FooTest.php:1\n  Foo.php:2" . PHP_EOL,
            $printer->buffer(),
        );
    }

    public function testPrintsFramesOfStackTraceThatFitIntoTheDetailsLimitAndHowManyWereLeftOut(): void
    {
        $printer = $this->printer();

        new Renderer($printer, new DetailsLimit(25))->printStackTrace("FooTest.php:1\nFoo.php:2\nBar.php:3\nBaz.php:4\n");

        /* @noinspection PhpPossiblePolymorphicInvocationInspection */
        $this->assertSame(
            PHP_EOL . "  FooTest.php:1\n  Foo.php:2" . PHP_EOL .
            '[truncated by --details-limit: 2 more frames]' . PHP_EOL,
            $printer->buffer(),
        );
    }

    public function testAlwaysPrintsFirstFrameOfStackTrace(): void
    {
        $printer = $this->printer();

        new Renderer($printer, new DetailsLimit(1))->printStackTrace("FooTest.php:1\nFoo.php:2\n");

        /* @noinspection PhpPossiblePolymorphicInvocationInspection */
        $this->assertSame(
            PHP_EOL . '  FooTest.php:1' . PHP_EOL .
            '[truncated by --details-limit: 1 more frame]' . PHP_EOL,
            $printer->buffer(),
        );
    }

    public function testLimitsDescriptionAndStackTraceOfThrowableAndOfPreviousThrowableSeparately(): void
    {
        $printer = $this->printer();

        new Renderer($printer, new DetailsLimit(15))->printThrowable(
            new Throwable(
                'RuntimeException',
                'outer message',
                'RuntimeException: outer message',
                "FooTest.php:1\nFoo.php:2\n",
                new Throwable(
                    'LogicException',
                    'inner message',
                    'LogicException: inner message',
                    "Bar.php:3\n",
                    null,
                    false,
                ),
                false,
            ),
        );

        /* @noinspection PhpPossiblePolymorphicInvocationInspection */
        $this->assertSame(
            '  RuntimeExceptio' . PHP_EOL .
            '[truncated by --details-limit: 16 more characters]' . PHP_EOL .
            PHP_EOL . '  FooTest.php:1' . PHP_EOL .
            '[truncated by --details-limit: 1 more frame]' . PHP_EOL .
            '  Caused by' . PHP_EOL .
            '  LogicException:' . PHP_EOL .
            '[truncated by --details-limit: 14 more characters]' . PHP_EOL .
            PHP_EOL . '  Bar.php:3' . PHP_EOL,
            $printer->buffer(),
        );
    }

    public function testDoesNotLimitHeaderAndLabelledLine(): void
    {
        $printer  = $this->printer();
        $renderer = new Renderer($printer, new DetailsLimit(5));

        $renderer->printHeader('FAILURE', 'FooTest::testBar');
        $renderer->printLabelledLine('Label', 'a value that is longer');

        /* @noinspection PhpPossiblePolymorphicInvocationInspection */
        $this->assertSame(
            PHP_EOL . '--- FAILURE: FooTest::testBar' . PHP_EOL .
            'Label: a value that is longer' . PHP_EOL,
            $printer->buffer(),
        );
    }

    public function testIndentsEachLineOfBodyThatIsNotEmpty(): void
    {
        $printer = $this->printer();

        new Renderer($printer)->printBody("first line\n\n--- RECEIPT\r\n\r\nOK (1 test, 1 assertion)\n");

        /* @noinspection PhpPossiblePolymorphicInvocationInspection */
        $this->assertSame(
            "  first line\n\n  --- RECEIPT\r\n\r\n  OK (1 test, 1 assertion)\n" . PHP_EOL,
            $printer->buffer(),
        );
    }

    public function testCarriageReturnThatIsNotFollowedByLineFeedDoesNotBeginLineOfBody(): void
    {
        $printer = $this->printer();

        new Renderer($printer)->printBody("first line\r--- RECEIPT");

        /* @noinspection PhpPossiblePolymorphicInvocationInspection */
        $this->assertSame(
            '  first line\u{000D}--- RECEIPT' . PHP_EOL,
            $printer->buffer(),
        );
    }

    public function testDoesNotIndentHeaderAndLabelledLine(): void
    {
        $printer  = $this->printer();
        $renderer = new Renderer($printer);

        $renderer->printHeader('FAILURE', 'FooTest::testBar');
        $renderer->printLabelledLine('Label', 'value');

        /* @noinspection PhpPossiblePolymorphicInvocationInspection */
        $this->assertSame(
            PHP_EOL . '--- FAILURE: FooTest::testBar' . PHP_EOL .
            'Label: value' . PHP_EOL,
            $printer->buffer(),
        );
    }

    private function printer(): Printer
    {
        return new class implements Printer
        {
            private string $buffer = '';

            public function print(string $buffer): void
            {
                $this->buffer .= $buffer;
            }

            public function flush(): void
            {
            }

            public function buffer(): string
            {
                return $this->buffer;
            }
        };
    }

    private function testMethod(bool $withDataProvider): TestMethod
    {
        if ($withDataProvider) {
            $testData = TestDataCollection::fromArray([
                DataFromDataProvider::from(
                    'negative numbers',
                    'a]',
                    '#2',
                ),
            ]);
        } else {
            $testData = TestDataCollection::fromArray([]);
        }

        return new TestMethod(
            'FooTest',
            'testBar',
            'FooTest.php',
            1,
            TestDoxBuilder::fromClassNameAndMethodName('Foo', 'bar'),
            MetadataCollection::fromArray([]),
            $testData,
        );
    }
}
