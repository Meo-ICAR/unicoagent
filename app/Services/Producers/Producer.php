<?php

namespace App\Services\Producers;

/**
 * Il produttore (fornitore) di un numero WhatsApp, com'è oggi nella pratica di unicoagent: i nomi delle proprietà sono quelli
 * del vecchio modello `Fornitore`, così chi lo usa non cambia. L'azienda si aggancia con la partita IVA (`company_vat`, solo cifre): `company_id`
 * c'è solo con l'anagrafica condivisa (driver `local`). Non è un record del database: arriva da `ProducerDirectory`.
 */
final readonly class Producer
{
    public function __construct(
        public int|string|null $id,
        public ?string $name,
        public ?string $nome,
        public ?string $email,
        public ?string $cf,
        public ?string $piva,
        public ?string $sigla,
        public ?string $codice,
        public int|string|null $company_id,
        public ?string $company_vat,
        public bool $is_active,
    ) {}

    /** Denominazione, oppure il nome del referente se manca. */
    public function displayName(): ?string
    {
        return filled($this->name) ? $this->name : $this->nome;
    }
}
