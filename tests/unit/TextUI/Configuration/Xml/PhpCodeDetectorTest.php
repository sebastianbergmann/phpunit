<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PHPUnit\TextUI\XmlConfiguration;

use const DIRECTORY_SEPARATOR;
use function file_put_contents;
use function sys_get_temp_dir;
use function uniqid;
use function unlink;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\Attributes\Small;
use PHPUnit\Framework\TestCase;

#[CoversClass(PhpCodeDetector::class)]
#[Small]
final class PhpCodeDetectorTest extends TestCase
{
    #[DataProviderExternal(LoaderTest::class, 'configurationThatContainsPhpCodeProvider')]
    public function testDetectsPhpCode(string $xml): void
    {
        $this->assertTrue($this->containsPhpCode($xml));
    }

    #[DataProviderExternal(LoaderTest::class, 'configurationThatDoesNotContainPhpCodeProvider')]
    public function testDoesNotDetectPhpCodeWhenThereIsNone(string $xml): void
    {
        $this->assertFalse($this->containsPhpCode($xml));
    }

    private function containsPhpCode(string $xml): bool
    {
        $filename = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'phpunit.' . uniqid('', true) . '.xml';

        file_put_contents($filename, $xml);

        try {
            return (new PhpCodeDetector)->containsPhpCode($filename);
        } finally {
            unlink($filename);
        }
    }
}
