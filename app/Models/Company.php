<?php

namespace App\Models;

use App\Models\Scopes\CompanyScope;
use App\Services\Producers\ProducerDirectory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/** Azienda cliente: è il Titolare del trattamento indicato nell'informativa privacy. */
class Company extends Model
{
    /** Settori in cui opera il servizio. */
    public const TYPES = ['FINANCE' => 'Finance', 'CALL CENTER' => 'Call center', 'HOTEL' => 'Hotel', 'ENERGY' => 'Energia'];

    protected $guarded = [];

    /** Un utente legato a una company vede solo la sua. */
    protected static function booted(): void
    {
        static::addGlobalScope(new CompanyScope('id'));
    }

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'is_trial' => 'boolean',
            'preventivatore_passkey' => 'encrypted',
            'istruttoria_passkey' => 'encrypted',
            'crm_config' => 'encrypted:array',
            'menu' => 'array',
            'produce_documents' => 'boolean',
            'trialend_at' => 'date',
            'trial_activated_at' => 'date',
            'activated_at' => 'date',
        ];
    }

    /** @return array{body: string, body_named: string, options: array<string,string>} */
    public function menuConfig(): array
    {
        $default = config('finanziamento.menu');
        $own = $this->menu ?? [];

        return [
            'body' => $own['body'] ?? $default['body'],
            'body_named' => $own['body_named'] ?? $default['body_named'],
            'options' => ! empty($own['options']) ? $own['options'] : $default['options'],
        ];
    }

    /** Produce i documenti con il core solo se il flag è attivo e il core è identificato (company e tipo di pratica). */
    public function producesDocuments(): bool
    {
        return $this->produce_documents && $this->core_company_id !== null && filled($this->core_tipo_prodotto);
    }

    public function products(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'company_products')->withTimestamps();
    }

    /** La prova è ancora in corso (attiva e non scaduta). */
    /** Il numero WhatsApp dell'azienda; in prova o se manca vale quello del bot configurato in .env. */
    public function whatsappNumber(): ?string
    {
        if ($this->is_trial || blank($this->whatsapp_number)) {
            return config('services.whatsapp.number');
        }

        return $this->whatsapp_number;
    }

    public function isTrialActive(): bool
    {
        return $this->is_trial && ($this->trialend_at === null || ! $this->trialend_at->copy()->endOfDay()->isPast());
    }

    /** Esiste un CRM per la fase di preventivazione (altrimenti si manda una email all'istruttoria). */
    public function hasQuoteCrm(): bool
    {
        return filled($this->url_preventivatore);
    }

    /**
     * Driver del CRM dell'istruttoria: quello scelto per l'azienda; senza scelta Mediafacile se c'è l'URL
     * dell'istruttoria (come prima), altrimenti nessuno. «email» vuol dire esplicitamente nessun CRM.
     */
    public function crmDriver(): ?string
    {
        if (filled($this->crm_driver)) {
            return $this->crm_driver === 'email' ? null : $this->crm_driver;
        }

        return filled($this->url_istruttoria) ? 'mediafacile' : null;
    }

    /** Esiste un CRM per l'istruttoria (altrimenti si manda una email con dati e allegati). */
    public function hasSubmissionCrm(): bool
    {
        return $this->crmDriver() !== null;
    }

    /**
     * L'azienda di chi scrive su WhatsApp. Il telefono si cerca tra i fornitori: se è di Races
     * (o di un'altra società) vale l'azienda con la stessa partita IVA, oppure (anagrafica condivisa) quella collegata a `core_company_id`. Se il numero non c'è, è un agente di Mediatore DEMO.
     */
    public static function forWhatsApp(?string $waNumber): ?self
    {
        $agent = app(ProducerDirectory::class)->find($waNumber);

        // La società del produttore si aggancia con la partita IVA (quella di unicooam, o dell'anagrafica condivisa).
        if ($agent !== null && filled($agent->company_vat)) {
            $company = static::query()->whereNotNull('vat_number')->get()
                ->first(fn (self $candidate): bool => preg_replace('/\D+/', '', (string) $candidate->vat_number) === $agent->company_vat);

            if ($company !== null) {
                return $company;
            }
        }

        if ($agent !== null && filled($agent->company_id)) {
            $company = static::query()->where('core_company_id', $agent->company_id)->first()
                ?? static::query()->find($agent->company_id);

            if ($company !== null) {
                return $company;
            }
        }

        return static::query()->where('name', 'Mediatore DEMO')->first() ?? static::current();
    }

    /** L'installazione serve una sola azienda: vale la prima. */
    public static function current(): ?self
    {
        return static::oldest('id')->first();
    }
}
