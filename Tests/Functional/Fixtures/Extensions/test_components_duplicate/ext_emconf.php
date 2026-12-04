<?php

$EM_CONF[$_EXTKEY] = [
    'title' => 'Test extension of t3import_export (test_components_duplicate)',
    'description' => 'Registers an identifier of test_components a second time',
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
