<?php

namespace App\Services\Crm\Salesforce;

use App\Models\LoanRequest;
use App\Models\QuoteBandBound;
use Unico\Core\Support\ResidenceResolver;

/**
 * Compone i campi del modulo Web-to-Lead di Salesforce (documento «Parametri Web» di Races). Solo quelli che abbiamo.
 * I nomi dei campi sono quelli del documento e si correggono dalla configurazione dell'azienda (`crm_config.field_map`).
 * Il valore di una lista a scelta deve coincidere esattamente con una voce: se una risposta non ne ha una corrispondente il campo si omette.
 * L'agente non si invia: l'assegnazione ai consulenti è interna a Races.
 */
final class SalesforceLeadFields
{
    /** Chiave interna => nome del campo nel modulo Web-to-Lead (standard in minuscolo, personalizzati con l'id `00N…`), dal documento «Parametri Web» di Races. */
    public const FIELD_NAMES = [
        'first_name' => 'first_name', 'last_name' => 'last_name', 'email' => 'email', 'company' => 'company', 'street' => 'street', 'zip' => 'zip', 'city' => 'city',
        'state' => 'state', 'country' => 'country', 'phone' => 'phone', 'mobile' => 'mobile', 'description' => 'description',
        'tipo_prodotto' => '00NSW000002Es2b', 'importo_fascia' => '00NSW000002Es5p', 'durata' => '00NSW000002Es7R',
        'forma_giuridica' => '00NSW000002QHiP', 'fatturato' => '00NSW000002QHk1', 'anzianita_attivita' => '00NSW000002QHld',
        'tipo_richiedente' => '00NSW000002QI9p', 'tipologia_contratto' => '00NSW000002QID3',
        'partita_iva' => '00NSW000002EsH7', 'importo_libero' => '00NSW000002QHnF', 'stipendio_netto' => '00NSW000002QIEf',
        'tfr' => '00NSW000002QIGH', 'codice_fiscale' => '00NSW000002cU7B', 'data_nascita' => '00NSW000002cUAP',
        'fonte' => '00NSW000002cUyP', 'codice_inps' => '00NSW000002cTXi', 'importo_stipendio_netto' => '00NSW000002cV4r',
        'note' => '00NSW000002cUiI', 'data_creazione' => '00NSW000002cVG9', 'categoria_impiego' => '00NSW000002x40k',
        'data_assunzione' => '00NSW000002x40m', 'data_scadenza_prestito' => '00NSW000002x40n', 'importo_valuta' => '00NSW000002x40s',
        'n_contratto' => '00NSW000002x40u', 'netto_imponibile' => '00NSW000002x40v', 'quota_cedibile' => '00NSW000002x40w',
        'rata' => '00NSW000002x40x', 'regione' => '00NSW000002x40y', 'sesso' => '00NSW000002x40z', 'codice_preventivo' => '00NSW000004v5Ab',
        'privacy' => '00NSW000003frQ1', 'marketing' => '00NSW000003frTF',
    ];

    private const PRODUCTS = [
        'quinto' => 'Cessione del Quinto', 'personale' => 'Prestito personale', 'mutuo' => 'Mutuo', 'aziendale' => 'Finanziamento imprese',
    ];

    private const APPLICANT_TYPES = [
        'statale' => 'Dipendente Statale', 'pubblico' => 'Dipendente Pubblico', 'parapubblico' => 'Dipendente Pubblico',
        'privato_spa' => 'Dipendente Privato (SPA/SRL/SNC)', 'privato_altra_forma' => 'Dipendente Privato (SPA/SRL/SNC)', 'privato_small_business' => 'Dipendente Privato (SPA/SRL/SNC)',
        'pensionato_inps' => 'Pensionato INPS (ex INPDAP)', 'pensionato_inpdap' => 'Pensionato INPS (ex INPDAP)', 'pensionato_altri_enti' => 'Pensionato Altre Casse',
        'medico' => 'Medico Convenzionato', 'postale' => 'Altro', 'ferroviere' => 'Altro', 'altro' => 'Altro',
    ];

    private const LEGAL_FORMS = [
        'ditta' => 'Ditta Individuale', 'professionista' => 'Libero Professionista', 'snc_sas' => 'Società di Persone (SAS/SNC)', 'srl' => 'Società di Capitali (SRL/SPA)', 'spa' => 'Società di Capitali (SRL/SPA)',
    ];

    /** Fasce di fatturato del dialogo che coincidono con una sola voce del tracciato (le altre attraversano più voci e si omettono). */
    private const REVENUES = ['fat_100' => '< 100k'];

    private const SENIORITY = ['anz_1' => 'Startup (< 2 anni)', 'anz_oltre' => '> 5 anni'];

    private const REQUESTED_AMOUNTS = [0, 5000, 10000, 15000, 20000, 25000, 30000, 35000, 40000, 45000, 50000, 55000, 60000, 65000, 70000, 75000, 100000, 150000, 200000, 250000, 300000, 350000, 400000, 450000, 500000];

    private const REGIONS = [
        'Abruzzo' => ['AQ', 'CH', 'PE', 'TE'], 'Basilicata' => ['MT', 'PZ'], 'Calabria' => ['CS', 'CZ', 'KR', 'RC', 'VV'],
        'Campania' => ['AV', 'BN', 'CE', 'NA', 'SA'], 'Emilia-Romagna' => ['BO', 'FC', 'FE', 'MO', 'PC', 'PR', 'RA', 'RE', 'RN'],
        'Friuli-Venezia Giulia' => ['GO', 'PN', 'TS', 'UD'], 'Lazio' => ['FR', 'LT', 'RI', 'RM', 'VT'], 'Liguria' => ['GE', 'IM', 'SP', 'SV'],
        'Lombardia' => ['BG', 'BS', 'CO', 'CR', 'LC', 'LO', 'MB', 'MI', 'MN', 'PV', 'SO', 'VA'], 'Marche' => ['AN', 'AP', 'FM', 'MC', 'PU'],
        'Molise' => ['CB', 'IS'], 'Piemonte' => ['AL', 'AT', 'BI', 'CN', 'NO', 'TO', 'VB', 'VC'],
        'Puglia' => ['BA', 'BT', 'BR', 'FG', 'LE', 'TA'], 'Sardegna' => ['CA', 'CI', 'NU', 'OG', 'OR', 'OT', 'SS', 'SU', 'VS'],
        'Sicilia' => ['AG', 'CL', 'CT', 'EN', 'ME', 'PA', 'RG', 'SR', 'TP'], 'Toscana' => ['AR', 'FI', 'GR', 'LI', 'LU', 'MS', 'PI', 'PO', 'PT', 'SI'],
        'Trentino-Alto Adige' => ['BZ', 'TN'], 'Umbria' => ['PG', 'TR'], "Valle d'Aosta" => ['AO'], 'Veneto' => ['BL', 'PD', 'RO', 'TV', 'VE', 'VI', 'VR'],
    ];

    /**
     * @param  array<string,mixed>  $personal  dati personali del perfezionamento
     * @param  array<string,mixed>  $payslip  dati letti dalla busta paga (analysis.fields dell'allegato «reddito»), se c'è
     * @param  array<string,string>  $fieldNames  nomi dei campi da usare al posto di quelli predefiniti
     * @param  bool  $marketingWithPrivacy  l'informativa firmata comprende anche il consenso marketing (lo conferma il DPO del committente)
     * @return array<string,string> nome del campo => valore, senza i campi vuoti
     */
    public static function build(LoanRequest $loan, array $personal, array $payslip = [], array $fieldNames = [], bool $marketingWithPrivacy = false): array
    {
        $answers = $loan->answers ?? [];
        $residence = ResidenceResolver::resolve((string) ($personal['residenza'] ?? ''));
        $band = QuoteBandBound::where('dimension', 'importo')->where('code', $answers['importo'] ?? '')->first();
        $months = preg_match('/^m(\d+)$/', (string) ($answers['durata'] ?? $answers['durata_mutuo'] ?? ''), $m) ? (int) $m[1] : null;
        $net = self::amount($payslip['net_amount'] ?? null);
        $installment = self::amount($payslip['existing_loan_installment'] ?? null);
        $employerVat = preg_replace('/\D+/', '', (string) ($payslip['employer_vat'] ?? ''));
        $province = $residence['province'] ?? null;
        $address = self::address((string) ($personal['residenza'] ?? ''));
        $contractor = ($answers['tipo_rapporto'] ?? null) === 'altro' ? ($answers['tipo_rapporto_altro'] ?? 'altro') : ($answers['tipo_rapporto'] ?? null);
        $companyLoan = $loan->product === 'aziendale';
        $description = self::description($loan, $band, $months);

        $values = [
            'first_name' => $personal['nome'] ?? null,
            'last_name' => $personal['cognome'] ?? null,
            'email' => $personal['email'] ?? null,
            'company' => filled($payslip['employer'] ?? null) ? $payslip['employer'] : 'Privato',
            'street' => $address['street'],
            'zip' => $address['zip'],
            'city' => $residence['city'] ?? null,
            'state' => $province,
            'country' => 'Italia',
            'phone' => $personal['telefono'] ?? null,
            'mobile' => $personal['telefono'] ?? null,
            'description' => $description,
            'tipo_prodotto' => self::PRODUCTS[$loan->product] ?? null,
            'importo_fascia' => $band ? self::amountBand((float) $band->high) : null,
            'importo_libero' => $band && $companyLoan ? self::number((float) $band->high) : null,
            'importo_valuta' => $band ? self::number((float) $band->high) : null,
            'durata' => $months ? self::duration($months, $loan->product) : null,
            'partita_iva' => $employerVat !== '' ? $employerVat : null,
            'forma_giuridica' => self::LEGAL_FORMS[$answers['az_forma'] ?? ''] ?? null,
            'fatturato' => self::REVENUES[$answers['az_fatturato'] ?? ''] ?? null,
            'anzianita_attivita' => self::SENIORITY[$answers['az_anzianita'] ?? ''] ?? null,
            'tipo_richiedente' => $contractor ? (self::APPLICANT_TYPES[$contractor] ?? null) : null,
            'tipologia_contratto' => ['indet' => 'Tempo Indeterminato', 'det' => 'Tempo Determinato'][$answers['contratto'] ?? ''] ?? null,
            'stipendio_netto' => self::number($net),
            'importo_stipendio_netto' => self::number($net),
            'tfr' => self::number(self::amount($payslip['tfr'] ?? null)),
            'codice_fiscale' => $personal['codice_fiscale'] ?? null,
            'data_nascita' => self::date($personal['data_nascita'] ?? null),
            'fonte' => (string) config('finanziamento.lead.fonte', 'unicoagent'),
            'note' => $description,
            'data_creazione' => $loan->created_at?->format('d/m/Y'),
            'categoria_impiego' => $payslip['job_category'] ?? null,
            'data_assunzione' => self::date($payslip['hire_date'] ?? null),
            'data_scadenza_prestito' => self::date($payslip['existing_loan_end_date'] ?? null),
            'n_contratto' => $payslip['existing_loan_number'] ?? null,
            'quota_cedibile' => self::number($net !== null ? max(0.0, round($net / 5 - ($installment ?? 0.0), 2)) : null),
            'netto_imponibile' => self::number(self::amount($payslip['taxable_net'] ?? null)),
            'rata' => self::number($installment),
            'regione' => self::region($province),
            'sesso' => ['sesso_m' => 'M', 'sesso_f' => 'F'][$answers['sesso'] ?? ''] ?? null,
            'codice_inps' => $payslip['inps_code'] ?? null,
            // Il consenso si invia come «1» solo se c'è, altrimenti si omette. Quello di marketing solo se l'azienda ha confermato che l'informativa lo comprende.
            'privacy' => $loan->privacy_received_at !== null ? '1' : null,
            'marketing' => $marketingWithPrivacy && $loan->privacy_received_at !== null ? '1' : null,
            'codice_preventivo' => $loan->code,
        ];

        $names = $fieldNames + self::FIELD_NAMES;
        $fields = [];
        foreach ($values as $key => $value) {
            if ($value !== null && $value !== '') {
                $fields[$names[$key]] = (string) $value;
            }
        }

        return $fields;
    }

    /**
     * Via e CAP dall'indirizzo del dialogo («via, numero, CAP, città»): il CAP è il segmento di 5 cifre, la via ciò che lo precede;
     * senza CAP la via è tutto tranne l'ultimo segmento (la città).
     *
     * @return array{street: ?string, zip: ?string}
     */
    public static function address(string $address): array
    {
        $parts = array_values(array_filter(array_map('trim', explode(',', $address)), fn ($part) => $part !== ''));

        foreach ($parts as $i => $part) {
            if (preg_match('/\b(\d{5})\b/', $part, $m)) {
                $street = implode(', ', array_slice($parts, 0, $i));

                return ['street' => $street !== '' ? $street : null, 'zip' => $m[1]];
            }
        }

        $street = implode(', ', array_slice($parts, 0, -1));

        return ['street' => $street !== '' ? $street : null, 'zip' => null];
    }

    public static function region(?string $province): ?string
    {
        $province = strtoupper(trim((string) $province));

        foreach (self::REGIONS as $region => $provinces) {
            if (in_array($province, $provinces, true)) {
                return $region;
            }
        }

        return null;
    }

    /** «1.523,40» → 1523.4; null se non è un importo. */
    public static function amount(mixed $value): ?float
    {
        $text = trim((string) $value);
        if ($text === '' || ! preg_match('/\d/', $text)) {
            return null;
        }

        $text = preg_replace('/[^\d,.\-]/', '', $text);
        if (str_contains($text, ',')) {
            $text = str_replace(',', '.', str_replace('.', '', $text));
        } elseif (preg_match('/^\d{1,3}(\.\d{3})+$/', $text)) {
            $text = str_replace('.', '', $text);
        }

        return is_numeric($text) ? round((float) $text, 2) : null;
    }

    /** Le date si inviano come «gg/mm/aaaa» (da verificare con un invio di prova); null se non è una data valida. */
    private static function date(?string $date): ?string
    {
        if (! $date || ! preg_match('#^(\d{2})/(\d{2})/(\d{4})$#', trim($date), $m) || ! checkdate((int) $m[2], (int) $m[1], (int) $m[3])) {
            return null;
        }

        return "{$m[1]}/{$m[2]}/{$m[3]}";
    }

    /** Importo con la virgola decimale e senza separatore delle migliaia, come lo legge un'organizzazione in italiano. */
    private static function number(?float $value): ?string
    {
        return $value === null ? null : number_format($value, 2, ',', '');
    }

    /** Voce della lista «Importo Richiesto» più vicina per eccesso, «Altro» oltre l'ultima. */
    private static function amountBand(float $amount): string
    {
        foreach (self::REQUESTED_AMOUNTS as $step) {
            if ($amount <= $step) {
                return number_format($step, 0, ',', '.').' €';
            }
        }

        return 'Altro';
    }

    /** Voce della lista «Durata Richiesta»; i mutui sono in anni, il resto in mesi. */
    private static function duration(int $months, string $product): ?string
    {
        if ($product === 'mutuo' || $months > 120) {
            $years = intdiv($months, 12);

            return $months % 12 === 0 && in_array($years, [5, 10, 15, 20, 25, 30], true) ? "{$years} anni" : null;
        }

        return in_array($months, [12, 24, 36, 48, 60, 72, 84, 96, 108, 120], true) ? "{$months} mesi" : null;
    }

    private static function description(LoanRequest $loan, ?QuoteBandBound $band, ?int $months): string
    {
        return implode(' · ', array_filter([
            "Pratica {$loan->code}",
            LoanRequest::productLabels($loan->company_id)[$loan->product] ?? $loan->product,
            $months ? "{$months} mesi" : null,
            $band?->label ? "importo {$band->label}" : null,
        ]));
    }
}
