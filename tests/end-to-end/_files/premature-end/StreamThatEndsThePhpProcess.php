<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PHPUnit\TestFixture\PrematureEnd;

/**
 * A stream that ends the PHP process when it is written to: a logfile that
 * is written after the tests were executed can be such a stream.
 */
final class StreamThatEndsThePhpProcess
{
    /**
     * @var ?resource
     */
    public $context;

    public function stream_open(): bool
    {
        return true;
    }

    public function stream_write(): never
    {
        exit(0);
    }

    /**
     * @return array<string, int>
     */
    public function url_stat(): array
    {
        // a directory
        return ['mode' => 0o040777];
    }
}
