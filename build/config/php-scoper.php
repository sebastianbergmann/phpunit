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
    'prefix' => 'PHPUnitPHAR',

    'exclude-namespaces' => [
        'PHPUnit',

        // The PHAR does not contain any code of Composer: PHPUnit refers to the
        // classes that Composer installs in the project that is tested
        'Composer',
    ],

    'expose-constants' => [
        '/^__PHPUNIT_.+$/'
    ],
];
