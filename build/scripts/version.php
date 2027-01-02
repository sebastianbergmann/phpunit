#!/usr/bin/env php
<?php declare(strict_types=1);

require __DIR__ . '/../../vendor/sebastian/version/src/Git.php';
require __DIR__ . '/../../vendor/sebastian/version/src/GitImplementation.php';
require __DIR__ . '/../../vendor/sebastian/version/src/GitBuilder.php';
require __DIR__ . '/../../vendor/sebastian/version/src/Version.php';

use SebastianBergmann\Version\GitBuilder;

$buffer  = \file_get_contents(__DIR__ . '/../../src/Runner/Version.php');
$start   = \strpos($buffer, 'new GitBuilder()->build(\'') + \strlen('new GitBuilder()->build(\'');
$end     = \strpos($buffer, '\'', $start);
$version = \substr($buffer, $start, $end - $start);
$version = new GitBuilder()->build($version, __DIR__ . '/../../');

print $version->asString();
