<?php

declare(strict_types=1);

namespace App\Fantasy\Support;

use App\Core\Database;

/**
 * Tajné klíče (OpenAI, DartConnect…) nastavitelné z administrace. Ukládají se šifrované AES-256-GCM
 * klíčem FANTASY_SECRETS_KEY (64 hex znaků) z prostředí serveru; bez něj nejde klíč z administrace uložit
 * a platí jen proměnné prostředí. Hodnota se nikdy nevrací do frontendu (admin vidí poslední 4 znaky).
 */
final class SecretStore
{
    public const NAMES = [
        'openai_api_key' => ['label' => 'OpenAI API klíč', 'env' => 'OPENAI_API_KEY'],
        'dartsapi_key' => ['label' => 'Darts API klíč (dartsapi.com)', 'env' => 'DARTSAPI_KEY'],
        'dartconnect_api_token' => ['label' => 'DartConnect API token (licencovaný přístup)', 'env' => 'DARTCONNECT_API_TOKEN'],
    ];

    public function __construct(private readonly Database $db)
    {
    }

    public static function encryptionAvailable(): bool
    {
        return self::key() !== null && function_exists('openssl_encrypt');
    }

    /** Hodnota: uložená v administraci, jinak z proměnné prostředí; null, když není nikde. */
    public function get(string $name): ?string
    {
        $def = self::NAMES[$name] ?? throw new \InvalidArgumentException('Neznámý tajný klíč ' . $name);
        $key = self::key();
        if ($key !== null) {
            $row = $this->db->fetch('SELECT ciphertext, nonce, tag FROM fantasy_secrets WHERE name = ?', [$name]);
            if ($row !== null) {
                $plain = openssl_decrypt((string) base64_decode((string) $row['ciphertext'], true), 'aes-256-gcm', $key, OPENSSL_RAW_DATA,
                    (string) hex2bin((string) $row['nonce']), (string) hex2bin((string) $row['tag']), $name);
                if (is_string($plain) && $plain !== '') {
                    return $plain;
                }
            }
        }
        $env = (string) (getenv($def['env']) ?: '');

        return $env === '' ? null : $env;
    }

    /** @return array{set: bool, origin: string, hint: string|null, updated_at: string|null} jen metadata, nikdy hodnota */
    public function status(string $name): array
    {
        $row = $this->db->fetch('SELECT hint, updated_at FROM fantasy_secrets WHERE name = ?', [$name]);
        if ($row !== null && self::key() !== null) {
            return ['set' => true, 'origin' => 'administrace', 'hint' => (string) $row['hint'], 'updated_at' => (string) $row['updated_at']];
        }
        $env = (string) (getenv(self::NAMES[$name]['env']) ?: '');

        return ['set' => $env !== '', 'origin' => $env !== '' ? 'prostředí serveru (' . self::NAMES[$name]['env'] . ')' : 'nenastaveno', 'hint' => $env !== '' ? '…' . substr($env, -4) : null, 'updated_at' => null];
    }

    public function set(string $name, string $value, ?int $userId): void
    {
        if (!isset(self::NAMES[$name])) {
            throw new \InvalidArgumentException('Neznámý tajný klíč ' . $name);
        }
        $value = trim($value);
        if ($value === '' || strlen($value) > 512 || preg_match('/\s/', $value) === 1) {
            throw FantasyException::invalid('INVALID_SECRET', 'Klíč nesmí být prázdný, obsahovat mezery ani být delší než 512 znaků.');
        }
        $key = self::key() ?? throw FantasyException::invalid('SECRETS_KEY_MISSING', 'Na serveru chybí FANTASY_SECRETS_KEY (64 hex znaků); klíč nastav v .env.');
        $nonce = random_bytes(12);
        $tag = '';
        $cipher = openssl_encrypt($value, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $nonce, $tag, $name);
        if (!is_string($cipher)) {
            throw new \RuntimeException('Šifrování selhalo.');
        }
        $this->db->query(
            'INSERT INTO fantasy_secrets (name, ciphertext, nonce, tag, hint, updated_by_user_id) VALUES (?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE ciphertext = VALUES(ciphertext), nonce = VALUES(nonce), tag = VALUES(tag), hint = VALUES(hint), updated_by_user_id = VALUES(updated_by_user_id)',
            [$name, base64_encode($cipher), bin2hex($nonce), bin2hex($tag), '…' . substr($value, -4), $userId]
        );
    }

    public function delete(string $name): void
    {
        $this->db->query('DELETE FROM fantasy_secrets WHERE name = ?', [$name]);
    }

    private static function key(): ?string
    {
        $hex = (string) (getenv('FANTASY_SECRETS_KEY') ?: '');

        return preg_match('/^[0-9a-f]{64}$/i', $hex) === 1 ? (string) hex2bin($hex) : null;
    }
}
