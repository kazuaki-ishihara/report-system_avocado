<?php

declare(strict_types=1);

use PhpCsFixer\Config;
use PhpCsFixer\Finder;

$finder = Finder::create()
    ->in([
        __DIR__ . '/src',
        __DIR__ . '/tests',
        __DIR__ . '/tools',
        __DIR__ . '/public',
    ])
    ->name('*.php')
    ->notPath('vendor');

return (new Config())
    // declare_strict_types はリスク付きルールだが、プロジェクト規約（declare(strict_types=1)）で必須のため許可する。
    ->setRiskyAllowed(true)
    ->setRules([
        '@PER-CS' => true,
        'declare_strict_types' => true,
    ])
    ->setFinder($finder);
