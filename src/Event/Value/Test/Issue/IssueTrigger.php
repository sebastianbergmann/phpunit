<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PHPUnit\Event\Code\IssueTrigger;

use function sprintf;

/**
 * @immutable
 *
 * @no-named-arguments Parameter names are not covered by the backward compatibility promise for PHPUnit
 */
final readonly class IssueTrigger
{
    private ?Code $callee;
    private ?Code $caller;

    /**
     * @var ?non-empty-string
     */
    private ?string $callerFile;

    /**
     * @var ?positive-int
     */
    private ?int $callerLine;

    /**
     * @param ?non-empty-string $callerFile
     * @param ?positive-int     $callerLine
     *
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    public static function from(?Code $callee, ?Code $caller, ?string $callerFile = null, ?int $callerLine = null): self
    {
        return new self($callee, $caller, $callerFile, $callerLine);
    }

    /**
     * @param ?non-empty-string $callerFile
     * @param ?positive-int     $callerLine
     */
    private function __construct(?Code $callee, ?Code $caller, ?string $callerFile, ?int $callerLine)
    {
        $this->callee     = $callee;
        $this->caller     = $caller;
        $this->callerFile = $callerFile;
        $this->callerLine = $callerLine;
    }

    /**
     * An issue is triggered in first-party code or in test code.
     */
    public function isSelf(): bool
    {
        return $this->callee !== null && $this->callee->isFirstPartyOrTest();
    }

    /**
     * First-party code triggers an issue in third-party code.
     */
    public function isDirect(): bool
    {
        return $this->caller !== null && $this->caller->isFirstPartyOrTest() &&
               $this->callee !== null && $this->callee->isThirdPartyOrPhpunitOrPhp();
    }

    /**
     * Third-party code triggers an issue.
     */
    public function isIndirect(): bool
    {
        return $this->caller !== null && $this->caller->isThirdPartyOrPhpunitOrPhp() &&
               $this->callee !== null && $this->callee->isThirdPartyOrPhpunitOrPhp();
    }

    public function isUnknown(): bool
    {
        return !$this->isSelf() && !$this->isDirect() && !$this->isIndirect();
    }

    /**
     * @return non-empty-string
     */
    public function callerAsString(): string
    {
        return $this->codeAsString($this->caller);
    }

    /**
     * @return non-empty-string
     */
    public function calleeAsString(): string
    {
        return $this->codeAsString($this->callee);
    }

    /**
     * The file that has the code that called the code that triggered the issue.
     *
     * This is only known for an issue that was triggered using E_USER_DEPRECATED
     * and that was not triggered by code that was called by PHPUnit.
     *
     * @return ?non-empty-string
     */
    public function callerFile(): ?string
    {
        return $this->callerFile;
    }

    /**
     * The line of callerFile() from which the code that triggered the issue was
     * called. It can be unknown when callerFile() is known.
     *
     * @return ?positive-int
     */
    public function callerLine(): ?int
    {
        return $this->callerLine;
    }

    /**
     * @return non-empty-string
     */
    public function asString(): string
    {
        if ($this->callee === null || $this->caller === null) {
            return 'unknown if issue was triggered in first-party code or third-party code';
        }

        return sprintf(
            'issue triggered by %s calling into %s',
            $this->caller->value,
            $this->callee->value,
        );
    }

    /**
     * @return non-empty-string
     */
    private function codeAsString(?Code $code): string
    {
        if ($code === null) {
            return 'unknown';
        }

        return $code->value;
    }
}
