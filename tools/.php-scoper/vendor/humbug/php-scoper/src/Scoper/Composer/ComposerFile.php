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

namespace Humbug\PhpScoper\Scoper\Composer;

use stdClass;

/**
 * A decoded Composer file. The contents are scoped in place.
 *
 * @internal
 */
final readonly class ComposerFile
{
    public function __construct(
        public ComposerFileType $type,
        public string $path,
        public stdClass $contents,
    ) {
    }

    /**
     * @return list<stdClass> The packages the file describes: the file itself
     *                        for a `composer.json`, its entries otherwise
     */
    public function getPackages(): array
    {
        return match ($this->type) {
            ComposerFileType::ComposerJson => [$this->contents],
            ComposerFileType::InstalledJson => $this->contents->packages,
        };
    }
}
