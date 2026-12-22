<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
use PHPUnit\TextUI\Configuration\Registry;

// A constant would be preserved, and this has to be recorded in each process
final class RecordedByBootstrapScript
{
    public static ?bool $configurationIsAvailable = null;
    public static ?bool $isChildProcess           = null;
}

RecordedByBootstrapScript::$configurationIsAvailable = new ReflectionProperty(Registry::class, 'instance')->getValue() !== null;
RecordedByBootstrapScript::$isChildProcess           = \defined('PHPUNIT_CHILD_PROCESS');
