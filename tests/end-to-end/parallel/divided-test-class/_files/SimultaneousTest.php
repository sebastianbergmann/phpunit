<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PHPUnit\TestFixture\ParallelDividedTestClass;

use function file_exists;
use function getenv;
use function touch;
use function usleep;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunTestsInParallel;
use PHPUnit\Framework\TestCase;

/**
 * Each of the two data sets waits for the test with the other one to have been
 * started, which only happens when both are run at the same time.
 */
#[RunTestsInParallel]
final class SimultaneousTest extends TestCase
{
    /**
     * @return array<string, array{string, string}>
     */
    public static function provider(): array
    {
        return [
            'one' => ['one', 'two'],
            'two' => ['two', 'one'],
        ];
    }

    #[DataProvider('provider')]
    public function testProvided(string $self, string $other): void
    {
        $directory = getenv('PHPUNIT_DIVIDED_TEST_CLASS_DIRECTORY');

        touch($directory . '/' . $self);

        for ($i = 0; $i < 1000 && !file_exists($directory . '/' . $other); $i++) {
            usleep(10000);
        }

        $this->assertFileExists($directory . '/' . $other);
    }
}
