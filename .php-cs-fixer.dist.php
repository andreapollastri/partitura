<?php

$finder = (new PhpCsFixer\Finder())
    ->in([__DIR__.'/config', __DIR__.'/src', __DIR__.'/tests', __DIR__.'/tools'])
    // The pages of the site and the demo application have a style of their own.
    ->exclude(['docs-site', 'docs-demo'])
    ->append([__FILE__])
;

return (new PhpCsFixer\Config())
    ->setRules([
        '@Symfony' => true,
        'yoda_style' => false,
        'phpdoc_align' => ['align' => 'left'],
        // `@var` before a statement is for PHPStan.
        'phpdoc_to_comment' => ['ignored_tags' => ['var'], 'allow_before_return_statement' => true],
    ])
    ->setFinder($finder)
    // The newest PHP of the suite is often one PHP-CS-Fixer does not know yet.
    ->setUnsupportedPhpVersionAllowed(true)
;
