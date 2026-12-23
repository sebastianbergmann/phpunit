<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PHPUnit\TextUI\Configuration;

use const DIRECTORY_SEPARATOR;
use function realpath;
use function str_replace;
use Generator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Small;
use PHPUnit\Framework\Attributes\Ticket;

#[CoversClass(SourceMapper::class)]
#[Small]
#[Group('textui')]
#[Group('textui/configuration')]
final class SourceMapperTest extends AbstractSourceFilterTestCase
{
    public static function provider(): Generator
    {
        yield 'file included using file' => [
            [
                self::fixturePath('a/PrefixSuffix.php') => true,
            ],
            self::createSource(
                includeFiles: FilterFileCollection::fromArray([
                    new FilterFile(self::fixturePath('a/PrefixSuffix.php')),
                ]),
            ),
        ];

        yield 'file included using file, but excluded using directory' => [
            [
            ],
            self::createSource(
                excludeDirectories: FilterDirectoryCollection::fromArray(
                    [
                        new FilterDirectory(
                            self::fixturePath('/a'),
                            '',
                            '.php',
                        ),
                    ],
                ),
                includeFiles: FilterFileCollection::fromArray(
                    [
                        new FilterFile(self::fixturePath('/a/PrefixSuffix.php')),
                    ],
                ),
            ),
        ];

        yield 'file included using file, but excluded using file' => [
            [
            ],
            self::createSource(
                includeFiles: FilterFileCollection::fromArray(
                    [
                        new FilterFile(self::fixturePath('/a/PrefixSuffix.php')),
                    ],
                ),
                excludeFiles: FilterFileCollection::fromArray(
                    [
                        new FilterFile(self::fixturePath('/a/PrefixSuffix.php')),
                    ],
                ),
            ),
        ];

        $expectedFiles = [
            self::fixturePath('a/PrefixSuffix.php')          => true,
            self::fixturePath('a/c/Prefix.php')              => true,
            self::fixturePath('a/c/PrefixSuffix.php')        => true,
            self::fixturePath('a/c/Suffix.php')              => true,
            self::fixturePath('a/c/d/Prefix.php')            => true,
            self::fixturePath('a/c/d/PrefixSuffix.php')      => true,
            self::fixturePath('a/c/d/Suffix.php')            => true,
            self::fixturePath('b/PrefixSuffix.php')          => true,
            self::fixturePath('b/e/PrefixSuffix.php')        => true,
            self::fixturePath('b/e/PrefixExampleSuffix.php') => true,
            self::fixturePath('b/e/g/PrefixSuffix.php')      => true,
            self::fixturePath('b/f/PrefixSuffix.php')        => true,
            self::fixturePath('b/f/h/PrefixSuffix.php')      => true,
        ];

        yield 'file included using directory' => [
            $expectedFiles,
            self::createSource(
                includeDirectories: FilterDirectoryCollection::fromArray(
                    [
                        new FilterDirectory(
                            self::fixturePath(),
                            '',
                            '.php',
                        ),
                    ],
                ),
            ),
        ];

        $expectedFiles = [
            self::fixturePath('a/c/Prefix.php')              => true,
            self::fixturePath('a/c/PrefixSuffix.php')        => true,
            self::fixturePath('a/c/Suffix.php')              => true,
            self::fixturePath('a/c/d/Prefix.php')            => true,
            self::fixturePath('a/c/d/PrefixSuffix.php')      => true,
            self::fixturePath('a/c/d/Suffix.php')            => true,
            self::fixturePath('b/PrefixSuffix.php')          => true,
            self::fixturePath('b/e/PrefixSuffix.php')        => true,
            self::fixturePath('b/e/PrefixExampleSuffix.php') => true,
            self::fixturePath('b/e/g/PrefixSuffix.php')      => true,
            self::fixturePath('b/f/PrefixSuffix.php')        => true,
            self::fixturePath('b/f/h/PrefixSuffix.php')      => true,
        ];

        yield 'file included using directory, but excluded using file' => [
            $expectedFiles,
            self::createSource(
                includeDirectories: FilterDirectoryCollection::fromArray(
                    [
                        new FilterDirectory(
                            self::fixturePath(),
                            '',
                            '.php',
                        ),
                    ],
                ),
                excludeFiles: FilterFileCollection::fromArray(
                    [
                        new FilterFile(self::fixturePath('/a/PrefixSuffix.php')),
                    ],
                ),
            ),
        ];

        yield 'file included using directory, but excluded using directory' => [
            [
                self::fixturePath('b/PrefixSuffix.php')          => true,
                self::fixturePath('b/e/PrefixSuffix.php')        => true,
                self::fixturePath('b/e/PrefixExampleSuffix.php') => true,
                self::fixturePath('b/e/g/PrefixSuffix.php')      => true,
                self::fixturePath('b/f/PrefixSuffix.php')        => true,
                self::fixturePath('b/f/h/PrefixSuffix.php')      => true,
            ],
            self::createSource(
                includeDirectories: FilterDirectoryCollection::fromArray(
                    [
                        new FilterDirectory(
                            self::fixturePath(),
                            '',
                            '.php',
                        ),
                    ],
                ),
                excludeDirectories: FilterDirectoryCollection::fromArray(
                    [
                        new FilterDirectory(
                            self::fixturePath('/a'),
                            '',
                            '.php',
                        ),
                    ],
                ),
            ),
        ];

        yield 'files included using directory and prefix' => [
            [
                self::fixturePath('b/e/PrefixExampleSuffix.php') => true,
            ],
            self::createSource(
                includeDirectories: FilterDirectoryCollection::fromArray(
                    [
                        new FilterDirectory(
                            self::fixturePath(),
                            'PrefixExample',
                            '.php',
                        ),
                    ],
                ),
            ),
        ];

        yield 'files included using directory and suffix' => [
            [
                self::fixturePath('b/e/PrefixExampleSuffix.php') => true,
            ],
            self::createSource(
                includeDirectories: FilterDirectoryCollection::fromArray(
                    [
                        new FilterDirectory(
                            self::fixturePath(),
                            '',
                            'ExampleSuffix.php',
                        ),
                    ],
                ),
            ),
        ];

        yield 'files excluded using directory and prefix' => [
            [
                self::fixturePath('a/c/Suffix.php')   => true,
                self::fixturePath('a/c/d/Suffix.php') => true,
            ],
            self::createSource(
                includeDirectories: FilterDirectoryCollection::fromArray(
                    [
                        new FilterDirectory(
                            self::fixturePath(),
                            '',
                            '.php',
                        ),
                    ],
                ),
                excludeDirectories: FilterDirectoryCollection::fromArray(
                    [
                        new FilterDirectory(
                            self::fixturePath(),
                            'Prefix',
                            '.php',
                        ),
                    ],
                ),
            ),
        ];

        yield 'files excluded using directory and suffix' => [
            [
                self::fixturePath('a/c/Prefix.php')   => true,
                self::fixturePath('a/c/d/Prefix.php') => true,
            ],
            self::createSource(
                includeDirectories: FilterDirectoryCollection::fromArray(
                    [
                        new FilterDirectory(
                            self::fixturePath(),
                            '',
                            '.php',
                        ),
                    ],
                ),
                excludeDirectories: FilterDirectoryCollection::fromArray(
                    [
                        new FilterDirectory(
                            self::fixturePath(),
                            '',
                            'Suffix.php',
                        ),
                    ],
                ),
            ),
        ];

        yield 'files included using same directory and different suffixes' => [
            [
                self::fixturePath('a/c/Prefix.php')              => true,
                self::fixturePath('a/c/d/Prefix.php')            => true,
                self::fixturePath('b/e/PrefixExampleSuffix.php') => true,
            ],
            self::createSource(
                includeDirectories: FilterDirectoryCollection::fromArray(
                    [
                        new FilterDirectory(
                            self::fixturePath(),
                            '',
                            'ExampleSuffix.php',
                        ),
                        new FilterDirectory(
                            self::fixturePath(),
                            '',
                            'Prefix.php',
                        ),
                    ],
                ),
            ),
        ];

        yield 'files included using same directory and different prefixes' => [
            [
                self::fixturePath('a/c/Suffix.php')              => true,
                self::fixturePath('a/c/d/Suffix.php')            => true,
                self::fixturePath('b/e/PrefixExampleSuffix.php') => true,
            ],
            self::createSource(
                includeDirectories: FilterDirectoryCollection::fromArray(
                    [
                        new FilterDirectory(
                            self::fixturePath(),
                            'Suffix',
                            '.php',
                        ),
                        new FilterDirectory(
                            self::fixturePath(),
                            'PrefixExample',
                            '.php',
                        ),
                    ],
                ),
            ),
        ];

        yield 'files excluded using same directory and different prefixes' => [
            [
            ],
            self::createSource(
                includeDirectories: FilterDirectoryCollection::fromArray([
                    new FilterDirectory(
                        self::fixturePath(),
                        '',
                        '.php',
                    ),
                ]),
                excludeDirectories: FilterDirectoryCollection::fromArray(
                    [
                        new FilterDirectory(
                            self::fixturePath(),
                            'Prefix',
                            '.php',
                        ),
                        new FilterDirectory(
                            self::fixturePath(),
                            'Suffix',
                            '.php',
                        ),
                    ],
                ),
            ),
        ];

        yield 'include file with non-existent path' => [
            [],
            self::createSource(
                includeFiles: FilterFileCollection::fromArray([
                    new FilterFile('/non/existent/file.php'),
                ]),
            ),
        ];

        yield 'exclude file with non-existent path' => [
            [
                self::fixturePath('a/PrefixSuffix.php') => true,
            ],
            self::createSource(
                includeFiles: FilterFileCollection::fromArray([
                    new FilterFile(self::fixturePath('a/PrefixSuffix.php')),
                ]),
                excludeFiles: FilterFileCollection::fromArray([
                    new FilterFile('/non/existent/file.php'),
                ]),
            ),
        ];

        yield 'exclude file not in include set' => [
            [
                self::fixturePath('a/PrefixSuffix.php') => true,
            ],
            self::createSource(
                includeFiles: FilterFileCollection::fromArray([
                    new FilterFile(self::fixturePath('a/PrefixSuffix.php')),
                ]),
                excludeFiles: FilterFileCollection::fromArray([
                    new FilterFile(self::fixturePath('b/PrefixSuffix.php')),
                ]),
            ),
        ];

        yield 'file included using directory with non-canonical path' => [
            [
                self::fixturePath('a/PrefixSuffix.php')     => true,
                self::fixturePath('a/c/Prefix.php')         => true,
                self::fixturePath('a/c/PrefixSuffix.php')   => true,
                self::fixturePath('a/c/Suffix.php')         => true,
                self::fixturePath('a/c/d/Prefix.php')       => true,
                self::fixturePath('a/c/d/PrefixSuffix.php') => true,
                self::fixturePath('a/c/d/Suffix.php')       => true,
            ],
            self::createSource(
                includeDirectories: FilterDirectoryCollection::fromArray(
                    [
                        new FilterDirectory(self::fixturePath('/b/../a'), '', '.php'),
                    ],
                ),
            ),
        ];

        yield 'file included using file with non-canonical path' => [
            [
                self::fixturePath('a/PrefixSuffix.php') => true,
            ],
            self::createSource(
                includeFiles: FilterFileCollection::fromArray([
                    new FilterFile(self::fixturePath('/b/../a/PrefixSuffix.php')),
                ]),
            ),
        ];

        yield 'file excluded using directory with non-canonical path' => [
            [
                self::fixturePath('b/PrefixSuffix.php')          => true,
                self::fixturePath('b/e/PrefixSuffix.php')        => true,
                self::fixturePath('b/e/PrefixExampleSuffix.php') => true,
                self::fixturePath('b/e/g/PrefixSuffix.php')      => true,
                self::fixturePath('b/f/PrefixSuffix.php')        => true,
                self::fixturePath('b/f/h/PrefixSuffix.php')      => true,
            ],
            self::createSource(
                includeDirectories: FilterDirectoryCollection::fromArray(
                    [
                        new FilterDirectory(self::fixturePath(), '', '.php'),
                    ],
                ),
                excludeDirectories: FilterDirectoryCollection::fromArray(
                    [
                        new FilterDirectory(self::fixturePath('/b/../a'), '', '.php'),
                    ],
                ),
            ),
        ];

        yield 'file excluded using file with non-canonical path' => [
            [
                self::fixturePath('a/c/Prefix.php')              => true,
                self::fixturePath('a/c/PrefixSuffix.php')        => true,
                self::fixturePath('a/c/Suffix.php')              => true,
                self::fixturePath('a/c/d/Prefix.php')            => true,
                self::fixturePath('a/c/d/PrefixSuffix.php')      => true,
                self::fixturePath('a/c/d/Suffix.php')            => true,
                self::fixturePath('b/PrefixSuffix.php')          => true,
                self::fixturePath('b/e/PrefixSuffix.php')        => true,
                self::fixturePath('b/e/PrefixExampleSuffix.php') => true,
                self::fixturePath('b/e/g/PrefixSuffix.php')      => true,
                self::fixturePath('b/f/PrefixSuffix.php')        => true,
                self::fixturePath('b/f/h/PrefixSuffix.php')      => true,
            ],
            self::createSource(
                includeDirectories: FilterDirectoryCollection::fromArray(
                    [
                        new FilterDirectory(self::fixturePath(), '', '.php'),
                    ],
                ),
                excludeFiles: FilterFileCollection::fromArray([
                    new FilterFile(self::fixturePath('/b/../a/PrefixSuffix.php')),
                ]),
            ),
        ];

        yield 'file in hidden directory is included when listed explicitly' => [
            [
                self::fixturePath('a/c/.hidden/PrefixSuffix.php') => true,
            ],
            self::createSource(
                includeFiles: FilterFileCollection::fromArray([
                    new FilterFile(self::fixturePath('a/c/.hidden/PrefixSuffix.php')),
                ]),
            ),
        ];

        yield 'file in hidden directory is included when the hidden segment is part of the include root' => [
            [
                self::fixturePath('a/c/.hidden/PrefixSuffix.php') => true,
            ],
            self::createSource(
                includeDirectories: FilterDirectoryCollection::fromArray(
                    [
                        new FilterDirectory(self::fixturePath('a/c/.hidden'), '', '.php'),
                    ],
                ),
            ),
        ];
    }

    public static function providerForCodeCoverage(): Generator
    {
        yield 'directory with includeInCodeCoverage=false' => [
            [],
            self::createSource(
                includeDirectories: FilterDirectoryCollection::fromArray([
                    new FilterDirectory(
                        self::fixturePath('/a'),
                        '',
                        '.php',
                        false,
                    ),
                ]),
            ),
        ];

        yield 'file included with includeInCodeCoverage=true' => [
            [
                self::fixturePath('a/PrefixSuffix.php') => true,
            ],
            self::createSource(
                includeFiles: FilterFileCollection::fromArray([
                    new FilterFile(self::fixturePath('a/PrefixSuffix.php'), true),
                ]),
            ),
        ];

        yield 'file included with includeInCodeCoverage=false, path exists' => [
            [],
            self::createSource(
                includeFiles: FilterFileCollection::fromArray([
                    new FilterFile(self::fixturePath('a/PrefixSuffix.php'), false),
                ]),
            ),
        ];

        yield 'file included with includeInCodeCoverage=false, path non-existent' => [
            [],
            self::createSource(
                includeFiles: FilterFileCollection::fromArray([
                    new FilterFile('/non/existent/file.php', false),
                ]),
            ),
        ];
    }

    /**
     * @return non-empty-array<non-empty-string, array{non-empty-string}>
     */
    public static function providerForWildcardBelowHiddenDirectory(): array
    {
        return [
            'wildcard' => ['packages/*/src'],
            'globstar' => ['packages/**/src'],
        ];
    }

    #[DataProvider('provider')]
    public function testDeterminesWhetherFileIsIncluded(array $expected, Source $source): void
    {
        $this->assertEquals($expected, (new SourceMapper)->map($source));
    }

    #[DataProvider('providerForCodeCoverage')]
    public function testMapForCodeCoverage(array $expected, Source $source): void
    {
        $this->assertEquals($expected, (new SourceMapper)->mapForCodeCoverage($source));
    }

    public function testDoesNotMapFilesInHiddenDirectories(): void
    {
        $path = realpath(__DIR__ . '/../..') . '/_files/source-mapper-hidden-directory';

        $source = self::createSource(
            includeDirectories: FilterDirectoryCollection::fromArray([
                new FilterDirectory($path, '', '.php'),
            ]),
        );

        $this->assertSame(
            [
                str_replace('/', DIRECTORY_SEPARATOR, $path . '/Visible.php') => true,
            ],
            (new SourceMapper)->map($source),
        );
    }

    #[DataProvider('providerForWildcardBelowHiddenDirectory')]
    #[Ticket('https://github.com/sebastianbergmann/phpunit/issues/7277')]
    public function testMapsFilesInDirectoryConfiguredUsingWildcardBelowHiddenDirectory(string $pattern): void
    {
        $path = realpath(__DIR__ . '/../..') . '/_files/source-mapper-wildcard-below-hidden-directory/.hidden/';

        $source = self::createSource(
            includeDirectories: FilterDirectoryCollection::fromArray([
                new FilterDirectory($path . $pattern, '', '.php'),
            ]),
        );

        $this->assertSame(
            [
                str_replace('/', DIRECTORY_SEPARATOR, $path . 'packages/foo/src/Foo.php') => true,
            ],
            (new SourceMapper)->map($source),
        );
    }
}
