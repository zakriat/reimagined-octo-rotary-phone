<?php

namespace Tests\Feature;

use App\Models\CrmRecord;
use App\Models\User;
use App\Support\PriorCases;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** RX/DX cases are Rehab/RX and Diagnostic records of their own, with their own documents. */
class RxDxRecordsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->admin = User::factory()->create(['role' => 'admin', 'active' => true]);
        $this->actingAs($this->admin);
    }

    private function record(string $module, ?string $ref, string $title, array $data = [], array $attrs = []): CrmRecord
    {
        return CrmRecord::create(array_merge(['module' => $module, 'reference' => $ref, 'title' => $title, 'status' => 'New',
            'created_by' => $this->admin->id, 'data' => $data], $attrs));
    }

    /** An imported RX case as it was before: a case record plus a rehab referral holding the rehab details. */
    private function importedRx(): array
    {
        $case = $this->record('cases', 'RX0002', 'Harwider Singh', ['reference' => 'RX0002', 'client_name' => 'Harwider Singh',
            'date_of_birth' => '1985-08-13', 'phone' => '07448184805', 'landline' => '07448184805', 'client_email' => 'jan@simplytherapy.co.uk',
            'address' => '51 Cookson Road Leicester', 'postcode' => 'LE4 9WT', 'ip_reference' => 'EX/AB/000162/1', 'accident_date' => '2024-06-28',
            'instructing_party' => 'Excellum Legal Solicitors', 'report_type' => 'Psychiatrist', 'rehab_company' => 'Simply Therapy',
            'rehab_treatment_type' => 'CBT (Cognitive Behavioural Therapy)', 'rehab_sessions' => 10, 'expert' => 'Mr Qamar A K Lodhi',
            'legacy_source' => 'worksuite', 'legacy_id' => 'case-188'], ['status' => 'Awaiting report']);
        $case->forceFill(['created_at' => '2026-06-01 11:09:00'])->save();
        $referral = $this->record('rehab', null, 'Harwider Singh', ['case_id' => $case->id, 'client_name' => 'Harwider Singh', 'provider' => 'Simply Therapy (Jan Joshi)',
            'rehab_treatment' => 'CBT (Cognitive Behavioural Therapy)', 'sessions' => 10, 'mobile' => '07448184805', 'address_line_1' => '51 Cookson Road Leicester',
            'legacy_source' => 'worksuite', 'legacy_id' => 'rehab-188'], ['case_id' => $case->id, 'status' => 'Active']);
        DB::table('documents')->insert(['case_id' => $case->id, 'user_id' => $this->admin->id, 'name' => 'Harwinder_Singh_13-08-1985.docx',
            'path' => 'medical-cases/188/h.docx', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('case_notes')->insert(['case_id' => $case->id, 'user_id' => $this->admin->id, 'body' => 'Called client', 'created_at' => now(), 'updated_at' => now()]);
        $appt = $this->record('appointments', null, 'Appt', ['case_id' => $case->id], ['case_id' => $case->id]);
        DB::table('audit_events')->insert(['user_id' => $this->admin->id, 'action' => 'Viewed', 'record_id' => $case->id, 'created_at' => now()]);

        return [$case, $referral, $appt];
    }

    public function test_conversion_makes_one_rehab_record_with_everything_moved(): void
    {
        [$case, $referral, $appt] = $this->importedRx();
        $mld = $this->record('cases', 'MLD250191', 'Someone Else');
        $mldReferral = $this->record('rehab', null, 'Someone Else', ['case_id' => $mld->id, 'provider' => 'Physio'], ['case_id' => $mld->id, 'status' => 'Active']);

        $this->artisan('crm:convert-rx-dx')->assertSuccessful();

        $this->assertNull(CrmRecord::withArchived()->find($case->id), 'The case half is gone.');
        $rx = CrmRecord::withArchived()->where('reference', 'RX0002')->sole();
        $this->assertSame($referral->id, $rx->id);
        $this->assertSame('rehab', $rx->module);
        $this->assertNull($rx->case_id, 'Stand-alone, like in the old CRM.');
        $this->assertSame('Harwider Singh', $rx->title);
        $this->assertSame('Awaiting report', $rx->status);
        $this->assertSame('2026-06-01 11:09:00', $rx->created_at->format('Y-m-d H:i:s'));
        $d = $rx->data;
        $this->assertSame('Simply Therapy (Jan Joshi)', $d['provider']);
        $this->assertSame('CBT (Cognitive Behavioural Therapy)', $d['rehab_treatment']);
        $this->assertSame(10, $d['sessions']);
        $this->assertSame('1985-08-13', $d['date_of_birth']);
        $this->assertSame('jan@simplytherapy.co.uk', $d['client_email']);
        $this->assertSame('LE4 9WT', $d['postcode']);
        $this->assertSame('07448184805', $d['landline']);
        $this->assertSame('EX/AB/000162/1', $d['ip_reference']);
        $this->assertSame('Excellum Legal Solicitors', $d['instructing_party']);
        $this->assertSame('Psychiatrist', $d['report_type']);
        $this->assertSame('Mr Qamar A K Lodhi', $d['expert']);
        $this->assertSame('RX0002', $d['reference']);
        $this->assertArrayNotHasKey('case_id', array_filter($d));

        $this->assertSame(1, DB::table('documents')->where('case_id', $rx->id)->count());
        $this->assertSame(1, DB::table('case_notes')->where('case_id', $rx->id)->count());
        $this->assertSame($rx->id, $appt->fresh()->case_id);
        $this->assertSame(1, DB::table('audit_events')->where('record_id', $rx->id)->where('action', 'Viewed')->count());

        // Rehab on an MLD case stays a referral of that case.
        $this->assertSame($mld->id, $mldReferral->fresh()->case_id);
        $this->assertNull($mldReferral->fresh()->reference);

        // Running it again changes nothing.
        $this->artisan('crm:convert-rx-dx')->assertSuccessful();
        $this->assertSame(1, CrmRecord::withArchived()->where('reference', 'RX0002')->count());
    }

    public function test_dx_case_becomes_a_diagnostic_record_and_dry_run_changes_nothing(): void
    {
        $case = $this->record('cases', 'DX1002', 'Bhuvaneswari Vengadassalam', ['reference' => 'DX1002', 'client_name' => 'Bhuvaneswari Vengadassalam',
            'diag_company' => 'Scan.com', 'diag_list' => 'X-Ray', 'phone' => '07771118086', 'address' => '2 Brangate Close, Leicester LE4 3GF'],
            ['archived_at' => now(), 'status' => 'Archived']);

        $this->artisan('crm:convert-rx-dx', ['--dry-run' => true])->assertSuccessful();
        $this->assertSame('cases', CrmRecord::withArchived()->find($case->id)->module);

        $this->artisan('crm:convert-rx-dx')->assertSuccessful();
        $dx = CrmRecord::withArchived()->where('reference', 'DX1002')->sole();
        $this->assertSame('diagnostics', $dx->module);
        $this->assertSame('Scan.com', $dx->data['provider']);
        $this->assertSame('X-Ray', $dx->data['diagnostic_type']);
        $this->assertSame('07771118086', $dx->data['mobile']);
        $this->assertSame('2 Brangate Close, Leicester LE4 3GF', $dx->data['address']);
        $this->assertNotNull($dx->archived_at, 'An archived case stays archived.');
        $this->assertSame('Cancelled', $dx->status);
    }

    public function test_rehab_page_has_documents_with_upload_view_type_and_delete(): void
    {
        $rx = $this->record('rehab', 'RX0002', 'Harwider Singh', ['reference' => 'RX0002', 'client_name' => 'Harwider Singh'], ['status' => 'New']);

        $this->post('/cases/'.$rx->id.'/documents', ['document' => UploadedFile::fake()->create('letter.pdf', 10, 'application/pdf'),
            'document_type' => 'Instructions Letter Rehab Treatment'])->assertSessionHasNoErrors();
        $doc = DB::table('documents')->where('case_id', $rx->id)->sole();
        $this->assertSame('Instructions Letter Rehab Treatment', $doc->category);

        $html = preg_replace('/\s+/', ' ', $this->get('/records/rehab/'.$rx->id.'/edit')->assertOk()->getContent());
        $this->assertStringContainsString('<option value="New" selected>', $html, 'The status list has the RX statuses and keeps New.');
        $this->assertStringContainsString('Uploaded Documents', $html);
        $this->assertStringContainsString('action="/cases/'.$rx->id.'/documents"', $html);
        $this->assertStringContainsString('data-doc-view="letter.pdf"', $html);
        $this->assertStringContainsString('Instructions Letter Rehab Treatment', $html);

        $this->get('/documents/'.$doc->id.'/view')->assertOk();
        $this->get('/documents/'.$doc->id)->assertOk();
        $this->patch('/documents/'.$doc->id, ['document_type' => 'Invoice'])->assertSessionHasNoErrors();
        $this->assertSame('Invoice', DB::table('documents')->find($doc->id)->category);
        $this->delete('/documents/'.$doc->id)->assertRedirect();
        $this->assertSame(0, DB::table('documents')->count());
    }

    public function test_document_dropped_on_a_standalone_diagnostic_form_is_kept_on_that_record(): void
    {
        $this->post('/records/diagnostics', ['client_name' => 'Sailab Sori', 'status' => 'New',
            'document' => UploadedFile::fake()->create('scan.pdf', 10, 'application/pdf')])->assertSessionHasNoErrors();
        $dx = CrmRecord::where('module', 'diagnostics')->sole();
        $this->assertNull($dx->case_id);
        $this->assertSame('DX1001', $dx->reference);
        $this->assertSame('scan.pdf', DB::table('documents')->where('case_id', $dx->id)->value('name'));
    }

    public function test_prior_cases_include_rx_records_and_link_to_their_page(): void
    {
        $mld = $this->record('cases', 'MLD250183', 'Harwider Singh', ['client_name' => 'Harwider Singh', 'date_of_birth' => '1985-08-13']);
        $rx = $this->record('rehab', 'RX0002', 'Harwider Singh', ['client_name' => 'Harwider Singh', 'date_of_birth' => '1985-08-13']);
        $this->record('rehab', null, 'Harwider Singh', ['client_name' => 'Harwider Singh', 'date_of_birth' => '1985-08-13', 'case_id' => $mld->id], ['case_id' => $mld->id]);

        $this->assertSame(['RX0002'], PriorCases::for($mld)->map(fn ($p) => $p['case']->reference)->all(), 'Referrals of the case itself are not prior cases.');
        $this->get('/records/cases/'.$mld->id.'/edit')->assertOk()->assertSee('href="/records/rehab/'.$rx->id.'/edit"', false);
    }
}
