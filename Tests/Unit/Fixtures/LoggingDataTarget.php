<?php

namespace CPSIT\T3importExport\Tests\Unit\Fixtures;

use CPSIT\T3importExport\LoggingInterface;
use CPSIT\T3importExport\Persistence\DataTargetInterface;

class LoggingDataTarget implements DataTargetInterface, LoggingInterface
{
    public function getMessages()
    {
        return [];
    }

    public function getAndPurgeMessages(): array
    {
        return [];
    }

    public function persist($object, array $configuration = null)
    {
    }

    public function persistAll($result = null, array $configuration = null)
    {
    }
}
