<?php

$finder = PhpCsFixer\Finder::create()
    ->in([__DIR__ . '/src', __DIR__ . '/tests'])
    ->name('*.php');

return (new PhpCsFixer\Config())
    ->setRules([
        '@PSR1' => true,
        '@PSR2' => true,
        '@PSR12' => true,
        '@Symfony' => true,
        // @Symfony includes yoda_style which contradicts PSR's spirit of plain readable code
        'yoda_style' => ['equal' => false, 'identical' => false],
        // @Symfony enforces no spaces around . — override to keep readable spacing
        'concat_space' => ['spacing' => 'one'],
        // @Symfony downcases tag descriptions and strips their trailing period; ours are
        // sentences carrying a unit or a precondition, so keep them readable
        'phpdoc_annotation_without_dot' => false,
        // Explicit additions on top of the above
        'declare_strict_types' => true,
        'strict_param' => true,
        'array_syntax' => ['syntax' => 'short'],
        'ordered_imports' => ['sort_algorithm' => 'alpha'],
        'no_unused_imports' => true,
        'trailing_comma_in_multiline' => ['elements' => ['arrays', 'arguments', 'parameters']],
        'php_unit_method_casing' => ['case' => 'camel_case'],
        'php_unit_test_class_requires_covers' => false,
    ])
    ->setFinder($finder)
    ->setRiskyAllowed(true);
