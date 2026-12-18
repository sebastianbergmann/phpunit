<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PHPUnit\Util;

use function array_any;
use function array_unshift;
use function defined;
use function in_array;
use function is_array;
use function is_file;
use function is_string;
use function realpath;
use function sprintf;
use function str_starts_with;
use Generator;
use PHPUnit\Framework\Exception;
use PHPUnit\Framework\PhptAssertionFailedError;
use Throwable;

/**
 * @no-named-arguments Parameter names are not covered by the backward compatibility promise for PHPUnit
 *
 * @internal This class is not covered by the backward compatibility promise for PHPUnit
 */
final readonly class Filter
{
    /**
     * @throws Exception
     */
    public static function stackTraceFromThrowableAsString(Throwable $t, bool $unwrap = true): string
    {
        $buffer = '';

        foreach (self::printableFrames(self::framesOf($t, $unwrap)) as $frame) {
            $buffer .= $frame . "\n";
        }

        return $buffer;
    }

    /**
     * Returns the first line of the stack trace that is returned for a
     * throwable by stackTraceFromThrowableAsString(), without its line break,
     * or null when that stack trace is empty. The frames after the first one
     * are not looked at.
     *
     * @throws Exception
     *
     * @return ?non-empty-string
     */
    public static function firstFrameFromThrowableAsString(Throwable $t, bool $unwrap = true): ?string
    {
        foreach (self::printableFrames(self::framesOf($t, $unwrap)) as $frame) {
            return $frame;
        }

        return null;
    }

    /**
     * Returns the lines of the stack trace that is returned for a throwable
     * by stackTraceFromThrowableAsString(), one at a time and without their
     * line breaks, for code that looks at every frame of a stack trace that
     * can be deep, as for an error of the call stack limit, without building
     * the stack trace as a string.
     *
     * @throws Exception
     *
     * @return Generator<int, non-empty-string>
     */
    public static function framesFromThrowableAsStrings(Throwable $t, bool $unwrap = true): Generator
    {
        return self::printableFrames(self::framesOf($t, $unwrap));
    }

    /**
     * @throws Exception
     *
     * @return list<array{file?: string, line?: int, ...}>
     */
    private static function framesOf(Throwable $t, bool $unwrap): array
    {
        if ($t instanceof PhptAssertionFailedError) {
            $stackTrace = $t->syntheticTrace();
            $file       = $t->syntheticFile();
            $line       = $t->syntheticLine();
        } elseif ($t instanceof Exception) {
            $stackTrace = $t->getSerializableTrace();
            $file       = $t->getFile();
            $line       = $t->getLine();
        } else {
            if ($unwrap && $t->getPrevious() !== null) {
                $t = $t->getPrevious();
            }

            $stackTrace = $t->getTrace();
            $file       = $t->getFile();
            $line       = $t->getLine();
        }

        if (!self::frameExists($stackTrace, $file, $line)) {
            array_unshift(
                $stackTrace,
                ['file' => $file, 'line' => $line],
            );
        }

        return $stackTrace;
    }

    /**
     * @param list<array{file?: string, line?: int, ...}> $frames
     *
     * @return Generator<int, non-empty-string>
     */
    private static function printableFrames(array $frames): Generator
    {
        $prefix      = false;
        $excludeList = new ExcludeList;

        if (defined('__PHPUNIT_PHAR__') && is_string(__PHPUNIT_PHAR__)) {
            // @codeCoverageIgnoreStart
            $prefix = 'phar://' . __PHPUNIT_PHAR__ . '/';
            // @codeCoverageIgnoreEnd
        }

        // @see https://github.com/sebastianbergmann/phpunit/issues/4033
        if (isset($GLOBALS['_SERVER']) && is_array($GLOBALS['_SERVER']) && isset($GLOBALS['_SERVER']['SCRIPT_NAME']) && is_string($GLOBALS['_SERVER']['SCRIPT_NAME'])) {
            $script = realpath($GLOBALS['_SERVER']['SCRIPT_NAME']);
        } else {
            // @codeCoverageIgnoreStart
            $script = '';
            // @codeCoverageIgnoreEnd
        }

        // whether the frames of a file are printed is decided once per file,
        // as a stack trace can have thousands of frames in the same files
        $printable = [];

        foreach ($frames as $frame) {
            if (!isset($frame['file'])) {
                continue;
            }

            $file = $frame['file'];

            if (!isset($printable[$file])) {
                $printable[$file] = self::shouldPrintFramesOf($file, $prefix, $script, $excludeList);
            }

            if ($printable[$file]) {
                yield sprintf(
                    '%s:%s',
                    $file,
                    $frame['line'] ?? '?',
                );
            }
        }
    }

    private static function shouldPrintFramesOf(string $file, false|string $prefix, false|string $script, ExcludeList $excludeList): bool
    {
        $fileIsNotPrefixed = $prefix === false || !str_starts_with($file, $prefix);

        return $fileIsNotPrefixed &&
               $file !== $script &&
               self::fileIsExcluded($file, $excludeList) &&
               is_file($file);
    }

    private static function fileIsExcluded(string $file, ExcludeList $excludeList): bool
    {
        return (!isset($GLOBALS['__PHPUNIT_ISOLATION_EXCLUDE_LIST']) ||
                !is_array($GLOBALS['__PHPUNIT_ISOLATION_EXCLUDE_LIST']) ||
                $GLOBALS['__PHPUNIT_ISOLATION_EXCLUDE_LIST'] === [] ||
                !in_array($file, $GLOBALS['__PHPUNIT_ISOLATION_EXCLUDE_LIST'], true)) &&
                !$excludeList->isExcluded($file);
    }

    /**
     * @param list<array{file?: string, line?: int, ...}> $trace
     */
    private static function frameExists(array $trace, string $file, int $line): bool
    {
        return array_any(
            $trace,
            static fn (array $frame): bool => isset($frame['file'], $frame['line']) && $frame['file'] === $file && $frame['line'] === $line,
        );
    }
}
