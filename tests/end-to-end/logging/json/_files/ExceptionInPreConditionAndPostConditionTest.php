<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PHPUnit\TestFixture\Logging\Json;

use Exception;
use PHPUnit\Framework\Attributes\PostCondition;
use PHPUnit\Framework\Attributes\PreCondition;
use PHPUnit\Framework\TestCase;

final class ExceptionInPreConditionAndPostConditionTest extends TestCase
{
    public function testThatIsNotReachedBecausePreConditionRaisesAnException(): void
    {
        $this->assertTrue(true);
    }

    public function testThatPassesBeforePostConditionRaisesAnException(): void
    {
        $this->assertTrue(true);
    }

    #[PreCondition]
    protected function preCondition(): void
    {
        if ($this->name() === 'testThatIsNotReachedBecausePreConditionRaisesAnException') {
            throw new Exception('exception in pre-condition');
        }
    }

    #[PostCondition]
    protected function postCondition(): void
    {
        if ($this->name() === 'testThatPassesBeforePostConditionRaisesAnException') {
            throw new Exception('exception in post-condition');
        }
    }
}
