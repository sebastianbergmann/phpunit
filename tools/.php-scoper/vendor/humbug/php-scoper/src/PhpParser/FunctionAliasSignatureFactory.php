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

namespace Humbug\PhpScoper\PhpParser;

use Humbug\PhpScoper\PhpParser\Throwable\UnexpectedParsingScenario;
use Humbug\PhpScoper\Symbol\FunctionAliasParameter;
use Humbug\PhpScoper\Symbol\FunctionAliasSignature;
use Humbug\PhpScoper\Symbol\Reflector\SymbolReflector;
use PhpParser\Node;
use PhpParser\Node\ArrayItem;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ConstFetch;
use PhpParser\Node\Expr\UnaryMinus;
use PhpParser\Node\Expr\UnaryPlus;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Name\FullyQualified;
use PhpParser\Node\Param;
use PhpParser\Node\Scalar\Float_;
use PhpParser\Node\Scalar\Int_;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\Function_;
use Psr\Log\LoggerInterface;
use function array_filter;
use function array_keys;
use function array_map;
use function array_slice;
use function array_values;
use function implode;
use function in_array;
use function is_string;
use function max;
use function sprintf;
use function strtolower;

/**
 * Creates the signature the alias of an exposed function needs to pass
 * references through.
 *
 * @private
 */
final readonly class FunctionAliasSignatureFactory
{
    public function __construct(
        private SymbolReflector $reflector,
        private LoggerInterface $logger,
        private string $filePath,
    ) {
    }

    /**
     * Returns null when the alias does not need a signature, so that it
     * forwards every argument through its variadic parameter: when the
     * function has no by-reference parameter and does not return by
     * reference, or when a parameter cannot be copied.
     */
    public function create(Function_ $function, string $functionName): ?FunctionAliasSignature
    {
        $params = self::getParamsUpToTheLastByReferenceOne($function);
        $paramWithUncopiableDefaultValue = $this->findParamWithUncopiableDefaultValue($params);

        if (null !== $paramWithUncopiableDefaultValue) {
            $this->warnOfUncopiableDefaultValue($functionName, $paramWithUncopiableDefaultValue);

            return self::createSignatureWithoutParameters($function);
        }

        if ([] === $params) {
            return self::createSignatureWithoutParameters($function);
        }

        return new FunctionAliasSignature(
            returnsByReference: $function->byRef,
            parameters: array_map(
                fn (int $index) => $this->createParameter($params, $index),
                array_keys($params),
            ),
        );
    }

    private static function createSignatureWithoutParameters(Function_ $function): ?FunctionAliasSignature
    {
        return $function->byRef
            ? new FunctionAliasSignature(returnsByReference: true)
            : null;
    }

    /**
     * @return list<Param>
     */
    private static function getParamsUpToTheLastByReferenceOne(Function_ $function): array
    {
        /**
         * False positive: php-parser always gives the parameters as a list,
         * array_values() only tells PHPStan so.
         * @infection-ignore UnwrapArrayValues
         */
        $params = array_values($function->params);
        $byReferenceIndexes = array_keys(
            array_filter(
                $params,
                static fn (Param $param) => $param->byRef,
            ),
        );

        return [] === $byReferenceIndexes
            ? []
            : array_slice($params, 0, max($byReferenceIndexes) + 1);
    }

    /**
     * @param list<Param> $params
     */
    private function findParamWithUncopiableDefaultValue(array $params): ?Param
    {
        foreach (array_keys($params) as $index) {
            $defaultValue = self::getUsedDefaultValue($params, $index);

            if (null !== $defaultValue && null === $this->printDefaultValue($defaultValue)) {
                return $params[$index];
            }
        }

        return null;
    }

    /**
     * @param list<Param> $params
     */
    private function createParameter(array $params, int $index): FunctionAliasParameter
    {
        $param = $params[$index];
        $defaultValue = self::getUsedDefaultValue($params, $index);

        return new FunctionAliasParameter(
            self::getName($param),
            byReference: $param->byRef,
            variadic: $param->variadic,
            defaultValue: null === $defaultValue ? null : $this->printDefaultValue($defaultValue),
        );
    }

    /**
     * PHP treats an optional parameter followed by a required one as
     * required, so its default value is never used.
     *
     * @param list<Param> $params
     */
    private static function getUsedDefaultValue(array $params, int $index): ?Expr
    {
        /**
         * False positive: including the parameter itself changes nothing.
         * Either it is optional, hence not required, or it is required and
         * has no default value to drop.
         * @infection-ignore DecrementInteger
         */
        $requiredFollowingParams = array_filter(
            array_slice($params, $index + 1),
            self::isRequired(...),
        );

        return [] === $requiredFollowingParams ? $params[$index]->default : null;
    }

    private static function isRequired(Param $param): bool
    {
        return null === $param->default && !$param->variadic;
    }

    private static function getName(Param $param): string
    {
        $name = $param->var instanceof Variable ? $param->var->name : null;

        // Unrealistic: a parameter with a variable variable name, e.g. $$a,
        // is a parse error, so php-parser never produces it.
        // @infection-ignore Throw_
        return is_string($name) ? $name : throw UnexpectedParsingScenario::create();
    }

    private function warnOfUncopiableDefaultValue(string $functionName, Param $param): void
    {
        $line = $param->getStartLine();

        $this->logger->warning(
            sprintf(
                'The alias of the function "%s" does not pass references on: the default value of the parameter $%s (%s:%d) cannot be copied to it.',
                $functionName,
                self::getName($param),
                $this->filePath,
                $line,
            ),
            [
                'file' => $this->filePath,
                'line' => $line,
            ],
        );
    }

    /**
     * Prints only the default values that have the same meaning in the
     * function alias as in the function declaration: the alias may be in a
     * different namespace and has no use statements.
     */
    private function printDefaultValue(Expr $expr): ?string
    {
        return match (true) {
            $expr instanceof Int_, $expr instanceof Float_ => self::getRawValue($expr),
            $expr instanceof String_ => self::printString($expr),
            $expr instanceof UnaryMinus => self::concatenate('-', $this->printDefaultValue($expr->expr)),
            $expr instanceof UnaryPlus => self::concatenate('+', $this->printDefaultValue($expr->expr)),
            $expr instanceof Array_ => $this->printArray($expr),
            $expr instanceof ConstFetch => $this->printConstant($expr),
            default => null,
        };
    }

    private static function printString(String_ $string): ?string
    {
        $isQuoted = in_array(
            $string->getAttribute('kind'),
            [String_::KIND_SINGLE_QUOTED, String_::KIND_DOUBLE_QUOTED],
            true,
        );

        return $isQuoted ? self::getRawValue($string) : null;
    }

    private function printArray(Array_ $array): ?string
    {
        $items = array_map($this->printArrayItem(...), $array->items);

        return in_array(null, $items, true)
            ? null
            : '['.implode(', ', $items).']';
    }

    private function printArrayItem(ArrayItem $item): ?string
    {
        return match (true) {
            $item->unpack => null,
            null === $item->key => $this->printDefaultValue($item->value),
            default => self::concatenate(
                $this->printDefaultValue($item->key),
                ' => ',
                $this->printDefaultValue($item->value),
            ),
        };
    }

    private function printConstant(ConstFetch $constant): ?string
    {
        $name = $constant->name;
        $lowercaseName = strtolower($name->toString());

        return match (true) {
            in_array($lowercaseName, ['true', 'false', 'null'], true) => $lowercaseName,
            // A relative name such as Foo\BAR depends on the namespace it is in.
            !($name instanceof FullyQualified) && !$name->isUnqualified() => null,
            $this->reflector->isConstantInternal($name->toString()) => '\\'.$name->toString(),
            default => null,
        };
    }

    /**
     * Returns null when one of the parts could not be printed.
     */
    private static function concatenate(?string ...$parts): ?string
    {
        return in_array(null, $parts, true)
            ? null
            : implode('', $parts);
    }

    private static function getRawValue(Node $node): ?string
    {
        $rawValue = $node->getAttribute('rawValue');

        return is_string($rawValue)
            ? $rawValue
            : null;
    }
}
