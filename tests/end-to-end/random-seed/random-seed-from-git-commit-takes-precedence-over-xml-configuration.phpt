--TEST--
--random-seed-from-git-commit: random number generators are reseeded when this is disabled in the XML configuration file
--SKIPIF--
<?php declare(strict_types=1);
if (@shell_exec('git --version') === null) {
    print 'skip: Git is not available';
}
--FILE--
<?php declare(strict_types=1);
require __DIR__ . '/../../bootstrap.php';

$directory = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'phpunit-random-seed-from-git-commit-takes-precedence-' . getmypid();

require __DIR__ . '/_files/git-repository.php';

// an empty commit whose hash does not depend on who makes it, and when
createGitRepositoryWithOneCommit($directory);

chdir($directory . DIRECTORY_SEPARATOR . 'repository');

$_SERVER['argv'][] = '--configuration';
$_SERVER['argv'][] = __DIR__ . '/_files/do-not-reseed.xml';
$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--no-progress';
$_SERVER['argv'][] = '--random-seed-from-git-commit';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);

chdir(__DIR__);
removeDirectory($directory);
--EXPECTF--
PHPUnit %s by Sebastian Bergmann and contributors.

Runtime:       PHP %s
Configuration: %sdo-not-reseed.xml
Random Seed:   1021567950564079878

setUpBeforeClass(): 934721991
testOne(): 1581471647
testTwo(): 506608226
provider(): 1786211544
testThree(): 504518720
Time: %s, Memory: %s

OK (3 tests, 3 assertions)
