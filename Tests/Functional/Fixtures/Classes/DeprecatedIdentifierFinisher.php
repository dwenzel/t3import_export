<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Tests\Functional\Fixtures\Classes;

use CPSIT\ImportExportCore\Attribute\AsComponent;
use CPSIT\T3importExport\Component\Finisher\ClearCache;

/**
 * A finisher with a deprecated identifier
 */
#[AsComponent('finisher.test-old@1', deprecated: 'finisher.clear-cache@1')]
final class DeprecatedIdentifierFinisher extends ClearCache {}
