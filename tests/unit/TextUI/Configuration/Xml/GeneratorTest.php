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

use DOMDocument;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Small;
use PHPUnit\Framework\TestCase;

#[CoversClass(Generator::class)]
#[Small]
#[Group('textui')]
#[Group('textui/configuration')]
#[Group('textui/configuration/xml')]
final class GeneratorTest extends TestCase
{
    public function testGeneratesConfigurationCorrectly(): void
    {
        $generator = new Generator;

        $this->assertEquals(
            '<?xml version="1.0" encoding="UTF-8"?>
<phpunit xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"
         xsi:noNamespaceSchemaLocation="https://schema.phpunit.de/X.Y/phpunit.xsd"
         bootstrap="vendor/autoload.php"
         cacheDirectory=".phpunit.cache"
         executionOrder="defects"
         requireCoverageMetadata="true"
         beStrictAboutCoverageMetadata="true"
         beStrictAboutOutputDuringTests="true"
         displayDetailsOnPhpunitDeprecations="true"
         failOnPhpunitDeprecation="true"
         failOnRisky="true"
         failOnWarning="true"
         warnWhenPhpIsNotConfiguredForDevelopment="true">
    <testsuites>
        <testsuite name="default">
            <directory>tests</directory>
        </testsuite>
    </testsuites>

    <source ignoreIndirectDeprecations="true" restrictNotices="true" restrictWarnings="true">
        <include>
            <directory>src</directory>
        </include>
    </source>
</phpunit>
',
            $generator->generateDefaultConfiguration(
                'https://schema.phpunit.de/X.Y/phpunit.xsd',
                'vendor/autoload.php',
                'tests',
                'src',
                '.phpunit.cache',
            ),
        );
    }

    public function testEscapesValues(): void
    {
        $document = new DOMDocument;

        $this->assertTrue(
            $document->loadXML(
                (new Generator)->generateDefaultConfiguration(
                    'https://schema.phpunit.de/X.Y/phpunit.xsd',
                    'R&D/"bootstrap".php',
                    'R&D/<tests>',
                    "R&D/it's/{cache_directory}",
                    '{tests_directory}',
                ),
            ),
        );

        $this->assertNotNull($document->documentElement);
        $this->assertSame('R&D/"bootstrap".php', $document->documentElement->getAttribute('bootstrap'));
        $this->assertSame('{tests_directory}', $document->documentElement->getAttribute('cacheDirectory'));

        $directories = $document->getElementsByTagName('directory');

        $this->assertCount(2, $directories);
        $this->assertSame('R&D/<tests>', $directories->item(0)?->textContent);
        $this->assertSame("R&D/it's/{cache_directory}", $directories->item(1)?->textContent);
    }
}
