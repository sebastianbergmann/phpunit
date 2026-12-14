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

namespace Humbug\PhpScoper\Bridge\Symfony\Scoper;

use Humbug\PhpScoper\Scoper\Scoper;
use Humbug\PhpScoper\Symbol\Reflector\SymbolReflector;
use Humbug\PhpScoper\Symbol\SymbolRecorder;
use PhpParser\Node\Name\FullyQualified;
use function array_filter;
use function func_get_args;
use function preg_match as native_preg_match;
use function preg_match_all as native_preg_match_all;
use function str_contains;
use function str_replace;
use function strlen;
use function strpos;
use function substr;

/**
 * Scopes the Symfony XML configuration files.
 *
 * @internal
 */
final readonly class XmlScoper implements Scoper
{
    private const XML_EXTENSION_REGEX = '/\.xml$/i';
    private const NAMESPACE_PATTERN = '/<prototype.*\snamespace="(?:(?<namespace>(?:[^\\\]+(?<separator>\\\(?:\\\)?))))"/';
    private const SINGLE_CLASS_PATTERN = '/(?:(?<singleClass>(?:[\p{L}_][\p{L}_\d]*(?<singleSeparator>\\\(?:\\\)?))):)|(?<class>(?:[\p{L}_][\p{L}_\d]*(?<separator>\\\(?:\\\)?)+)+[\p{L}_\d]+)/u';

    public function __construct(
        private Scoper $decoratedScoper,
        private string $prefix,
        private SymbolReflector $symbolReflector,
        private SymbolRecorder $symbolRecorder,
    ) {
    }

    public function scope(string $filePath, string $contents): string
    {
        if (1 !== native_preg_match(self::XML_EXTENSION_REGEX, $filePath)) {
            return $this->decoratedScoper->scope(...func_get_args());
        }

        $contents = self::scopeClasses(
            $contents,
            $this->prefix,
            $this->symbolReflector,
            $this->symbolRecorder,
        );

        return self::scopeNamespaces(
            $contents,
            $this->prefix,
            $this->symbolReflector,
            $this->symbolRecorder,
        );
    }

    private static function scopeClasses(
        string $contents,
        string $prefix,
        SymbolReflector $symbolReflector,
        SymbolRecorder $symbolRecorder,
    ): string {
        if (1 > native_preg_match_all(self::SINGLE_CLASS_PATTERN, $contents, $matches)) {
            return $contents;
        }

        $contents = self::replaceClasses(
            array_filter($matches['singleClass']),
            array_filter($matches['singleSeparator']),
            $prefix,
            $contents,
            $symbolReflector,
            $symbolRecorder,
        );

        return self::replaceClasses(
            array_filter($matches['class']),
            array_filter($matches['separator']),
            $prefix,
            $contents,
            $symbolReflector,
            $symbolRecorder,
        );
    }

    private static function scopeNamespaces(
        string $contents,
        string $prefix,
        SymbolReflector $symbolReflector,
        SymbolRecorder $symbolRecorder,
    ): string {
        if (1 > native_preg_match_all(self::NAMESPACE_PATTERN, $contents, $matches)) {
            return $contents;
        }

        return self::replaceClasses(
            $matches['namespace'],
            $matches['separator'],
            $prefix,
            $contents,
            $symbolReflector,
            $symbolRecorder,
        );
    }

    /**
     * @param string[] $classes
     * @param string[] $separators
     */
    private static function replaceClasses(
        array $classes,
        array $separators,
        string $prefix,
        string $contents,
        SymbolReflector $symbolReflector,
        SymbolRecorder $symbolRecorder,
    ): string {
        if ([] === $classes) {
            return $contents;
        }

        $scopedContents = '';

        foreach ($classes as $index => $class) {
            $separator = $separators[$index];

            $psr4Service = '"'.$class.$separator.'"';

            if (str_contains($contents, $psr4Service)) {
                $offset = strpos($contents, $psr4Service) + strlen($psr4Service);

                $stringToScope = substr($contents, 0, $offset);
                $contents = substr($contents, $offset);

                $prefixedClass = $prefix.$separator.$class;

                $scopedContents .= $symbolReflector->belongsToExcludedNamespace($class.$separator.'__UnknownService__')
                    ? $stringToScope
                    : str_replace($class, $prefixedClass, $stringToScope);

                continue;
            }

            $offset = strpos($contents, $class) + strlen($class);

            $stringToScope = substr($contents, 0, $offset);
            $contents = substr($contents, $offset);

            $prefixedClass = $prefix.$separator.$class;

            $scopedContents .= $symbolReflector->belongsToExcludedNamespace($class)
                ? $stringToScope
                : str_replace($class, $prefixedClass, $stringToScope);

            if ($symbolReflector->isExposedClass($class)) {
                $symbolRecorder->recordClass(
                    new FullyQualified($class),
                    new FullyQualified($prefixedClass),
                );
            }
        }

        $scopedContents .= $contents;

        return $scopedContents;
    }
}
