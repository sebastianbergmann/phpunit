<?php declare(strict_types=1);
use PHPUnit\Runner\Phpt\CodeCoverageBootstrapper;
use PHPUnit\TextUI\Configuration\Registry as ConfigurationRegistry;
use PHPUnit\TextUI\Configuration\SourceMapper;

// Code that is run by a child process of the test runner, the bootstrap script or
// a code coverage driver, for instance, can use this constant to find that out.
define('PHPUNIT_CHILD_PROCESS', true);

$__phpunit_composerAutoload = {composerAutoload};
$__phpunit_phar             = {phar};

ob_start();

$GLOBALS['__PHPUNIT_ISOLATION_EXCLUDE_LIST'][] = '{job}';

if ($__phpunit_composerAutoload) {
    require_once $__phpunit_composerAutoload;

    define('PHPUNIT_COMPOSER_INSTALL', $__phpunit_composerAutoload);
} else if ($__phpunit_phar) {
    require $__phpunit_phar;
}

// The configuration is only loaded when a code coverage driver is configured,
// which may need it. The test does not see it: it is reset before the test is
// run, as the test may run PHPUnit itself.
$__phpunit_configuration = null;

if ('{configurationFile}' !== '') {
    ConfigurationRegistry::loadFrom('{configurationFile}');

    $__phpunit_configuration = ConfigurationRegistry::get();

    if ('{sourceMapFile}' !== '') {
        SourceMapper::loadFrom('{sourceMapFile}', $__phpunit_configuration->source());
    }
}

if ('{bootstrap}' !== '') {
    require_once '{bootstrap}';
}

$__phpunit_coverage = CodeCoverageBootstrapper::bootstrap({codeCoverageCacheDirectory}, {branchCoverage}, {pathCoverage}, $__phpunit_configuration);

if ($__phpunit_configuration !== null) {
    ConfigurationRegistry::reset();
}

unset($__phpunit_configuration);

if ($__phpunit_coverage !== null) {
    $__phpunit_coverage->start(__FILE__);
}

register_shutdown_function(
    function() use ($__phpunit_coverage) {
        $output = null;

        if ($__phpunit_coverage !== null) {
            $output = $__phpunit_coverage->stop();
        }

        file_put_contents('{coverageFile}', serialize($output));
    }
);

ob_end_clean();

require '{job}';
