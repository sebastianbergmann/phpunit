<?php declare(strict_types=1);

require __DIR__ . '/../src/Foo.php';
require __DIR__ . '/../src/NotADriver.php';
require __DIR__ . '/../src/AbstractCustomDriver.php';
require __DIR__ . '/../src/CustomDriver.php';
require __DIR__ . '/../src/CustomDriverWithFilter.php';
require __DIR__ . '/../src/CustomDriverWithFakeData.php';
require __DIR__ . '/../src/CustomDriverThatDoesNotDependOnCompilation.php';
require __DIR__ . '/../src/CustomDriverWithBranchCoverage.php';
require __DIR__ . '/../src/PrintCollectedCodeCoverageSubscriber.php';
require __DIR__ . '/../src/ExtensionThatRequiresCodeCoverageCollection.php';
