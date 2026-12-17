<?php

declare(strict_types=1);

namespace App\Fantasy\Data;

use App\Fantasy\Support\SecretStore;

/**
 * DartConnectResultsProvider – adaptér pro licencované DartConnect API (public-api.dartconnect.com).
 *
 * Stav k 2026-12-17: API přesměrovává na přihlášení a jeho kontrakt ani podmínky nejsou veřejné.
 * Adaptér proto jen hlásí, co chybí, a orchestrátor použije web search. Přístupová omezení se neobcházejí.
 * Aktivace: licence od DartConnect → zdroj „dartconnect“ automation_allowed = 1, API token v administraci
 * (fantasy_secrets) a implementace mapování podle dokumentace, kterou DartConnect s licencí dodá.
 */
final class DartConnectApiProvider implements DataProvider
{
    public function __construct(private readonly SourceRegistry $registry, private readonly SecretStore $secrets)
    {
    }

    public function sourceCode(): string
    {
        return 'dartconnect';
    }

    public function describe(): string
    {
        return 'DartConnect API';
    }

    /** Důvod, proč adaptér nejde použít, nebo null. */
    public function unavailableReason(): ?string
    {
        $src = $this->registry->byCode('dartconnect');
        if ($src === null || (int) $src['is_active'] !== 1) {
            return 'Zdroj DartConnect je vypnutý.';
        }
        if ((int) $src['automation_allowed'] !== 1 || $src['license_status'] !== 'ALLOWED') {
            return 'DartConnect API vyžaduje licencovaný přístup (licence není schválená).';
        }
        if ($this->secrets->get('dartconnect_api_token') === null) {
            return 'Chybí DartConnect API token.';
        }
        if ((string) ($src['api_base_url'] ?? '') === '') {
            return 'Chybí adresa DartConnect API.';
        }

        return 'Mapování odpovědí DartConnect API není implementováno: chybí dokumentace licencovaného API.';
    }

    public function available(): bool
    {
        return false;
    }

    public function matchResults(array $tournament, ?int $jobId = null, bool $priority = false, array $rounds = [], string $mode = self::MODE_RESULTS): array
    {
        throw new ProviderUnavailable((string) $this->unavailableReason(), false);
    }

    public function entryList(array $tournament, ?int $jobId = null, bool $priority = false, bool $withdrawalsOnly = false): array
    {
        throw new ProviderUnavailable((string) $this->unavailableReason(), false);
    }

    public function seasonCalendar(int $season, ?int $jobId = null, bool $priority = false): array
    {
        throw new ProviderUnavailable('DartConnect kalendář PDC neposkytuje.', false);
    }

    public function rankings(string $system, ?int $jobId = null, bool $priority = false): array
    {
        throw new ProviderUnavailable('DartConnect žebříčky PDC neposkytuje.', false);
    }
}
