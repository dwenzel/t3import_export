<?php

$EM_CONF[$_EXTKEY] = [
    'title' => 'Test extension of t3import_export (test_components)',
    'description' => 'Components of another extension, registered by attribute and by tag',
    'category' => 'misc',
    'state' => 'stable',
    'version' => '1.0.0',
    'constraints' => [
        'depends' => [
            't3import_export' => '',
        ],
        'conflicts' => [],
        'suggests' => [],
    ],
];
