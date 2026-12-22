<?php declare(strict_types=1);

require __DIR__ . '/../src/Covered.php';
require __DIR__ . '/../src/DriverThatReportsFilesOfFilter.php';

// The configuration is available to the bootstrap script
define('CONFIGURED_CODE_COVERAGE_DRIVER', PHPUnit\TextUI\Configuration\Registry::get()->coverageDriver());
