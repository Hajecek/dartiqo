<?php

declare(strict_types=1);

use App\Social\SocialMediaStorage;
use App\Social\SocialPhotoStorage;
use App\Social\Stories\StoryCleaner;
use App\Social\Stories\StoryRepository;

/** Úklid prošlých Stories (cron): php scripts/social-stories-cleanup.php */
require dirname(__DIR__) . '/bootstrap.php';

\App\Core\Application::create();
try {
    $cleaner = new StoryCleaner(new StoryRepository(social_db()), new SocialMediaStorage(new SocialPhotoStorage()));
    fwrite(STDOUT, 'Smazáno prošlých Stories: ' . $cleaner->run() . "\n");
} catch (Throwable $e) {
    fwrite(STDERR, 'Chyba úklidu: ' . $e->getMessage() . "\n");
    exit(1);
}
