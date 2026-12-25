<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace TestFixture\StrictGlobalState;

use LogicException;

final class ObjectWhoseCopyCannotBeSerialized
{
    public static ?self $instance = null;
    public static string $value   = 'original';
    private bool $isCopy          = false;

    /**
     * @return array{}
     */
    public function __serialize(): array
    {
        if ($this->isCopy) {
            throw new LogicException;
        }

        return [];
    }

    /**
     * @param array{} $data
     */
    public function __unserialize(array $data): void
    {
        $this->isCopy = true;
    }
}
