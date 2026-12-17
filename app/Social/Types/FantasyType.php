<?php

declare(strict_types=1);

namespace App\Social\Types;

use App\Fantasy\Community\ShareCards;
use App\Fantasy\Fantasy;
use App\Fantasy\Support\FantasyException;
use InvalidArgumentException;

/**
 * Sdílená fantasy karta (sestava, výsledek kola, liga, trofej). Klient pošle jen druh a id; obsah určí
 * fantasy modul podle dat autora (cizí sestavu ani vymyšlené body sdílet nejde). Karta je snímek v čase sdílení.
 */
final class FantasyType extends AbstractType
{
    public function kind(): string
    {
        return 'fantasy';
    }

    public function validate(array $input, string $body): array
    {
        $raw = $input['fantasy'] ?? null;
        if (is_string($raw)) {
            $raw = json_decode($raw, true);
        }
        if (!is_array($raw) || !in_array(strtoupper((string) ($raw['kind'] ?? '')), ShareCards::KINDS, true)) {
            throw new InvalidArgumentException('Chybí údaje fantasy karty.');
        }
        $ref = ['kind' => strtoupper((string) $raw['kind'])];
        foreach (['gameweek_id', 'league_id', 'trophy_id'] as $k) {
            if (isset($raw[$k])) {
                if (!is_numeric($raw[$k]) || (int) $raw[$k] < 1) {
                    throw new InvalidArgumentException('Neplatná fantasy karta.');
                }
                $ref[$k] = (int) $raw[$k];
            }
        }
        $ref['include_code'] = filter_var($raw['include_code'] ?? false, FILTER_VALIDATE_BOOL);

        return ['fantasy' => $ref];
    }

    public function fill(array &$row, array $data, CreateContext $ctx): void
    {
        try {
            $card = (new Fantasy(fantasy_db()))->shares()->snapshot($ctx->authorId, $data['fantasy']);
        } catch (FantasyException $e) {
            throw new InvalidArgumentException($e->getMessage());
        }
        $row['payload'] = json_encode(['fantasy' => $card], JSON_UNESCAPED_UNICODE);
    }

    public function present(array $row, PresentContext $ctx): array
    {
        $payload = $row['payload'] === null ? null : json_decode((string) $row['payload'], true);

        $card = is_array($payload) ? ($payload['fantasy'] ?? null) : null;

        // Social API mluví camelCase (jako ostatní druhy příspěvků)
        return ['fantasy' => is_array($card) ? self::camel($card) : null];
    }

    /** @param array<mixed> $data @return array<mixed> */
    private static function camel(array $data): array
    {
        $out = [];
        foreach ($data as $k => $v) {
            $key = is_string($k) ? lcfirst(str_replace(' ', '', ucwords(str_replace('_', ' ', $k)))) : $k;
            $out[$key] = is_array($v) ? self::camel($v) : $v;
        }

        return $out;
    }

    public function legacy(array $row, array $media): ?string
    {
        return null;
    }
}
