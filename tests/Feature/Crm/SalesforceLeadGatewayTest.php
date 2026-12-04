<?php

namespace Tests\Feature\Crm;

use App\Models\Attachment;
use App\Models\Company;
use App\Models\LoanRequest;
use App\Services\Crm\Salesforce\SalesforceLeadFields;
use App\Services\Crm\SalesforceLeadGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SalesforceLeadGatewayTest extends TestCase
{
    use RefreshDatabase;

    private function loan(array $answers = []): LoanRequest
    {
        return LoanRequest::create([
            'code' => 'FIN-2026-0300', 'agent_wa_number' => '393331112222', 'product' => 'quinto', 'status' => 'perfezionata',
            'answers' => $answers + ['prodotto' => 'quinto', 'importo' => 'imp_10k', 'durata' => 'm120', 'tipo_rapporto' => 'privato_spa', 'contratto' => 'indet', 'quote_cedute' => 'si', 'sesso' => 'sesso_f'],
            'privacy_received_at' => now(),
        ]);
    }

    private function personal(): array
    {
        return ['cognome' => 'Rossi', 'nome' => 'Maria', 'data_nascita' => '01/02/1980', 'codice_fiscale' => 'RSSMRA80B41F205X',
            'residenza' => 'Via Roma, 1, 20121, Milano (MI)', 'telefono' => '+393331234567', 'email' => 'maria@example.com'];
    }

    private function gateway(array $config = []): SalesforceLeadGateway
    {
        return new SalesforceLeadGateway(Company::create([
            'name' => 'H', 'crm_driver' => 'salesforce',
            'crm_config' => $config + ['url' => 'https://webto.salesforce.com/servlet/servlet.WebToLead?encoding=UTF-8&orgId=00Dbl000004RqZi',
                'oid' => '00Dbl000004RqZi', 'record_type_id' => '012SW000000lbQj', 'lead_source' => 'Other'],
        ]));
    }

    private function payslip(LoanRequest $loan): void
    {
        Attachment::create(['loan_request_id' => $loan->id, 'kind' => 'reddito', 'path' => 'x', 'mime' => 'application/pdf', 'status' => 'ok', 'received_at' => now(), 'analysis' => ['fields' => [
            'employer' => 'ACME SPA', 'employer_vat' => '01234567890', 'net_amount' => '1.500,00', 'taxable_net' => '1.980,50', 'tfr' => '12.345,67', 'hire_date' => '15/03/2010',
            'existing_loan_installment' => '200,00', 'existing_loan_end_date' => '31/12/2028', 'existing_loan_number' => 'C-77',
        ]]]);
    }

    public function test_invia_il_modulo_web_to_lead_con_gli_id_del_documento(): void
    {
        Http::fake(['webto.salesforce.com/*' => Http::response('', 302, ['Location' => 'https://example.com'])]);
        $loan = $this->loan();
        $this->payslip($loan);

        $this->assertSame(200, $this->gateway()->submit($loan, $this->personal()));

        Http::assertSent(function (Request $request) {
            $body = $request->data();

            return $request->method() === 'POST' && str_contains($request->url(), 'orgId=00Dbl000004RqZi')
                && $request->hasHeader('Content-Type', 'application/x-www-form-urlencoded')
                && $body['oid'] === '00Dbl000004RqZi' && $body['recordType'] === '012SW000000lbQj' && $body['lead_source'] === 'Other'
                && $body['last_name'] === 'Rossi' && $body['first_name'] === 'Maria' && $body['company'] === 'ACME SPA'
                && $body['street'] === 'Via Roma, 1' && $body['zip'] === '20121' && $body['state'] === 'MI' && $body['00NSW000002x40y'] === 'Lombardia' && $body['country'] === 'Italia'
                && $body['00NSW000002Es2b'] === 'Cessione del Quinto' && $body['00NSW000002Es7R'] === '120 mesi'
                && $body['00NSW000002Es5p'] === '10.000 €' && $body['00NSW000002x40s'] === '10000,00' && ! isset($body['00NSW000002QHnF'])
                && $body['00NSW000002QI9p'] === 'Dipendente Privato (SPA/SRL/SNC)' && $body['00NSW000002EsH7'] === '01234567890'
                && $body['00NSW000002QIEf'] === '1500,00' && $body['00NSW000002x40v'] === '1980,50' && $body['00NSW000002x40w'] === '100,00'
                && $body['00NSW000002x40x'] === '200,00' && $body['00NSW000002QIGH'] === '12345,67'
                && $body['00NSW000002cUAP'] === '01/02/1980' && $body['00NSW000002x40m'] === '15/03/2010' && $body['00NSW000002x40n'] === '31/12/2028'
                && $body['00NSW000003frQ1'] === '1' && ! isset($body['00NSW000003frTF'])
                && ! array_key_exists('agente', $body) && ! array_key_exists('Agente__c', $body);
        });
        $this->assertNull($loan->fresh()->crm_lead_id);
    }

    public function test_senza_busta_paga_l_azienda_e_privato_e_i_dati_del_quinto_mancano(): void
    {
        Http::fake(['webto.salesforce.com/*' => Http::response('', 302)]);

        $this->assertSame(200, $this->gateway()->submit($this->loan(), $this->personal()));

        Http::assertSent(function (Request $request) {
            $body = $request->data();

            return $body['company'] === 'Privato' && ! isset($body['00NSW000002EsH7']) && ! isset($body['00NSW000002x40w']);
        });
    }

    public function test_il_consenso_marketing_parte_solo_se_l_azienda_lo_conferma(): void
    {
        Http::fake(['webto.salesforce.com/*' => Http::response('', 302)]);

        $loan = $this->loan();
        $this->gateway()->submit($loan, $this->personal());
        $this->gateway(['marketing_with_privacy' => true])->submit($loan, $this->personal());

        Http::assertSentCount(2);
        $sent = Http::recorded()->map(fn ($pair) => $pair[0]->data())->values();
        $this->assertArrayNotHasKey('00NSW000003frTF', $sent[0]);
        $this->assertSame('1', $sent[1]['00NSW000003frTF']);
        $this->assertSame('1', $sent[1]['00NSW000003frQ1']);
    }

    public function test_senza_informativa_il_consenso_si_omette(): void
    {
        Http::fake(['webto.salesforce.com/*' => Http::response('', 302)]);
        $loan = $this->loan();
        $loan->update(['privacy_received_at' => null]);

        $this->gateway()->submit($loan, $this->personal());

        Http::assertSent(fn (Request $request) => ! isset($request->data()['00NSW000003frQ1']));
    }

    public function test_gli_id_si_correggono_dalla_configurazione(): void
    {
        Http::fake(['webto.salesforce.com/*' => Http::response('', 302)]);
        $loan = $this->loan();
        $this->payslip($loan);

        $this->gateway(['field_map' => '{"rata":"00NSW000009zzzz","tfr":"non valido!"}'])->submit($loan, $this->personal());

        Http::assertSent(fn (Request $request) => $request->data()['00NSW000009zzzz'] === '200,00' && ! isset($request->data()['00NSW000002x40x']) && isset($request->data()['00NSW000002QIGH']));
    }

    public function test_un_errore_http_e_un_invio_non_riuscito(): void
    {
        Http::fake(['webto.salesforce.com/*' => Http::response('', 500)]);

        $this->assertSame(500, $this->gateway()->submit($this->loan(), $this->personal()));
    }

    public function test_senza_indirizzo_o_oid_non_chiama_salesforce(): void
    {
        Http::fake();

        $gateway = new SalesforceLeadGateway(Company::create(['name' => 'H', 'crm_driver' => 'salesforce', 'crm_config' => ['url' => 'https://webto.salesforce.com/x']]));

        $this->assertSame(0, $gateway->submit($this->loan(), $this->personal()));
        Http::assertNothingSent();
    }

    public function test_conversioni_di_importi_e_regioni(): void
    {
        $this->assertSame(['street' => 'Via Roma, 1', 'zip' => '20121'], SalesforceLeadFields::address('Via Roma, 1, 20121 Milano'));
        $this->assertSame(['street' => 'Via Dante 5', 'zip' => null], SalesforceLeadFields::address('Via Dante 5, Torino'));
        $this->assertSame(1523.4, SalesforceLeadFields::amount('1.523,40'));
        $this->assertSame(12000.0, SalesforceLeadFields::amount('12.000'));
        $this->assertNull(SalesforceLeadFields::amount('n.d.'));
        $this->assertSame('Sicilia', SalesforceLeadFields::region('pa'));
        $this->assertNull(SalesforceLeadFields::region('XX'));
    }
}
