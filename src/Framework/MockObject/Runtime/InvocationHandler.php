<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PHPUnit\Framework\MockObject;

use function array_any;
use function array_unique;
use function array_values;
use function in_array;
use function sprintf;
use function strtolower;
use Exception;
use PHPUnit\Framework\AssertionFailedError;
use PHPUnit\Framework\Constraint\Constraint;
use PHPUnit\Framework\InvalidArgumentException;
use PHPUnit\Framework\MockObject\Rule\AnyInvokedCount;
use PHPUnit\Framework\MockObject\Rule\InvocationOrder;
use PHPUnit\Framework\MockObject\Rule\InvokedCount;
use PHPUnit\Framework\MockObject\Rule\MethodName;
use PHPUnit\Framework\MockObject\Runtime\PropertyHook;
use Throwable;

/**
 * @no-named-arguments Parameter names are not covered by the backward compatibility promise for PHPUnit
 *
 * @internal This class is not covered by the backward compatibility promise for PHPUnit
 */
final class InvocationHandler
{
    /**
     * @var list<Matcher>
     */
    private array $matchers = [];

    /**
     * @var array<non-empty-string, Matcher>
     */
    private array $matcherMap = [];

    /**
     * @var list<ConfigurableMethod>
     */
    private readonly array $configurableMethods;

    /**
     * @var class-string
     */
    private readonly string $className;

    /**
     * @var non-empty-string
     */
    private readonly string $displayName;
    private readonly bool $returnValueGeneration;
    private readonly bool $isMockObject;
    private bool $sealed                            = false;
    private ?AssertionFailedError $assertionFailure = null;
    private ?InvocationJournalInternal $journal     = null;

    /**
     * @var ?non-empty-string
     */
    private ?string $journalLabel = null;

    /**
     * @var array<non-empty-string, non-empty-string>
     */
    private array $journalMethodLabels = [];

    /**
     * @param list<ConfigurableMethod> $configurableMethods
     * @param class-string             $className
     * @param ?non-empty-string        $displayName
     */
    public function __construct(array $configurableMethods, string $className, bool $returnValueGeneration, bool $isMockObject = false, ?string $displayName = null)
    {
        if ($displayName === null) {
            $displayName = $className;
        }

        $this->configurableMethods   = $configurableMethods;
        $this->className             = $className;
        $this->displayName           = $displayName;
        $this->returnValueGeneration = $returnValueGeneration;
        $this->isMockObject          = $isMockObject;
    }

    public function isMockObject(): bool
    {
        return $this->isMockObject;
    }

    /**
     * @param ?non-empty-string                         $label
     * @param array<non-empty-string, non-empty-string> $methodLabels
     *
     * @throws EmptyInvocationJournalLabelException
     * @throws InvocationJournalAlreadyRegisteredException
     * @throws MethodCannotBeConfiguredException
     * @throws TestDoubleSealedException
     */
    public function recordInvocationsIn(InvocationJournalInternal $journal, ?string $label, array $methodLabels): void
    {
        if ($this->sealed) {
            throw new TestDoubleSealedException;
        }

        if ($this->journal !== null) {
            throw new InvocationJournalAlreadyRegisteredException;
        }

        if ($label === '') {
            throw new EmptyInvocationJournalLabelException;
        }

        foreach ($methodLabels as $methodName => $methodLabel) {
            if ($methodLabel === '') {
                throw new EmptyInvocationJournalLabelException;
            }

            if (!$this->hasConfigurableMethod($methodName)) {
                throw new MethodCannotBeConfiguredException($methodName);
            }
        }

        if ($label === null) {
            $label = $this->displayName;
        }

        $this->journal             = $journal;
        $this->journalLabel        = $label;
        $this->journalMethodLabels = $methodLabels;
    }

    public function recordsInvocations(): bool
    {
        return $this->journal !== null;
    }

    public function hasInvocationCountRule(): bool
    {
        return array_any(
            $this->matchers,
            static fn (Matcher $matcher): bool => $matcher->hasInvocationCountRule(),
        );
    }

    public function hasParametersRule(): bool
    {
        return array_any(
            $this->matchers,
            static fn (Matcher $matcher): bool => $matcher->hasParametersRule(),
        );
    }

    /**
     * Looks up the match builder with identification $id and returns it.
     *
     * @param non-empty-string $id
     */
    public function lookupMatcher(string $id): ?Matcher
    {
        return $this->matcherMap[$id] ?? null;
    }

    /**
     * Registers a matcher with the identification $id. The matcher can later be
     * looked up using lookupMatcher() to figure out if it has been invoked.
     *
     * @param non-empty-string $id
     *
     * @throws MatcherAlreadyRegisteredException
     */
    public function registerMatcher(string $id, Matcher $matcher): void
    {
        if (isset($this->matcherMap[$id])) {
            throw new MatcherAlreadyRegisteredException($id);
        }

        $this->matcherMap[$id] = $matcher;
    }

    /**
     * @throws TestDoubleSealedException
     */
    public function expects(InvocationOrder $rule): InvocationMocker|InvocationStubber
    {
        if ($this->sealed) {
            throw new TestDoubleSealedException;
        }

        $matcher = new Matcher($rule, $this->className);
        $this->addMatcher($matcher);

        if ($this->isMockObject) {
            return new InvocationMockerImplementation(
                $this,
                $matcher,
                ...$this->configurableMethods,
            );
        }

        return new InvocationStubberImplementation(
            $this,
            $matcher,
            ...$this->configurableMethods,
        );
    }

    /**
     * The matcher is only added once the method name has been configured
     * so that a method that cannot be configured does not leave behind a
     * matcher without a method name rule.
     *
     * @param Constraint|non-empty-string|PropertyHook $constraint
     *
     * @throws InvalidArgumentException
     * @throws MethodCannotBeConfiguredException
     * @throws TestDoubleSealedException
     */
    public function method(Constraint|PropertyHook|string $constraint): InvocationStubber
    {
        if ($this->sealed) {
            throw new TestDoubleSealedException;
        }

        $matcher = new Matcher(new AnyInvokedCount, $this->className);

        if ($this->isMockObject) {
            $stubber = new InvocationMockerImplementation(
                $this,
                $matcher,
                ...$this->configurableMethods,
            );
        } else {
            $stubber = new InvocationStubberImplementation(
                $this,
                $matcher,
                ...$this->configurableMethods,
            );
        }

        $stubber->method($constraint);
        $stubber->markAsCreatedWithoutExplicitExpects();

        $this->addMatcher($matcher);

        return $stubber;
    }

    /**
     * @throws \PHPUnit\Framework\MockObject\Exception
     * @throws Exception
     */
    public function invoke(Invocation $invocation): mixed
    {
        if ($this->journal !== null) {
            $this->journal->record($this->journalLabelFor($invocation->methodName()));
        }

        $exception      = null;
        $hasReturnValue = false;
        $returnValue    = null;

        foreach ($this->matchers as $match) {
            try {
                if ($match->matches($invocation)) {
                    $value = $match->invoked($invocation);

                    if (!$hasReturnValue) {
                        $returnValue    = $value;
                        $hasReturnValue = true;
                    }
                }
            } catch (Exception $e) {
                $exception = $e;

                if ($this->assertionFailure === null && $e instanceof AssertionFailedError) {
                    $this->assertionFailure = $e;
                }
            }
        }

        if ($exception !== null) {
            throw $exception;
        }

        if ($hasReturnValue) {
            return $returnValue;
        }

        if (!$this->returnValueGeneration) {
            if (strtolower($invocation->methodName()) === '__tostring') {
                return '';
            }

            throw new ReturnValueNotConfiguredException($invocation);
        }

        return $invocation->generateReturnValue();
    }

    /**
     * @throws Throwable
     */
    public function verify(): void
    {
        foreach ($this->matchers as $matcher) {
            $matcher->verify();
        }

        if ($this->assertionFailure !== null) {
            throw $this->assertionFailure;
        }
    }

    public function seal(bool $isMockObject): void
    {
        if ($this->sealed) {
            return;
        }

        $this->sealed = true;

        if (!$isMockObject) {
            return;
        }

        $configuredMethods = $this->configuredMethodNames();

        foreach ($this->configurableMethods as $method) {
            if (!in_array($method->name(), $configuredMethods, true)) {
                $matcher = new Matcher(new InvokedCount(0), $this->className);

                $matcher->setMethodNameRule(new MethodName($method->name()));

                $this->addMatcher($matcher);
            }
        }
    }

    public function isSealed(): bool
    {
        return $this->sealed;
    }

    public function hasMatcherWithParametersRuleForMethodName(Matcher $excludeMatcher, string $methodName): bool
    {
        foreach ($this->matchers as $matcher) {
            if ($matcher === $excludeMatcher) {
                continue;
            }

            if (!$matcher->hasMethodNameRule()) {
                continue;
            }

            if (!$matcher->hasParametersRule()) {
                continue;
            }

            if ($matcher->methodNameRule()->matchesName($methodName)) {
                return true;
            }
        }

        return false;
    }

    private function addMatcher(Matcher $matcher): void
    {
        $this->matchers[] = $matcher;
    }

    /**
     * Returns the list of method names that have been configured with expectations.
     * Only considers exact string matches for method names.
     * Methods with any() expectation are considered configured.
     *
     * @return list<non-empty-string>
     */
    private function configuredMethodNames(): array
    {
        $names = [];

        foreach ($this->matchers as $matcher) {
            if (!$matcher->hasMethodNameRule()) {
                continue;
            }

            foreach ($this->configurableMethods as $method) {
                if ($matcher->methodNameRule()->matchesName($method->name())) {
                    $names[] = $method->name();
                }
            }
        }

        return array_values(array_unique($names));
    }

    /**
     * @param non-empty-string $methodName
     *
     * @return non-empty-string
     */
    private function journalLabelFor(string $methodName): string
    {
        if (isset($this->journalMethodLabels[$methodName])) {
            return $this->journalMethodLabels[$methodName];
        }

        return sprintf(
            '%s::%s()',
            $this->journalLabel,
            $methodName,
        );
    }

    /**
     * @param non-empty-string $methodName
     */
    private function hasConfigurableMethod(string $methodName): bool
    {
        return array_any(
            $this->configurableMethods,
            static fn (ConfigurableMethod $method): bool => $method->name() === $methodName,
        );
    }
}
