<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PHPUnit\Runner\Receipt;

/**
 * The stopOn* setting that ended a test run before every selected test was run.
 *
 * When more than one of these settings is satisfied at the same time, the one
 * that is listed first is the one that is recorded.
 *
 * @no-named-arguments Parameter names are not covered by the backward compatibility promise for PHPUnit
 */
enum StopCondition: string
{
    /**
     * stopOnDefect: an error, a failure, a warning, or a risky test.
     */
    case Defect = 'defect';

    /**
     * stopOnError.
     */
    case Error = 'error';

    /**
     * stopOnFailure.
     */
    case Failure = 'failure';

    /**
     * stopOnWarning.
     */
    case Warning = 'warning';

    /**
     * stopOnRisky.
     */
    case Risky = 'risky';

    /**
     * stopOnDeprecation.
     */
    case Deprecation = 'deprecation';

    /**
     * stopOnNotice.
     */
    case Notice = 'notice';

    /**
     * stopOnIncomplete.
     */
    case Incomplete = 'incomplete';

    /**
     * stopOnSkipped.
     */
    case Skipped = 'skipped';
}
