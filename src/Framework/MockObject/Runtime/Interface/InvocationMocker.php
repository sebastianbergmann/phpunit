<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PHPUnit\Framework\MockObject;

interface InvocationMocker extends InvocationStubber
{
    /**
     * Named arguments passed to this method refer to the parameters of the configured method,
     * not to a parameter of this method. This is why this method, and therefore this interface,
     * is not annotated with no-named-arguments while all other methods of this interface are.
     *
     * @see https://github.com/sebastianbergmann/phpunit/issues/6163
     * @see https://github.com/sebastianbergmann/phpunit/issues/7221
     *
     * @return $this
     */
    public function with(mixed ...$arguments): self;

    /**
     * @no-named-arguments Parameter names are not covered by the backward compatibility promise for PHPUnit
     *
     * @return $this
     */
    public function withParameterSetsInOrder(mixed ...$arguments): self;

    /**
     * @no-named-arguments Parameter names are not covered by the backward compatibility promise for PHPUnit
     *
     * @return $this
     */
    public function withParameterSetsInAnyOrder(mixed ...$arguments): self;

    /**
     * @no-named-arguments Parameter names are not covered by the backward compatibility promise for PHPUnit
     *
     * @return $this
     */
    public function withParameterSetsInPartialOrder(mixed ...$arguments): self;

    /**
     * @no-named-arguments Parameter names are not covered by the backward compatibility promise for PHPUnit
     *
     * @return $this
     */
    public function withAnyParameters(): self;

    /**
     * @no-named-arguments Parameter names are not covered by the backward compatibility promise for PHPUnit
     *
     * @param non-empty-string $id
     *
     * @return $this
     *
     * @deprecated https://github.com/sebastianbergmann/phpunit/issues/6537
     */
    public function id(string $id): self;

    /**
     * @no-named-arguments Parameter names are not covered by the backward compatibility promise for PHPUnit
     *
     * @param non-empty-string $id
     *
     * @return $this
     *
     * @deprecated https://github.com/sebastianbergmann/phpunit/issues/6537
     */
    public function after(string $id): self;
}
