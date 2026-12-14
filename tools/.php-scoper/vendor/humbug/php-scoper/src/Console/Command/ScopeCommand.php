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

namespace Humbug\PhpScoper\Console\Command;

use Fidry\Console\Application\Application;
use Fidry\Console\Command\Command;
use Fidry\Console\Command\CommandAware;
use Fidry\Console\Command\CommandAwareness;
use Fidry\Console\Command\Configuration as CommandConfiguration;
use Fidry\Console\ExitCode;
use Fidry\Console\IO;
use Humbug\PhpScoper\Configuration\Configuration;
use Humbug\PhpScoper\Configuration\ConfigurationFactory;
use Humbug\PhpScoper\Configuration\Throwable\InvalidConfigurationValue;
use Humbug\PhpScoper\Configuration\Throwable\UnknownConfigurationKey;
use Humbug\PhpScoper\Console\ConfigurationLoader;
use Humbug\PhpScoper\Console\ConsoleScoper;
use Humbug\PhpScoper\Console\InputOption\PhpVersionInputOption;
use Humbug\PhpScoper\Logger\SwitchableLogger;
use Humbug\PhpScoper\Scoper\Factory\ScoperFactory;
use InvalidArgumentException;
use Symfony\Component\Console\Exception\RuntimeException;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Filesystem\Path;
use function array_map;
use function is_dir;
use function is_writable;
use function Safe\getcwd;
use function sprintf;
use const DIRECTORY_SEPARATOR;

/**
 * @private
 */
final class ScopeCommand implements Command, CommandAware
{
    use CommandAwareness;

    private const PATH_ARG = 'paths';
    private const PREFIX_OPT = 'prefix';
    private const OUTPUT_DIR_OPT = 'output-dir';
    private const FORCE_OPT = 'force';
    private const STOP_ON_FAILURE_OPT = 'stop-on-failure';
    private const CONTINUE_ON_FAILURE_OPT = 'continue-on-failure';
    private const CONFIG_FILE_OPT = 'config';
    private const NO_CONFIG_OPT = 'no-config';

    private const DEFAULT_OUTPUT_DIR = 'build';

    private bool $init = false;

    public function __construct(
        private readonly Filesystem $fileSystem,
        private readonly ScoperFactory $scoperFactory,
        private readonly Application $application,
        private readonly ConfigurationFactory $configFactory,
        private readonly SwitchableLogger $logger,
        private readonly SwitchableLogger $patcherLogger,
    ) {
    }

    public function getConfiguration(): CommandConfiguration
    {
        return new CommandConfiguration(
            'scope',
            'Goes through all the PHP files found in the given paths to apply the given prefix to namespaces & FQNs.',
            help: '',
            arguments: [
                new InputArgument(
                    self::PATH_ARG,
                    InputArgument::IS_ARRAY,
                    'The path(s) to process.',
                ),
            ],
            options: [
                ChangeableDirectory::createOption(),
                new InputOption(
                    self::PREFIX_OPT,
                    'p',
                    InputOption::VALUE_REQUIRED,
                    'The namespace prefix to add.',
                    default: '',
                ),
                new InputOption(
                    self::OUTPUT_DIR_OPT,
                    'o',
                    InputOption::VALUE_REQUIRED,
                    'The output directory in which the prefixed code will be dumped.',
                    default: '',
                ),
                new InputOption(
                    self::FORCE_OPT,
                    'f',
                    InputOption::VALUE_NONE,
                    'Deletes any existing content in the output directory without any warning.',
                ),
                new InputOption(
                    self::STOP_ON_FAILURE_OPT,
                    's',
                    InputOption::VALUE_NONE,
                    'Stops on failure.',
                ),
                new InputOption(
                    self::CONTINUE_ON_FAILURE_OPT,
                    mode: InputOption::VALUE_NONE,
                    description: 'Continue on non PHP-Parser parsing failures.',
                ),
                new InputOption(
                    self::CONFIG_FILE_OPT,
                    'c',
                    InputOption::VALUE_REQUIRED,
                    sprintf(
                        'Configuration file. Will use "%s" if found by default.',
                        ConfigurationFactory::DEFAULT_FILE_NAME,
                    ),
                ),
                new InputOption(
                    self::NO_CONFIG_OPT,
                    mode: InputOption::VALUE_NONE,
                    description: 'Do not look for a configuration file.',
                ),
                PhpVersionInputOption::createInputOption(),
            ],
        );
    }

    public function execute(IO $io): int
    {
        $errorIo = $io->getErrorIO();

        $errorIo->newLine();

        ChangeableDirectory::changeWorkingDirectory($io);

        // Only get current working directory _after_ we changed to the desired
        // working directory
        $cwd = getcwd();

        $paths = $this->getPathArguments($io, $cwd);
        $config = $this->retrieveConfig($io, $paths, $cwd);
        $phpVersion = PhpVersionInputOption::getPhpVersion($io);

        $outputDir = $this->canonicalizePath(
            $this->getOutputDir($io, $config),
            $cwd,
        );
        $this->checkOutputDir($errorIo, $outputDir);

        $this->getScoper()->scope(
            $errorIo,
            $config,
            $phpVersion,
            $paths,
            $cwd,
            $outputDir,
            self::getStopOnFailure($errorIo),
        );

        return ExitCode::SUCCESS;
    }

    private static function getStopOnFailure(IO $io): bool
    {
        $stopOnFailure = $io->getTypedOption(self::STOP_ON_FAILURE_OPT)->asBoolean();
        $continueOnFailure = $io->getTypedOption(self::CONTINUE_ON_FAILURE_OPT)->asBoolean();

        if ($stopOnFailure) {
            $io->warning(
                sprintf(
                    'Using the option "%s" is now deprecated. Any non PHP-Parser parsing error will now halt the process. To continue upon non-PHP-Parser parsing errors, use the option "%s".',
                    self::STOP_ON_FAILURE_OPT,
                    self::CONTINUE_ON_FAILURE_OPT,
                ),
            );
        }

        if (true === $stopOnFailure && true === $continueOnFailure) {
            $io->warning(
                sprintf(
                    'Only one of the two options "%s" and "%s" can be used at the same time.',
                    self::STOP_ON_FAILURE_OPT,
                    self::CONTINUE_ON_FAILURE_OPT,
                ),
            );
        }

        return !$continueOnFailure;
    }

    /**
     * @return non-empty-string
     */
    private function getOutputDir(IO $io, Configuration $configuration): string
    {
        $commandOutputDir = $io->getTypedOption(self::OUTPUT_DIR_OPT)->asString();

        if ('' !== $commandOutputDir) {
            return $commandOutputDir;
        }

        return $configuration->getOutputDir() ?? self::DEFAULT_OUTPUT_DIR;
    }

    private function checkOutputDir(IO $io, string $outputDir): void
    {
        if (!$this->fileSystem->exists($outputDir)) {
            return;
        }

        self::checkPathIsWriteable($outputDir);

        $canDeleteFile = self::canDeleteOutputDir($io, $outputDir);

        if (!$canDeleteFile) {
            throw new RuntimeException('Cannot delete the output directory. Interrupting the process.');
        }

        $this->fileSystem->remove($outputDir);
    }

    private static function checkPathIsWriteable(string $path): void
    {
        if (!is_writable($path)) {
            throw new RuntimeException(
                sprintf(
                    'Expected "<comment>%s</comment>" to be writeable.',
                    $path,
                ),
            );
        }
    }

    private static function canDeleteOutputDir(IO $io, string $outputDir): bool
    {
        if ($io->getTypedOption(self::FORCE_OPT)->asBoolean()) {
            return true;
        }

        $question = sprintf(
            is_dir($outputDir)
                ? 'The output directory "<comment>%s</comment>" already exists. Continuing will erase its content, do you wish to proceed?'
                : 'Expected "<comment>%s</comment>" to be a directory but found a file instead. It will be  removed, do you wish to proceed?',
            $outputDir,
        );

        return $io->confirm($question, default: false);
    }

    /**
     * @param list<non-empty-string> $paths
     *
     * @throws InvalidConfigurationValue
     * @throws UnknownConfigurationKey
     */
    private function retrieveConfig(IO $io, array $paths, string $cwd): Configuration
    {
        $configLoader = new ConfigurationLoader(
            $this->getCommandRegistry(),
            $this->fileSystem,
            $this->configFactory,
        );

        return $configLoader->loadConfig(
            $io,
            $io->getTypedOption(self::PREFIX_OPT)->asString(),
            $io->getTypedOption(self::NO_CONFIG_OPT)->asBoolean(),
            $this->getConfigFilePath($io, $cwd),
            ConfigurationFactory::DEFAULT_FILE_NAME,
            $this->init,
            $paths,
            $cwd,
        );
    }

    /**
     * @return non-empty-string|null
     */
    private function getConfigFilePath(IO $io, string $cwd): ?string
    {
        $configFilePath = (string) $io->getTypedOption(self::CONFIG_FILE_OPT)->asNullableString();

        return '' === $configFilePath ? null : $this->canonicalizePath($configFilePath, $cwd);
    }

    /**
     * @return list<non-empty-string> List of absolute canonical paths
     */
    private function getPathArguments(IO $io, string $cwd): array
    {
        return array_map(
            fn (string $path) => $this->canonicalizePath($path, $cwd),
            $io->getTypedArgument(self::PATH_ARG)->asNonEmptyStringList(),
        );
    }

    /**
     * @return non-empty-string Absolute canonical path
     */
    private function canonicalizePath(string $path, string $cwd): string
    {
        $canonicalPath = Path::canonicalize(
            $this->fileSystem->isAbsolutePath($path)
                ? $path
                : $cwd.DIRECTORY_SEPARATOR.$path,
        );

        if ('' === $canonicalPath) {
            throw new InvalidArgumentException('Cannot canonicalize empty path and empty working directory');
        }

        return $canonicalPath;
    }

    private function getScoper(): ConsoleScoper
    {
        return new ConsoleScoper(
            $this->fileSystem,
            $this->application,
            $this->scoperFactory,
            $this->logger,
            $this->patcherLogger,
        );
    }
}
