<?php

declare(strict_types=1);

/*
 * This file is part of the humbug/php-scoper package.
 *
 * Copyright (c) 2017 Théo FIDRY <theo.fidry@gmail.com>,
 *                    Pádraic Brady <padraic.brady@gmail.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Humbug\PhpScoper\Console;

use Symfony\Component\Filesystem\Path;
use Webmozart\Assert\Assert;
use function array_map;
use function array_unique;
use function array_values;

/**
 * Finds the directory the input file paths are made relative to when the
 * files are written to the output directory.
 *
 * It is the directory of the configuration file, or the working directory when
 * no configuration file is used, as long as it contains every input file.
 * Otherwise, it is the longest common directory of the input files, so that the
 * output never contains directories unrelated to the input files.
 *
 * @internal
 */
final class InputBaseDirectory
{
    /**
     * @param non-empty-string|null $configFilePath   Absolute canonical path
     * @param non-empty-string      $workingDirectory Absolute canonical path
     * @param list<string>          $inputFilePaths   Absolute canonical paths
     */
    public static function find(
        ?string $configFilePath,
        string $workingDirectory,
        array $inputFilePaths,
    ): string {
        $preferredDirectory = null === $configFilePath
            ? $workingDirectory
            : Path::getDirectory($configFilePath);

        $inputDirectories = array_values(
            array_unique(
                array_map(
                    Path::getDirectory(...),
                    $inputFilePaths,
                ),
            ),
        );

        foreach ($inputDirectories as $inputDirectory) {
            if (!Path::isBasePath($preferredDirectory, $inputDirectory)) {
                return self::getLongestCommonBasePath($inputDirectories);
            }
        }

        return $preferredDirectory;
    }

    /**
     * @param non-empty-list<string> $directories
     */
    private static function getLongestCommonBasePath(array $directories): string
    {
        $commonPath = Path::getLongestCommonBasePath(...$directories);
        Assert::notNull($commonPath, 'Expected to find a common path.');

        return $commonPath;
    }
}
