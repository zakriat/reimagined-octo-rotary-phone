<?php

namespace Tests\Feature;

use App\Models\CrmRecord;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Checks that cases, directory entries (IP, ME, providers), diagnostics and rehab save what the forms send. */
class CaseDirectorySaveTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['role' => 'admin', 'active' => true]);
        $this->actingAs($this->admin);
    }

    private function createCase(array $overrides = []): CrmRecord
    {
        $this->post('/records/cases', array_merge([
            'reference' => 'MLD260001',
            'client_name' => 'Jane Doe',
            'status' => 'New',
            'client_email' => 'jane@example.test',
            'date_of_birth' => '1980-02-03',
            'instructing_party' => 'Harris & Co',
            'ip_reference' => 'HC/123',
            'expert' => 'Dr Ahmed',
            'case_type' => 'RTA',
            'report_type' => 'Orthopaedic',
            'accident_date' => '2025-01-10',
        ], $overrides))->assertRedirect()->assertSessionHasNoErrors();

        return CrmRecord::where('module', 'cases')->latest('id')->firstOrFail();
    }

    public function test_medical_case_create_saves_every_field(): void
    {
        $case = $this->createCase();

        $this->assertSame('MLD260001', $case->reference);
        $this->assertSame('Jane Doe', $case->title);
        $this->assertSame('New', $case->status);
        foreach (['client_email' => 'jane@example.test', 'date_of_birth' => '1980-02-03', 'instructing_party' => 'Harris & Co',
            'ip_reference' => 'HC/123', 'expert' => 'Dr Ahmed', 'report_type' => 'Orthopaedic', 'accident_date' => '2025-01-10'] as $key => $value) {
            $this->assertSame($value, $case->data[$key], $key);
        }
    }

    public function test_case_details_tab_saves_ip_and_new_fields_without_losing_other_tabs(): void
    {
        $case = $this->createCase();

        // Only what the overview form posts; Expert tab fields are posted too because they share one form.
        $this->put('/records/cases/'.$case->id, [
            'reference' => 'MLD260001',
            'client_name' => 'Jane Doe',
            'status' => 'Active',
            'instructing_party' => 'Northgate Legal',
            'ip_reference' => 'NG/9',
            'accident_type' => 'Road Traffic Accident',
            'medical_ref_no' => 'MR-77',
            'previous_reference' => 'OLD-1',
            'file_handler' => 'Sam Smith',
            'file_handler_email' => 'sam@northgate.test',
            'instructions_received' => '2026-01-05',
            'instructions_sent' => '2026-01-06',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $case->refresh();
        $this->assertSame('Active', $case->status);
        $this->assertSame('Northgate Legal', $case->data['instructing_party']);
        $this->assertSame('NG/9', $case->data['ip_reference']);
        $this->assertSame('Road Traffic Accident', $case->data['accident_type']);
        $this->assertSame('MR-77', $case->data['medical_ref_no']);
        $this->assertSame('OLD-1', $case->data['previous_reference']);
        $this->assertSame('Sam Smith', $case->data['file_handler']);
        $this->assertSame('sam@northgate.test', $case->data['file_handler_email']);
        $this->assertSame('2026-01-05', $case->data['instructions_received']);
        $this->assertSame('Dr Ahmed', $case->data['expert'], 'Fields not posted are kept.');
        $this->assertSame('jane@example.test', $case->data['client_email']);
    }

    public function test_case_edit_page_has_add_ip_and_add_me_pop_ups(): void
    {
        $case = $this->createCase();

        $response = $this->get('/records/cases/'.$case->id.'/edit');
        $response->assertOk();
        $html = preg_replace('/\s+/', ' ', $response->getContent());
        foreach (['data-directory-target="#caseInstructingParty"', 'data-open-directory-form="expert" data-directory-target="#exp_name"',
            'Add Medical Expert', 'Save Medical Expert', 'File Handler Email'] as $expected) {
            $this->assertStringContainsString($expected, $html);
        }
    }

    public function test_expert_assignment_tab_saves_expert_and_appointment(): void
    {
        $case = $this->createCase();
        $this->put('/records/cases/'.$case->id, [
            'reference' => 'MLD260001', 'client_name' => 'Jane Doe', 'status' => 'Active',
            'expert' => 'Mr Hegab', 'expert_instructions_sent' => '2026-02-01', 'appointment_date' => '2026-02-10',
            'appointment_time' => '10:30', 'appointment_status' => 'Scheduled', 'venue_name' => 'ML House',
        ])->assertSessionHasNoErrors();

        $case->refresh();
        $this->assertSame('Mr Hegab', $case->data['expert']);
        $this->assertSame('2026-02-10', $case->data['appointment_date']);
        $this->assertSame('10:30', $case->data['appointment_time']);
        $this->assertSame('ML House', $case->data['venue_name']);
    }

    public function test_expert_documents_are_listed_under_the_upload_box(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');
        $case = $this->createCase();
        $this->put('/records/cases/'.$case->id, [
            'reference' => 'MLD260001', 'client_name' => 'Jane Doe', 'status' => 'Active', '_return_tab' => 'expert',
            'expert_document_type' => 'Medical Report',
            'expert_document_file' => \Illuminate\Http\UploadedFile::fake()->create('hegab-report.pdf', 50, 'application/pdf'),
        ])->assertSessionHasNoErrors()->assertRedirect('/records/cases/'.$case->id.'/edit?tab=expert#expertDocuments');

        $doc = \Illuminate\Support\Facades\DB::table('documents')->where('case_id', $case->id)->first();
        $this->assertSame('expert', $doc->source);
        $this->assertSame('Medical Report', $doc->category);

        // A file uploaded from the Documents tab is not an expert document.
        \Illuminate\Support\Facades\DB::table('documents')->insert(['case_id' => $case->id, 'user_id' => auth()->id(), 'name' => 'gp-notes.pdf', 'path' => 'x', 'created_at' => now(), 'updated_at' => now()]);

        $html = preg_replace('/\s+/', ' ', $this->get('/records/cases/'.$case->id.'/edit')->getContent());
        preg_match('/<div class="expert-doc-list".*?<div class="subpanel-head">Generate Documents/', $html, $list);
        $this->assertStringContainsString('hegab-report.pdf', $list[0]);
        $this->assertStringContainsString('Medical Report', $list[0]);
        $this->assertStringContainsString('href="/documents/'.$doc->id.'"', $list[0]);
        $this->assertStringContainsString('1 file', $list[0]);
        $this->assertStringContainsString('aria-controls="expertDocsBody">Collapse', $list[0]);

        // Saving another tab comes back to that tab; a bad value falls back to the case page.
        $this->put('/records/cases/'.$case->id, ['reference' => 'MLD260001', 'client_name' => 'Jane Doe', 'status' => 'Active', '_return_tab' => 'rehab'])
            ->assertRedirect('/records/cases/'.$case->id.'/edit?tab=rehab');
        $this->put('/records/cases/'.$case->id, ['reference' => 'MLD260001', 'client_name' => 'Jane Doe', 'status' => 'Active', '_return_tab' => '//evil.test'])
            ->assertRedirect('/records/cases/'.$case->id);

        // View Case and Edit Case carry the open tab between the two pages.
        $this->get('/records/cases/'.$case->id.'/edit?tab=expert')->assertSee('href="/records/cases/'.$case->id.'?tab=expert"', false);
        $this->get('/records/cases/'.$case->id.'?tab=expert')->assertSee('href="/records/cases/'.$case->id.'/edit?tab=expert"', false);
        $this->get('/records/cases/'.$case->id.'?tab=bogus')->assertSee('href="/records/cases/'.$case->id.'/edit"', false);
        $this->assertStringNotContainsString('gp-notes.pdf', $list[0]);
    }

    public function test_uploaded_documents_can_be_viewed_downloaded_and_deleted(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');
        $case = $this->createCase();
        $this->put('/records/cases/'.$case->id, [
            'reference' => 'MLD260001', 'client_name' => 'Jane Doe', 'status' => 'Active', 'expert_document_type' => 'Medical Report',
            'expert_document_file' => \Illuminate\Http\UploadedFile::fake()->create('report.pdf', 20, 'application/pdf'),
        ])->assertSessionHasNoErrors();
        $this->post('/cases/'.$case->id.'/documents', ['document' => \Illuminate\Http\UploadedFile::fake()->create('notes.docx', 20)])->assertSessionHasNoErrors();
        [$word, $pdf] = \Illuminate\Support\Facades\DB::table('documents')->orderByDesc('id')->get()->all();

        // Both lists show View, Download and Delete icons, and the delete form sits outside the main case form.
        $html = preg_replace('/\s+/', ' ', $this->get('/records/cases/'.$case->id.'/edit')->getContent());
        foreach ([$pdf, $word] as $doc) {
            $this->assertStringContainsString('href="/documents/'.$doc->id.'/view" target="_blank"', $html);
            $this->assertStringContainsString('formaction="/documents/'.$doc->id.'"', $html);
        }
        $this->assertSame(1, substr_count($html, 'id="documentDeleteForm"'));
        $this->assertMatchesRegularExpression('#</form>.*id="documentDeleteForm"#', substr($html, strpos($html, 'id="caseOverviewEditForm"')));

        // A PDF opens in the browser; a Word file downloads.
        $this->get('/documents/'.$pdf->id.'/view')->assertOk()->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('Content-Disposition', 'inline; filename=report.pdf');
        // Word files are converted to PDF for viewing; with no converter set up the viewer offers a download.
        $this->get('/documents/'.$word->id.'/view')->assertOk()->assertSee("This document can't be shown here", false);

        $this->from('/records/cases/'.$case->id.'/edit?tab=expert')->delete('/documents/'.$pdf->id)
            ->assertRedirect('/records/cases/'.$case->id.'/edit?tab=expert')->assertSessionHas('success', '“report.pdf” deleted.');
        $this->assertNull(\Illuminate\Support\Facades\DB::table('documents')->find($pdf->id));
        \Illuminate\Support\Facades\Storage::disk('local')->assertMissing($pdf->path);
        \Illuminate\Support\Facades\Storage::disk('local')->assertExists($word->path);
        $this->assertDatabaseHas('audit_events', ['action' => 'Deleted document “report.pdf”', 'record_id' => $case->id]);
        $this->get('/documents/'.$pdf->id.'/view')->assertNotFound();
    }

    public function test_add_ip_pop_up_saves_all_fields(): void
    {
        $this->postJson('/contacts/quick', [
            'type' => 'Solicitor', 'name' => '  Northgate Legal ', 'contact_person' => 'Sam Smith', 'email' => 'ap@northgate.test',
            'phone' => '0113 000', 'reference_number' => 'SLA-1', 'address' => "1 Street\nLeeds", 'active' => '1',
        ])->assertOk()->assertJson(['name' => 'Northgate Legal', 'type' => 'Solicitor']);

        $ip = CrmRecord::where('module', 'contacts')->firstOrFail();
        $this->assertSame('Northgate Legal', $ip->title);
        $this->assertSame('Sam Smith', $ip->data['contact_person']);
        $this->assertSame('ap@northgate.test', $ip->data['email']);
        $this->assertSame('SLA-1', $ip->data['reference_number']);
        $this->assertSame("1 Street\nLeeds", $ip->data['address']);
        $this->assertSame('Yes', $ip->data['active']);

        $this->postJson('/contacts/quick', ['type' => 'Solicitor', 'name' => 'northgate legal'])->assertStatus(422);
        $this->assertSame(1, CrmRecord::where('module', 'contacts')->count(), 'Duplicates are refused.');
    }

    public function test_add_me_pop_up_saves_all_fields_and_documents(): void
    {
        Storage::fake('local');

        $this->post('/contacts/quick', [
            'type' => 'Expert', 'salutation' => 'Mr', 'name' => 'Ahmed Hegab', 'gmc_number' => '2815455', 'speciality' => 'Orthopaedics',
            'qualifications' => 'FRCS', 'practice_name' => 'ML House', 'email' => 'ah@example.test', 'phone' => '0161', 'mobile' => '07700',
            'secretary_email' => 'sec@example.test', 'secretary_phone' => '0162', 'address' => 'Manchester', 'areas_of_expertise' => 'Knees',
            'standard_rate' => '225.00', 'urgent_rate' => '300', 'court_rate' => '150.50', 'notes' => 'Prefers email',
            'documents' => [UploadedFile::fake()->create('indemnity.pdf', 20, 'application/pdf')],
        ], ['Accept' => 'application/json'])->assertOk()->assertJson(['name' => 'Ahmed Hegab', 'type' => 'Expert']);

        $me = CrmRecord::where('module', 'contacts')->firstOrFail();
        foreach (['salutation' => 'Mr', 'gmc_number' => '2815455', 'speciality' => 'Orthopaedics', 'qualifications' => 'FRCS',
            'practice_name' => 'ML House', 'mobile' => '07700', 'secretary_email' => 'sec@example.test', 'secretary_phone' => '0162',
            'areas_of_expertise' => 'Knees', 'standard_rate' => '225.00', 'urgent_rate' => '300', 'court_rate' => '150.50', 'notes' => 'Prefers email'] as $k => $v) {
            $this->assertSame($v, $me->data[$k], $k);
        }
        $this->assertSame('Yes', $me->data['active'], 'Active unless the box is unticked.');
        $this->assertSame('indemnity.pdf', $me->data['compliance_documents'][0]['name']);
        Storage::disk('local')->assertExists($me->data['compliance_documents'][0]['path']);

        $this->get('/contacts/'.$me->id.'/documents/0')->assertOk();
        $this->get('/records/contacts/'.$me->id)->assertOk()->assertSee('indemnity.pdf');
    }

    public function test_add_me_pop_up_rejects_bad_input(): void
    {
        $this->postJson('/contacts/quick', ['type' => 'Expert', 'name' => '', 'email' => 'not-an-email', 'standard_rate' => '-5'])
            ->assertStatus(422)->assertJsonValidationErrors(['name', 'email', 'standard_rate']);
        $this->assertSame(0, CrmRecord::where('module', 'contacts')->count());
    }

    public function test_diagnostic_and_rehab_companies_save_from_the_directory_form(): void
    {
        foreach (['Diagnostic Company' => 'Scan Centre', 'Rehab Company' => 'Physio Plus'] as $type => $name) {
            $this->post('/records/contacts', [
                'name' => $name, 'type' => $type, 'contact_person' => 'Pat',
                'email' => strtolower(str_replace(' ', '', $name)).'@example.test', 'phone' => '0200', 'address' => '1 Road', 'postcode' => 'LS1 1AA', 'active' => 'Yes',
            ])->assertRedirect()->assertSessionHasNoErrors();
        }

        $companies = CrmRecord::where('module', 'contacts')->orderBy('id')->get();
        $this->assertSame(['Scan Centre', 'Physio Plus'], $companies->pluck('title')->all());
        $this->assertSame(['Diagnostic Company', 'Rehab Company'], $companies->pluck('data.type')->all());
        $this->assertSame('LS1 1AA', $companies[0]->data['postcode']);
        $this->assertSame('Pat', $companies[1]->data['contact_person']);

        // Each is offered only in its own provider dropdown on the case form.
        $case = $this->createCase();
        $html = preg_replace('/\s+/', ' ', $this->get('/records/cases/'.$case->id.'/edit')->getContent());
        preg_match('/id="diag_company".*?<\/select>/', $html, $diag);
        preg_match('/id="rehab_company".*?<\/select>/', $html, $rehab);
        $this->assertStringContainsString('Scan Centre', $diag[0]);
        $this->assertStringNotContainsString('Physio Plus', $diag[0]);
        $this->assertStringContainsString('Physio Plus', $rehab[0]);
        $this->assertStringNotContainsString('Scan Centre', $rehab[0]);
    }

    public function test_diagnostic_record_saves_and_links_to_case(): void
    {
        $case = $this->createCase();

        $this->post('/records/diagnostics', [
            'case_id' => $case->id, 'client_name' => 'Jane Doe', 'medical_ref_no' => 'MR-1', 'ip_reference' => 'HC/123',
            'date_of_birth' => '1980-02-03', 'diagnostic_type' => 'CT Scan (Computed Tomography)', 'status' => 'Booked',
            'mobile' => '07111', 'client_email' => 'jane@example.test', 'address' => '5 High St', 'instructing_party' => 'Harris & Co',
            'provider' => 'Scan Centre', 'scheduled_at' => '2026-03-01T10:00', 'amount' => '450.00', 'due_date' => '2026-03-15',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $dx = CrmRecord::where('module', 'diagnostics')->firstOrFail();
        $this->assertSame($case->id, $dx->case_id);
        $this->assertSame('DX1001', $dx->reference);
        $this->assertSame('Booked', $dx->status);
        $this->assertSame(45000, $dx->amount_minor);
        $this->assertSame('2026-03-15', $dx->due_date->toDateString());
        $this->assertSame('CT Scan (Computed Tomography)', $dx->data['diagnostic_type']);
        $this->assertSame('Scan Centre', $dx->data['provider']);

        // Editing keeps the reference.
        $this->put('/records/diagnostics/'.$dx->id, ['case_id' => $case->id, 'reference' => 'DX1001', 'client_name' => 'Jane Doe', 'status' => 'Completed'])
            ->assertSessionHasNoErrors();
        $this->assertSame('DX1001', $dx->fresh()->reference);
        $this->assertSame('Completed', $dx->fresh()->status);
        $this->assertSame('Scan Centre', $dx->fresh()->data['provider']);
    }

    public function test_rehab_record_saves_and_links_to_case(): void
    {
        $case = $this->createCase();

        $this->post('/records/rehab', [
            'case_id' => $case->id, 'client_name' => 'Jane Doe', 'provider' => 'Physio Plus', 'rehab_treatment' => 'Physiotherapy / Physical Therapy',
            'sessions' => '8', 'address_line_1' => '5 High St', 'city' => 'Leeds', 'postcode' => 'LS1 1AA', 'mobile' => '07111',
            'status' => 'Active', 'amount' => '600', 'expert' => 'Dr Ahmed',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $rx = CrmRecord::where('module', 'rehab')->firstOrFail();
        $this->assertSame($case->id, $rx->case_id);
        $this->assertSame('RX0001', $rx->reference);
        $this->assertSame('Active', $rx->status);
        $this->assertSame(60000, $rx->amount_minor);
        $this->assertSame(8, (int) $rx->data['sessions']);
        $this->assertSame('Physiotherapy / Physical Therapy', $rx->data['rehab_treatment']);
        $this->assertSame('LS1 1AA', $rx->data['postcode']);
    }

    public function test_case_diagnostics_and_rehab_tabs_save_provider_details(): void
    {
        $case = $this->createCase();

        $this->put('/records/cases/'.$case->id, [
            'reference' => 'MLD260001', 'client_name' => 'Jane Doe', 'status' => 'Active',
            'diag_source_type' => 'ml', 'diag_company' => 'Scan Centre', 'diag_email' => 'scan@example.test', 'diag_postcode' => 'LS2 2BB',
            'diag_initial_assessment' => '2026-03-01', 'diag_list' => 'Hearing Tests',
            'rehab_source_type' => 'ip', 'rehab_company' => 'Physio Plus', 'rehab_sessions' => '6', 'rehab_email' => 'physio@example.test',
            'rehab_instruction_date' => '2026-03-02',
        ])->assertSessionHasNoErrors();

        $case->refresh();
        $this->assertSame('Scan Centre', $case->data['diag_company']);
        $this->assertSame('LS2 2BB', $case->data['diag_postcode']);
        $this->assertSame('Hearing Tests', $case->data['diag_list']);
        $this->assertSame('ip', $case->data['rehab_source_type']);
        $this->assertSame(6, (int) $case->data['rehab_sessions']);
        $this->assertSame('2026-03-02', $case->data['rehab_instruction_date']);
    }
}
