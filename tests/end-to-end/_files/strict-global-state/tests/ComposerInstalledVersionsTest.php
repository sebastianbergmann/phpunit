<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace TestFixture\StrictGlobalState;

use Composer\InstalledVersions;
use PHPUnit\Framework\TestCase;

final class ComposerInstalledVersionsTest extends TestCase
{
    public function testLooksForPackageThatIsInstalled(): void
    {
        $this->assertTrue(InstalledVersions::isInstalled('sebastian/diff'));
    }

    public function testPretendsThatPackageIsInstalled(): void
    {
        $data = InstalledVersions::getAllRawData()[0];

        $data['versions']['vendor/does-not-exist'] = $data['versions']['sebastian/diff'];

        InstalledVersions::reload($data);

        $this->assertTrue(InstalledVersions::isInstalled('vendor/does-not-exist'));
    }

    public function testLooksForPackageThatIsNotInstalled(): void
    {
        $this->assertFalse(InstalledVersions::isInstalled('vendor/does-not-exist'));
    }
}
