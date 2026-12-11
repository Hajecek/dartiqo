<?php

declare(strict_types=1);

namespace App\Social\Stories;

use App\Social\SocialMediaStorage;
use Throwable;

/** Úklid prošlých Stories: smaže soubory i řádky (zobrazení padají kaskádou). */
final class StoryCleaner
{
    public const EVERY = 600;
    public const BATCH = 200;

    public function __construct(
        private readonly StoryRepository $stories,
        private readonly SocialMediaStorage $media,
    ) {
    }

    /** Smaže všechny prošlé Stories, vrátí jejich počet. */
    public function run(): int
    {
        $deleted = 0;
        while (true) {
            $rows = $this->stories->expired(gmdate('Y-m-d H:i:s'), self::BATCH);
            if ($rows === []) {
                break;
            }
            foreach ($rows as $row) {
                // Chybějící soubor nevadí, unlink je potichu ignoruje.
                $this->media->delete($row['media_path'] ?? null);
                $this->media->delete($row['poster_path'] ?? null);
                $this->stories->delete((int) $row['id']);
                $deleted++;
            }
        }

        return $deleted;
    }

    /** Spustí úklid nejvýše jednou za EVERY sekund; chyby jen zaloguje. */
    public function maybeRun(): void
    {
        try {
            if ($this->stories->claimCleanup(gmdate('Y-m-d H:i:s'), self::EVERY)) {
                $this->run();
            }
        } catch (Throwable $e) {
            error_log('Úklid Stories selhal: ' . $e->getMessage());
        }
    }
}
