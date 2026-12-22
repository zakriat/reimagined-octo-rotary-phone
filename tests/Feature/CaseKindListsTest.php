<?php

namespace Tests\Feature;

use App\Models\CrmRecord;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Medical Cases lists MLD… only; Rehabilitation lists RX…; Diagnostics lists DX… (by reference). */
class CaseKindListsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['role' => 'admin', 'active' => true]);
        $this->actingAs($this->admin);
    }

    private function make(string $module, string $reference, string $title, array $data = [], ?string $created = null): CrmRecord
    {
        $record = CrmRecord::create(['module' => $module, 'reference' => $reference, 'title' => $title, 'status' => 'New',
            'created_by' => $this->admin->id, 'data' => array_merge(['reference' => $reference, 'client_name' => $title], $data)]);
        if ($created) {
            $record->forceFill(['created_at' => $created])->save();
        }

        return $record;
    }

    private function flat(string $url): string
    {
        $response = $this->get($url);
        $response->assertOk();

        return preg_replace('/\s+/', ' ', $response->getContent());
    }

    private function seedCases(): void
    {
        $this->make('cases', 'MLD250278', 'Robbie Flynn', ['instructing_party' => 'Harris & Co Solicitors']);
        $this->make('cases', 'RX0007', 'Farhan Bashir', ['instructing_party' => 'Excellum Legal Solicitors', 'rehab_company' => 'Scan.com',
            'accident_date' => '2025-10-15', 'report_type' => 'Psychiatrist'], '2026-10-26 09:52:15');
        $this->make('cases', 'RX0006', 'Mr Balbir Singh', ['instructing_party' => 'MandS Law', 'rehab_company' => 'Geo Therapy & Counselling Ltd',
            'report_type' => 'Other', 'report_type_other' => 'Psychiatric'], '2026-07-29 10:15:29');
        $this->make('cases', 'DX1002', 'Bhuvaneswari Vengadassalam', ['instructing_party' => 'Excellum Legal Solicitors', 'diag_company' => 'Scan.com',
            'accident_date' => '2024-08-09', 'report_type' => 'Other', 'report_type_other' => 'Medical'], '2026-06-24 11:23:38');
        // Imported referrals on a case have no reference of their own and are not rows.
        $rx = CrmRecord::where('reference', 'RX0007')->first();
        CrmRecord::create(['module' => 'rehab', 'case_id' => $rx->id, 'title' => 'Unreferenced Referral', 'status' => 'Active',
            'created_by' => $this->admin->id, 'data' => ['provider' => 'Scan.com']]);
    }

    public function test_medical_cases_list_shows_only_mld(): void
    {
        $this->seedCases();
        // The header timer names the current case, whatever its kind; check the list itself.
        $html = preg_replace('#<div class="case-time-tracker">.*?</script>#s', '', $this->flat('/records/cases'));
        $this->assertStringContainsString('MLD250278', $html);
        foreach (['RX0007', 'RX0006', 'DX1002'] as $ref) {
            $this->assertStringNotContainsString($ref, $html);
        }
        // The snapshot counts only MLD cases.
        $this->assertMatchesRegularExpression('#<b>1</b> <span>ALL CASES</span>#', $html);
    }

    public function test_rehab_list_shows_rx_cases_with_old_columns(): void
    {
        $this->seedCases();
        $html = $this->flat('/records/rehab');
        foreach (['Our Reference', "Client's Name", 'Instructing Party', 'Rehab Company', 'Report Type', 'Accident Date', 'Status', 'Invoice Amount', 'Created'] as $col) {
            $this->assertStringContainsString('<th>'.$col.'</th>', $html);
        }
        $this->assertStringContainsString('RX0007', $html);
        $this->assertStringContainsString('MandS Law', $html);
        $this->assertStringContainsString('Geo Therapy &amp; Counselling Ltd', $html);
        $this->assertStringContainsString('Psychiatric', $html);
        $this->assertStringContainsString('15/10/2025', $html);
        $this->assertStringContainsString('26/10/2026', $html);
        $this->assertStringNotContainsString('MLD250278', $html);
        $this->assertStringNotContainsString('DX1002', $html);
        $this->assertStringNotContainsString('Unreferenced Referral', $html);
        // Newest first, like the old list.
        $this->assertLessThan(strpos($html, 'RX0006'), strpos($html, 'RX0007'));
        // Rows open the case.
        $rx = CrmRecord::where('reference', 'RX0007')->first();
        $this->assertStringContainsString('data-row-href="/records/cases/'.$rx->id.'"', $html);
    }

    public function test_diagnostics_list_shows_dx_cases(): void
    {
        $this->seedCases();
        $html = $this->flat('/records/diagnostics');
        $this->assertStringContainsString('<th>Diagnostic Company</th>', $html);
        $this->assertStringContainsString('DX1002', $html);
        $this->assertStringContainsString('Bhuvaneswari Vengadassalam', $html);
        $this->assertStringContainsString('Medical', $html);
        $this->assertStringContainsString('09/08/2024', $html);
        $this->assertStringNotContainsString('RX0007', $html);
        $this->assertStringNotContainsString('MLD250278', $html);
    }

    public function test_rx_record_made_from_create_record_is_listed_with_its_amount(): void
    {
        $case = $this->make('cases', 'MLD250278', 'Robbie Flynn');
        $rx = CrmRecord::create(['module' => 'rehab', 'case_id' => $case->id, 'reference' => 'RX0008', 'title' => 'Robbie Flynn', 'status' => 'Active',
            'amount_minor' => 12050, 'created_by' => $this->admin->id, 'data' => ['reference' => 'RX0008', 'client_name' => 'Robbie Flynn', 'provider' => 'Physio Plus']]);

        $html = $this->flat('/records/rehab');
        $this->assertStringContainsString('RX0008', $html);
        $this->assertStringContainsString('Physio Plus', $html);
        $this->assertStringContainsString('£120.50', $html);
        $this->assertStringContainsString('data-row-href="/records/rehab/'.$rx->id.'/edit"', $html);
    }

    public function test_invoice_amount_of_an_rx_case_comes_from_its_invoices(): void
    {
        $rx = $this->make('cases', 'RX0001', 'Falak Sher Rafaq');
        CrmRecord::create(['module' => 'invoices', 'case_id' => $rx->id, 'reference' => 'INV-RX0001', 'title' => 'INV', 'status' => 'Issued',
            'amount_minor' => 6600, 'created_by' => $this->admin->id, 'data' => []]);
        CrmRecord::create(['module' => 'invoices', 'case_id' => $rx->id, 'reference' => 'INV-RX0001-2', 'title' => 'INV', 'status' => 'Void',
            'amount_minor' => 9999, 'created_by' => $this->admin->id, 'data' => []]);

        $this->assertStringContainsString('£66.00', $this->flat('/records/rehab'));
    }
}
