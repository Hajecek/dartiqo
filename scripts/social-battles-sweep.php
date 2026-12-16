<?php

declare(strict_types=1);

/**
 * Dart Battle: výzvy po termínu → expired, připomínky naplánovaných zápasů, zaniklé lobby zpět do „přijato“.
 * Cron každou minutu:  * * * * * php scripts/social-battles-sweep.php
 */

$root = dirname(__DIR__);
require $root . '/bootstrap.php';

App\Core\Application::create();
$service = new App\Social\Messages\MessageService(
    new App\Social\Messages\MessageRepository(social_db()),
    new App\Social\SocialPeople(db())
);
$result = $service->cards()->battles()->sweep();
App\Social\SocialPush::flush();
echo json_encode($result), "\n";
