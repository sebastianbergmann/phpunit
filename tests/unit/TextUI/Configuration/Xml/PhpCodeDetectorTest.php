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
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Small;
use PHPUnit\Framework\TestCase;

#[CoversClass(PhpCodeDetector::class)]
#[Small]
final class PhpCodeDetectorTest extends TestCase
{
    /**
     * @return non-empty-array<non-empty-string, array{non-empty-string}>
     */
    public static function phpCodeProvider(): array
    {
        return [
            'processing instruction'                         => ['<phpunit><?php print 1; ?></phpunit>'],
            'processing instruction, uppercase'              => ['<phpunit><?PHP print 1; ?></phpunit>'],
            'processing instruction, short opening tag'      => ['<phpunit><?print 1; ?></phpunit>'],
            'processing instruction before the root element' => ['<?php print 1; ?><phpunit/>'],
            'processing instruction after the root element'  => ['<phpunit/><?php print 1; ?>'],
            'comment'                                        => ['<phpunit><!-- <?php print 1; ?> --></phpunit>'],
            'comment, opening tag with echo'                 => ['<phpunit><!-- <?= 1 ?> --></phpunit>'],
            'comment, short opening tag'                     => ['<phpunit><!-- <? print 1; ?> --></phpunit>'],
            'CDATA section'                                  => ['<phpunit><testsuites><testsuite name="default"><file><![CDATA[<?php print 1; ?>]]></file></testsuite></testsuites></phpunit>'],
            'entity declaration'                             => ['<!DOCTYPE phpunit [<!ENTITY example "<?php print 1; ?>">]><phpunit/>'],
            'after an XML declaration'                       => ['<?xml version="1.0" encoding="UTF-8"?><phpunit><?php print 1; ?></phpunit>'],
        ];
    }

    /**
     * @return non-empty-array<non-empty-string, array{non-empty-string}>
     */
    public static function noPhpCodeProvider(): array
    {
        return [
            'XML declaration'                       => ['<?xml version="1.0" encoding="UTF-8"?><phpunit/>'],
            'xml-model processing instruction'      => ['<?xml version="1.0" encoding="UTF-8"?><?xml-model href="phpunit.xsd"?><phpunit/>'],
            'xml-stylesheet processing instruction' => ['<?xml version="1.0" encoding="UTF-8"?><?xml-stylesheet href="phpunit.xsl"?><phpunit/>'],
            'escaped opening tag'                   => ['<phpunit><php><const name="example" value="&lt;?php print 1; ?&gt;"/></php></phpunit>'],
        ];
    }

    #[DataProvider('phpCodeProvider')]
    public function testDetectsPhpCode(string $xml): void
    {
        $this->assertTrue($this->containsPhpCode($xml));
    }

    #[DataProvider('noPhpCodeProvider')]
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
