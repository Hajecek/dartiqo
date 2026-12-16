<?php

declare(strict_types=1);

namespace App\Social\Messages;

use App\Core\Database;
use InvalidArgumentException;

/**
 * Vysvětlení checkoutu. Cesty počítá vždy deterministický CheckoutSolver; tady vznikají jen slova k nim.
 *
 *  - `rules`: deterministické rady (co zůstane při netrefení trebla, proč ten double) – zdarma, vždy.
 *  - `ai`: nadstandardní vysvětlení přes OpenAI, jen když ho server výslovně zapne (`SOCIAL_CHECKOUT_AI=1`)
 *    a má klíč (`OPENAI_API_KEY`). Výsledek se ukládá do cache (stejná cesta se neplatí dvakrát),
 *    na hráče je denní limit; při chybě se vrátí deterministické rady.
 */
final class CheckoutCoach
{
    private const ENDPOINT = 'https://api.openai.com/v1/chat/completions';
    /** Dobré koncové doubly (půlí se na další double). */
    private const GOOD_DOUBLES = [16 => 'D16 se při netrefení půlí na D8 a D4', 20 => 'D20 je nahoře, kam míří většina hodů', 8 => 'D8 se půlí na D4 a D2', 18 => 'D18 je vedle trebla 18, kam se často míří'];

    /** @var (callable(string, string): ?string)|null náhradní volání modelu v testech */
    private $caller = null;

    public function __construct(private readonly Database $social)
    {
    }

    public static function aiAvailable(): bool
    {
        return getenv('SOCIAL_CHECKOUT_AI') === '1' && (string) (getenv('OPENAI_API_KEY') ?: '') !== '';
    }

    /** @param callable(string, string): ?string $caller */
    public function setCaller(callable $caller): void
    {
        $this->caller = $caller;
    }

    /**
     * @return array{score: int, route: list<string>, source: string, text: string, tips: list<string>}
     */
    public function explain(int $viewer, int $score, int $routeIndex = 0, bool $ai = true): array
    {
        $solved = CheckoutSolver::solve($score);
        if ($solved['routes'] === []) {
            throw new InvalidArgumentException($score . ' se na tři šipky zavřít nedá.');
        }
        $route = $solved['routes'][max(0, min($routeIndex, count($solved['routes']) - 1))];
        $labels = array_map(static fn (array $d): string => (string) $d['label'], $route['darts']);
        $tips = self::tips($score, $route['darts']);
        $rules = ['score' => $score, 'route' => $labels, 'source' => 'rules', 'text' => implode(' ', $tips), 'tips' => $tips];
        if (!$ai || ($this->caller === null && !self::aiAvailable())) {
            return $rules;
        }
        $model = (string) (getenv('SOCIAL_CHECKOUT_AI_MODEL') ?: 'gpt-4o-mini');
        $hash = hash('sha256', $score . ':' . implode('-', $labels) . ':' . $model);
        $cached = $this->social->fetch('SELECT text FROM social_checkout_explanations WHERE route_hash = ?', [$hash]);
        if ($cached !== null) {
            $this->social->query('UPDATE social_checkout_explanations SET hits = hits + 1 WHERE route_hash = ?', [$hash]);

            return ['source' => 'ai', 'text' => (string) $cached['text']] + $rules;
        }
        \App\Safety\SafetyShield::instance()->rates()->hit($viewer, 'checkout_ai', 20, 86400);
        $prompt = 'Checkout ' . $score . ' v šipkách (double out): ' . implode(', ', $labels) . ".\n"
            . 'Kroky: ' . implode('; ', $route['steps']) . ".\n"
            . 'Fakta: ' . implode(' ', $tips) . "\n"
            . 'Vysvětli hráči česky ve 2–4 krátkých větách, proč je tahle cesta dobrá a na co si dát pozor. Nepiš jiné cesty ani čísla, která nejsou výše.';
        try {
            $text = $this->caller !== null ? ($this->caller)($model, $prompt) : $this->call($model, $prompt);
        } catch (\Throwable $e) {
            error_log('checkout_ai: ' . $e->getMessage());
            $text = null;
        }
        $text = $text === null ? '' : trim(mb_substr($text, 0, 800));
        if ($text === '') {
            return $rules;
        }
        $this->social->query(
            'INSERT IGNORE INTO social_checkout_explanations (route_hash, score, model, text, created_at) VALUES (?, ?, ?, ?, ?)',
            [$hash, $score, $model, $text, gmdate('Y-m-d H:i:s')]
        );

        return ['source' => 'ai', 'text' => $text] + $rules;
    }

    /**
     * Deterministické rady k cestě: co zůstane, když první treble skončí v singlu, a proč koncový double.
     *
     * @param list<array<string, mixed>> $darts
     * @return list<string>
     */
    public static function tips(int $score, array $darts): array
    {
        $tips = [];
        $count = count($darts);
        $last = $darts[$count - 1];
        if ($count === 1) {
            $tips[] = 'Jedna šipka: rovnou na ' . $last['label'] . '.';
        } else {
            $tips[] = 'Na zavření ' . $score . ' stačí ' . $count . ' šipky, poslední na ' . $last['label'] . '.';
        }
        $first = $darts[0];
        if ($count > 1 && (int) $first['multiplier'] === 3) {
            $single = $score - (int) $first['segment'];
            $left = $count - 1;
            $rescue = $single >= CheckoutSolver::MIN ? CheckoutSolver::solve($single)['routes'] : [];
            $rescue = array_values(array_filter($rescue, static fn (array $r): bool => count($r['darts']) <= $left));
            $tips[] = $rescue !== []
                ? 'Když místo ' . $first['label'] . ' padne jen single ' . $first['segment'] . ', zbude ' . $single . ' a to jde pořád zavřít (' . implode(', ', array_map(static fn (array $d): string => (string) $d['label'], $rescue[0]['darts'])) . ').'
                : 'Když místo ' . $first['label'] . ' padne jen single ' . $first['segment'] . ', zbude ' . $single . ' – tuhle návštěvu už nezavřeš, tak si nech dobrý double na další kolo.';
        }
        if ((int) $last['multiplier'] === 2 && isset(self::GOOD_DOUBLES[(int) $last['segment']])) {
            $tips[] = self::GOOD_DOUBLES[(int) $last['segment']] . '.';
        } elseif ((int) $last['segment'] === 25) {
            $tips[] = 'Bull je nejtěžší konec, ale jinou cestou se to na ' . $count . ' šipky nezavře.';
        }

        return $tips;
    }

    private function call(string $model, string $prompt): ?string
    {
        $key = (string) (getenv('OPENAI_API_KEY') ?: '');
        $ch = curl_init(self::ENDPOINT);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Authorization: Bearer ' . $key],
            CURLOPT_POSTFIELDS => json_encode([
                'model' => $model,
                'max_tokens' => 220,
                'temperature' => 0.4,
                'messages' => [
                    ['role' => 'system', 'content' => 'Jsi stručný trenér šipek. Odpovídáš česky, bez markdownu.'],
                    ['role' => 'user', 'content' => $prompt],
                ],
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 12,
        ]);
        $body = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        if (!is_string($body) || $status !== 200) {
            return null;
        }
        $json = json_decode($body, true);

        return is_string($json['choices'][0]['message']['content'] ?? null) ? $json['choices'][0]['message']['content'] : null;
    }
}
