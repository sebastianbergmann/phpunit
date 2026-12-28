<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PHPUnit\TestFixture\ProcessIsolationNamesWithSpecialCharacters;

use function constant;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

final class NamesWithSpecialCharactersTest extends TestCase
{
    #[RunInSeparateProcess]
    #[PreserveGlobalState(true)]
    public function testConstantsArePreserved(): void
    {
        $this->assertSame('constant', constant("it's a constant"));
        $this->assertSame('constant', constant("x')) exit('constant name was executed'); //"));
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(true)]
    public function testGlobalVariablesArePreserved(): void
    {
        $this->assertSame('global variable', $GLOBALS["it's a global variable"]);
        $this->assertSame('global variable', $GLOBALS["x'] = 1; exit('global variable name was executed'); //"]);
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(true)]
    public function testSuperGlobalVariablesArePreserved(): void
    {
        $this->assertSame('get', $_GET["it's a key"]);
        $this->assertSame('get', $_GET['key that ends with a backslash \\']);
        $this->assertSame('server', $_SERVER["it's a key"]);
        $this->assertSame('server', $_SERVER["x'] = 1; exit('key was executed'); //"]);
    }
}
