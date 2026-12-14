<?php

namespace Tests\Feature;

use App\Models\CrmRecord;
use App\Models\User;
use App\Models\XeroConnection;
use App\Services\XeroService;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class XeroTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<int, array{request: \Psr\Http\Message\RequestInterface}> */
    private array $history = [];

    private MockHandler $mock;

    private ?User $owner = null;

    private function admin(): User
    {
        return $this->owner ??= User::factory()->create(['role' => 'admin', 'active' => true]);
    }

    private function liveXero(): void
    {
        config(['services.xero.mode' => 'live', 'services.xero.payment_account_code' => '090', 'services.xero.webhook_key' => 'test-webhook-key']);
        XeroConnection::create([
            'tenant_id' => 'tenant-1',
            'tenant_name' => 'Test Org',
            'access_token' => 'token',
            'refresh_token' => 'refresh',
            'expires_at' => now()->addMinutes(20),
        ]);

        $this->history = [];
        $this->mock = new MockHandler;
        $stack = HandlerStack::create($this->mock);
        $stack->push(Middleware::history($this->history));
        $this->app->instance(XeroService::class, (new XeroService)->withHttpHandler($stack));
    }

    private function xeroInvoice(string $status, float $paid = 0, float $due = 100, bool $sent = false): Response
    {
        return new Response(200, ['Content-Type' => 'application/json'], json_encode(['Invoices' => [[
            'InvoiceID' => 'xero-abc',
            'InvoiceNumber' => 'INV-001',
            'Status' => $status,
            'AmountPaid' => $paid,
            'AmountDue' => $due,
            'SentToContact' => $sent,
        ]]]));
    }

    private function xeroContacts(array $contacts): Response
    {
        return new Response(200, ['Content-Type' => 'application/json'], json_encode(['Contacts' => array_map(
            fn ($c) => $c + ['ContactStatus' => 'ACTIVE'],
            $contacts
        )]));
    }

    private function xeroTaxRates(array $rates): Response
    {
        return new Response(200, ['Content-Type' => 'application/json'], json_encode(['TaxRates' => array_map(
            fn ($r) => ['Name' => $r[0], 'TaxType' => $r[1], 'EffectiveRate' => $r[2], 'Status' => 'ACTIVE', 'CanApplyToRevenue' => true],
            $rates
        )]));
    }

    private const UK_RATES = [
        ['20% (VAT on Income)', 'OUTPUT2', 20.0],
        ['Zero Rated Income', 'ZERORATEDOUTPUT', 0.0],
        ['Exempt Income', 'EXEMPTOUTPUT', 0.0],
        ['No VAT', 'NONE', 0.0],
    ];

    private int $invoiceCount = 0;

    private function invoice(array $data = [], string $status = 'Issued'): CrmRecord
    {
        $reference = 'INV-'.str_pad((string) ++$this->invoiceCount, 3, '0', STR_PAD_LEFT);

        return CrmRecord::create(['created_by' => $this->admin()->id,
            'module' => 'invoices',
            'reference' => $reference,
            'title' => 'Harris & Co',
            'status' => $status,
            'amount_minor' => 10000,
            'data' => array_merge([
                'reference' => $reference,
                'status' => $status,
                'instructing_party' => 'Harris & Co',
                'contact_email' => 'accounts@example.test',
                // Already matched to a Xero contact, so these tests make no contact lookups.
                'xero_contact_id' => 'contact-1',
                'xero_contact_name' => 'Harris & Co',
                'xero_contact_name_crm' => 'Harris & Co',
                'xero_contact_email' => 'accounts@example.test',
            ], $data),
        ]);
    }

    private function request(int $i): \Psr\Http\Message\RequestInterface
    {
        return $this->history[$i]['request'];
    }

    public function test_editing_a_linked_invoice_updates_it_in_xero_instead_of_creating_a_copy(): void
    {
        $this->liveXero();
        $this->mock->append(
            $this->xeroContacts([['ContactID' => 'contact-1', 'Name' => 'Harris & Co', 'EmailAddress' => 'accounts@example.test',
                'Addresses' => [['AddressType' => 'POBOX', 'AddressLine1' => '1 Street']], 'Phones' => [['PhoneType' => 'DEFAULT', 'PhoneNumber' => '0113']]]]),
            $this->xeroInvoice('AUTHORISED'),
            $this->xeroInvoice('AUTHORISED', 0, 150)
        );
        $admin = $this->admin();
        $case = CrmRecord::create(['created_by' => $this->admin()->id, 'module' => 'cases', 'reference' => 'MLD-001', 'title' => 'Client', 'status' => 'New', 'data' => []]);

        $this->actingAs($admin)->post('/records/invoices', [
            'case_id' => $case->id, 'reference' => 'INV-001', 'instructing_party' => 'Harris & Co', 'amount' => '100.00', 'status' => 'Issued', 'push_to_xero' => '1',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $inv = CrmRecord::where('module', 'invoices')->firstOrFail();
        $this->assertSame('xero-abc', $inv->data['xero_invoice_id']);
        $this->assertStringEndsWith('/Contacts', $this->request(0)->getUri()->getPath());
        $this->assertSame('PUT', $this->request(1)->getMethod());
        $this->assertStringEndsWith('/Invoices', $this->request(1)->getUri()->getPath());

        // Edited without ticking "push": it is linked, so it must still update the same Xero invoice.
        $this->put('/records/invoices/'.$inv->id, [
            'case_id' => $case->id, 'reference' => 'INV-001', 'instructing_party' => 'Harris & Co', 'amount' => '150.00', 'status' => 'Issued',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertCount(3, $this->history);
        $this->assertSame('POST', $this->request(2)->getMethod());
        $this->assertStringEndsWith('/Invoices/xero-abc', $this->request(2)->getUri()->getPath());
        $this->assertStringContainsString('"InvoiceID":"xero-abc"', (string) $this->request(2)->getBody());
        $this->assertSame('150.00', $inv->fresh()->data['outstanding_balance']);
    }

    public function test_voiding_in_the_crm_voids_the_xero_invoice(): void
    {
        $this->liveXero();
        $this->mock->append($this->xeroInvoice('VOIDED', 0, 0));
        $inv = $this->invoice(['xero_invoice_id' => 'xero-abc', 'xero_status' => 'AUTHORISED']);
        $case = CrmRecord::create(['created_by' => $this->admin()->id, 'module' => 'cases', 'reference' => 'MLD-001', 'title' => 'Client', 'status' => 'New', 'data' => []]);

        $this->actingAs($this->admin())->put('/records/invoices/'.$inv->id, [
            'case_id' => $case->id, 'reference' => 'INV-001', 'instructing_party' => 'Harris & Co', 'amount' => '100.00', 'status' => 'Void',
        ])->assertSessionHasNoErrors();

        $body = (string) $this->request(0)->getBody();
        $this->assertStringContainsString('"Status":"VOIDED"', $body);
        $this->assertSame('VOIDED', $inv->fresh()->data['xero_status']);
    }

    public function test_approve_and_send_authorises_the_draft_then_emails_it(): void
    {
        $this->liveXero();
        $this->mock->append($this->xeroInvoice('AUTHORISED'), new Response(204));
        $inv = $this->invoice(['xero_invoice_id' => 'xero-abc', 'xero_status' => 'DRAFT'], 'Draft');

        $this->actingAs($this->admin())->post('/xero/invoices/'.$inv->id.'/send')
            ->assertRedirect('/records/invoices/'.$inv->id)->assertSessionHasNoErrors();

        $this->assertStringContainsString('"Status":"AUTHORISED"', (string) $this->request(0)->getBody());
        $this->assertSame('POST', $this->request(1)->getMethod());
        $this->assertStringEndsWith('/Invoices/xero-abc/Email', $this->request(1)->getUri()->getPath());

        $inv->refresh();
        $this->assertSame('Issued', $inv->status);
        $this->assertTrue($inv->data['xero_sent_to_contact']);
        $this->assertDatabaseHas('audit_events', ['record_id' => $inv->id, 'action' => 'Approved and emailed invoice via Xero']);
    }

    public function test_send_requires_a_contact_email(): void
    {
        $this->liveXero();
        $inv = $this->invoice(['contact_email' => null, 'xero_contact_email' => null, 'xero_invoice_id' => 'xero-abc', 'xero_status' => 'DRAFT'], 'Draft');

        $this->actingAs($this->admin())->post('/xero/invoices/'.$inv->id.'/send')->assertSessionHasErrors('xero');
        $this->assertCount(0, $this->history);
    }

    public function test_xero_rejection_is_shown_and_kept_on_the_invoice(): void
    {
        $this->liveXero();
        $this->mock->append(new Response(400, ['Content-Type' => 'application/json'], json_encode([
            'Elements' => [['ValidationErrors' => [['Message' => 'Contact has no email address']]]],
        ])));
        $inv = $this->invoice(['xero_invoice_id' => 'xero-abc', 'xero_status' => 'AUTHORISED']);

        $this->actingAs($this->admin())->post('/xero/invoices/'.$inv->id.'/send')->assertSessionHasErrors('xero');
        $this->assertStringContainsString('Contact has no email address', $inv->fresh()->data['xero_error']);
        $this->get('/records/invoices/'.$inv->id)->assertOk()->assertSee('Contact has no email address');
    }

    public function test_recording_a_payment_posts_it_to_xero_and_marks_the_invoice_paid(): void
    {
        $this->liveXero();
        $this->mock->append(
            new Response(200, ['Content-Type' => 'application/json'], json_encode(['Payments' => [['PaymentID' => 'pay-1']]])),
            $this->xeroInvoice('PAID', 100, 0)
        );
        $inv = $this->invoice(['xero_invoice_id' => 'xero-abc', 'xero_status' => 'AUTHORISED']);

        $this->actingAs($this->admin())->post('/xero/invoices/'.$inv->id.'/payment', [
            'payment_amount' => '100.00', 'payment_date' => now()->toDateString(), 'payment_reference' => 'BACS 123',
        ])->assertSessionHasNoErrors();

        $this->assertSame('POST', $this->request(0)->getMethod());
        $this->assertStringEndsWith('/Payments', $this->request(0)->getUri()->getPath());
        $body = (string) $this->request(0)->getBody();
        $this->assertStringContainsString('"Code":"090"', $body);
        $this->assertStringContainsString('"InvoiceID":"xero-abc"', $body);
        $this->assertStringContainsString('"Reference":"BACS 123"', $body);

        $inv->refresh();
        $this->assertSame('Paid', $inv->status);
        $this->assertSame('0.00', $inv->data['outstanding_balance']);
    }

    public function test_payment_needs_the_bank_account_code(): void
    {
        $this->liveXero();
        config(['services.xero.payment_account_code' => null]);
        $inv = $this->invoice(['xero_invoice_id' => 'xero-abc', 'xero_status' => 'AUTHORISED']);

        $this->actingAs($this->admin())->post('/xero/invoices/'.$inv->id.'/payment', [
            'payment_amount' => '10', 'payment_date' => now()->toDateString(),
        ])->assertSessionHasErrors('xero');
        $this->assertCount(0, $this->history);
    }

    public function test_webhook_rejects_bad_signatures_and_refreshes_invoices_on_good_ones(): void
    {
        $this->liveXero();
        $this->mock->append($this->xeroInvoice('PAID', 100, 0));
        $inv = $this->invoice(['xero_invoice_id' => 'xero-abc', 'xero_status' => 'AUTHORISED']);
        $payload = json_encode(['events' => [[
            'resourceId' => 'xero-abc', 'tenantId' => 'tenant-1', 'eventCategory' => 'INVOICE', 'eventType' => 'UPDATE',
        ]]]);

        $this->call('POST', '/xero/webhook', [], [], [], ['HTTP_X_XERO_SIGNATURE' => 'wrong', 'CONTENT_TYPE' => 'application/json'], $payload)
            ->assertStatus(401);

        $signature = base64_encode(hash_hmac('sha256', $payload, 'test-webhook-key', true));
        $this->call('POST', '/xero/webhook', [], [], [], ['HTTP_X_XERO_SIGNATURE' => $signature, 'CONTENT_TYPE' => 'application/json'], $payload)
            ->assertStatus(200);

        $this->assertSame('Paid', $inv->fresh()->status);
    }

    public function test_scheduled_sync_only_pulls_and_never_pushes(): void
    {
        $this->liveXero();
        $this->mock->append($this->xeroInvoice('PAID', 100, 0));
        $this->invoice(['xero_invoice_id' => 'xero-abc', 'xero_status' => 'AUTHORISED']);
        $unsent = $this->unmatchedInvoice();

        $this->artisan('xero:sync')->assertSuccessful();

        $this->assertCount(1, $this->history);
        $this->assertSame('GET', $this->request(0)->getMethod());
        $this->assertArrayNotHasKey('xero_invoice_id', $unsent->fresh()->data);
    }

    public function test_demo_mode_send_and_part_payments_work_end_to_end(): void
    {
        config(['services.xero.mode' => 'demo']);
        $admin = $this->admin();
        $this->actingAs($admin)->get('/xero/connect')->assertRedirect();
        $state = session('xero_oauth_state');
        $this->get('/xero/callback?code=demo&state='.$state)->assertRedirect('/financials');

        $inv = $this->invoice([], 'Draft');
        $this->post('/xero/invoices/'.$inv->id.'/send')->assertSessionHasNoErrors();
        $this->post('/xero/invoices/'.$inv->id.'/payment', ['payment_amount' => '40', 'payment_date' => now()->toDateString()])->assertSessionHasNoErrors();
        $this->assertSame('60.00', $inv->fresh()->data['outstanding_balance']);
        $this->assertSame('Issued', $inv->fresh()->status);

        $this->post('/xero/invoices/'.$inv->id.'/payment', ['payment_amount' => '60', 'payment_date' => now()->toDateString()])->assertSessionHasNoErrors();
        $this->assertSame('Paid', $inv->fresh()->status);

        $this->get('/records/invoices/'.$inv->id)->assertOk()->assertSee('Emailed to client');
    }

    private function unmatchedInvoice(array $data = []): CrmRecord
    {
        return $this->invoice(array_merge([
            'xero_contact_id' => null, 'xero_contact_name' => null, 'xero_contact_name_crm' => null, 'xero_contact_email' => null,
        ], $data));
    }

    public function test_existing_xero_contact_is_matched_by_name_and_missing_details_filled_in(): void
    {
        $this->liveXero();
        $directory = CrmRecord::create(['created_by' => $this->admin()->id, 'module' => 'contacts', 'title' => 'Harris & Co', 'status' => 'Active', 'data' => [
            'name' => 'Harris & Co', 'type' => 'Solicitor', 'email' => 'accounts@example.test', 'phone' => '0113 496 0000',
            'address' => "1 Park Row\nLeeds LS1 5HN",
        ]]);
        $this->mock->append(
            $this->xeroContacts([
                ['ContactID' => 'other', 'Name' => 'Harris & Co Solicitors (Old)'],
                ['ContactID' => 'contact-9', 'Name' => 'HARRIS  & CO', 'EmailAddress' => '', 'Addresses' => [], 'Phones' => []],
            ]),
            $this->xeroContacts([['ContactID' => 'contact-9', 'Name' => 'HARRIS & CO', 'EmailAddress' => 'accounts@example.test']]),
            $this->xeroInvoice('AUTHORISED')
        );
        $inv = $this->unmatchedInvoice(['instructing_party' => 'Harris & Co']);

        $this->assertTrue(app(XeroService::class)->syncSingleInvoice(XeroConnection::first(), $inv));

        $this->assertStringContainsString('searchTerm=', $this->request(0)->getUri()->getQuery());
        $update = $this->request(1);
        $this->assertSame('POST', $update->getMethod());
        $this->assertStringEndsWith('/Contacts/contact-9', $update->getUri()->getPath());
        $body = (string) $update->getBody();
        $this->assertStringContainsString('"EmailAddress":"accounts@example.test"', $body);
        $this->assertStringContainsString('"AddressLine1":"1 Park Row"', $body);
        $this->assertStringContainsString('"PostalCode":"LS1 5HN"', $body);
        $this->assertStringContainsString('"PhoneNumber":"0113 496 0000"', $body);

        $invoiceBody = (string) $this->request(2)->getBody();
        $this->assertStringContainsString('"ContactID":"contact-9"', $invoiceBody);
        $this->assertSame('contact-9', $inv->fresh()->data['xero_contact_id']);
        $this->assertSame('contact-9', $directory->fresh()->data['xero_contact_id']);
    }

    public function test_new_customer_is_created_once_and_its_id_reused_for_later_invoices(): void
    {
        $this->liveXero();
        $directory = CrmRecord::create(['created_by' => $this->admin()->id, 'module' => 'contacts', 'title' => 'Excelium Legal', 'status' => 'Active', 'data' => ['type' => 'Solicitor']]);
        $this->mock->append(
            $this->xeroContacts([]),                 // search by name: nothing
            $this->xeroContacts([]),                 // search by email: nothing
            $this->xeroContacts([['ContactID' => 'new-1', 'Name' => 'Excelium Legal', 'EmailAddress' => 'ap@excelium.test']]),
            $this->xeroInvoice('AUTHORISED'),
            // Second invoice: looked up by the stored ID, not by name.
            $this->xeroContacts([['ContactID' => 'new-1', 'Name' => 'Excelium Legal', 'EmailAddress' => 'ap@excelium.test',
                'Addresses' => [['AddressLine1' => 'x']], 'Phones' => [['PhoneNumber' => '1']]]]),
            $this->xeroInvoice('AUTHORISED')
        );
        $first = $this->unmatchedInvoice(['instructing_party' => 'Excelium Legal', 'contact_email' => 'ap@excelium.test']);

        $this->assertTrue(app(XeroService::class)->syncSingleInvoice(XeroConnection::first(), $first));
        $this->assertSame('PUT', $this->request(2)->getMethod());
        $this->assertStringEndsWith('/Contacts', $this->request(2)->getUri()->getPath());
        $this->assertSame('new-1', $directory->fresh()->data['xero_contact_id']);

        $second = $this->unmatchedInvoice(['instructing_party' => 'excelium legal ', 'contact_email' => 'ap@excelium.test']);
        $this->app->forgetInstance(XeroService::class);
        $stack = HandlerStack::create($this->mock);
        $stack->push(Middleware::history($this->history));
        $this->app->instance(XeroService::class, (new XeroService)->withHttpHandler($stack));

        $this->assertTrue(app(XeroService::class)->syncSingleInvoice(XeroConnection::first(), $second->fresh()));
        $this->assertStringContainsString('IDs=new-1', $this->request(4)->getUri()->getQuery());
        $this->assertStringContainsString('"ContactID":"new-1"', (string) $this->request(5)->getBody());
        $this->assertCount(6, $this->history);
    }

    public function test_invoice_without_an_instructing_party_is_not_sent(): void
    {
        $this->liveXero();
        $inv = $this->unmatchedInvoice(['instructing_party' => '']);

        $this->assertFalse(app(XeroService::class)->syncSingleInvoice(XeroConnection::first(), $inv));
        $this->assertStringContainsString('instructing party', $inv->fresh()->data['xero_error']);
        $this->assertCount(0, $this->history);
    }

    public function test_vat_type_is_sent_as_the_organisations_tax_rate(): void
    {
        $this->liveXero();
        $this->mock->append($this->xeroTaxRates(self::UK_RATES), $this->xeroInvoice('AUTHORISED'));
        $inv = $this->invoice(['vat_rate' => 'OUTPUT2', 'fee_ex_vat' => '100.00', 'vat_amount' => '20.00']);
        $inv->update(['amount_minor' => 12000]);

        $this->assertTrue(app(XeroService::class)->syncSingleInvoice(XeroConnection::first(), $inv->fresh()));

        $body = (string) $this->request(1)->getBody();
        $this->assertStringContainsString('"TaxType":"OUTPUT2"', $body);
        $this->assertStringContainsString('"LineAmountTypes":"Exclusive"', $body);
        $this->assertSame('20% (VAT on Income)', $inv->fresh()->data['xero_tax_name']);
    }

    public function test_vat_rate_is_matched_by_percentage_when_the_code_differs(): void
    {
        $this->liveXero();
        $this->mock->append(
            $this->xeroTaxRates([['Tax Exempt', 'EXEMPTOUTPUT', 0.0], ['Tax on Sales', 'TAX001', 0.0], ['Sales Tax 20', 'TAX002', 20.0]]),
            $this->xeroInvoice('AUTHORISED')
        );
        $inv = $this->invoice(['vat_rate' => '', 'fee_ex_vat' => '100.00', 'vat_amount' => '20.00']);

        $this->assertTrue(app(XeroService::class)->syncSingleInvoice(XeroConnection::first(), $inv));
        $this->assertStringContainsString('"TaxType":"TAX002"', (string) $this->request(1)->getBody());
    }

    public function test_missing_tax_rate_in_xero_stops_the_invoice_with_a_clear_message(): void
    {
        $this->liveXero();
        $this->mock->append($this->xeroTaxRates([['Tax on Sales', 'TAX001', 0.0]]));
        $inv = $this->invoice(['vat_rate' => 'OUTPUT2']);

        $this->assertFalse(app(XeroService::class)->syncSingleInvoice(XeroConnection::first(), $inv));
        $this->assertStringContainsString('"Test Org" has no active tax rate for 20% sales tax', $inv->fresh()->data['xero_error']);
        $this->assertCount(1, $this->history);
    }

    public function test_exempt_never_falls_back_to_a_zero_rate(): void
    {
        $this->liveXero();
        $this->mock->append($this->xeroTaxRates([['Zero Rated Income', 'ZERORATEDOUTPUT', 0.0]]));
        $inv = $this->invoice(['vat_rate' => 'EXEMPTOUTPUT']);

        $this->assertFalse(app(XeroService::class)->syncSingleInvoice(XeroConnection::first(), $inv));
        $this->assertStringContainsString('VAT-exempt', $inv->fresh()->data['xero_error']);
    }

    public function test_a_xero_total_that_differs_from_the_crm_is_flagged(): void
    {
        $this->liveXero();
        $this->mock->append(new Response(200, ['Content-Type' => 'application/json'], json_encode(['Invoices' => [[
            'InvoiceID' => 'xero-abc', 'InvoiceNumber' => 'INV-001', 'Status' => 'AUTHORISED', 'AmountPaid' => 0, 'AmountDue' => 120, 'Total' => 120,
        ]]])));
        $inv = $this->invoice();

        $this->assertTrue(app(XeroService::class)->syncSingleInvoice(XeroConnection::first(), $inv));
        $this->assertStringContainsString('Xero total is 120.00 but the CRM total is 100.00', $inv->fresh()->data['xero_warning']);
        $this->actingAs($this->admin())->get('/records/invoices/'.$inv->id)->assertOk()->assertSee('Xero total is 120.00');
    }
}
