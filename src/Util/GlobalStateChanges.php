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

use function array_key_exists;
use function array_keys;
use function is_array;
use function serialize;
use function sprintf;
use function trim;
use ReflectionReference;
use SebastianBergmann\Diff\Differ;
use SebastianBergmann\Diff\Output\UnifiedDiffOutputBuilder;
use Throwable;

/**
 * Describes how a test changed global state.
 *
 * Global state can contain secrets, for instance the environment variables in
 * $_ENV and $_SERVER. This is why only elements that were changed are described,
 * and never the elements next to them.
 *
 * @no-named-arguments Parameter names are not covered by the backward compatibility promise for PHPUnit
 *
 * @internal This class is not covered by the backward compatibility promise for PHPUnit
 */
final readonly class GlobalStateChanges
{
    /**
     * Describes the changes with the values of the elements that were changed.
     *
     * @param array<mixed>     $before
     * @param array<mixed>     $after
     * @param non-empty-string $header
     */
    public static function asDiff(array $before, array $after, string $header): string
    {
        [$before, $after] = self::changedElements($before, $after);

        if ($before === [] && $after === []) {
            return trim($header) . "\nOnly the order of elements, or references between them, changed";
        }

        return trim(
            (new Differ(new UnifiedDiffOutputBuilder($header)))->diff(
                self::export($before),
                self::export($after),
            ),
        );
    }

    /**
     * Describes the changes without the values of the elements that were changed.
     *
     * @param non-empty-string $variable
     * @param array<mixed>     $before
     * @param array<mixed>     $after
     *
     * @return list<non-empty-string>
     */
    public static function asListOfNames(string $variable, array $before, array $after): array
    {
        $changes = [];

        foreach (array_keys($before + $after) as $key) {
            if (!array_key_exists($key, $after)) {
                $change = 'removed';
            } elseif (!array_key_exists($key, $before)) {
                $change = 'added';
            } elseif (!self::isSame($before[$key], $after[$key])) {
                $change = 'changed';
            } else {
                continue;
            }

            $changes[] = sprintf(
                '%s[%s] was %s',
                $variable,
                Exporter::export($key),
                $change,
            );
        }

        if ($changes === [] && !self::isSame($before, $after)) {
            $changes[] = sprintf(
                'Only the order of the elements of %s, or references between them, changed',
                $variable,
            );
        }

        return $changes;
    }

    /**
     * An array can only contain itself by reference. This is why the elements
     * of an array that is referenced are not looked at separately.
     *
     * @param array<mixed> $before
     * @param array<mixed> $after
     *
     * @return array{0: array<mixed>, 1: array<mixed>}
     */
    private static function changedElements(array $before, array $after): array
    {
        $changedBefore = [];
        $changedAfter  = [];

        foreach (array_keys($before + $after) as $key) {
            if (!array_key_exists($key, $after)) {
                $changedBefore[$key] = $before[$key];

                continue;
            }

            if (!array_key_exists($key, $before)) {
                $changedAfter[$key] = $after[$key];

                continue;
            }

            if (self::isSame($before[$key], $after[$key])) {
                continue;
            }

            if (is_array($before[$key]) && is_array($after[$key]) &&
                ReflectionReference::fromArrayElement($before, $key) === null &&
                ReflectionReference::fromArrayElement($after, $key) === null) {
                [$elementsBefore, $elementsAfter] = self::changedElements($before[$key], $after[$key]);

                if ($elementsBefore !== [] || $elementsAfter !== []) {
                    $changedBefore[$key] = $elementsBefore;
                    $changedAfter[$key]  = $elementsAfter;
                }

                continue;
            }

            $changedBefore[$key] = $before[$key];
            $changedAfter[$key]  = $after[$key];
        }

        return [$changedBefore, $changedAfter];
    }

    /**
     * An array without elements is exported on two lines so that the difference
     * between it and an array with elements only consists of these elements.
     *
     * @param array<mixed> $elements
     */
    private static function export(array $elements): string
    {
        if ($elements === []) {
            return "Array &0 [\n]";
        }

        return Exporter::export($elements);
    }

    /**
     * Two copies of an object are never identical. This is why the serialized
     * representations are compared.
     */
    private static function isSame(mixed $before, mixed $after): bool
    {
        try {
            return serialize($before) === serialize($after);
        } catch (Throwable) {
            return false;
        }
    }
}
