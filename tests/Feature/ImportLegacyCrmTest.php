<?php

namespace Tests\Feature;

use App\Models\CrmRecord;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PDO;
use Tests\TestCase;

class ImportLegacyCrmTest extends TestCase
{
    use RefreshDatabase;

    private string $legacyPath;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['role' => 'admin', 'active' => true]);
        $this->legacyPath = tempnam(sys_get_temp_dir(), 'newmld').'.sqlite';
        $this->buildLegacyDatabase();
    }

    protected function tearDown(): void
    {
        @unlink($this->legacyPath);
        parent::tearDown();
    }

    private function buildLegacyDatabase(): void
    {
        $pdo = new PDO('sqlite:'.$this->legacyPath);
        $pdo->exec(<<<'SQL'
            CREATE TABLE company_settings (company_name TEXT, company_email TEXT, address_line_1 TEXT, address_line_2 TEXT, city TEXT, postcode TEXT);
            CREATE TABLE medical_experts (id INTEGER, title TEXT, name TEXT, email TEXT, mobile TEXT, phone TEXT, specialization TEXT, address TEXT);
            CREATE TABLE instructing_parties (id INTEGER, name TEXT, email TEXT, phone TEXT, address TEXT);
            CREATE TABLE diagnostic_companies (id INTEGER, party_name TEXT, email TEXT, phone TEXT, address TEXT);
            CREATE TABLE rehab_companies (id INTEGER, party_name TEXT, email TEXT, phone TEXT, address TEXT);
            CREATE TABLE clients (id INTEGER, first_name TEXT, last_name TEXT, email TEXT, dob TEXT, mobile TEXT, landline TEXT, address_line_1 TEXT, city TEXT, postcode TEXT);
            CREATE TABLE medical_cases (id INTEGER, client_id INTEGER, instructing_party_id INTEGER, our_ref TEXT, ip_reference_no TEXT, case_status TEXT, case_type TEXT, accident_type TEXT, custom_report_type TEXT, report_type TEXT, accident_date TEXT, case_history TEXT, deleted_at TEXT);
            CREATE TABLE case_appointments (id INTEGER, medical_case_id INTEGER, medical_expert_id INTEGER, appointment_date TEXT, appointment_time TEXT, appointment_status TEXT, venue_name TEXT, venue_address TEXT, venue_type TEXT, special_instructions TEXT);
            CREATE TABLE case_diagnostics (id INTEGER, medical_case_id INTEGER, diagnostic_company_id INTEGER, diagnostic_date TEXT, notes TEXT);
            CREATE TABLE case_rehabs (id INTEGER, medical_case_id INTEGER, rehab_company_id INTEGER, contact_person TEXT, number_of_sessions INTEGER, notes TEXT);
            CREATE TABLE case_financials (id INTEGER, medical_case_id INTEGER, ip_invoice_amount REAL, expert_invoice_amount REAL, invoice_date TEXT, payment_received_date TEXT, is_paid INTEGER, ip_payment_due_date TEXT, financial_notes TEXT);
            CREATE TABLE case_notes (id INTEGER, medical_case_id INTEGER, note TEXT, created_at TEXT, updated_at TEXT);
            CREATE TABLE case_documents (id INTEGER, medical_case_id INTEGER, document_name TEXT, file_path TEXT, created_at TEXT, updated_at TEXT, deleted_at TEXT);

            INSERT INTO medical_experts VALUES (1, 'Dr', 'Ahmed', 'ahmed@example.test', '07700', NULL, 'Orthopaedics', NULL);
            INSERT INTO instructing_parties VALUES (1, 'Harris & Co', 'accounts@harris.test', '0113', '1 Park Row');
            INSERT INTO diagnostic_companies VALUES (1, 'Scan Centre', NULL, NULL, NULL), (2, 'Hearing Lab', NULL, NULL, NULL);
            INSERT INTO rehab_companies VALUES (1, 'Physio Plus', NULL, NULL, NULL);
            INSERT INTO clients VALUES (1, 'Jane', 'Doe', 'jane@example.test', '1980-02-03', '07111', NULL, '5 High St', 'Leeds', 'LS1 1AA'),
                                       (2, 'Berk', 'Pittman', NULL, NULL, NULL, NULL, NULL, NULL, NULL);
            INSERT INTO medical_cases VALUES (1, 1, 1, 'MLD250001', 'IP-1', 'instructions_sent', 'standard', 'rta', NULL, 'gp_report', '2025-01-01', 'History', NULL),
                                             (2, 2, 1, 'MLD250002', NULL, 'report_sent', 'standard', NULL, NULL, NULL, NULL, NULL, NULL);
            INSERT INTO case_appointments VALUES (1, 1, 1, '2025-03-01', '10:00:00', 'attended', 'Clinic A', NULL, NULL, NULL),
                                                 (2, 1, 1, '2025-04-01', '11:00:00', 'scheduled', 'Clinic A', NULL, NULL, NULL);
            INSERT INTO case_diagnostics VALUES (1, 1, 1, '2025-03-10', 'MRI'), (2, 1, 2, '2025-03-20', 'Hearing');
            INSERT INTO case_rehabs VALUES (1, 1, 1, NULL, 6, 'Physio'), (2, 1, NULL, 'Sam CBT', 8, 'CBT');
            INSERT INTO case_financials VALUES (1, 1, 1200, 300, '2025-05-01', '2025-05-20', 1, '2025-05-31', NULL),
                                               (2, 2, NULL, 250, NULL, NULL, 0, '2022-06-14', NULL);
        SQL);
    }

    private function import(array $options = []): \Illuminate\Testing\PendingCommand
    {
        return $this->artisan('crm:import-legacy', ['--dsn' => 'sqlite:'.$this->legacyPath] + $options);
    }

    public function test_every_diagnostic_rehab_and_appointment_row_is_imported_with_client_details(): void
    {
        $this->import()->assertSuccessful();

        $diags = CrmRecord::where('module', 'diagnostics')->orderBy('id')->get();
        $this->assertCount(2, $diags);
        $this->assertSame(['DX1001', 'DX1002'], $diags->pluck('reference')->all());
        $this->assertSame(['Scan Centre', 'Hearing Lab'], $diags->pluck('data.provider')->all());
        $this->assertSame('Jane Doe', $diags[0]->title);
        $this->assertSame('Jane Doe', $diags[0]->data['client_name']);
        $this->assertSame('1980-02-03', $diags[0]->data['date_of_birth']);
        $this->assertSame('Harris & Co', $diags[0]->data['instructing_party']);

        $rehab = CrmRecord::where('module', 'rehab')->orderBy('id')->get();
        $this->assertCount(2, $rehab);
        $this->assertSame(['RX0001', 'RX0002'], $rehab->pluck('reference')->all());
        $this->assertSame('Sam CBT', $rehab[1]->data['provider']);
        $this->assertSame('LS1 1AA', $rehab[0]->data['postcode']);

        $this->assertSame(2, CrmRecord::where('module', 'appointments')->count());
    }

    public function test_invoices_use_only_the_client_invoice_amount(): void
    {
        $this->import()->assertSuccessful();

        $invoices = CrmRecord::where('module', 'invoices')->get();
        $this->assertCount(1, $invoices, 'The case with only an expert fee must not get a sales invoice.');
        $inv = $invoices->first();
        $this->assertSame('INV-MLD250001', $inv->reference);
        $this->assertSame(120000, $inv->amount_minor);
        $this->assertSame('Paid', $inv->status);
        $this->assertSame('2025-05-01', $inv->data['invoice_date']);
        $this->assertSame('Harris & Co', $inv->data['instructing_party']);
        $this->assertSame('accounts@harris.test', $inv->data['contact_email']);
        $this->assertSame('300.00', $inv->data['expert_fee']);
        $this->assertTrue($inv->data['legacy']);

        $case2 = CrmRecord::where('reference', 'MLD250002')->first();
        $this->assertSame('250.00', $case2->data['expert_fee']);
    }

    public function test_rerun_repairs_old_imports_without_overwriting_crm_edits(): void
    {
        // Records as the previous importer left them.
        $case = CrmRecord::create(['module' => 'cases', 'reference' => 'MLD250001', 'title' => 'Jane Doe', 'status' => 'Archived',
            'data' => ['reference' => 'MLD250001', 'client_name' => 'Jane Doe', 'status' => 'Archived', 'notes' => 'Edited in CRM'], 'created_by' => $this->admin->id]);
        $oldDiag = CrmRecord::create(['module' => 'diagnostics', 'case_id' => $case->id, 'title' => 'Diagnostic Referral · MLD250001', 'status' => 'Booked',
            'data' => ['title' => 'Diagnostic Referral · MLD250001', 'provider' => 'Scan Centre', 'status' => 'Booked'], 'created_by' => $this->admin->id]);
        $case2 = CrmRecord::create(['module' => 'cases', 'reference' => 'MLD250002', 'title' => 'Berk Pittman', 'status' => 'Completed',
            'data' => ['reference' => 'MLD250002'], 'created_by' => $this->admin->id]);
        $wrong = CrmRecord::create(['module' => 'invoices', 'case_id' => $case2->id, 'reference' => 'INV-MLD250002', 'title' => 'INV-MLD250002 · Berk Pittman',
            'status' => 'Issued', 'amount_minor' => 25000, 'data' => ['reference' => 'INV-MLD250002', 'amount' => 250, 'status' => 'Issued'], 'created_by' => $this->admin->id]);

        $this->import()->assertSuccessful()->expectsOutputToContain('INV-MLD250002 set to Void');

        $case->refresh();
        $this->assertSame('Archived', $case->status);
        $this->assertSame('Edited in CRM', $case->data['notes']);
        $this->assertSame('jane@example.test', $case->data['client_email'], 'Blank fields are still filled in.');

        $this->assertSame(2, CrmRecord::where('module', 'diagnostics')->count(), 'The old record is reused, not duplicated.');
        $oldDiag->refresh();
        $this->assertSame('diag-1', $oldDiag->data['legacy_id']);
        $this->assertSame('Jane Doe', $oldDiag->title);
        $this->assertSame('Jane Doe', $oldDiag->data['client_name']);
        $this->assertArrayNotHasKey('title', $oldDiag->data);
        $this->assertSame('Booked', $oldDiag->status, 'Status set in the CRM is kept.');
        $this->assertNotNull($oldDiag->reference);

        $wrong->refresh();
        $this->assertSame('Void', $wrong->status);
        $this->assertStringContainsString('expert fee of 250.00', $wrong->data['import_issue']);
    }

    public function test_wrong_invoice_already_in_xero_is_reported_not_changed(): void
    {
        $case2 = CrmRecord::create(['module' => 'cases', 'reference' => 'MLD250002', 'title' => 'Berk Pittman', 'status' => 'Completed',
            'data' => ['reference' => 'MLD250002'], 'created_by' => $this->admin->id]);
        $wrong = CrmRecord::create(['module' => 'invoices', 'case_id' => $case2->id, 'reference' => 'INV-MLD250002', 'title' => 'x',
            'status' => 'Issued', 'amount_minor' => 25000, 'data' => ['xero_invoice_id' => 'abc'], 'created_by' => $this->admin->id]);

        $this->import()->assertSuccessful()->expectsOutputToContain('INV-MLD250002 is in Xero but should not exist');
        $this->assertSame('Issued', $wrong->fresh()->status);
    }

    public function test_running_twice_creates_nothing_new(): void
    {
        $this->import()->assertSuccessful();
        $before = CrmRecord::count();

        $this->import()->assertSuccessful();

        $this->assertSame($before, CrmRecord::count());
    }

    public function test_dry_run_saves_nothing(): void
    {
        $this->import(['--dry-run' => true])->assertSuccessful()->expectsOutputToContain('Dry run: nothing was saved.');

        $this->assertSame(0, CrmRecord::count());
    }

    public function test_rerun_fills_missing_expert_details_without_overwriting_crm_edits(): void
    {
        $pdo = new \PDO('sqlite:'.$this->legacyPath);
        $pdo->exec('ALTER TABLE medical_experts ADD COLUMN gmc_number TEXT');
        $pdo->exec('ALTER TABLE medical_experts ADD COLUMN standard_rate REAL');
        $pdo->exec("UPDATE medical_experts SET gmc_number = '2815455', standard_rate = 225 WHERE id = 1");

        // Imported earlier, before GMC numbers and rates were brought across; phone since edited in the CRM.
        $expert = CrmRecord::create(['module' => 'contacts', 'title' => 'Dr Ahmed', 'status' => 'Active', 'created_by' => $this->admin->id,
            'data' => ['name' => 'Dr Ahmed', 'type' => 'Expert', 'phone' => '0161 000 0000']]);

        $this->import()->assertSuccessful();

        $data = $expert->fresh()->data;
        $this->assertSame('2815455', $data['gmc_number']);
        $this->assertEquals(225, $data['standard_rate']);
        $this->assertSame('0161 000 0000', $data['phone'], 'CRM edits are kept.');
        $this->assertSame('ahmed@example.test', $data['email'], 'Blank details are filled.');
        $this->assertSame(1, CrmRecord::where('module', 'contacts')->where('title', 'Dr Ahmed')->count());
    }
}
