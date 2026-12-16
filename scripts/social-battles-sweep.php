<?php

declare(strict_types=1);

/**
 * Dart Battle: výzvy po termínu → expired, připomínky naplánovaných zápasů, zaniklé lobby zpět do „přijato“.
 * Daily Duel: duely po termínu se uzavřou (kdo dohrál, vyhrává; nikdo = propadl).
 * Cron každou minutu:  * * * * * php scripts/social-battles-sweep.php
 */

$root = dirname(__DIR__);
require $root . '/bootstrap.php';

App\Core\Application::create();
$service = new App\Social\Messages\MessageService(
    new App\Social\Messages\MessageRepository(social_db()),
    new App\Social\SocialPeople(db())
);
$result = $service->cards()->battles()->sweep() + ['duels' => $service->cards()->duels()->sweep(), 'leagues' => $service->leagues()->sweep()];
App\Social\SocialPush::flush();
echo json_encode($result), "\n";
