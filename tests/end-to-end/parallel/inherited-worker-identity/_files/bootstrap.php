<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
\define('PHPUNIT_WORKER_ID_IN_BOOTSTRAP_SCRIPT', \getenv('PHPUNIT_WORKER_ID'));
\define('PHPUNIT_PROCESS_TOKEN_IN_BOOTSTRAP_SCRIPT', \getenv('PHPUNIT_PROCESS_TOKEN'));
