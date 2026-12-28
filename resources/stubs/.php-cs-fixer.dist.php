<?php

$finder = (new PhpCsFixer\Finder())
    ->in(__DIR__)
    ->exclude(['var', 'config/secrets'])
    ->notPath([
        'config/bundles.php',
        'config/reference.php',
    ])
;

$config = (new PhpCsFixer\Config())
    ->setRules([
        '@Symfony' => true,
    ])
    ->setFinder($finder)
    ->setCacheFile(__DIR__.'/var/.php-cs-fixer.cache')
;

// PHP-CS-Fixer refuses a PHP newer than the ones it knows, unless it is told to go on (from 3.76).
if (method_exists($config, 'setUnsupportedPhpVersionAllowed')) {
    $config->setUnsupportedPhpVersionAllowed(true);
}

return $config;
