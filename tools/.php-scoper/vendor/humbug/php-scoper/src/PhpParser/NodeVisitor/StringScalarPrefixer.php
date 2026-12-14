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

namespace Humbug\PhpScoper\PhpParser\NodeVisitor;

use Humbug\PhpScoper\PhpParser\Framework\EnterNodeVisitor;
use Humbug\PhpScoper\PhpParser\NamePrefix;
use Humbug\PhpScoper\PhpParser\NodeVisitor\AttributeAppender\ParentNodeAppender;
use Humbug\PhpScoper\PhpParser\Throwable\UnexpectedParsingScenario;
use Humbug\PhpScoper\Symbol\Reflector\SymbolReflector;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\ArrayItem;
use PhpParser\Node\Const_;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\BinaryOp\Concat;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\MatchArm;
use PhpParser\Node\Name;
use PhpParser\Node\Name\FullyQualified;
use PhpParser\Node\Param;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\StaticVar;
use PhpParser\Node\Stmt\Case_;
use PhpParser\Node\Stmt\Echo_;
use PhpParser\Node\Stmt\EnumCase;
use PhpParser\Node\Stmt\PropertyProperty;
use PhpParser\Node\Stmt\Return_;
use PhpParser\NodeVisitorAbstract;
use function array_filter;
use function array_key_exists;
use function array_values;
use function explode;
use function implode;
use function in_array;
use function ltrim;
use function preg_match as native_preg_match;
use function str_contains;
use function strtolower;

/**
 * Prefixes the string scalar values when appropriate.
 *
 * ```
 * $x = 'Foo\Bar';
 * ```
 *
 * =>
 *
 * ```
 * $x = 'Humbug\Foo\Bar';
 * ```
 *
 * @private
 */
final class StringScalarPrefixer extends NodeVisitorAbstract implements EnterNodeVisitor
{
    private const IGNORED_FUNCTIONS = [
        'date',
        'date_create',
        'date_create_from_format',
        'date_create_immutable',
        'date_create_immutable_from_format',
        'date_format',
        'date_parse_from_format',
        'gmdate',
    ];

    // Function for which we know the argument IS a FQCN
    private const SPECIAL_FUNCTION_NAMES = [
        'call_user_func_array',
        'class_alias',
        'class_exists',
        'define',
        'defined',
        'enum_exists',
        'function_exists',
        'interface_exists',
        'is_a',
        'is_callable',
        'is_subclass_of',
        'method_exists',
        'spl_autoload_register',
        'trait_exists',
    ];

    // Function for which we know the FIRST argument IS a FQCN
    private const SPECIAL_ARRAY_FUNCTION_NAMES = [
        'call_user_func_array',
        'is_callable',
        'spl_autoload_register',
    ];

    private const DATETIME_CLASSES = [
        'datetime',
        'datetimeimmutable',
    ];

    private const CLASS_LIKE_PATTERN = <<<'REGEX'
        /^
            (\\)?               # leading backslash
            (
                [\p{L}_]        # class-like name first character
                [\p{L}_\d]*     # class-like name
                \\              # separator
            )*
            [\p{L}_\d]+         # class-like name
        $/ux
        REGEX;

    private const CONSTANT_FETCH_PATTERN = <<<'REGEX'
        /^
            (\\)?               # leading backslash
            (
                [\p{L}_\d]+     # class-like name
                \\              # separator
            )*
            [\p{L}_\d]+         # class-like name
            ::[\p{L}_\d]+       # constant-like name
        $/ux
        REGEX;

    public function __construct(
        private readonly string $prefix,
        private readonly SymbolReflector $symbolReflector,
        private readonly ExcludedFunctionExistsStringNodeStack $excludedFunctionExistsStringNodeStack,
    ) {
    }

    public static function getEnterNodeTypes(): array
    {
        return [String_::class];
    }

    public function enterNode(Node $node): ?Node
    {
        return $node instanceof String_
            ? $this->prefixStringScalar($node)
            : null;
    }

    private function prefixStringScalar(String_ $string): String_
    {
        if (!(ParentNodeAppender::hasParent($string))
            || (
                1 !== native_preg_match(self::CLASS_LIKE_PATTERN, $string->value)
                && 1 !== native_preg_match(self::CONSTANT_FETCH_PATTERN, $string->value)
            )
        ) {
            return $string;
        }

        $normalizedValue = ltrim($string->value, '\\');

        if ($this->symbolReflector->belongsToExcludedNamespace($string->value)) {
            return $string;
        }

        // From this point either the symbol belongs to the global namespace or
        // the symbol belongs to namespace a non-excluded namespace

        $parentNode = ParentNodeAppender::getParent($string);

        // The string scalar either has a class form or a simple string which
        // can either be a symbol from the global namespace or a completely
        // unrelated string.

        if ($parentNode instanceof Arg) {
            return $this->prefixStringArg($string, $parentNode, $normalizedValue);
        }

        if ($parentNode instanceof ArrayItem) {
            return $this->prefixArrayItemString($string, $parentNode, $normalizedValue);
        }

        if (!(
            $parentNode instanceof Assign
                || $parentNode instanceof Param
                || $parentNode instanceof Const_
                || ($parentNode instanceof Expr && !($parentNode instanceof Concat))
                || $parentNode instanceof PropertyProperty
                || $parentNode instanceof Return_
                || $parentNode instanceof Echo_
                || $parentNode instanceof MatchArm
                || $parentNode instanceof Case_
                || $parentNode instanceof EnumCase
                || $parentNode instanceof StaticVar
        )) {
            return $string;
        }

        // If belongs to the global namespace then we cannot differentiate the
        // value from a symbol and a regular string hence we leave it alone
        return $this->createPrefixedStringIfDoesNotBelongToGlobalNamespace($string);
    }

    private function prefixStringArg(String_ $string, Arg $parentNode, string $normalizedValue): String_
    {
        $callerNode = ParentNodeAppender::getParent($parentNode);

        if ($callerNode instanceof New_) {
            return $this->prefixNewStringArg($string, $callerNode);
        }

        if ($callerNode instanceof FuncCall) {
            return $this->prefixFunctionStringArg($string, $callerNode, $normalizedValue);
        }

        if ($callerNode instanceof StaticCall) {
            return $this->prefixStaticCallStringArg($string, $callerNode);
        }

        // If belongs to the global namespace then we cannot differentiate the value from a symbol and a regular
        // string
        return $this->createPrefixedStringIfDoesNotBelongToGlobalNamespace($string);
    }

    private function prefixNewStringArg(String_ $string, New_ $newNode): String_
    {
        $class = $newNode->class;

        if ($class instanceof Name
            && in_array(strtolower($class->toString()), self::DATETIME_CLASSES, true)
        ) {
            // Value cannot be a class name, hence we should not try to prefix it.
            return $string;
        }

        return $this->createPrefixedStringIfDoesNotBelongToGlobalNamespace($string);
    }

    private function prefixFunctionStringArg(String_ $string, FuncCall $functionNode, string $normalizedValue): String_
    {
        // In the case of a function call, we allow prefixing strings which
        // could be classes belonging to the global namespace in some cases
        $functionName = $functionNode->name instanceof Name ? strtolower((string) $functionNode->name) : null;

        if (in_array($functionName, self::IGNORED_FUNCTIONS, true)) {
            return $string;
        }

        if (!in_array($functionName, self::SPECIAL_FUNCTION_NAMES, true)) {
            return $this->createPrefixedStringIfDoesNotBelongToGlobalNamespace($string);
        }

        if ('function_exists' === $functionName) {
            if ($this->symbolReflector->isFunctionExcluded($normalizedValue)) {
                $this->excludedFunctionExistsStringNodeStack->push($string);

                return $string;
            }

            return $this->createPrefixedString($string);
        }

        $isConstantNode = self::isConstantNode($string);

        if ($isConstantNode) {
            return $this->symbolReflector->isExposedConstant($normalizedValue) || $this->isExcludedSymbol($normalizedValue)
                ? $string
                : $this->createPrefixedString($string);
        }

        if ('define' === $functionName
            && $this->belongsToTheGlobalNamespace($string)
        ) {
            return $string;
        }

        if ('method_exists' === $functionName) {
            $firstArgument = $functionNode->args[0];
            $isFirstArgument = $firstArgument instanceof Arg
                && $firstArgument->value === $string;

            if ($isFirstArgument) {
                return $this->symbolReflector->isClassExcluded($normalizedValue)
                    ? $string
                    : $this->createPrefixedString($string);
            }

            return $string;
        }

        return $this->isExcludedSymbol($normalizedValue)
            ? $string
            : $this->createPrefixedString($string);
    }

    private function prefixStaticCallStringArg(String_ $string, StaticCall $callNode): String_
    {
        $class = $callNode->class;

        if (!($class instanceof Name)) {
            return $this->createPrefixedStringIfDoesNotBelongToGlobalNamespace($string);
        }

        if (!in_array(strtolower($class->toString()), self::DATETIME_CLASSES, true)) {
            return $this->createPrefixedStringIfDoesNotBelongToGlobalNamespace($string);
        }

        if ($callNode->name instanceof Identifier
            && 'createFromFormat' === $callNode->name->toString()
        ) {
            return $string;
        }

        return $this->createPrefixedStringIfDoesNotBelongToGlobalNamespace($string);
    }

    private function prefixArrayItemString(
        String_ $string,
        ArrayItem $parentNode,
        string $normalizedValue,
    ): String_ {
        // ArrayItem can lead to two results: either the string is used for
        // `spl_autoload_register()`, e.g. `spl_autoload_register(['Swift', 'autoload'])`
        // in which case the string `'Swift'` is guaranteed to be class name, or
        // something else in which case a string like `'Swift'` can be anything
        // and cannot be prefixed.
        $arrayItemNode = $parentNode;

        $parentNode = ParentNodeAppender::getParent($parentNode);

        if (!($parentNode instanceof Array_)) {
            return $string;
        }

        $arrayNode = $parentNode;
        $parentNode = ParentNodeAppender::getParent($parentNode);

        if (!($parentNode instanceof Arg)
            || !ParentNodeAppender::hasParent($parentNode)
        ) {
            // If belongs to the global namespace then we cannot differentiate
            // the value from a symbol and a regular string
            return $this->createPrefixedStringIfDoesNotBelongToGlobalNamespace($string);
        }

        $functionNode = ParentNodeAppender::getParent($parentNode);

        if (!($functionNode instanceof FuncCall)) {
            // If belongs to the global namespace then we cannot differentiate
            // the value from a symbol and a regular string
            return $this->createPrefixedStringIfDoesNotBelongToGlobalNamespace($string);
        }

        if (!($functionNode->name instanceof Name)) {
            return $this->createPrefixedStringIfDoesNotBelongToGlobalNamespace($string);
        }

        $functionName = strtolower((string) $functionNode->name);

        return (in_array($functionName, self::SPECIAL_ARRAY_FUNCTION_NAMES, true)
                && array_key_exists(0, $functionNode->args)
                && $parentNode === $functionNode->args[0]
                && array_key_exists(0, $arrayNode->items)
                && $arrayItemNode === $arrayNode->items[0]
                && $arrayItemNode->value === $string
                && !$this->symbolReflector->isClassExcluded($normalizedValue)
        )
            ? $this->createPrefixedString($string)
            : $string;
    }

    private static function isConstantNode(String_ $node): bool
    {
        $parent = ParentNodeAppender::getParent($node);

        if (!($parent instanceof Arg)) {
            throw UnexpectedParsingScenario::create();
        }

        $argParent = ParentNodeAppender::getParent($parent);

        if (!($argParent instanceof FuncCall)) {
            throw UnexpectedParsingScenario::create();
        }

        if (!($argParent->name instanceof Name)
            || !in_array(strtolower((string) $argParent->name), ['define', 'defined'], true)
        ) {
            return false;
        }

        return $parent === $argParent->args[0];
    }

    private function createPrefixedStringIfDoesNotBelongToGlobalNamespace(String_ $string): String_
    {
        // If belongs to the global namespace then we cannot differentiate the value from a symbol and a regular string
        if ($this->belongsToTheGlobalNamespace($string)) {
            return $string;
        }

        return $this->isExcludedSymbol(ltrim($string->value, '\\'))
            ? $string
            : $this->createPrefixedString($string);
    }

    /**
     * For a "Class::member" string, only the class part is checked.
     *
     * Do not treat unknown symbols of a namespace of internal symbols as
     * excluded: see docs/limitations.md#string-values.
     */
    private function isExcludedSymbol(string $normalizedValue): bool
    {
        if (str_contains($normalizedValue, '::')) {
            [$className] = explode('::', $normalizedValue, 2);

            return $this->symbolReflector->isClassExcluded($className);
        }

        return $this->symbolReflector->isClassExcluded($normalizedValue)
            || $this->symbolReflector->isFunctionExcluded($normalizedValue)
            || $this->symbolReflector->isConstantInternal($normalizedValue);
    }

    private function belongsToTheGlobalNamespace(String_ $string): bool
    {
        return $this->symbolReflector->belongsToGlobalNamespace($string->value);
    }

    private function createPrefixedString(String_ $previous): String_
    {
        $previousValueParts = array_values(
            array_filter(
                explode('\\', $previous->value),
            ),
        );

        $previousValue = implode('\\', $previousValueParts);

        // An already prefixed value is still rebuilt, to clean it up (e.g. of
        // its leading backslashes).
        $prefixedValue = NamePrefix::isPrefixed($previousValue, $this->prefix)
            ? $previousValue
            : (string) FullyQualified::concat($this->prefix, $previousValue);

        $string = new String_(
            $prefixedValue,
            $previous->getAttributes(),
        );

        ParentNodeAppender::setParent($string, $string);

        return $string;
    }
}
