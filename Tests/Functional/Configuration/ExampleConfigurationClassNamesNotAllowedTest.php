<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Tests\Functional\Configuration;

/**
 * The example configurations also work with the extension setting
 * `allowClassNames` off: they reference components only by identifier or
 * short name (#230).
 */
class ExampleConfigurationClassNamesNotAllowedTest extends ExampleConfigurationTest
{
    protected array $configurationToUseInTestInstance = [
        'EXTENSIONS' => [
            't3import_export' => [
                'allowClassNames' => '0',
            ],
        ],
    ];
}
