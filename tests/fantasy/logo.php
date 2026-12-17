<?php

declare(strict_types=1);

/**
 * Testy vlastního loga klubu: ověření a převod obrázku, kontrola obsahu (schváleno / čeká / zamítnuto),
 * výměna a odebrání loga, soukromí. Kontrola obsahu je podvržená (bez Safety Shieldu a sítě).
 */

use App\Fantasy\Club\ClubLogos;
use App\Fantasy\Club\LogoModeration;
use App\Fantasy\Community\ShareCards;
use App\Fantasy\Support\FantasyException;
use App\Safety\ModerationState;

/** Kontrola obsahu, která rozhodne hned (APPROVED/REJECTED), nebo nechá logo čekat (PENDING). */
final class FakeLogoModeration implements LogoModeration
{
    /** @var list<array{club: int, path: string}> */
    public array $submitted = [];

    public function __construct(public string $verdict = ModerationState::APPROVED)
    {
    }

    public function assertCanPublish(int $userId): void
    {
    }

    public function submit(int $clubId, int $userId, string $pendingPath): array
    {
        $this->submitted[] = ['club' => $clubId, 'path' => $pendingPath];
        if ($this->verdict !== ModerationState::PENDING) {
            f()->logos($this)->apply($clubId, $this->verdict, $pendingPath);
        }

        return ['state' => $this->verdict, 'moderation' => null];
    }
}

/** Dočasný obrázek (PNG) daných rozměrů. */
function logo_image(int $w = 900, int $h = 600): string
{
    $img = imagecreatetruecolor($w, $h);
    imagefill($img, 0, 0, imagecolorallocate($img, 200, 30, 60));
    $file = tempnam(sys_get_temp_dir(), 'logo') . '.png';
    imagepng($img, $file);

    return $file;
}

function logo_club(int $uid): array
{
    return fantasy_db()->fetch('SELECT * FROM fantasy_clubs WHERE user_id = ?', [$uid]);
}

test('logo: schválené logo je čtverec 512 px, je v payloadu klubu i u ostatních', function (): void {
    game_world();
    game_club(901);
    $mod = new FakeLogoModeration();
    $r = f()->logos($mod)->upload(901, logo_image());
    same(ModerationState::APPROVED, $r['state']);
    same(false, $r['logo_pending']);
    ok(is_string($r['logo']) && str_starts_with($r['logo'], '/api/v1/fantasy/clubs/'), 'adresa loga');
    $club = logo_club(901);
    $file = f()->logos($mod)->absolute((string) $club['logo_path']);
    ok(is_file($file), 'soubor existuje');
    [$w, $h, $type] = getimagesize($file);
    same([512, 512, IMAGETYPE_JPEG], [$w, $h, $type], 'čtverec JPEG');
    same(null, $club['logo_pending_path']);
    same($r['logo'], ShareCards::club($club)['logo'], 'logo i v kartě klubu pro ostatní');
    same($r['logo'], f()->clubs->payload($club, null, null)['logo']);
    // Soubor vidí i ostatní, dokud klub není skrytý
    same($file, f()->logos($mod)->fileFor((int) $club['id'], 999));
});

test('logo: soukromí Nikdo skryje logo ostatním, majitel ho vidí dál', function (): void {
    game_world();
    game_club(902);
    $mod = new FakeLogoModeration();
    f()->logos($mod)->upload(902, logo_image());
    fantasy_db()->query("UPDATE fantasy_clubs SET profile_visibility = 'NOBODY' WHERE user_id = 902");
    $club = logo_club(902);
    same(null, ShareCards::club($club)['logo']);
    same(null, f()->logos($mod)->fileFor((int) $club['id'], 999));
    ok(f()->logos($mod)->fileFor((int) $club['id'], 902) !== null, 'majitel');
    ok(f()->clubs->payload($club, null, null)['logo'] !== null, 'vlastní payload');
});

test('logo: čekající logo ostatní nevidí; po schválení nahradí staré, které se smaže', function (): void {
    game_world();
    game_club(903);
    $ok = new FakeLogoModeration();
    f()->logos($ok)->upload(903, logo_image());
    $old = (string) logo_club(903)['logo_path'];
    $oldFile = f()->logos($ok)->absolute($old);

    $wait = new FakeLogoModeration(ModerationState::PENDING);
    $r = f()->logos($wait)->upload(903, logo_image(400, 400));
    same(true, $r['logo_pending']);
    same($old, (string) logo_club(903)['logo_path'], 'staré logo platí, dokud nové neprojde');
    $pending = $wait->submitted[0]['path'];
    f()->logos($wait)->apply((int) logo_club(903)['id'], ModerationState::APPROVED, $pending);
    same($pending, (string) logo_club(903)['logo_path']);
    same(null, logo_club(903)['logo_pending_path']);
    ok(!is_file($oldFile), 'staré logo smazané');
});

test('logo: schválení starší verze, kterou už nahradilo novější logo, se nepromítne', function (): void {
    game_world();
    game_club(904);
    $wait = new FakeLogoModeration(ModerationState::PENDING);
    f()->logos($wait)->upload(904, logo_image());
    f()->logos($wait)->upload(904, logo_image(300, 300));
    [$first, $second] = [$wait->submitted[0]['path'], $wait->submitted[1]['path']];
    ok(!is_file(f()->logos($wait)->absolute($first)), 'předchozí čekající soubor smazán');
    f()->logos($wait)->apply((int) logo_club(904)['id'], ModerationState::APPROVED, $first);
    same(null, logo_club(904)['logo_path'], 'stará verze se nezveřejní');
    same($second, logo_club(904)['logo_pending_path']);
});

test('logo: zamítnuté logo se smaže a staré zůstane; neplatný soubor neprojde', function (): void {
    game_world();
    game_club(905);
    f()->logos(new FakeLogoModeration())->upload(905, logo_image());
    $old = (string) logo_club(905)['logo_path'];
    $no = new FakeLogoModeration(ModerationState::REJECTED);
    throws(fn () => f()->logos($no)->upload(905, logo_image()), FantasyException::class, 'LOGO_REJECTED');
    same($old, (string) logo_club(905)['logo_path']);
    same(null, logo_club(905)['logo_pending_path']);
    ok(!is_file(f()->logos($no)->absolute($no->submitted[0]['path'])), 'zamítnutý soubor smazán');

    $text = tempnam(sys_get_temp_dir(), 'logo');
    file_put_contents($text, '<?php echo 1;');
    throws(fn () => f()->logos(new FakeLogoModeration())->upload(905, $text), FantasyException::class, 'INVALID_LOGO');
    throws(fn () => f()->logos(new FakeLogoModeration())->upload(906, logo_image()), FantasyException::class, 'NOT_FOUND');
});

test('logo: odebrání a sundání po reportu vrátí klub k emblému', function (): void {
    game_world();
    game_club(907);
    $mod = new FakeLogoModeration();
    f()->logos($mod)->upload(907, logo_image());
    $path = (string) logo_club(907)['logo_path'];
    f()->logos($mod)->apply((int) logo_club(907)['id'], ModerationState::REMOVED, null);
    same(null, logo_club(907)['logo_path'], 'report');
    ok(!is_file(f()->logos($mod)->absolute($path)));

    f()->logos($mod)->upload(907, logo_image());
    f()->logos(new FakeLogoModeration(ModerationState::PENDING))->upload(907, logo_image());
    f()->logos($mod)->remove(907);
    $club = logo_club(907);
    same([null, null], [$club['logo_path'], $club['logo_pending_path']]);
    same(null, f()->clubs->payload($club, null, null)['logo']);
    same('bullseye', $club['emblem_code'], 'emblém zůstává');
});
