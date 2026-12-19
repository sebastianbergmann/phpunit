<?php declare(strict_types=1);

/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
return [
    'defects' => [
        'PHPUnit\TestFixture\ExecutionOrder\Defects\FooTest::testTwo'   => 7,
        'PHPUnit\TestFixture\ExecutionOrder\Defects\FooTest::testThree' => 8,
    ],
    'times' => [
        'PHPUnit\TestFixture\ExecutionOrder\Defects\FooTest::testOne'   => 0,
        'PHPUnit\TestFixture\ExecutionOrder\Defects\FooTest::testTwo'   => 0.001,
        'PHPUnit\TestFixture\ExecutionOrder\Defects\FooTest::testThree' => 0.004,
        'PHPUnit\TestFixture\ExecutionOrder\Defects\FooTest::testFour'  => 0,
    ],
];
