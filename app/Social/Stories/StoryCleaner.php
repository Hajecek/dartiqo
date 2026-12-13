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

    /** Smaže prošlé Stories (soubory i řádky), vrátí počet smazaných řádků. Řádek, jehož soubor nejde smazat, zůstane. */
    public function run(): int
    {
        $deleted = 0;
        $afterId = 0;
        while (true) {
            $rows = $this->stories->expired(gmdate('Y-m-d H:i:s'), self::BATCH, $afterId);
            if ($rows === []) {
                break;
            }
            foreach ($rows as $row) {
                $afterId = max($afterId, (int) $row['id']);
                $paths = array_filter([$row['media_path'] ?? null, $row['poster_path'] ?? null], static fn ($p): bool => $p !== null && $p !== '');
                $left = [];
                foreach ($paths as $path) {
                    // Chybějící soubor nevadí; delete je potichu ignoruje i selhání, proto kontrolujeme výsledek.
                    $this->media->delete((string) $path);
                    if (is_file($this->media->absolute((string) $path))) {
                        $left[] = (string) $path;
                    }
                }
                if ($left !== []) {
                    error_log('Úklid Stories: soubor nejde smazat, řádek ' . (int) $row['id'] . ' zůstává: ' . implode(', ', $left));
                    continue;
                }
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
