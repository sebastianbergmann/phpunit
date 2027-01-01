<?php return array(
    'root' => array(
        'name' => '__root__',
        'pretty_version' => '13.5.x-dev',
        'version' => '13.5.9999999.9999999-dev',
        'reference' => 'c7f6fe00164889c27cfbfd73f051f30136e8a7ee',
        'type' => 'library',
        'install_path' => __DIR__ . '/../../',
        'aliases' => array(),
        'dev' => true,
    ),
    'versions' => array(
        '__root__' => array(
            'pretty_version' => '13.5.x-dev',
            'version' => '13.5.9999999.9999999-dev',
            'reference' => 'c7f6fe00164889c27cfbfd73f051f30136e8a7ee',
            'type' => 'library',
            'install_path' => __DIR__ . '/../../',
            'aliases' => array(),
            'dev_requirement' => false,
        ),
        'friendsofphp/php-cs-fixer' => array(
            'dev_requirement' => true,
            'replaced' => array(
                0 => 'v3.95.33',
            ),
        ),
        'php-cs-fixer/shim' => array(
            'pretty_version' => 'v3.95.33',
            'version' => '3.95.33.0',
            'reference' => '2fce86b6a95bfb2c42f2a8d923da37007f5b0d5e',
            'type' => 'application',
            'install_path' => __DIR__ . '/../php-cs-fixer/shim',
            'aliases' => array(),
            'dev_requirement' => true,
        ),
    ),
);
