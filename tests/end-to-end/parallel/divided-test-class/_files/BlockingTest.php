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
use function usleep;
use PHPUnit\Framework\TestCase;

/**
 * Keeps one worker busy until the other worker has run both parts of
 * DataProviderWithSideEffectTest.
 */
final class BlockingTest extends TestCase
{
    public function testOne(): void
    {
        $file = getenv('PHPUNIT_DIVIDED_TEST_CLASS_DIRECTORY') . '/two';

        for ($i = 0; $i < 1000 && !file_exists($file); $i++) {
            usleep(10000);
        }

        $this->assertFileExists($file);
    }
}
