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

namespace Humbug\PhpScoper\Configuration;

use Exception;
use Humbug\PhpScoper\Configuration\Throwable\InvalidConfiguration;
use Humbug\PhpScoper\Configuration\Throwable\InvalidConfigurationFile;
use Humbug\PhpScoper\Configuration\Throwable\InvalidConfigurationValue;
use Humbug\PhpScoper\Patcher\Patcher;
use Humbug\PhpScoper\Patcher\PatcherFactory;
use InvalidArgumentException;
use PhpParser\PhpVersion;
use SplFileInfo;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Filesystem\Path;
use Symfony\Component\Finder\Finder;
use function array_filter;
use function array_key_exists;
use function array_keys;
use function array_map;
use function array_unique;
use function bin2hex;
use function dirname;
use function file_exists;
use function is_array;
use function is_bool;
use function is_callable;
use function is_dir;
use function is_file;
use function is_link;
use function is_readable;
use function is_string;
use function random_bytes;
use function readlink as native_readlink;
use function realpath;
use function Safe\file_get_contents;
use function trim;
use const DIRECTORY_SEPARATOR;

/**
 * Creates the configuration from a configuration file or from the defaults
 * when there is none.
 *
 * @phpstan-import-type PatcherCallable from Patcher
 */
final readonly class ConfigurationFactory
{
    public const DEFAULT_FILE_NAME = 'scoper.inc.php';

    public function __construct(
        private Filesystem $fileSystem,
        private SymbolsConfigurationFactory $symbolsConfigurationFactory,
        private PatcherFactory $patcherFactory,
    ) {
    }

    /**
     * @param non-empty-string|null  $path  Absolute canonical path to the configuration file.
     * @param list<non-empty-string> $paths List of absolute canonical paths to append besides the one configured
     *
     * @throws InvalidConfiguration
     */
    public function create(?string $path = null, array $paths = []): Configuration
    {
        $config = null === $path ? [] : $this->loadConfigFile($path);

        self::validateConfigKeys($config);

        $prefix = self::retrievePrefix($config);
        $outputDir = null === $path
            ? null
            : self::retrieveOutputDir(dirname($path), $config);

        $excludedFiles = null === $path
            ? []
            : $this->retrieveExcludedFiles(
                dirname($path),
                $config,
            );

        $patcher = $this->patcherFactory->createPatcher(
            self::retrievePatchers($config),
        );

        $symbolsConfiguration = $this->symbolsConfigurationFactory->createSymbolsConfiguration($config);

        $finders = self::retrieveFinders($config);
        $filesFromPaths = self::retrieveFilesFromPaths($paths);
        $filesWithContents = self::retrieveFilesWithContents($filesFromPaths, ...$finders);

        return new Configuration(
            $path,
            $outputDir,
            $prefix,
            self::retrievePhpVersion($config),
            $filesWithContents,
            self::retrieveFilesWithContents($excludedFiles),
            $patcher,
            $symbolsConfiguration,
            self::retrievePreserveFormatting($config),
        );
    }

    /**
     * @param string[] $paths
     */
    public function createWithPaths(Configuration $config, array $paths): Configuration
    {
        $filesWithContents = self::retrieveFilesWithContents(
            self::retrieveFilesFromPaths(
                array_unique($paths),
            ),
        );

        return $config->withFilesWithContents([
            ...$config->getFilesWithContents(),
            ...$filesWithContents,
        ]);
    }

    public function createWithPrefix(Configuration $config, string $prefix): Configuration
    {
        $prefix = self::retrievePrefix([ConfigurationKeys::PREFIX_KEYWORD => $prefix]);

        return $config->withPrefix($prefix);
    }

    /**
     * @throws InvalidConfigurationValue
     *
     * @phpstan-ignore missingType.iterableValue
     */
    private function loadConfigFile(string $path): array
    {
        if (!$this->fileSystem->isAbsolutePath($path)) {
            throw InvalidConfigurationFile::forNonAbsolutePath($path);
        }

        if (!file_exists($path)) {
            throw InvalidConfigurationFile::forFileNotFound($path);
        }

        $isADirectoryLink = is_link($path)
            && false !== native_readlink($path)
            && is_file(native_readlink($path));

        if (!$isADirectoryLink && !is_file($path)) {
            throw InvalidConfigurationFile::forNotAFile($path);
        }

        $config = include $path;

        if (!is_array($config)) {
            throw InvalidConfigurationFile::forInvalidValue($path);
        }

        return $config;
    }

    private static function validateConfigKeys(array $config): void
    {
        array_map(
            ConfigurationKeys::assertIsValidKey(...),
            array_keys($config),
        );
    }

    /**
     * @return non-empty-string
     */
    private static function retrievePrefix(array $config): string
    {
        $prefix = trim((string) ($config[ConfigurationKeys::PREFIX_KEYWORD] ?? ''));

        return '' === $prefix ? self::generateRandomPrefix() : $prefix;
    }

    /**
     * @throws InvalidConfigurationValue
     */
    private static function retrievePhpVersion(array $config): ?PhpVersion
    {
        $stringVersion = $config[ConfigurationKeys::PHP_VERSION_KEYWORD] ?? null;

        if (null === $stringVersion || '' === $stringVersion) {
            return null;
        }

        if (!is_string($stringVersion)) {
            throw InvalidConfigurationValue::forInvalidPhpVersionType($stringVersion);
        }

        try {
            return PhpVersion::fromString($stringVersion);
        } catch (Exception $exception) {
            throw InvalidConfigurationValue::forInvalidPhpVersion($stringVersion, $exception);
        }
    }

    /**
     * @throws InvalidConfigurationValue
     */
    private static function retrievePreserveFormatting(array $config): bool
    {
        $preserveFormatting = $config[ConfigurationKeys::PRESERVE_FORMATTING_KEYWORD] ?? true;

        if (!is_bool($preserveFormatting)) {
            throw InvalidConfigurationValue::forInvalidPreserveFormattingType($preserveFormatting);
        }

        return $preserveFormatting;
    }

    /**
     * @param non-empty-string $dirPath Absolute path of the directory containing the configuration file.
     *
     * @return non-empty-string|null Absolute canonical path, a relative path being relative to the configuration file directory.
     */
    private static function retrieveOutputDir(string $dirPath, array $config): ?string
    {
        $outputDir = trim((string) ($config[ConfigurationKeys::OUTPUT_DIR_KEYWORD] ?? ''));

        if ('' === $outputDir) {
            return null;
        }

        $absoluteOutputDir = Path::makeAbsolute($outputDir, $dirPath);

        if ('' === $absoluteOutputDir) {
            throw new InvalidArgumentException('Cannot make the output directory absolute with an empty base path.');
        }

        return $absoluteOutputDir;
    }

    /**
     * @throws InvalidConfigurationValue
     *
     * @return array<PatcherCallable|Patcher>
     */
    private static function retrievePatchers(array $config): array
    {
        if (!array_key_exists(ConfigurationKeys::PATCHERS_KEYWORD, $config)) {
            return [];
        }

        $patchers = $config[ConfigurationKeys::PATCHERS_KEYWORD];

        if (!is_array($patchers)) {
            throw InvalidConfigurationValue::forInvalidPatchersType($patchers);
        }

        foreach ($patchers as $index => $patcher) {
            self::assertIsPatcher($patcher, $index);
        }

        /** @phpstan-ignore return.type */
        return $patchers;
    }

    /**
     * @phpstan-assert PatcherCallable|Patcher $patcher
     *
     * @throws InvalidConfigurationValue
     */
    private static function assertIsPatcher(mixed $patcher, int|string $index): void
    {
        /** @phpstan-ignore instanceof.alwaysFalse */
        if (!is_callable($patcher) && !($patcher instanceof Patcher)) {
            throw InvalidConfigurationValue::forInvalidPatcherType($index, $patcher);
        }
    }

    /**
     * @throws InvalidConfigurationValue
     *
     * @return string[] Absolute paths
     */
    private function retrieveExcludedFiles(string $dirPath, array $config): array
    {
        if (!array_key_exists(ConfigurationKeys::EXCLUDED_FILES_KEYWORD, $config)) {
            return [];
        }

        $excludedFiles = $config[ConfigurationKeys::EXCLUDED_FILES_KEYWORD];

        if (!is_array($excludedFiles)) {
            throw InvalidConfigurationValue::forInvalidExcludedFilesTypes($excludedFiles);
        }

        foreach ($excludedFiles as $index => $file) {
            if (!is_string($file)) {
                throw InvalidConfigurationValue::forInvalidExcludedFilePath($index, $excludedFiles);
            }

            if (!$this->fileSystem->isAbsolutePath($file)) {
                $file = $dirPath.DIRECTORY_SEPARATOR.$file;
            }

            $excludedFiles[$index] = realpath($file);
        }

        // We ignore files not found excluded file as we do not want to bail out just because a file we do not want to
        // include does not exist.
        return array_filter($excludedFiles);
    }

    /**
     * @throws InvalidConfigurationValue
     *
     * @return Finder[]
     */
    private static function retrieveFinders(array $config): array
    {
        if (!array_key_exists(ConfigurationKeys::FINDER_KEYWORD, $config)) {
            return [];
        }

        $finders = $config[ConfigurationKeys::FINDER_KEYWORD];

        if (!is_array($finders)) {
            throw InvalidConfigurationValue::forInvalidFinderTypes($finders);
        }

        foreach ($finders as $index => $finder) {
            if ($finder instanceof Finder) {
                continue;
            }

            throw InvalidConfigurationValue::forInvalidFinderType($index, $finder);
        }

        return $finders;
    }

    /**
     * @param string[] $paths
     *
     * @throws InvalidConfigurationValue
     *
     * @return iterable<SplFileInfo>
     */
    private static function retrieveFilesFromPaths(array $paths): iterable
    {
        if ([] === $paths) {
            return [];
        }

        $pathsToSearch = [];
        $filesToAppend = [];

        foreach ($paths as $path) {
            if (!file_exists($path)) {
                throw InvalidConfigurationValue::forFileNotFound($path);
            }

            if (is_dir($path)) {
                $pathsToSearch[] = $path;
            } else {
                $filesToAppend[] = $path;
            }
        }

        $finder = new Finder();

        $finder->files()
            ->in($pathsToSearch)
            ->append($filesToAppend)
            ->filter(
                static fn (SplFileInfo $fileInfo) => !$fileInfo->isLink(),
            )
            ->sortByName();

        return $finder;
    }

    /**
     * @param iterable<SplFileInfo|string> ...$fileIterables
     *
     * @throws InvalidConfigurationValue
     *
     * @return array<string, array{string, string}> Array of tuple with the first argument being the file path and the second its contents
     */
    private static function retrieveFilesWithContents(iterable ...$fileIterables): array
    {
        $filesWithContents = [];

        foreach ($fileIterables as $files) {
            foreach ($files as $filePathOrFileInfo) {
                $filePath = $filePathOrFileInfo instanceof SplFileInfo
                    ? $filePathOrFileInfo->getRealPath()
                    : realpath($filePathOrFileInfo);

                if (!$filePath) {
                    throw InvalidConfigurationValue::forFileNotFound((string) $filePathOrFileInfo);
                }

                if (!is_readable($filePath)) {
                    throw InvalidConfigurationValue::forUnreadableFile($filePath);
                }

                $filesWithContents[$filePath] = [$filePath, file_get_contents($filePath)];
            }
        }

        return $filesWithContents;
    }

    /**
     * @return non-empty-string
     */
    private static function generateRandomPrefix(): string
    {
        return '_PhpScoper'.bin2hex(random_bytes(6));
    }
}
