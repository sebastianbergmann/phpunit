--TEST--
phpunit --show-effective-configuration shows paths inside the working directory relative to the working directory, except for the settings
--FILE--
<?php declare(strict_types=1);
$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--log-junit';
$_SERVER['argv'][] = 'build/junit.xml';
$_SERVER['argv'][] = '--show-effective-configuration';

require_once __DIR__ . '/../../../bootstrap.php';

chdir(__DIR__ . '/_files');

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);
--EXPECTF--
PHPUnit %s by Sebastian Bergmann and contributors.

Working directory: %s_files

Executes:
  Bootstrap scripts:
    - bootstrap.php
  Extensions:
    - PHPUnit\TestFixture\ShowEffectiveConfiguration\Extension
    - extensions%eextension.phar
  PHP configuration settings:
    - memory_limit=-1
  Include paths:
    - src
  Test files: 2

Writes:
  Logfile (JUnit XML): build/junit.xml

Settings:
%A
  bootstrap: %s_files%ebootstrap.php
%A
Test files:
  unit:
    - tests%eunit%eExampleTest.php
  integration:
    - tests%eintegration%eIntegrationTest.php (groups: slow, database)

Source files:
  - src%eExample.php
  - src%eGenerated.php

Source files excluded from code coverage:
  - src%eGenerated.php

PHAR extensions:
  - extensions%eextension.phar
