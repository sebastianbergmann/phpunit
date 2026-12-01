<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PHPUnit\TestFixture;

use const JSON_PRESERVE_ZERO_FRACTION;
use const JSON_PRETTY_PRINT;
use const JSON_THROW_ON_ERROR;
use const JSON_UNESCAPED_SLASHES;
use const PHP_EOL;
use function array_key_exists;
use function assert;
use function file_get_contents;
use function is_array;
use function json_decode;
use function json_encode;
use function str_ends_with;
use function substr;
use function substr_count;

/**
 * Prints the result of a test run that was logged in JSON format in a form
 * that can be compared line by line.
 *
 * What was run is the same for every test and is left out, so that the
 * expectation of a test shows what the test is about.
 */
function print_result(string $logfile): void
{
    $contents = file_get_contents($logfile);

    assert($contents !== false);

    if (substr_count($contents, "\n") !== 1 || !str_ends_with($contents, PHP_EOL)) {
        print 'The logfile does not contain exactly one line:' . PHP_EOL . PHP_EOL . $contents . PHP_EOL;

        return;
    }

    $document = json_decode(substr($contents, 0, -1), true, 512, JSON_THROW_ON_ERROR);

    assert(is_array($document));

    if (!array_key_exists('invocation', $document)) {
        print 'The document does not say what was run' . PHP_EOL;
    }

    unset($document['invocation']);

    print json_encode($document, JSON_PRESERVE_ZERO_FRACTION | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES) . PHP_EOL;
}
