<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PHPUnit\TextUI;

use PHPUnit\TextUI\Configuration\Configuration;

/**
 * The issues that make a test run unsuccessful, after the defaults, the XML
 * configuration file, and the CLI options were applied.
 *
 * @no-named-arguments Parameter names are not covered by the backward compatibility promise for PHPUnit
 *
 * @internal This class is not covered by the backward compatibility promise for PHPUnit
 *
 * @immutable
 */
final readonly class FailurePolicy
{
    private bool $failOnDeprecation;
    private bool $failOnSelfDeprecation;
    private bool $failOnDirectDeprecation;
    private bool $failOnIndirectDeprecation;
    private bool $failOnPhpunitDeprecation;
    private bool $failOnPhpunitNotice;
    private bool $failOnPhpunitWarning;
    private bool $failOnEmptyTestSuite;
    private bool $failOnIncomplete;
    private bool $failOnNotice;
    private bool $failOnRisky;
    private bool $failOnSkipped;
    private bool $failOnWarning;

    public static function from(Configuration $configuration): self
    {
        $failOnDeprecation        = false;
        $failOnPhpunitDeprecation = false;
        $failOnPhpunitNotice      = false;
        $failOnPhpunitWarning     = false;
        $failOnEmptyTestSuite     = false;
        $failOnIncomplete         = false;
        $failOnNotice             = false;
        $failOnRisky              = false;
        $failOnSkipped            = false;
        $failOnWarning            = false;

        if ($configuration->failOnAllIssues()) {
            $failOnDeprecation        = true;
            $failOnPhpunitDeprecation = true;
            $failOnPhpunitNotice      = true;
            $failOnPhpunitWarning     = true;
            $failOnEmptyTestSuite     = true;
            $failOnIncomplete         = true;
            $failOnNotice             = true;
            $failOnRisky              = true;
            $failOnSkipped            = true;
            $failOnWarning            = true;
        }

        if ($configuration->failOnDeprecation()) {
            $failOnDeprecation = true;
        }

        if ($configuration->doNotFailOnDeprecation()) {
            $failOnDeprecation = false;
        }

        $failOnSelfDeprecation     = $failOnDeprecation;
        $failOnDirectDeprecation   = $failOnDeprecation;
        $failOnIndirectDeprecation = $failOnDeprecation;

        if ($configuration->failOnSelfDeprecation()) {
            $failOnSelfDeprecation = true;
        }

        if ($configuration->doNotFailOnSelfDeprecation()) {
            $failOnSelfDeprecation = false;
        }

        if ($configuration->failOnDirectDeprecation()) {
            $failOnDirectDeprecation = true;
        }

        if ($configuration->doNotFailOnDirectDeprecation()) {
            $failOnDirectDeprecation = false;
        }

        if ($configuration->failOnIndirectDeprecation()) {
            $failOnIndirectDeprecation = true;
        }

        if ($configuration->doNotFailOnIndirectDeprecation()) {
            $failOnIndirectDeprecation = false;
        }

        if ($configuration->failOnPhpunitDeprecation()) {
            $failOnPhpunitDeprecation = true;
        }

        if ($configuration->doNotFailOnPhpunitDeprecation()) {
            $failOnPhpunitDeprecation = false;
        }

        if ($configuration->failOnPhpunitNotice()) {
            $failOnPhpunitNotice = true;
        }

        if ($configuration->doNotFailOnPhpunitNotice()) {
            $failOnPhpunitNotice = false;
        }

        if ($configuration->failOnPhpunitWarning()) {
            $failOnPhpunitWarning = true;
        }

        if ($configuration->doNotFailOnPhpunitWarning()) {
            $failOnPhpunitWarning = false;
        }

        if ($configuration->failOnEmptyTestSuite()) {
            $failOnEmptyTestSuite = true;
        }

        if ($configuration->doNotFailOnEmptyTestSuite()) {
            $failOnEmptyTestSuite = false;
        }

        if ($configuration->failOnIncomplete()) {
            $failOnIncomplete = true;
        }

        if ($configuration->doNotFailOnIncomplete()) {
            $failOnIncomplete = false;
        }

        if ($configuration->failOnNotice()) {
            $failOnNotice = true;
        }

        if ($configuration->doNotFailOnNotice()) {
            $failOnNotice = false;
        }

        if ($configuration->failOnRisky()) {
            $failOnRisky = true;
        }

        if ($configuration->doNotFailOnRisky()) {
            $failOnRisky = false;
        }

        if ($configuration->failOnSkipped()) {
            $failOnSkipped = true;
        }

        if ($configuration->doNotFailOnSkipped()) {
            $failOnSkipped = false;
        }

        if ($configuration->failOnWarning()) {
            $failOnWarning = true;
        }

        if ($configuration->doNotFailOnWarning()) {
            $failOnWarning = false;
        }

        return new self(
            $failOnDeprecation,
            $failOnSelfDeprecation,
            $failOnDirectDeprecation,
            $failOnIndirectDeprecation,
            $failOnPhpunitDeprecation,
            $failOnPhpunitNotice,
            $failOnPhpunitWarning,
            $failOnEmptyTestSuite,
            $failOnIncomplete,
            $failOnNotice,
            $failOnRisky,
            $failOnSkipped,
            $failOnWarning,
        );
    }

    private function __construct(bool $failOnDeprecation, bool $failOnSelfDeprecation, bool $failOnDirectDeprecation, bool $failOnIndirectDeprecation, bool $failOnPhpunitDeprecation, bool $failOnPhpunitNotice, bool $failOnPhpunitWarning, bool $failOnEmptyTestSuite, bool $failOnIncomplete, bool $failOnNotice, bool $failOnRisky, bool $failOnSkipped, bool $failOnWarning)
    {
        $this->failOnDeprecation         = $failOnDeprecation;
        $this->failOnSelfDeprecation     = $failOnSelfDeprecation;
        $this->failOnDirectDeprecation   = $failOnDirectDeprecation;
        $this->failOnIndirectDeprecation = $failOnIndirectDeprecation;
        $this->failOnPhpunitDeprecation  = $failOnPhpunitDeprecation;
        $this->failOnPhpunitNotice       = $failOnPhpunitNotice;
        $this->failOnPhpunitWarning      = $failOnPhpunitWarning;
        $this->failOnEmptyTestSuite      = $failOnEmptyTestSuite;
        $this->failOnIncomplete          = $failOnIncomplete;
        $this->failOnNotice              = $failOnNotice;
        $this->failOnRisky               = $failOnRisky;
        $this->failOnSkipped             = $failOnSkipped;
        $this->failOnWarning             = $failOnWarning;
    }

    /**
     * Applies to a deprecation for which it is not known whether it was
     * triggered by first-party code or by third-party code.
     */
    public function failOnDeprecationWithUnknownTrigger(): bool
    {
        return $this->failOnDeprecation;
    }

    public function failOnSelfDeprecation(): bool
    {
        return $this->failOnSelfDeprecation;
    }

    public function failOnDirectDeprecation(): bool
    {
        return $this->failOnDirectDeprecation;
    }

    public function failOnIndirectDeprecation(): bool
    {
        return $this->failOnIndirectDeprecation;
    }

    public function failOnPhpunitDeprecation(): bool
    {
        return $this->failOnPhpunitDeprecation;
    }

    public function failOnPhpunitNotice(): bool
    {
        return $this->failOnPhpunitNotice;
    }

    public function failOnPhpunitWarning(): bool
    {
        return $this->failOnPhpunitWarning;
    }

    public function failOnEmptyTestSuite(): bool
    {
        return $this->failOnEmptyTestSuite;
    }

    public function failOnIncomplete(): bool
    {
        return $this->failOnIncomplete;
    }

    public function failOnNotice(): bool
    {
        return $this->failOnNotice;
    }

    public function failOnRisky(): bool
    {
        return $this->failOnRisky;
    }

    public function failOnSkipped(): bool
    {
        return $this->failOnSkipped;
    }

    public function failOnWarning(): bool
    {
        return $this->failOnWarning;
    }
}
