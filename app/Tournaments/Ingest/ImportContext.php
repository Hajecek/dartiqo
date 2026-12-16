<?php

declare(strict_types=1);

namespace App\Tournaments\Ingest;

/** Odkud kandidát přišel a jak moc se zdroji věří. */
final class ImportContext
{
    public function __construct(
        public readonly string $provider,
        public readonly string $sourceType = 'website',
        public readonly int $trust = 40,
        public readonly string $importMethod = 'provider',
        public readonly ?int $sourceId = null,
        public readonly ?string $externalId = null,
        public readonly ?int $jobId = null,
        public readonly ?int $actorId = null,
        public readonly bool $isTest = false,
        public readonly ?string $posterPath = null,
    ) {
    }
}
