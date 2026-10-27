<?php

namespace App\Services\Producers;

use App\Models\Fornitore;
use Illuminate\Support\Facades\DB;

/** Legge l'anagrafica dei fornitori condivisa (connessione `core`): il comportamento di sempre, finché non si passa all'API. */
class LocalProducerDirectory implements ProducerDirectory
{
    public function find(?string $waNumber): ?Producer
    {
        $fornitore = filled($waNumber) ? Fornitore::findByWhatsApp((string) $waNumber) : null;

        return $fornitore === null ? null : new Producer(
            id: $fornitore->getKey(),
            name: $fornitore->name,
            nome: $fornitore->nome,
            email: $fornitore->email,
            cf: $fornitore->cf,
            piva: $fornitore->piva,
            sigla: $fornitore->sigla,
            codice: $fornitore->codice,
            company_id: $fornitore->company_id,
            company_vat: $this->vatNumber($fornitore->company_id),
            is_active: (bool) $fornitore->is_active,
        );
    }

    /** Partita IVA (solo cifre) della società del produttore, dall'anagrafica condivisa. */
    private function vatNumber(int|string|null $companyId): ?string
    {
        if ($companyId === null) {
            return null;
        }

        $vat = preg_replace('/\D+/', '', (string) DB::connection(config('unico-core.connection'))->table('companies')->where('id', $companyId)->value('vat_number'));

        return $vat === '' ? null : $vat;
    }

    public function isProducer(?string $waNumber): bool
    {
        return $this->find($waNumber) !== null;
    }

    public function registerOccasional(string $waNumber): void
    {
        Fornitore::registerOccasional($waNumber);
    }

    public function sigla(string $waNumber): string
    {
        return (Fornitore::findByWhatsApp($waNumber) ?? Fornitore::registerOccasional($waNumber))->ensureSigla();
    }
}
