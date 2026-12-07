--TEST--
phpunit --testdox-html: a test method whose prettified name is numeric does not crash the renderer
--FILE--
<?php declare(strict_types=1);
$output = tempnam(sys_get_temp_dir(), __FILE__);

$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = '--no-output';
$_SERVER['argv'][] = '--testdox-html';
$_SERVER['argv'][] = $output;
$_SERVER['argv'][] = \realpath(__DIR__ . '/../../../end-to-end/testdox/_files/numeric-method-name');

require_once __DIR__ . '/../../../bootstrap.php';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);

print file_get_contents($output);

unlink($output);
--EXPECTF--
%A
            <section class="test-class">
                <h2>Numeric Method Name (PHPUnit\TestFixture\TestDox\NumericMethodName\NumericMethodName)</h2>
                <ul>
                    <li class="success">123</li>
                </ul>
            </section>
        </main>
    </body>
</html>
