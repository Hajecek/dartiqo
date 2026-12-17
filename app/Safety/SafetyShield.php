<?php

declare(strict_types=1);

namespace App\Safety;

use App\Core\Database;
use App\Safety\Adapters\AvatarAdapter;
use App\Safety\Adapters\BioAdapter;
use App\Safety\Adapters\CommentAdapter;
use App\Safety\Adapters\ContentAdapter;
use App\Safety\Adapters\MessageAdapter;
use App\Safety\Adapters\PostAdapter;
use App\Safety\Adapters\ProfileAdapter;
use App\Safety\Adapters\ProfileNameAdapter;
use App\Safety\Adapters\StoryAdapter;
use App\Safety\Decision\DecisionEngine;
use App\Safety\Media\ImageInspector;
use App\Safety\Media\Ocr;
use App\Safety\Media\VideoInspector;
use App\Safety\Providers\ModerationProvider;
use App\Safety\Providers\OpenAiModeration;
use App\Safety\Providers\OpenAiTranscriber;
use App\Safety\Providers\ProviderRejected;
use App\Safety\Providers\ProviderUnavailable;
use App\Safety\Spam\RateLimiter;
use App\Safety\Spam\SpamGuard;
use App\Safety\Strikes\StrikeService;
use App\Safety\Text\ProfanityFilter;

/**
 * Dartiqo Safety Shield Engine — jediný moderační modul pro všechen uživatelský obsah.
 *
 * Workflow: obsah se uloží jako neveřejný → submit() založí job (PENDING) → process() ho atomicky
 * zamkne (SCANNING) → Profanity Filter → spam a odkazy → OpenAI text → obrázky (OpenAI + OCR) →
 * video (snímky, volitelně zvuk) → Decision Engine → zveřejnění / zamítnutí / ruční kontrola.
 * Výpadek služby nechá job v PENDING/ERROR a zopakuje ho s exponenciálním odstupem.
 *
 * Idempotence: job je jednoznačný pro (druh, id, otisk obsahu), takže opakované odeslání stejné
 * verze nevytvoří nový job ani nový strike. Zámek jobu (lock_token + locked_until) brání tomu,
 * aby stejný job zpracovaly dva procesy; rozhodnutí se zapisuje jen pod tímto zámkem.
 */
final class SafetyShield
{
    private static ?self $instance = null;

    /** @var array<string, ContentAdapter> */
    private array $adapters = [];
    private readonly DecisionEngine $decisions;
    private readonly StrikeService $strikes;
    private readonly AuditLog $audit;
    private readonly RateLimiter $rates;
    private readonly SpamGuard $spam;
    private ?ProfanityFilter $filter = null;

    public function __construct(
        private readonly Database $social,
        private readonly Database $main,
        private readonly SafetySettings $settings,
        private readonly ModerationProvider $provider,
        private readonly Ocr $ocr = new Ocr(),
        private readonly VideoInspector $video = new VideoInspector(),
        private readonly ?OpenAiTranscriber $transcriber = null,
    ) {
        $this->decisions = new DecisionEngine($settings);
        $this->audit = new AuditLog($social);
        $this->strikes = new StrikeService($social, $main, $settings, $this->audit);
        $this->rates = new RateLimiter($social);
        $this->spam = new SpamGuard($social, $settings);
        $names = new ProfileNameAdapter($main);
        $bio = new BioAdapter($social);
        $avatar = new AvatarAdapter($main);
        foreach ([new PostAdapter($social, $main), new CommentAdapter($social), new MessageAdapter($social), new StoryAdapter($social), $bio, $names, $avatar, new ProfileAdapter($main, $names, $bio, $avatar), new \App\Fantasy\Club\ClubLogoAdapter()] as $adapter) {
            $this->register($adapter);
        }
    }

    /** Instance pro tento požadavek (DB Social + hlavní DB, OpenAI klíč z prostředí). */
    public static function instance(): self
    {
        if (self::$instance === null) {
            $settings = new SafetySettings(social_db());
            $key = $settings->openAiKey();
            self::$instance = new self(
                social_db(),
                db(),
                $settings,
                new OpenAiModeration(social_db(), $key, (string) $settings->get('openai_model'), $settings->int('openai_timeout_seconds'), $settings->int('cache_ttl_days')),
                new Ocr(),
                new VideoInspector(),
                $key !== '' ? new OpenAiTranscriber(social_db(), $key) : null,
            );
        }

        return self::$instance;
    }

    /**
     * Rozhodovat o obsahu a účtech smí jen administrátor (role admin, aktivní účet).
     * Kontrola je i tady, nejen v kontroléru: služby nejdou zneužít z jiného místa.
     */
    public function assertAdmin(int $actorId): void
    {
        $actor = $this->main->fetch('SELECT role, status FROM users WHERE id = ?', [$actorId]);
        if ($actor === null || ($actor['role'] ?? '') !== 'admin' || ($actor['status'] ?? '') !== 'active') {
            throw new \App\Safety\Exceptions\ForbiddenException();
        }
    }

    /** Testy: vlastní instance (např. s náhradním poskytovatelem). */
    public static function setInstance(?self $shield): void
    {
        self::$instance = $shield;
    }

    /** Připojení nové funkce: adaptér jejího obsahu. */
    public function register(ContentAdapter $adapter): void
    {
        $this->adapters[$adapter->type()] = $adapter;
    }

    public function adapter(string $type): ContentAdapter
    {
        return $this->adapters[$type] ?? throw new \InvalidArgumentException('Neznámý druh obsahu.');
    }

    /** @return list<string> */
    public function types(): array
    {
        return array_keys($this->adapters);
    }

    public function settings(): SafetySettings
    {
        return $this->settings;
    }

    public function strikes(): StrikeService
    {
        return $this->strikes;
    }

    public function audit(): AuditLog
    {
        return $this->audit;
    }

    public function rates(): RateLimiter
    {
        return $this->rates;
    }

    public function provider(): ModerationProvider
    {
        return $this->provider;
    }

    public function ocr(): Ocr
    {
        return $this->ocr;
    }

    public function video(): VideoInspector
    {
        return $this->video;
    }

    public function social(): Database
    {
        return $this->social;
    }

    public function main(): Database
    {
        return $this->main;
    }

    /**
     * Smí hráč teď publikovat? Kontroluje sankce a rate limit dané akce (vynucuje server, ne klient).
     *
     * @param 'post'|'comment'|'story'|'profile'|'report'|'message' $action
     */
    public function assertCanPublish(int $userId, string $action): void
    {
        $this->strikes->assertCanPublish($userId);
        match ($action) {
            'post' => $this->rates->hit($userId, 'post', $this->settings->int('rate_posts_per_hour'), 3600),
            'comment' => (function () use ($userId): void {
                $this->rates->hit($userId, 'comment_m', $this->settings->int('rate_comments_per_minute'), 60);
                $this->rates->hit($userId, 'comment_h', $this->settings->int('rate_comments_per_hour'), 3600);
            })(),
            'message' => $this->rates->hit($userId, 'message_m', $this->settings->int('rate_messages_per_minute'), 60),
            'story' => $this->rates->hit($userId, 'story', $this->settings->int('rate_stories_per_hour'), 3600),
            'profile' => $this->rates->hit($userId, 'profile', $this->settings->int('rate_profile_changes_per_hour'), 3600),
            default => null,
        };
    }

    /**
     * Pošle obsah ke kontrole. Stejná verze obsahu vrátí existující job.
     *
     * @param 'create'|'edit'|'report'|'recheck'|'admin' $trigger
     * @param array<string, mixed>|null $pendingPayload hodnota, která se uloží až po schválení
     * @return array<string, mixed> řádek jobu (po případném okamžitém zpracování)
     */
    public function submit(string $type, string $id, int $authorId, string $trigger = 'create', ?array $pendingPayload = null, ?bool $inline = null): array
    {
        $adapter = $this->adapter($type);
        $snapshot = $adapter->snapshot($id, $pendingPayload);
        if ($snapshot === null) {
            throw new \InvalidArgumentException('Obsah neexistuje.');
        }
        $hash = $snapshot->hash();
        $existing = $this->social->fetch('SELECT * FROM moderation_jobs WHERE content_type = ? AND content_id = ? AND content_hash = ?', [$type, $id, $hash]);
        if ($existing !== null && ($trigger !== 'report' || in_array($existing['state'], ModerationState::OPEN, true))) {
            if ((int) $existing['superseded'] === 1 && $trigger !== 'report') {
                // Návrat k dřívější verzi (např. úprava zpět): starý job znovu platí.
                $this->supersedeOthers($type, $id, (int) $existing['id']);
                $this->social->query('UPDATE moderation_jobs SET superseded = 0 WHERE id = ?', [(int) $existing['id']]);
                $adapter->apply($id, (string) $existing['state'], $pendingPayload);
            }

            return $this->afterSubmit((int) $existing['id'], $snapshot, $inline);
        }

        $publicId = StrikeService::uuid();
        if ($existing !== null) {
            // Report na už zkontrolovanou verzi: nový job pro opakovanou kontrolu s jiným otiskem.
            $hash = hash('sha256', $hash . ':report:' . $publicId);
        }
        $this->supersedeOthers($type, $id, null, $trigger === 'report');
        try {
            $jobId = $this->social->insert('moderation_jobs', [
                'public_id' => $publicId,
                'content_type' => $type,
                'content_id' => $id,
                'author_id' => $authorId,
                'content_hash' => $hash,
                'trigger_source' => $trigger,
                'state' => ModerationState::PENDING,
                'pending_payload' => $pendingPayload === null ? null : json_encode($pendingPayload, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                'priority' => $trigger === 'report' ? 3 : 5,
                'ruleset_version' => $this->settings->rulesetVersion(),
            ]);
        } catch (\PDOException $e) {
            // Souběžné odeslání stejné verze: druhý pokus převezme job prvního.
            $row = (string) $e->getCode() === '23000'
                ? $this->social->fetch('SELECT * FROM moderation_jobs WHERE content_type = ? AND content_id = ? AND content_hash = ?', [$type, $id, $hash])
                : null;
            if ($row === null) {
                throw $e;
            }

            return $this->afterSubmit((int) $row['id'], $snapshot, $inline);
        }
        if ($trigger !== 'report') {
            // Nová verze obsahu není veřejná, dokud neprojde kontrolou.
            $adapter->apply($id, ModerationState::PENDING, $pendingPayload);
        }

        return $this->afterSubmit($jobId, $snapshot, $inline);
    }

    /** @return array<string, mixed> */
    private function afterSubmit(int $jobId, ContentSnapshot $snapshot, ?bool $inline): array
    {
        $inline ??= $this->settings->bool('inline_processing') && ($snapshot->videos === [] || !$this->video->available());
        if ($inline) {
            $this->process($jobId);
        }

        return (array) $this->job($jobId);
    }

    /** Nejnovější platný job obsahu. @return array<string, mixed>|null */
    public function latest(string $type, string $id): ?array
    {
        return $this->social->fetch('SELECT * FROM moderation_jobs WHERE content_type = ? AND content_id = ? AND superseded = 0 ORDER BY id DESC LIMIT 1', [$type, $id]);
    }

    /** @return array<string, mixed>|null */
    public function job(int $jobId): ?array
    {
        return $this->social->fetch('SELECT * FROM moderation_jobs WHERE id = ?', [$jobId]);
    }

    /** @return array<string, mixed>|null */
    public function jobByPublicId(string $publicId): ?array
    {
        return $this->social->fetch('SELECT * FROM moderation_jobs WHERE public_id = ?', [$publicId]);
    }

    /**
     * Stav obsahu pro autora; čekající job, který je na řadě, se rovnou zpracuje
     * (aplikace se ptá, dokud kontrola běží — funguje to i bez cronu).
     *
     * @return array<string, mixed>|null
     */
    public function status(string $type, string $id): ?array
    {
        $job = $this->latest($type, $id);
        if ($job !== null && in_array($job['state'], ModerationState::OPEN, true) && strtotime($job['next_attempt_at'] . ' UTC') <= time()) {
            $this->process((int) $job['id']);
            $job = $this->job((int) $job['id']);
        }

        return $job;
    }

    /** Zpracuje joby, které jsou na řadě (worker). Vrátí počet zpracovaných. */
    public function runDue(int $limit = 20): int
    {
        $rows = $this->social->fetchAll(
            "SELECT id FROM moderation_jobs
             WHERE superseded = 0 AND (
                 (state IN ('PENDING', 'ERROR') AND next_attempt_at <= UTC_TIMESTAMP() AND attempts < ?)
                 OR (state = 'SCANNING' AND locked_until < UTC_TIMESTAMP())
             )
             ORDER BY priority ASC, id ASC LIMIT " . max(1, min(200, $limit)),
            [max(1, $this->settings->int('max_attempts'))]
        );
        $done = 0;
        foreach ($rows as $row) {
            if ($this->process((int) $row['id']) !== null) {
                $done++;
            }
        }

        return $done;
    }

    /**
     * Zamkne a zpracuje job. Vrátí rozhodnutí, nebo null (job zpracovává jiný proces / není na řadě).
     *
     * @return array<string, mixed>|null
     */
    public function process(int $jobId): ?array
    {
        $token = bin2hex(random_bytes(16));
        $claimed = $this->social->query(
            "UPDATE moderation_jobs SET state = 'SCANNING', lock_token = ?, locked_until = DATE_ADD(UTC_TIMESTAMP(), INTERVAL 180 SECOND)
             WHERE id = ? AND superseded = 0 AND (
                 (state IN ('PENDING', 'ERROR') AND next_attempt_at <= UTC_TIMESTAMP() AND attempts < ?)
                 OR (state = 'SCANNING' AND locked_until < UTC_TIMESTAMP())
             )",
            [$token, $jobId, max(1, $this->settings->int('max_attempts'))]
        )->rowCount();
        if ($claimed !== 1) {
            return null;
        }
        $job = (array) $this->job($jobId);
        $payload = $job['pending_payload'] === null ? null : json_decode((string) $job['pending_payload'], true);
        $adapter = $this->adapter((string) $job['content_type']);
        $started = microtime(true);
        try {
            $snapshot = $adapter->snapshot((string) $job['content_id'], is_array($payload) ? $payload : null);
            if ($snapshot === null) {
                // Obsah mezitím zmizel (smazaný): job se uzavře bez rozhodnutí o porušení.
                $this->finish($job, $token, ['state' => ModerationState::REMOVED, 'severity' => Severity::SAFE, 'reason' => 'deleted', 'category' => null, 'critical' => false, 'strike' => false, 'categories' => []], [], 0, null, false);

                return null;
            }
            $stages = $this->scan($snapshot, (int) $job['attempts'] === 0);
            $decision = $this->decisions->decide($stages);
            if ((string) $job['trigger_source'] === 'report' && $decision['state'] === ModerationState::APPROVED) {
                // Report sám porušení nedokazuje: čistý obsah zůstává, o zbytku rozhodne vážení reportů.
                $decision['reason'] = null;
            }
            $this->finish($job, $token, $decision, $stages, (int) round((microtime(true) - $started) * 1000), null, true);

            return $decision;
        } catch (ProviderUnavailable $e) {
            $this->retryLater($job, $token, $e->getMessage(), $e->retryAfter);

            return null;
        } catch (\Throwable $e) {
            error_log('Dartiqo Safety Shield job ' . $jobId . ': ' . $e->getMessage());
            $this->retryLater($job, $token, mb_substr(get_class($e) . ': ' . $e->getMessage(), 0, 250), null);

            return null;
        }
    }

    /**
     * Celá kontrola jedné verze obsahu.
     *
     * @return list<array{stage: string, outcome: string, severity: string, category: ?string, detail: array<string, mixed>}>
     */
    public function scan(ContentSnapshot $snapshot, bool $firstAttempt = true): array
    {
        $stages = [];
        $aiReady = $this->provider->configured();
        if (!$aiReady && $this->settings->get('ai_missing_policy') === 'hold') {
            throw new ProviderUnavailable('OpenAI není nastavené a politika je „hold“.');
        }
        $text = $snapshot->combinedText();
        $darts = [];
        if ($text !== '') {
            if ($this->settings->bool('check_profanity')) {
                $filter = $this->filter()->check($text);
                $darts = $filter['darts_context'];
                $stages[] = $this->decisions->profanityStage('profanity', $filter);
            }
            $author = $this->main->fetch('SELECT created_at FROM users WHERE id = ?', [$snapshot->authorId]);
            $age = $author === null ? null : (int) floor((time() - (int) strtotime($author['created_at'] . ' UTC')) / 3600);
            foreach ($this->spam->check($snapshot->type, $snapshot->authorId, $text, $age, $firstAttempt) as $result) {
                $stages[] = $result;
            }
            if ($aiReady && $this->settings->bool('check_openai_text')) {
                $stages[] = $this->classify('openai_text', mb_substr($text, 0, 20000), 'text', $darts);
            }
        }

        foreach (array_slice($snapshot->images, 0, 12) as $image) {
            array_push($stages, ...$this->scanImage($image['path'], $image['field'], $aiReady));
        }

        foreach (array_slice($snapshot->videos, 0, 4) as $video) {
            array_push($stages, ...$this->scanVideo($video['path'], $video['field'], $aiReady));
        }

        return array_values(array_filter($stages, static fn (array $s): bool => $s['outcome'] !== 'pass' || in_array($s['stage'], ['openai_text', 'openai_image', 'video'], true)));
    }

    /** @return list<array<string, mixed>> */
    private function scanImage(string $path, string $field, bool $aiReady): array
    {
        $stages = [];
        if (!is_file($path)) {
            return [['stage' => 'image', 'outcome' => 'review', 'severity' => Severity::LOW, 'category' => 'unverified', 'detail' => ['field' => $field, 'error' => 'missing_file']]];
        }
        if ($aiReady && $this->settings->bool('check_openai_image')) {
            $dataUrl = ImageInspector::dataUrl($path);
            $stages[] = $dataUrl === null
                ? ['stage' => 'openai_image', 'outcome' => 'review', 'severity' => Severity::LOW, 'category' => 'unverified', 'detail' => ['field' => $field, 'error' => 'decode_failed']]
                : $this->classify('openai_image', ['image' => $dataUrl], 'image', [], $field);
        } else {
            $stages[] = $this->unverified('image', $field);
        }
        if ($this->settings->bool('check_ocr') && $this->ocr->available()) {
            $tmp = Media\VideoInspector::tempDir() . '/' . bin2hex(random_bytes(8)) . '.jpg';
            $words = ImageInspector::moderationJpeg($path, $tmp) === null ? null : $this->ocr->extract($tmp);
            @unlink($tmp);
            if ($words !== null && mb_strlen($words) >= 3) {
                $filter = $this->filter()->check($words);
                $ocrStage = $this->decisions->profanityStage('ocr', $filter);
                $ocrStage['detail']['field'] = $field;
                $stages[] = $ocrStage;
                if ($aiReady && $this->settings->bool('check_openai_text')) {
                    $ai = $this->classify('ocr', $words, 'text', $filter['darts_context'], $field);
                    $stages[] = $ai;
                }
            }
        }

        return $stages;
    }

    /** Video se nikdy neschválí jen podle náhledu: kontrolují se snímky z celé délky. @return list<array<string, mixed>> */
    private function scanVideo(string $path, string $field, bool $aiReady): array
    {
        if (!$this->settings->bool('check_video')) {
            return [];
        }
        if (!$aiReady || !$this->video->available()) {
            return [$this->unverified('video', $field)];
        }
        $frames = $this->video->frames($path, $this->settings->int('video_frame_count'));
        if ($frames === null) {
            return [['stage' => 'video', 'outcome' => 'review', 'severity' => Severity::LOW, 'category' => 'unverified', 'detail' => ['field' => $field, 'error' => 'frames_failed']]];
        }
        $stages = [];
        try {
            foreach ($frames as $i => $frame) {
                $dataUrl = ImageInspector::dataUrl($frame);
                if ($dataUrl !== null) {
                    $stage = $this->classify('video', ['image' => $dataUrl], 'image', [], $field . '#' . $i);
                    $stages[] = $stage;
                }
                if ($this->settings->bool('check_ocr') && $this->ocr->available() && ($i === 0 || $i === intdiv(count($frames), 2))) {
                    $words = $this->ocr->extract($frame);
                    if ($words !== null && mb_strlen($words) >= 3) {
                        $stages[] = $this->decisions->profanityStage('ocr', $this->filter()->check($words));
                    }
                }
            }
        } finally {
            VideoInspector::cleanup($frames);
        }
        if ($this->settings->bool('check_audio')) {
            $audio = $this->video->audio($path);
            if ($audio !== null && $this->transcriber !== null) {
                try {
                    $speech = $this->transcriber->transcribe($audio);
                } finally {
                    VideoInspector::cleanup([$audio]);
                }
                if (trim($speech) !== '') {
                    $filter = $this->filter()->check($speech);
                    $stages[] = $this->decisions->profanityStage('audio', $filter);
                    $stages[] = $this->classify('audio', $speech, 'text', $filter['darts_context'], $field);
                }
            }
        }

        return $stages;
    }

    /** @return array<string, mixed> */
    private function unverified(string $what, string $field): array
    {
        $approve = $this->settings->get('unverified_media_policy') === 'approve';

        return ['stage' => $what === 'video' ? 'video' : 'openai_image', 'outcome' => $approve ? 'flag' : 'review', 'severity' => Severity::LOW, 'category' => 'unverified', 'detail' => ['field' => $field, 'unverified' => true]];
    }

    /**
     * @param string|array{image: string} $input
     * @param list<string> $darts
     * @return array<string, mixed>
     */
    private function classify(string $stage, string|array $input, string $inputType, array $darts, string $field = ''): array
    {
        $started = microtime(true);
        try {
            $result = $this->provider->classify($input);
        } catch (ProviderRejected $e) {
            return ['stage' => $stage, 'outcome' => 'error', 'severity' => Severity::LOW, 'category' => 'unverified', 'detail' => ['field' => $field, 'error' => mb_substr($e->getMessage(), 0, 200)], 'latency' => (int) round((microtime(true) - $started) * 1000)];
        }
        $out = $this->decisions->scoreStage($stage, $result, $inputType, $darts);
        $out['detail']['field'] = $field;
        $out['detail']['cached'] = $result['cached'];
        $out['latency'] = (int) round((microtime(true) - $started) * 1000);
        $out['model'] = $this->provider->model();

        return $out;
    }

    /**
     * Zapíše rozhodnutí: pod zámkem jobu změní stav, promítne ho do obsahu, uloží výsledky kroků
     * a případně strike. Když mezitím vznikla novější verze obsahu, rozhodnutí se zahodí.
     *
     * @param array<string, mixed> $job
     * @param array<string, mixed> $decision
     * @param list<array<string, mixed>> $stages
     */
    private function finish(array $job, string $token, array $decision, array $stages, int $ms, ?int $actorId, bool $applyContent): void
    {
        $jobId = (int) $job['id'];
        $ok = $this->social->transaction(function () use ($jobId, $token, $decision, $stages, $ms, $actorId): bool {
            $locked = $this->social->fetch('SELECT * FROM moderation_jobs WHERE id = ? FOR UPDATE', [$jobId]);
            if ($locked === null || $locked['lock_token'] !== $token || $locked['state'] !== ModerationState::SCANNING) {
                return false;
            }
            $this->social->query(
                'UPDATE moderation_jobs SET state = ?, severity = ?, reason_code = ?, categories = ?, critical = ?, priority = ?, processing_ms = ?,
                        attempts = attempts + 1, lock_token = NULL, locked_until = NULL, last_error = NULL, decided_at = UTC_TIMESTAMP(), decided_by = ?, ruleset_version = ?
                 WHERE id = ?',
                [
                    $decision['state'], $decision['severity'], $decision['reason'],
                    json_encode($decision['categories'], JSON_THROW_ON_ERROR), $decision['critical'] ? 1 : 0,
                    $decision['critical'] ? 0 : ($decision['state'] === ModerationState::UNDER_REVIEW ? 2 : (int) $locked['priority']),
                    $ms, $actorId, $this->settings->rulesetVersion(), $jobId,
                ]
            );
            foreach ($stages as $s) {
                $this->social->insert('moderation_results', [
                    'job_id' => $jobId,
                    'stage' => mb_substr((string) $s['stage'], 0, 24),
                    'outcome' => (string) $s['outcome'],
                    'severity' => (string) $s['severity'],
                    'detail' => json_encode(['category' => $s['category'] ?? null] + (array) ($s['detail'] ?? []), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                    'model' => $s['model'] ?? null,
                    'latency_ms' => $s['latency'] ?? null,
                ]);
            }
            $this->social->insert('moderation_decisions', [
                'job_id' => $jobId, 'actor_id' => $actorId, 'from_state' => ModerationState::SCANNING,
                'to_state' => $decision['state'], 'reason_code' => $decision['reason'], 'note' => null,
            ]);

            return true;
        });
        if (!$ok) {
            return;
        }
        $fresh = (array) $this->job($jobId);
        if ((int) $fresh['superseded'] === 1) {
            return;
        }
        $payload = $fresh['pending_payload'] === null ? null : json_decode((string) $fresh['pending_payload'], true);
        $adapter = $this->adapter((string) $fresh['content_type']);
        $contentId = (string) $fresh['content_id'];
        $isReport = (string) $fresh['trigger_source'] === 'report';
        if ($applyContent && (!$isReport || $decision['state'] !== ModerationState::APPROVED)) {
            // U reportu se zveřejněný obsah při kladném výsledku nemění (vážení reportů rozhodne zvlášť).
            $adapter->apply($contentId, $isReport && $decision['state'] === ModerationState::REJECTED ? ModerationState::REMOVED : (string) $decision['state'], is_array($payload) ? $payload : null);
            if ($isReport && $decision['state'] === ModerationState::REJECTED) {
                $this->social->query('UPDATE moderation_jobs SET state = ? WHERE id = ?', [ModerationState::REMOVED, $jobId]);
            }
        }
        if ($decision['critical']) {
            $adapter->quarantine($contentId, is_array($payload) ? $payload : null);
            $this->audit->record($actorId, 'critical.alert', (string) $fresh['content_type'], $contentId, null, 'quarantined', 'Podezření na kritické porušení: obsah zablokován, soubory v karanténě.', ['job_id' => $jobId]);
        }
        if ($decision['strike'] && $decision['category'] !== null) {
            $this->strikes->addForJob($jobId, (int) $fresh['author_id'], (string) $decision['category'], (string) $decision['severity'], 'auto', $actorId, 'Automatická kontrola: ' . (string) $decision['reason']);
        }
        if ($decision['state'] === ModerationState::APPROVED) {
            // Minimalizace dat: schválená hodnota je uložená u obsahu, v jobu už není potřeba.
            // U zamítnutí zůstává kvůli odvolání; smaže ji retence (SafetyMaintenance).
            $this->social->query('UPDATE moderation_jobs SET pending_payload = NULL WHERE id = ?', [$jobId]);
        }
        $this->audit->record($actorId, 'job.decide', (string) $fresh['content_type'], $contentId, ModerationState::SCANNING, (string) $decision['state'], $decision['reason'], ['job_id' => $jobId, 'severity' => $decision['severity']]);
    }

    /** @param array<string, mixed> $job */
    private function retryLater(array $job, string $token, string $error, ?int $retryAfter): void
    {
        $attempts = (int) $job['attempts'] + 1;
        $base = max(5, $this->settings->int('backoff_base_seconds'));
        $delay = min($this->settings->int('backoff_max_seconds'), $base * (2 ** ($attempts - 1)));
        $delay = (int) max($retryAfter ?? 0, $delay + random_int(0, (int) ceil($delay / 4)));
        $final = $attempts >= max(1, $this->settings->int('max_attempts'));
        $this->social->query(
            "UPDATE moderation_jobs SET state = ?, attempts = ?, next_attempt_at = DATE_ADD(UTC_TIMESTAMP(), INTERVAL ? SECOND),
                    last_error = ?, lock_token = NULL, locked_until = NULL
             WHERE id = ? AND lock_token = ?",
            [$final ? ModerationState::ERROR : ModerationState::PENDING, $attempts, $delay, mb_substr($error, 0, 255), (int) $job['id'], $token]
        );
        if ($final) {
            $this->audit->record(null, 'job.failed', (string) $job['content_type'], (string) $job['content_id'], ModerationState::SCANNING, ModerationState::ERROR, mb_substr($error, 0, 200), ['job_id' => (int) $job['id'], 'attempts' => $attempts]);
        }
    }

    /** Starší verze stejného obsahu už neplatí (jejich rozhodnutí se nepromítne). */
    private function supersedeOthers(string $type, string $id, ?int $exceptId, bool $openOnly = false): void
    {
        $states = $openOnly ? "AND state IN ('PENDING', 'SCANNING', 'ERROR')" : "AND state NOT IN ('APPEALED')";
        $this->social->query(
            "UPDATE moderation_jobs SET superseded = 1 WHERE content_type = ? AND content_id = ? AND superseded = 0 {$states}" . ($exceptId === null ? '' : ' AND id <> ' . $exceptId),
            [$type, $id]
        );
    }

    public function filter(): ProfanityFilter
    {
        $languages = (array) $this->settings->get('profanity_languages');

        return $this->filter ??= new ProfanityFilter($this->settings->keywords(), $languages === [] ? null : array_values(array_map('strval', $languages)));
    }

    /** Po změně slovníku nebo pravidel. */
    public function forgetCaches(): void
    {
        $this->filter = null;
        $this->settings->forget();
    }

    /**
     * Stav moderace pro autora obsahu — bez skóre, prahů a nalezených výrazů.
     *
     * @param array<string, mixed>|null $job
     * @return array<string, mixed>|null
     */
    public function present(?array $job): ?array
    {
        if ($job === null) {
            return null;
        }
        $state = ModerationState::forUser((string) $job['state']);
        $appeal = $this->social->fetch('SELECT status FROM moderation_appeals WHERE job_id = ?', [(int) $job['id']]);
        $decidedAt = $job['decided_at'] === null ? null : strtotime($job['decided_at'] . ' UTC');
        $canAppeal = in_array($state, [ModerationState::REJECTED, ModerationState::REMOVED], true)
            && (int) $job['superseded'] === 0 && $appeal === null && (int) $job['critical'] === 0
            && $decidedAt !== null && $decidedAt > time() - 30 * 86400;

        return [
            'state' => $state,
            'jobId' => (string) $job['public_id'],
            'reason' => in_array($state, [ModerationState::REJECTED, ModerationState::REMOVED, ModerationState::UNDER_REVIEW], true) ? ($job['reason_code'] ?? 'community_guidelines') : null,
            'canAppeal' => $canAppeal,
            'canEdit' => in_array($state, [ModerationState::REJECTED], true) && (int) $job['critical'] === 0,
            'appeal' => $appeal['status'] ?? null,
            // U sebepoškozování aplikace nabídne odkazy na pomoc místo trestu.
            'support' => ($job['reason_code'] ?? null) === 'self_harm',
        ];
    }

    /** Stav moderace pro autora podle obsahu (pro odpovědi API). @return array<string, mixed>|null */
    public function presentFor(string $type, string $id): ?array
    {
        $job = $this->latest($type, $id);
        if ($job !== null && $job['trigger_source'] === 'report' && $job['state'] !== ModerationState::REMOVED && (int) $job['content_hidden'] === 0) {
            // Kontrola z reportu, která obsah neskryla: autor vidí stav své poslední verze.
            $job = $this->social->fetch(
                "SELECT * FROM moderation_jobs WHERE content_type = ? AND content_id = ? AND trigger_source <> 'report' ORDER BY id DESC LIMIT 1",
                [$type, $id]
            );
        }

        return $this->present($job);
    }
}
