<?php

namespace App\Services\Crm;

use App\Models\Company;
use App\Models\LoanRequest;
use App\Services\Crm\Salesforce\SalesforceLeadFields;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Invia la pratica perfezionata a Salesforce con il modulo Web-to-Lead (POST application/x-www-form-urlencoded, nessuna credenziale:
 * l'organizzazione si riconosce dal campo `oid`). Salesforce risponde con un redirect (302) senza Id del lead né esito:
 * un 302 vuol dire «ricevuto», e la pratica resta senza `crm_lead_id`. Il limite è di circa 500 lead nelle 24 ore, oltre
 * i quali i lead si scartano senza errore. Non c'è modo di riconoscere un lead già inviato: un secondo invio ne crea un altro.
 *
 * Chiavi di crm_config: url (obbligatoria, quella del documento «Parametri Web»), oid, record_type_id, lead_source (se vuoto non si invia),
 * field_map (JSON «chiave» => «nome del campo», per correggere gli id), marketing_with_privacy (l'informativa firmata comprende il consenso marketing: lo conferma il DPO del committente), timeout. Nei log solo il codice HTTP: mai dati personali.
 */
class SalesforceLeadGateway implements CrmGateway
{
    public function __construct(private Company $company) {}

    public function submit(LoanRequest $loan, array $personal): int
    {
        $config = (array) $this->company->crm_config;
        $url = (string) ($config['url'] ?? '');

        if (! $this->urlIsAllowed($url) || blank($config['oid'] ?? null)) {
            Log::warning('Salesforce: indirizzo o oid mancanti', ['loan' => $loan->code]);

            return 0;
        }

        $fields = SalesforceLeadFields::build($loan, $personal, $this->payslip($loan), $this->fieldNames($config), (bool) ($config['marketing_with_privacy'] ?? false))
            + array_filter([
                'oid' => $config['oid'],
                'lead_source' => $config['lead_source'] ?? null,
                'recordType' => $config['record_type_id'] ?? null,
            ], fn ($value) => filled($value));

        try {
            $response = Http::asForm()->withoutRedirecting()
                ->timeout((int) ($config['timeout'] ?? config('finanziamento.quote.timeout', 15)))
                ->post($url, $fields);
        } catch (ConnectionException) {
            Log::error('Salesforce: servizio non raggiungibile', ['loan' => $loan->code]);

            return 0;
        }

        // Il redirect (302) è l'esito normale; un errore HTTP vuol dire che la richiesta non è stata ricevuta.
        if ($response->status() >= 400) {
            Log::warning('Salesforce: risposta HTTP', ['loan' => $loan->code, 'status' => $response->status()]);

            return $response->status();
        }

        return 200;
    }

    /** Dati letti dall'AI dall'ultima busta paga (documento di reddito) allegata alla pratica. */
    private function payslip(LoanRequest $loan): array
    {
        $attachment = $loan->attachments()->where('kind', 'reddito')->whereNotNull('analysis')->latest('id')->first();

        return (array) ($attachment?->analysis['fields'] ?? []);
    }

    /** @return array<string,string> */
    private function fieldNames(array $config): array
    {
        $map = $config['field_map'] ?? [];
        $map = is_string($map) ? (json_decode($map, true) ?? []) : $map;

        return array_filter((array) $map, fn ($name) => is_string($name) && preg_match('/^[A-Za-z0-9_]+$/', $name));
    }

    private function urlIsAllowed(string $url): bool
    {
        return filter_var($url, FILTER_VALIDATE_URL) !== false
            && (str_starts_with($url, 'https://') || (str_starts_with($url, 'http://') && app()->environment(['local', 'testing'])));
    }
}
