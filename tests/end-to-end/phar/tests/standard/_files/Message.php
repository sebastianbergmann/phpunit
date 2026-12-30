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

final readonly class Message
{
    private string $text;

    /**
     * @var list<string>
     */
    private array $recipients;

    /**
     * @param list<string> $recipients
     */
    public function __construct(string $text, array $recipients)
    {
        $this->text       = $text;
        $this->recipients = $recipients;
    }

    public function text(): string
    {
        return $this->text;
    }

    /**
     * @return list<string>
     */
    public function recipients(): array
    {
        return $this->recipients;
    }
}
