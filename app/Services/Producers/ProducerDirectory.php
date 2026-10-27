<?php

namespace App\Services\Producers;

/**
 * «Chi è questo numero WhatsApp»: l'unico punto da cui unicoagent sa se un numero è di un produttore convenzionato e di quale
 * società. Oggi si legge dall'anagrafica condivisa (`LocalProducerDirectory`); il traguardo è la chiamata API a unicooam
 * (`UnicooamProducerDirectory`), perché il cliente può volere le app su server propri senza un database in comune.
 */
interface ProducerDirectory
{
    /** Il produttore attivo con quel numero, o null se il numero non è di un produttore convenzionato. */
    public function find(?string $waNumber): ?Producer;

    public function isProducer(?string $waNumber): bool;

    /** Chi scrive senza essere un produttore diventa un segnalatore occasionale (dove l'anagrafica lo permette; via API non si registra). */
    public function registerOccasional(string $waNumber): void;

    /** La sigla che apre il codice della pratica: quella del produttore, altrimenti «SEG» (segnalatore). */
    public function sigla(string $waNumber): string;
}
