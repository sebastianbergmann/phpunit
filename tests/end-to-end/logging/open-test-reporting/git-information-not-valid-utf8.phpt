--TEST--
phpunit --log-otr /path/to/logfile --include-git-information (name of branch and URL of origin are not valid UTF-8)
--SKIPIF--
<?php declare(strict_types=1);
if (DIRECTORY_SEPARATOR === '\\') {
    print 'skip: the files of a Git repository are read-only, which prevents their removal on Windows' . PHP_EOL;
}
--FILE--
<?php declare(strict_types=1);
use function PHPUnit\TestFixture\validate_and_print;

require __DIR__ . '/../../../bootstrap.php';
require __DIR__ . '/validate_and_print.php';

$repository = sys_get_temp_dir() . '/phpunit-otr-git-information-not-valid-utf8-' . getmypid();

exec('rm -rf ' . escapeshellarg($repository));
mkdir($repository);
chdir($repository);

exec('git init --quiet');
exec('git -c user.name=test -c user.email=test@example.org -c commit.gpgsign=false commit --quiet --allow-empty --message=test');

// The branch is written to these files directly because not every filesystem
// supports the name of the file that Git would otherwise create for it
file_put_contents('.git/packed-refs', trim((string) shell_exec('git rev-parse HEAD')) . " refs/heads/invalid-\x80-branch\n");
file_put_contents('.git/HEAD', "ref: refs/heads/invalid-\x80-branch\n");
file_put_contents('.git/config', "[remote \"origin\"]\n\turl = https://example.org/invalid-\x80-url\n", FILE_APPEND);

$logfile = tempnam(sys_get_temp_dir(), 'otr');

(new PHPUnit\TextUI\Application)->run([
    $_SERVER['argv'][0],
    '--do-not-record-test-run-history',
    '--no-configuration',
    '--no-output',
    '--log-otr',
    $logfile,
    '--include-git-information',
    __DIR__ . '/../../../_files/InvalidUtf8DataSetNameTest.php',
]);

validate_and_print($logfile);

unlink($logfile);
chdir(__DIR__);
exec('rm -rf ' . escapeshellarg($repository));
--EXPECTF--
%A
  <git:repository originUrl="https://example.org/invalid-?-url"/>
  <git:branch>invalid-?-branch</git:branch>
  <git:commit>%s</git:commit>
  <git:status clean="true"><![CDATA[]]></git:status>
%A
