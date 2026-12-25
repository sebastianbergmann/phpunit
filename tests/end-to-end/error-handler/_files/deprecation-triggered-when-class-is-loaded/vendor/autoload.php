<?php declare(strict_types=1);
use Composer\Autoload\ClassLoader;

require __DIR__ . '/trigger_deprecation.php';

$classLoader = new ClassLoader;

$classLoader->addPsr4('PHPUnit\\TestFixture\\ErrorHandler\\DeprecationTriggeredWhenClassIsLoaded\\', [__DIR__ . '/../src', __DIR__]);
$classLoader->register();
