<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PHPUnit\Runner\IssueTriggerResolver;

use function class_exists;
use Composer\Autoload\ClassLoader;
use ReflectionClass;

/**
 * @no-named-arguments Parameter names are not covered by the backward compatibility promise for PHPUnit
 *
 * @internal This class is not covered by the backward compatibility promise for PHPUnit
 */
final class DefaultResolver implements Resolver
{
    /**
     * @param list<array{function: string, line?: int, file?: string, class?: class-string, type?: '->'|'::', args?: list<mixed>, object?: object}> $trace
     */
    public function resolve(array $trace, string $message): Resolution
    {
        $callee = null;

        if (isset($trace[0]['file']) && $trace[0]['file'] !== '') {
            $callee = $trace[0]['file'];
        }

        $position   = $this->callerFramePosition($trace);
        $caller     = null;
        $callerLine = null;

        if (isset($trace[$position]['file']) && $trace[$position]['file'] !== '') {
            $caller = $trace[$position]['file'];

            if (isset($trace[$position]['line']) && $trace[$position]['line'] > 0) {
                $callerLine = $trace[$position]['line'];
            }
        }

        return new Resolution($callee, $caller, $callerLine);
    }

    /**
     * A deprecation that is triggered outside of a function or method, usually
     * because the class that is declared in the same file is deprecated, is
     * triggered when Composer's class loader loads this file. The caller is
     * then not the class loader but the code that uses the class.
     *
     * The frame for the call of the class loader does not have a file when the
     * class loader is called by a function of PHP, class_exists() for instance.
     *
     * @param list<array{function: string, line?: int, file?: string, class?: class-string, type?: '->'|'::', args?: list<mixed>, object?: object}> $trace
     *
     * @return positive-int
     */
    private function callerFramePosition(array $trace): int
    {
        $position = 1;

        if (!isset($trace[$position]['file']) || !$this->isComposerClassLoader($trace[$position]['file'])) {
            return $position;
        }

        do {
            $position++;
        } while (isset($trace[$position]) && (!isset($trace[$position]['file']) || $this->isComposerClassLoader($trace[$position]['file'])));

        return $position;
    }

    private function isComposerClassLoader(string $file): bool
    {
        return class_exists(ClassLoader::class, false) && new ReflectionClass(ClassLoader::class)->getFileName() === $file;
    }
}
