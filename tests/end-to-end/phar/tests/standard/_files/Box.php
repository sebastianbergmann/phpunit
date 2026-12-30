<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PHPUnit\TestFixture\Phar;

final readonly class Box
{
    private mixed $content;

    public function __construct(mixed $content)
    {
        $this->content = $content;
    }

    public function content(): mixed
    {
        return $this->content;
    }
}
