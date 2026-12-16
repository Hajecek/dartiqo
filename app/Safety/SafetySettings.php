<?php

declare(strict_types=1);

namespace App\Safety;

use App\Core\Database;

/**
 * Nastavení Safety Shieldu: výchozí hodnoty v kódu, změny admina v moderation_settings.
 * Každá změna nastavení, pravidel nebo slovníku zvedne ruleset_version (vidí ji job i audit).
 */
final class SafetySettings
{
    public const DEFAULTS = [
        // Kontroly
        'check_profanity' => true,
        'check_openai_text' => true,
        'check_openai_image' => true,
        'check_ocr' => true,
        'check_video' => true,
        // Přepis zvuku videa je placený (OpenAI transcription), proto je vypnutý, dokud ho admin nezapne.
        'check_audio' => false,
        'check_spam' => true,
        'check_links' => true,
        'profanity_languages' => ['cs', 'sk', 'en', 'de', 'nl', 'pl'],
        // Když OpenAI klíč chybí: local_only = rozhodne místní filtr, hold = obsah čeká (PENDING).
        'ai_missing_policy' => 'local_only',
        // Média, která nešlo zkontrolovat AI (chybí klíč, ffmpeg pro video): review = ruční kontrola, approve = zveřejnit.
        'unverified_media_policy' => 'review',
        // Šipkový kontext: o kolik se zvednou prahy violence/harassment (ne výhrůžky).
        'darts_context_boost' => 0.15,
        // Zpracování
        'inline_processing' => true,
        'max_attempts' => 6,
        'backoff_base_seconds' => 30,
        'backoff_max_seconds' => 3600,
        'openai_timeout_seconds' => 8,
        'openai_model' => 'omni-moderation-latest',
        'cache_ttl_days' => 30,
        'video_frame_count' => 6,
        // Strike systém: pořadí porušení → sankce
        'strike_ladder' => [
            ['type' => 'notice', 'hours' => 0],
            ['type' => 'warning', 'hours' => 0],
            ['type' => 'publish_ban', 'hours' => 24],
            ['type' => 'publish_ban', 'hours' => 168],
            ['type' => 'account_review', 'hours' => 0],
        ],
        // Jak dlouho platí N-tý prohřešek (dny, 0 = trvale). Počítají se nezrušené prohřešky
        // za posledních strike_history_days dní, takže hráč, který se polepší, začne znovu od jednoho dne.
        'strike_expiry_steps' => [1, 7, 30, 90, 0],
        'strike_history_days' => 365,
        'auto_strike_min_severity' => 'MEDIUM',
        'auto_strikes_enabled' => true,
        // Reporty
        'report_review_weight' => 3.0,
        'report_hide_weight' => 5.0,
        'report_min_account_age_hours' => 24,
        'reports_per_day' => 20,
        // Spam a rate limity (na hráče)
        'rate_posts_per_hour' => 30,
        'rate_comments_per_minute' => 6,
        'rate_comments_per_hour' => 120,
        'rate_stories_per_hour' => 20,
        // Zprávy 1:1: za minutu celkem a nové žádosti (první zpráva cizímu hráči) za den
        'rate_messages_per_minute' => 30,
        'rate_message_requests_per_day' => 20,
        'rate_profile_changes_per_hour' => 10,
        'duplicate_window_hours' => 24,
        'duplicate_max' => 3,
        'max_links_per_text' => 3,
        'new_account_link_hours' => 24,
        'blocked_domains' => [],
        'allowed_domains' => ['dartiqo.com', 'pdc.tv', 'dartsorakel.com', 'dartsdatabase.co.uk', 'youtube.com', 'youtu.be', 'wikipedia.org'],
        // Retence
        'retention_rejected_days' => 30,
        'retention_results_days' => 180,
        'retention_audit_days' => 730,
        'retention_api_calls_days' => 30,
        // Kritické případy
        'critical_reviewer_ids' => [],
        'contact_email' => 'safety@dartiqo.com',
    ];

    /** @var array<string, mixed>|null */
    private ?array $values = null;
    /** @var array<string, array<string, mixed>>|null */
    private ?array $rules = null;

    public function __construct(private readonly Database $db)
    {
    }

    public function db(): Database
    {
        return $this->db;
    }

    public function get(string $key): mixed
    {
        $this->values ??= $this->load();

        return array_key_exists($key, $this->values) ? $this->values[$key] : (self::DEFAULTS[$key] ?? null);
    }

    public function int(string $key): int
    {
        return (int) $this->get($key);
    }

    public function float(string $key): float
    {
        return (float) $this->get($key);
    }

    public function bool(string $key): bool
    {
        return (bool) $this->get($key);
    }

    /** @return array<string, mixed> všechna nastavení (výchozí + uložená) */
    public function all(): array
    {
        $this->values ??= $this->load();

        return array_merge(self::DEFAULTS, $this->values);
    }

    public function set(string $key, mixed $value, ?int $actorId): void
    {
        if (!array_key_exists($key, self::DEFAULTS)) {
            throw new \InvalidArgumentException('Neznámé nastavení: ' . $key);
        }
        $this->db->query(
            'INSERT INTO moderation_settings (setting_key, value, updated_by) VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE value = VALUES(value), updated_by = VALUES(updated_by)',
            [$key, json_encode($value, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), $actorId]
        );
        $this->bumpVersion($actorId);
        $this->values = null;
    }

    public function rulesetVersion(): int
    {
        $row = $this->db->fetch('SELECT value FROM moderation_settings WHERE setting_key = ?', ['ruleset_version']);

        return $row === null ? 1 : max(1, (int) json_decode((string) $row['value'], true));
    }

    public function bumpVersion(?int $actorId): void
    {
        $this->db->query(
            'INSERT INTO moderation_settings (setting_key, value, updated_by) VALUES (\'ruleset_version\', \'2\', ?)
             ON DUPLICATE KEY UPDATE value = CAST(CAST(value AS UNSIGNED) + 1 AS CHAR), updated_by = VALUES(updated_by)',
            [$actorId]
        );
    }

    /** @return array<string, array<string, mixed>> pravidla kategorií podle klíče */
    public function rules(): array
    {
        if ($this->rules === null) {
            $this->rules = [];
            foreach ($this->db->fetchAll('SELECT * FROM moderation_rules') as $row) {
                $this->rules[(string) $row['category']] = $row;
            }
        }

        return $this->rules;
    }

    /** @return array<string, mixed>|null */
    public function rule(string $category): ?array
    {
        return $this->rules()[$category] ?? null;
    }

    /** @return list<array<string, mixed>> aktivní výrazy slovníku */
    public function keywords(): array
    {
        return $this->db->fetchAll('SELECT list, term, language, match_mode, severity, action, category FROM moderation_keywords WHERE active = 1');
    }

    public function openAiKey(): string
    {
        return (string) (getenv('OPENAI_API_KEY') ?: '');
    }

    public function aiConfigured(): bool
    {
        return $this->openAiKey() !== '';
    }

    public function forget(): void
    {
        $this->values = null;
        $this->rules = null;
    }

    /** @return array<string, mixed> */
    private function load(): array
    {
        $values = [];
        foreach ($this->db->fetchAll('SELECT setting_key, value FROM moderation_settings') as $row) {
            $values[(string) $row['setting_key']] = json_decode((string) $row['value'], true);
        }

        return $values;
    }
}
