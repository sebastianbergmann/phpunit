<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PHPUnit\Runner;

use function array_map;
use function strtolower;
use function usort;

/**
 * @no-named-arguments Parameter names are not covered by the backward compatibility promise for PHPUnit
 *
 * @internal This class is not covered by the backward compatibility promise for PHPUnit
 */
final class HookMethodCollection
{
    private readonly HookMethod $defaultHookMethod;
    private readonly bool $shouldPrepend;

    /**
     * @var non-empty-list<HookMethod>
     */
    private array $hookMethods;

    public static function defaultBeforeClass(): self
    {
        return new self(new HookMethod('setUpBeforeClass', 0), true);
    }

    public static function defaultBefore(): self
    {
        return new self(new HookMethod('setUp', 0), true);
    }

    public static function defaultPreCondition(): self
    {
        return new self(new HookMethod('assertPreConditions', 0), true);
    }

    public static function defaultPostCondition(): self
    {
        return new self(new HookMethod('assertPostConditions', 0), false);
    }

    public static function defaultAfter(): self
    {
        return new self(new HookMethod('tearDown', 0), false);
    }

    public static function defaultAfterClass(): self
    {
        return new self(new HookMethod('tearDownAfterClass', 0), false);
    }

    private function __construct(HookMethod $default, bool $shouldPrepend)
    {
        $this->defaultHookMethod = $default;
        $this->hookMethods       = [$default];
        $this->shouldPrepend     = $shouldPrepend;
    }

    /**
     * @param non-empty-string $methodName
     */
    public function isDefaultHookMethod(string $methodName): bool
    {
        return strtolower($methodName) === strtolower($this->defaultHookMethod->methodName());
    }

    public function add(HookMethod $hookMethod): self
    {
        if ($this->shouldPrepend) {
            $this->hookMethods = [$hookMethod, ...$this->hookMethods];
        } else {
            $this->hookMethods[] = $hookMethod;
        }

        return $this;
    }

    /**
     * @return list<non-empty-string>
     */
    public function methodNamesSortedByPriority(): array
    {
        $hookMethods = $this->hookMethods;

        usort($hookMethods, static fn (HookMethod $a, HookMethod $b): int => $b->priority() <=> $a->priority());

        return array_map(
            static fn (HookMethod $hookMethod): string => $hookMethod->methodName(),
            $hookMethods,
        );
    }
}
