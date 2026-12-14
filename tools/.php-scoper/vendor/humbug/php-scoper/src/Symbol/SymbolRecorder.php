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

namespace Humbug\PhpScoper\Symbol;

use Countable;
use PhpParser\Node\Name\FullyQualified;
use function array_values;
use function class_alias;
use function count;
use function serialize;
use function unserialize;

/**
 * Records the exposed symbols found while scoping for the scoper autoload.
 */
final class SymbolRecorder implements Countable
{
    /**
     * @var array<string, array{string, string}>
     */
    private array $recordedFunctions = [];

    /**
     * @var array<string, array{string, string}>
     */
    private array $recordedClasses = [];

    /**
     * @var array<string, FunctionAliasSignature>
     */
    private array $recordedFunctionSignatures = [];

    /**
     * @param array<array{string|FullyQualified, string|FullyQualified}> $functions
     * @param array<array{string|FullyQualified, string|FullyQualified}> $classes
     * @param array<string, FunctionAliasSignature>                      $functionSignatures
     */
    public static function create(
        array $functions = [],
        array $classes = [],
        array $functionSignatures = [],
    ): self {
        $symbolRecorder = new self();

        foreach ($functions as [$original, $alias]) {
            $symbolRecorder->recordFunction(
                $original instanceof FullyQualified ? $original : new FullyQualified($original),
                $alias instanceof FullyQualified ? $alias : new FullyQualified($alias),
            );
        }

        foreach ($classes as [$original, $alias]) {
            $symbolRecorder->recordClass(
                $original instanceof FullyQualified ? $original : new FullyQualified($original),
                $alias instanceof FullyQualified ? $alias : new FullyQualified($alias),
            );
        }

        foreach ($functionSignatures as $original => $signature) {
            $symbolRecorder->addFunctionSignature($original, $signature);
        }

        return $symbolRecorder;
    }

    /**
     * @param self[] $symbolRecorders
     */
    public static function createFromRegistries(array $symbolRecorders): self
    {
        $symbolRecorder = new self();

        foreach ($symbolRecorders as $symbolRecorderToMerge) {
            $symbolRecorder->merge($symbolRecorderToMerge);
        }

        return $symbolRecorder;
    }

    public static function unserialize(string $serialized): self
    {
        // Not worth testing: allowed_classes only guards against a tampered
        // payload, PHP-Scoper only unserializes the recorders it serialized.
        // @infection-ignore ArrayItemRemoval
        return unserialize(
            $serialized,
            [
                'allowed_classes' => [
                    self::class,
                    FunctionAliasSignature::class,
                    FunctionAliasParameter::class,
                ],
            ],
        );
    }

    public function serialize(): string
    {
        return serialize($this);
    }

    public function merge(self $symbolRecorder): void
    {
        foreach ($symbolRecorder->getRecordedFunctions() as [$original, $alias]) {
            $this->recordedFunctions[$original] = [$original, $alias];
        }

        foreach ($symbolRecorder->getRecordedClasses() as [$original, $alias]) {
            $this->recordedClasses[$original] = [$original, $alias];
        }

        foreach ($symbolRecorder->getRecordedFunctionSignatures() as $original => $signature) {
            $this->addFunctionSignature($original, $signature);
        }
    }

    public function recordFunction(FullyQualified $original, FullyQualified $alias): void
    {
        $this->recordedFunctions[(string) $original] = [(string) $original, (string) $alias];
    }

    /**
     * @return list<array{string, string}>
     */
    public function getRecordedFunctions(): array
    {
        return array_values($this->recordedFunctions);
    }

    public function recordFunctionSignature(FullyQualified $original, FunctionAliasSignature $signature): void
    {
        $this->addFunctionSignature((string) $original, $signature);
    }

    /**
     * @return array<string, FunctionAliasSignature>
     */
    public function getRecordedFunctionSignatures(): array
    {
        return $this->recordedFunctionSignatures;
    }

    public function recordClass(FullyQualified $original, FullyQualified $alias): void
    {
        $this->recordedClasses[(string) $original] = [(string) $original, (string) $alias];
    }

    /**
     * @return array{string, string}|null
     */
    public function getRecordedClass(string $original): ?array
    {
        return $this->recordedClasses[$original] ?? null;
    }

    /**
     * @return list<array{string, string}>
     */
    public function getRecordedClasses(): array
    {
        return array_values($this->recordedClasses);
    }

    public function count(): int
    {
        return count($this->recordedFunctions) + count($this->recordedClasses);
    }

    /**
     * A function declared more than once, e.g. a polyfill declared for each
     * PHP version, can give different signatures. Which one is declared is
     * only known at runtime, so its alias then forwards every argument
     * through its variadic parameter instead.
     */
    private function addFunctionSignature(string $original, FunctionAliasSignature $signature): void
    {
        $recordedSignature = $this->recordedFunctionSignatures[$original] ?? null;

        $this->recordedFunctionSignatures[$original] = null === $recordedSignature || $recordedSignature->equals($signature)
            ? $signature
            : new FunctionAliasSignature();
    }
}

class_alias(SymbolRecorder::class, SymbolsRegistry::class);
