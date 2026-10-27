<?php

namespace App\Services\Producers;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Chiede a unicooam (`GET /api/produttori/lookup?tel=`, chiave X-Api-Key) se il numero è di un produttore. Nessun database in comune.
 * La risposta si tiene in cache per pochi minuti (il dialogo la chiede più volte); se unicooam non risponde il numero risulta
 * sconosciuto e si scrive un avviso senza dati personali, ma l'esito negativo non si ricorda.
 */
class UnicooamProducerDirectory implements ProducerDirectory
{
    private const CACHE_SECONDS = 300;

    public function find(?string $waNumber): ?Producer
    {
        $digits = preg_replace('/\D+/', '', (string) $waNumber) ?? '';

        if (strlen($digits) < 6) {
            return null;
        }

        $record = Cache::remember('unicooam.produttore.'.substr($digits, -10), self::CACHE_SECONDS, fn (): ?array => $this->ask($digits));

        if ($record === null || ($record['attivo'] ?? false) !== true) {
            return null;
        }

        return new Producer(
            id: $record['id'] ?? null,
            name: $record['denominazione'] ?? null,
            nome: $record['referente'] ?? null,
            email: $record['email'] ?? null,
            cf: $record['codice_fiscale'] ?? null,
            piva: $record['partita_iva'] ?? null,
            sigla: $record['sigla'] ?? null,
            codice: $record['codice'] ?? null,
            company_id: null,
            company_vat: filled($record['societa_partita_iva'] ?? null) ? preg_replace('/\D+/', '', (string) $record['societa_partita_iva']) : null,
            is_active: true,
        );
    }

    public function isProducer(?string $waNumber): bool
    {
        return $this->find($waNumber) !== null;
    }

    /** Via API il segnalatore occasionale non si registra nell'anagrafica: resta sconosciuto, e il dialogo lo tratta come tale. */
    public function registerOccasional(string $waNumber): void {}

    public function sigla(string $waNumber): string
    {
        return $this->find($waNumber)?->sigla ?: 'SEG';
    }

    /**
     * @return array<string, mixed>|null il produttore trovato (anche non attivo); array vuoto se non esiste; null se unicooam non ha risposto (non si ricorda)
     */
    private function ask(string $digits): ?array
    {
        $url = rtrim((string) config('services.unicooam.url'), '/');
        $key = (string) config('services.unicooam.key');

        if ($url === '' || $key === '') {
            Log::warning('Anagrafica produttori non raggiungibile: UNICOOAM_URL o UNICOOAM_API_KEY non configurati.');

            return null;
        }

        try {
            $response = Http::withHeaders(['X-Api-Key' => $key])->acceptJson()
                ->timeout((int) config('services.unicooam.timeout', 5))
                ->get($url.'/api/produttori/lookup', ['tel' => $digits]);
        } catch (ConnectionException) {
            Log::warning('Anagrafica produttori non raggiungibile: unicooam non risponde.');

            return null;
        }

        if ($response->failed()) {
            Log::warning('Anagrafica produttori: unicooam ha risposto '.$response->status().'.');

            return null;
        }

        return $response->json('trovato') === true ? (array) $response->json('produttore') : [];
    }
}
