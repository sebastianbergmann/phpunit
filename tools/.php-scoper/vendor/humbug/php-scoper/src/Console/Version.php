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

use Composer\InstalledVersions;
use Humbug\PhpScoper\NotInstantiable;
use function str_starts_with;
use function substr;

/**
 * @internal
 */
final class Version
{
    use NotInstantiable;

    private const PACKAGE_NAME = 'humbug/php-scoper';

    public static function get(): string
    {
        // Since PHP-Scoper relies on COMPOSER_ROOT_VERSION the version parsed by PackageVersions, we rely on Box
        // placeholders in order to get the right version for the PHAR.
        if (str_starts_with(__FILE__, 'phar:')) {
            return '@git_version_placeholder@';
        }

        $prettyVersion = InstalledVersions::getPrettyVersion(self::PACKAGE_NAME);
        $commitHash = InstalledVersions::getReference(self::PACKAGE_NAME);
        $shortCommitHash = null === $commitHash
            ? 'local'
            : substr($commitHash, 0, 7);

        return $prettyVersion.'@'.$shortCommitHash;
    }
}
