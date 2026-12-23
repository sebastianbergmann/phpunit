--TEST--
The output and the logs for a test class whose tests are divided among workers are those of a sequential run
--FILE--
<?php declare(strict_types=1);
$start = static function (string $directory, array $options): mixed
{
    mkdir($directory);

    return proc_open(
        [
            PHP_BINARY,
            __DIR__ . '/../../../../phpunit',
            '--do-not-record-test-run-history',
            '--no-configuration',
            '--log-junit',
            $directory . '/junit',
            '--log-teamcity',
            $directory . '/teamcity',
            '--testdox-text',
            $directory . '/testdox',
            ...$options,
            __DIR__ . '/_files/DividedTest.php',
        ],
        [
            0 => ['pipe', 'r'],
            1 => ['file', $directory . '/output', 'w'],
            2 => ['file', $directory . '/error', 'w'],
        ],
        $pipes,
    );
};

$read = static function (string $directory): array
{
    $result = [];

    foreach (['junit', 'teamcity', 'testdox', 'output', 'error'] as $file) {
        $result[$file] = preg_replace(
            [
                '/ time="[^"]*"/',
                "/ (duration|flowId)='[^']*'/",
                '/^(Time|Parallel|Random Seed): .*\R/m',
            ],
            '',
            file_get_contents($directory . '/' . $file),
        );

        unlink($directory . '/' . $file);
    }

    rmdir($directory);

    return $result;
};

$optionSets = [
    'no options'     => [],
    'random order'   => ['--random-order', '--random-seed', '1234'],
    'test selection' => ['--filter', 'testProvided'],
    'repeated tests' => ['--repeat', '2'],
    'retried tests'  => ['--retry', '2'],
];

$directory = sys_get_temp_dir() . '/' . uniqid('phpunit_', true);
$processes = [];

mkdir($directory);

foreach ($optionSets as $name => $options) {
    $processes[] = $start($directory . '/' . md5($name) . '-sequential', $options);
    $processes[] = $start($directory . '/' . md5($name) . '-parallel', ['--parallel=3', ...$options]);
}

foreach ($processes as $process) {
    proc_close($process);
}

foreach (array_keys($optionSets) as $name) {
    $sequential = $read($directory . '/' . md5($name) . '-sequential');
    $parallel   = $read($directory . '/' . md5($name) . '-parallel');

    foreach ($sequential as $file => $content) {
        print $name . ', ' . $file . ': ';

        if ($content === $parallel[$file]) {
            print "same\n";
        } else {
            print "different\n" . $content . "\n" . $parallel[$file] . "\n";
        }
    }
}

rmdir($directory);
--EXPECT--
no options, junit: same
no options, teamcity: same
no options, testdox: same
no options, output: same
no options, error: same
random order, junit: same
random order, teamcity: same
random order, testdox: same
random order, output: same
random order, error: same
test selection, junit: same
test selection, teamcity: same
test selection, testdox: same
test selection, output: same
test selection, error: same
repeated tests, junit: same
repeated tests, teamcity: same
repeated tests, testdox: same
repeated tests, output: same
repeated tests, error: same
retried tests, junit: same
retried tests, teamcity: same
retried tests, testdox: same
retried tests, output: same
retried tests, error: same
