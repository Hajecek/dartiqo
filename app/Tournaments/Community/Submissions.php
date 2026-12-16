<?php

declare(strict_types=1);

namespace App\Tournaments\Community;

use App\Safety\Media\ImageInspector;
use App\Tournaments\Ingest\Deduplicator;
use App\Tournaments\Ingest\Facts;
use App\Tournaments\Ingest\ImportContext;
use App\Tournaments\Radar\DiscoveryResult;
use App\Tournaments\Radar\ProviderUnavailable;
use App\Tournaments\Radar\Providers\PosterVisionProvider;
use App\Tournaments\Radar\Providers\WebsiteImportProvider;
use App\Tournaments\Support\SafeHttp;
use App\Tournaments\TournamentHub;
use InvalidArgumentException;

/**
 * Turnaj od hráče: AI Poster Scan (fotka, screenshot, PDF), import z URL a ruční formulář.
 * Výsledkem je předvyplněný formulář; po odeslání deduplikace a vždy ruční schválení adminem.
 */
final class Submissions
{
    private const MAX_PDF = 8 * 1024 * 1024;

    public function __construct(private readonly TournamentHub $hub, private readonly string $storage)
    {
    }

    /** @return array{facts: array<string, mixed>, posterToken: string, notice: ?string} */
    public function scanPoster(int $userId, string $tmp): array
    {
        $this->hub->rates->hit('u' . $userId, 'poster_scan', $this->hub->settings->int('poster_scans_per_day'), 86400);
        $mime = (string) (new \finfo(FILEINFO_MIME_TYPE))->file($tmp);
        if ($mime === 'application/pdf') {
            if (filesize($tmp) > self::MAX_PDF || file_get_contents($tmp, false, null, 0, 5) !== '%PDF-') {
                throw new InvalidArgumentException('PDF může mít nejvýše 8 MB.');
            }
            $stored = $this->store($userId, $tmp, 'pdf');
        } else {
            ImageInspector::assertSafeUpload($tmp, 12 * 1024 * 1024);
            $stored = $this->store($userId, $tmp, 'jpg');
            $mime = 'image/jpeg';
        }
        if (!$this->hub->providers->usable('poster_vision')) {
            return ['facts' => self::empty(), 'posterToken' => $stored, 'notice' => 'Automatické čtení plakátů je vypnuté. Vyplň údaje ručně.'];
        }
        /** @var PosterVisionProvider $vision */
        $vision = $this->hub->providers->get('poster_vision');
        try {
            $raw = $vision->scan($this->path($stored), $mime);
        } catch (ProviderUnavailable $e) {
            return ['facts' => self::empty(), 'posterToken' => $stored, 'notice' => 'Plakát se nepodařilo přečíst. Vyplň údaje ručně.'];
        }
        try {
            $facts = Facts::normalize($raw);
        } catch (InvalidArgumentException) {
            $facts = Facts::normalize(['title' => 'Turnaj'] + $raw);
            $facts['title'] = null;
        }

        return ['facts' => self::form($facts), 'posterToken' => $stored, 'notice' => 'Zkontroluj a oprav údaje. Co na plakátu není, nech prázdné.'];
    }

    /** @return array{facts: array<string, mixed>, candidates: list<array<string, mixed>>, notice: ?string} */
    public function fromUrl(int $userId, string $url): array
    {
        $this->hub->rates->hit('u' . $userId, 'url_import', 20, 86400);
        $url = trim($url);
        if (Facts::url($url) === null) {
            throw new InvalidArgumentException('Zadej platnou adresu začínající http(s).');
        }
        SafeHttp::assertPublicUrl($url);
        if (DiscoveryResult::sourceType($url) !== 'website') {
            return ['facts' => self::form(['source_url' => $url] + self::empty()), 'candidates' => [], 'notice' => 'Facebook bez přihlášení číst nejde. Nahraj screenshot události nebo vyplň údaje ručně.'];
        }
        /** @var WebsiteImportProvider $web */
        $web = $this->hub->providers->get('website_import');
        try {
            $result = $web->fetch($url, 20);
        } catch (ProviderUnavailable $e) {
            return ['facts' => self::form(['source_url' => $url] + self::empty()), 'candidates' => [], 'notice' => 'Stránku se nepodařilo načíst (' . $e->getMessage() . '). Vyplň údaje ručně.'];
        }
        $cands = [];
        foreach ($result->candidates as $c) {
            try {
                $cands[] = self::form(Facts::normalize($c['facts'], $c['url'] ?? $url));
            } catch (InvalidArgumentException) {
            }
        }

        return ['facts' => $cands[0] ?? self::form(['source_url' => $url] + self::empty()), 'candidates' => array_slice($cands, 0, 10),
            'notice' => $cands === [] ? 'Na stránce jsem žádný turnaj nenašel. Vyplň údaje ručně.' : 'Zkontroluj a oprav údaje.'];
    }

    /**
     * Odeslání hráčem. Stejný turnaj, který už v Dartiqo je, se nezakládá ani nemění.
     *
     * @param array<string, mixed> $in fakta z formuláře (snake_case nebo camelCase)
     * @return array{status: string, tournamentId: ?string, message: string}
     */
    public function submit(int $userId, array $in, ?string $posterToken): array
    {
        Comments::assertCanPublish($userId);
        $this->hub->rates->hit('u' . $userId, 'submit', $this->hub->settings->int('user_submissions_per_day'), 86400);
        $raw = self::snake($in);
        $facts = Facts::normalize($raw);
        if ($facts['start_date'] === null || $facts['city'] === null) {
            throw new InvalidArgumentException('Vyplň aspoň datum a město turnaje.');
        }
        if ($facts['start_date'] < gmdate('Y-m-d')) {
            throw new InvalidArgumentException('Turnaj už proběhl.');
        }
        Comments::moderate(trim($facts['title'] . ' ' . ($facts['description'] ?? '') . ' ' . ($facts['rules'] ?? '')));
        $poster = null;
        if ($posterToken !== null && $posterToken !== '') {
            if (!$this->owns($userId, $posterToken)) {
                throw new InvalidArgumentException('Plakát nepatří k tvému návrhu.');
            }
            $poster = $posterToken;
        }
        $best = Deduplicator::best($facts, $this->hub->repo->dedupeCandidates($facts));
        if ($best['row'] !== null && $best['score'] >= $this->hub->settings->float('duplicate_review')) {
            $existing = $best['row'];
            $visible = in_array($existing['status'], \App\Tournaments\TournamentRepository::VISIBLE, true);

            return ['status' => 'duplicate', 'tournamentId' => $visible ? (string) $existing['uuid'] : null,
                'message' => $visible ? 'Tenhle turnaj už v Dartiqo je.' : 'Podobný turnaj už čeká na schválení.'];
        }
        $ctx = new ImportContext('manual_import', $facts['source_url'] !== null ? DiscoveryResult::sourceType($facts['source_url']) : 'user', 20,
            $poster !== null ? 'poster_scan' : 'user_submission', null, null, null, $userId, false, $poster);
        $r = $this->hub->pipeline->ingest($facts, $ctx, $facts['source_url']);
        if ($r['tournament_id'] === null) {
            throw new InvalidArgumentException($r['message']);
        }
        $t = $this->hub->repo->find($r['tournament_id']);
        $this->hub->audit->record($userId, 'user_submission', 'tournament', (int) $r['tournament_id'], $facts['title']);

        return ['status' => (string) ($t['status'] ?? 'pending_review'), 'tournamentId' => (string) ($t['uuid'] ?? ''), 'message' => 'Díky! Turnaj zkontrolujeme a pak ho zveřejníme.'];
    }

    public function path(string $token): string
    {
        if (preg_match('/^[a-f0-9]{8}-[a-f0-9]{32}\.(jpg|pdf)$/', $token) !== 1) {
            throw new InvalidArgumentException('Neplatný soubor.');
        }

        return rtrim($this->storage, '/') . '/' . $token;
    }

    private function owns(int $userId, string $token): bool
    {
        return str_starts_with($token, substr(hash('sha256', 'poster|' . $userId), 0, 8) . '-') && is_file($this->path($token));
    }

    /** Uloží soubor; obrázek se překóduje do JPEG (bez EXIF a GPS), max. 2000 px. */
    private function store(int $userId, string $tmp, string $ext): string
    {
        if (!is_dir($this->storage) && !mkdir($this->storage, 0775, true) && !is_dir($this->storage)) {
            throw new \RuntimeException('Úložiště plakátů není dostupné.');
        }
        $name = substr(hash('sha256', 'poster|' . $userId), 0, 8) . '-' . bin2hex(random_bytes(16)) . '.' . $ext;
        $target = $this->path($name);
        if ($ext === 'pdf') {
            if (!copy($tmp, $target)) {
                throw new \RuntimeException('Soubor se nepodařilo uložit.');
            }

            return $name;
        }
        $img = @imagecreatefromstring((string) file_get_contents($tmp));
        if ($img === false) {
            throw new InvalidArgumentException('Soubor není platná fotka.');
        }
        $w = imagesx($img);
        $h = imagesy($img);
        $scale = min(1.0, 2000 / max($w, $h));
        if ($scale < 1.0) {
            $img = imagescale($img, (int) round($w * $scale), (int) round($h * $scale)) ?: $img;
        }
        imagejpeg($img, $target, 85);
        imagedestroy($img);

        return $name;
    }

    /** @return array<string, mixed> */
    private static function empty(): array
    {
        return array_fill_keys([...Facts::FIELDS, 'source_url'], null);
    }

    /** Fakta → formulář pro aplikaci (camelCase). @param array<string, mixed> $f @return array<string, mixed> */
    public static function form(array $f): array
    {
        $out = [];
        foreach ([...Facts::FIELDS, 'source_url'] as $k) {
            if (in_array($k, ['timezone', 'lat', 'lng'], true)) {
                continue;
            }
            $out[lcfirst(str_replace('_', '', ucwords($k, '_')))] = $f[$k] ?? null;
        }
        $out['dartType'] ??= 'UNKNOWN';

        return $out;
    }

    /** camelCase → snake_case klíče faktů. @param array<string, mixed> $in @return array<string, mixed> */
    public static function snake(array $in): array
    {
        $out = [];
        foreach ($in as $k => $v) {
            $out[strtolower((string) preg_replace('/([a-z])([A-Z])/', '$1_$2', (string) $k))] = $v;
        }
        $out['confidence'] = null;

        return $out;
    }
}
