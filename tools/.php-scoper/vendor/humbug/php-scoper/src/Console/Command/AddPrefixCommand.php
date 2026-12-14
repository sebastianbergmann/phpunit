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

use Fidry\Console\Command\CommandAware;
use Fidry\Console\Command\CommandRegistry;
use Fidry\Console\Command\Configuration as CommandConfiguration;
use Fidry\Console\IO;
use function sprintf;

/**
 * @private
 *
 * @deprecated Use the "scope" command instead.
 */
final readonly class AddPrefixCommand implements CommandAware
{
    private const NAME = 'add-prefix';

    public function __construct(private ScopeCommand $scopeCommand)
    {
    }

    public function getConfiguration(): CommandConfiguration
    {
        $scopeConfiguration = $this->scopeCommand->getConfiguration();

        return new CommandConfiguration(
            self::NAME,
            sprintf(
                'Deprecated: use the "%s" command instead.',
                $scopeConfiguration->getName(),
            ),
            help: '',
            arguments: $scopeConfiguration->getArguments(),
            options: $scopeConfiguration->getOptions(),
        );
    }

    public function setCommandRegistry(CommandRegistry $commandRegistry): void
    {
        $this->scopeCommand->setCommandRegistry($commandRegistry);
    }

    public function execute(IO $io): int
    {
        $io->getErrorIO()->warning(
            sprintf(
                'The command "%s" is deprecated. Use the command "%s" instead.',
                self::NAME,
                $this->scopeCommand->getConfiguration()->getName(),
            ),
        );

        return $this->scopeCommand->execute($io);
    }
}
