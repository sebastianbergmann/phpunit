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
        'PHPUnit\TestFixture\ExecutionOrder\Defects\BarTest::testTwo'   => 7,
        'PHPUnit\TestFixture\ExecutionOrder\Defects\BarTest::testThree' => 8,
        'PHPUnit\TestFixture\ExecutionOrder\Defects\BazTest::testTwo'   => 7,
        'PHPUnit\TestFixture\ExecutionOrder\Defects\BazTest::testThree' => 8,
    ],
    'times' => [
        'PHPUnit\TestFixture\ExecutionOrder\Defects\BarTest::testOne'   => 0.002,
        'PHPUnit\TestFixture\ExecutionOrder\Defects\BarTest::testTwo'   => 0.003,
        'PHPUnit\TestFixture\ExecutionOrder\Defects\BarTest::testThree' => 0,
        'PHPUnit\TestFixture\ExecutionOrder\Defects\BarTest::testFour'  => 0,
        'PHPUnit\TestFixture\ExecutionOrder\Defects\BazTest::testOne'   => 0,
        'PHPUnit\TestFixture\ExecutionOrder\Defects\BazTest::testTwo'   => 0,
        'PHPUnit\TestFixture\ExecutionOrder\Defects\BazTest::testThree' => 0,
        'PHPUnit\TestFixture\ExecutionOrder\Defects\BazTest::testFour'  => 0,
    ],
];
