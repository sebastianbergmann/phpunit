<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PHPUnit\TestFixture\Event;

use PHPUnit\Framework\Attributes\BackupGlobals;
use PHPUnit\Framework\Attributes\BackupStaticProperties;
use PHPUnit\Framework\Attributes\ExcludeGlobalVariableFromBackup;
use PHPUnit\Framework\Attributes\ExcludeStaticPropertyFromBackup;
use PHPUnit\Framework\Attributes\IgnorePhpunitDeprecations;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\TestCase;

#[BackupGlobals(true)]
final class DeprecatedGlobalStateAttributesTest extends TestCase
{
    public function testAttributeOnClass(): void
    {
        $this->assertTrue(true);
    }

    #[BackupGlobals(false)]
    public function testSameAttributeOnClassAndMethod(): void
    {
        $this->assertTrue(true);
    }

    #[BackupStaticProperties(false)]
    #[ExcludeGlobalVariableFromBackup('one')]
    #[ExcludeGlobalVariableFromBackup('two')]
    #[ExcludeStaticPropertyFromBackup('ClassName', 'one')]
    #[ExcludeStaticPropertyFromBackup('ClassName', 'two')]
    #[PreserveGlobalState(false)]
    public function testAllAttributes(): void
    {
        $this->assertTrue(true);
    }

    #[IgnorePhpunitDeprecations]
    public function testIgnoresPhpunitDeprecations(): void
    {
        $this->assertTrue(true);
    }
}
