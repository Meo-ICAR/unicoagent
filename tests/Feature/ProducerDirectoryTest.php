<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Fornitore;
use App\Services\Producers\LocalProducerDirectory;
use App\Services\Producers\ProducerDirectory;
use App\Services\Producers\UnicooamProducerDirectory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ProducerDirectoryTest extends TestCase
{
    use RefreshDatabase;

    private function viaUnicooam(): void
    {
        config(['services.producers.driver' => 'unicooam', 'services.unicooam.url' => 'https://oam.test', 'services.unicooam.key' => 'chiave']);
        Cache::flush();
    }

    private function risposta(array $produttore): array
    {
        return ['trovato' => true, 'produttore' => $produttore + ['id' => 7, 'denominazione' => 'Rossi Srl', 'referente' => 'Mario', 'email' => 'm@example.test', 'codice_fiscale' => 'RSSMRA80A01H501U',
            'partita_iva' => '12345678903', 'sigla' => 'RS', 'codice' => 'SZ0001', 'societa_partita_iva' => '05822361007', 'attivo' => true]];
    }

    public function test_by_default_the_local_directory_reads_the_shared_producers(): void
    {
        $this->assertInstanceOf(LocalProducerDirectory::class, app(ProducerDirectory::class));
        Fornitore::create(['name' => 'Rossi Srl', 'tel' => '3927968199', 'sigla' => 'RS', 'is_active' => true]);

        $producer = app(ProducerDirectory::class)->find('393927968199');

        $this->assertSame(['Rossi Srl', 'RS'], [$producer->name, $producer->sigla]);
        $this->assertTrue(app(ProducerDirectory::class)->isProducer('393927968199'));
        $this->assertNull(app(ProducerDirectory::class)->find('393331112222'));
    }

    public function test_the_unicooam_directory_asks_the_api_with_the_key_and_never_touches_the_producers_table(): void
    {
        $this->viaUnicooam();
        Http::fake(['oam.test/*' => Http::response($this->risposta([]))]);

        $this->assertInstanceOf(UnicooamProducerDirectory::class, app(ProducerDirectory::class));
        $producer = app(ProducerDirectory::class)->find('+39 392 796 8199');

        $this->assertSame(['Rossi Srl', 'Mario', 'SZ0001', 'RS', '05822361007'], [$producer->name, $producer->nome, $producer->codice, $producer->sigla, $producer->company_vat]);
        Http::assertSent(fn (Request $request): bool => $request->hasHeader('X-Api-Key', 'chiave') && str_contains($request->url(), '/api/produttori/lookup') && $request['tel'] === '393927968199');
        $this->assertSame(0, Fornitore::query()->count());

        app(ProducerDirectory::class)->find('393927968199');
        Http::assertSentCount(1);
    }

    public function test_a_company_is_chosen_by_the_vat_number_returned_by_the_api_in_any_format(): void
    {
        $this->viaUnicooam();
        Company::query()->create(['name' => 'Altra', 'vat_number' => '99999999999', 'type' => 'FINANCE']);
        $races = Company::query()->create(['name' => 'Races Finance', 'vat_number' => 'IT 058-22361007', 'type' => 'FINANCE']);
        Http::fake(['oam.test/*' => Http::response($this->risposta(['societa_partita_iva' => '05822361007']))]);

        $this->assertSame($races->getKey(), Company::forWhatsApp('393927968199')?->getKey());
    }

    public function test_when_no_company_has_that_vat_number_the_demo_company_is_used(): void
    {
        $this->viaUnicooam();
        Company::query()->create(['name' => 'Races Finance', 'vat_number' => '05822361007', 'type' => 'FINANCE']);
        $demo = Company::query()->create(['name' => 'Mediatore DEMO', 'type' => 'FINANCE']);
        Http::fake(['oam.test/*' => Http::response($this->risposta(['societa_partita_iva' => '11111111111']))]);

        $this->assertSame($demo->getKey(), Company::forWhatsApp('393927968199')?->getKey());
    }

    public function test_unknown_inactive_and_unreachable_numbers_are_not_producers_and_errors_are_not_remembered(): void
    {
        $this->viaUnicooam();
        Http::fakeSequence('oam.test/*')
            ->push(['trovato' => false])
            ->push($this->risposta(['attivo' => false]))
            ->pushStatus(500)
            ->push($this->risposta([]));
        $directory = app(ProducerDirectory::class);

        $this->assertFalse($directory->isProducer('3331112222'));
        $this->assertFalse($directory->isProducer('3332223333'), 'Produttore non più attivo.');
        $this->assertFalse($directory->isProducer('3334445555'), 'unicooam risponde 500: sconosciuto.');
        $this->assertTrue($directory->isProducer('3334445555'), 'Un errore non si ricorda: alla richiesta dopo il numero è riconosciuto.');
        $this->assertSame('RS', $directory->sigla('3334445555'));
        $this->assertSame('SEG', $directory->sigla('3331112222'));
    }

    public function test_without_url_or_key_the_api_directory_does_not_call_anything(): void
    {
        config(['services.producers.driver' => 'unicooam', 'services.unicooam.url' => null, 'services.unicooam.key' => null]);
        Cache::flush();
        Http::fake();

        $this->assertFalse(app(ProducerDirectory::class)->isProducer('3927968199'));
        Http::assertNothingSent();
    }
}
