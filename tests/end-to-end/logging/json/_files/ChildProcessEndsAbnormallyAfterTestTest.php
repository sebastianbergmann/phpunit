<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PHPUnit\TestFixture\Logging\Json;

use function register_shutdown_function;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

final class ChildProcessEndsAbnormallyAfterTestTest extends TestCase
{
    #[RunInSeparateProcess]
    public function testThatPassesInChildProcessThatThenEndsWithExitCodeThatSignalsFailure(): void
    {
        register_shutdown_function(
            static function (): void
            {
                exit(3);
            },
        );

        $this->assertTrue(true);
    }

    #[RunInSeparateProcess]
    public function testThatFailsInChildProcessThatThenEndsWithExitCodeThatSignalsFailure(): void
    {
        register_shutdown_function(
            static function (): void
            {
                exit(3);
            },
        );

        $this->assertTrue(false);
    }

    #[RunInSeparateProcess]
    public function testThatPassesInChildProcessThatEndsTheWayItShould(): void
    {
        $this->assertTrue(true);
    }
}
