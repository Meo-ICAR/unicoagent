<?php

namespace App\Providers;

use Anthropic\Client;
use App\Listeners\HandleSignatureEvents;
use App\Models\LoanRequest;
use App\Services\Bpm\ApiTrace;
use App\Services\Checks\CheckRegistry;
use App\Services\Crm\CompanyCrmGateway;
use App\Services\Crm\CrmGateway;
use App\Services\Crm\CrmRegistry;
use App\Services\Documents\AnthropicDocumentReader;
use App\Services\Documents\DocumentReader;
use App\Services\Documents\LoggingSharePointUploader;
use App\Services\Documents\NullDocumentReader;
use App\Services\Documents\SharePointUploader;
use App\Services\Flows\FlowRepository;
use App\Services\Loans\CompanyLoanEstimator;
use App\Services\Loans\LoanEstimator;
use App\Services\Producers\LocalProducerDirectory;
use App\Services\Producers\ProducerDirectory;
use App\Services\Producers\UnicooamProducerDirectory;
use GuzzleHttp\Client as GuzzleClient;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\ServiceProvider;
use SocialiteProviders\Google\GoogleExtendSocialite;
use SocialiteProviders\Manager\SocialiteWasCalled;
use SocialiteProviders\Microsoft\MicrosoftExtendSocialite;
use Unico\Core\Events\SignatureCancelled;
use Unico\Core\Events\SignatureCompleted;
use Unico\Core\Events\SignatureSent;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Le viste compilate da un altro utente (artisan e test da terminale) non si possono aggiornare da Apache («Utime failed»):
        // da console ogni utente diverso da www-data compila in una cartella sua.
        $user = function_exists('posix_geteuid') ? (posix_getpwuid(posix_geteuid())['name'] ?? null) : null;
        if ($this->app->runningInConsole() && $user !== null && $user !== 'www-data') {
            config(['view.compiled' => storage_path("framework/views-{$user}")]);
        }

        // L'albero delle conversazioni resta in memoria per la richiesta; i modelli lo invalidano quando cambiano.
        $this->app->singleton(FlowRepository::class);
        $this->app->singleton(CheckRegistry::class);

        // Invio al CRM del committente: il driver lo sceglie l'azienda (vedi CrmRegistry); con CRM_DRIVER=simulated risponde la simulazione.
        $this->app->singleton(CrmRegistry::class);
        $this->app->bind(CrmGateway::class, CompanyCrmGateway::class);

        // Archiviazione dei documenti su SharePoint: per ora una simulazione che scrive nel log.
        $this->app->bind(SharePointUploader::class, LoggingSharePointUploader::class);

        // Chi è un produttore: l'anagrafica condivisa finché serve, poi l'API di unicooam (PRODUCERS_DRIVER=unicooam).
        $this->app->bind(ProducerDirectory::class, fn () => config('services.producers.driver') === 'unicooam' ? new UnicooamProducerDirectory : new LocalProducerDirectory);

        // Calcolo degli importi ottenibili: servizio Mediafacile per le aziende che lo hanno configurato (Races) o con QUOTE_DRIVER=mediafacile, altrimenti simulazione di base.
        $this->app->bind(LoanEstimator::class, CompanyLoanEstimator::class);

        // Lettura dei documenti con AI: attiva solo se c'è la chiave Anthropic.
        $this->app->bind(DocumentReader::class, function () {
            $key = config('services.anthropic.key');

            return filled($key)
                ? new AnthropicDocumentReader(new Client(apiKey: $key, requestOptions: [
                    // Il timeout lo impone il client HTTP (PSR-18), non l'SDK.
                    'transporter' => new GuzzleClient(['timeout' => 90, 'connect_timeout' => 10]),
                    'maxRetries' => 1,
                ]), config('services.anthropic.model'))
                : new NullDocumentReader;
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Documenti del core agganciati alla pratica di unicoagent.
        Relation::morphMap(['loan_request' => LoanRequest::class], merge: true);

        // Eventi di firma del core: aggiornano la pratica, mandano i firmati all'istruttoria e fanno partire l'evento BPM.
        Event::listen(SignatureSent::class, [HandleSignatureEvents::class, 'onSent']);
        Event::listen(SignatureCompleted::class, [HandleSignatureEvents::class, 'onCompleted']);
        Event::listen(SignatureCancelled::class, [HandleSignatureEvents::class, 'onCancelled']);

        // Ogni chiamata API in uscita (Meta, CRM...) viene comunicata a UnicoBPM per il suo trace «Log API».
        Http::globalMiddleware(ApiTrace::middleware());

        Event::listen(SocialiteWasCalled::class, [MicrosoftExtendSocialite::class, 'handle']);
        Event::listen(SocialiteWasCalled::class, [GoogleExtendSocialite::class, 'handle']);
    }
}
