<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PHPUnit\TestFixture\BootstrapScriptInChildProcess;

use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use RecordedByBootstrapScript;

final class BootstrapScriptInChildProcessTest extends TestCase
{
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testWithoutPreservedGlobalState(): void
    {
        $this->assertTrue(RecordedByBootstrapScript::$configurationIsAvailable);
        $this->assertTrue(RecordedByBootstrapScript::$isChildProcess);
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(true)]
    public function testWithPreservedGlobalState(): void
    {
        $this->assertTrue(RecordedByBootstrapScript::$configurationIsAvailable);
        $this->assertTrue(RecordedByBootstrapScript::$isChildProcess);
    }
}
