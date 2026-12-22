<?php

namespace Tests\Feature;

use App\Models\CrmRecord;
use App\Models\User;
use App\Services\Worksuite\SqlDump;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use ZipArchive;

class ImportWorksuiteCrmTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->admin = User::factory()->create(['role' => 'admin', 'active' => true]);
        $this->dir = sys_get_temp_dir().'/ws-import-'.uniqid();
        mkdir($this->dir);
        file_put_contents($this->dir.'/dump.sql', $this->sql());

        $zip = new ZipArchive;
        $zip->open($this->dir.'/storage.zip', ZipArchive::CREATE);
        $zip->addFromString('storage/app/public/medical-cases/10/gp_records.pdf', 'GP PDF');
        $zip->addFromString('storage/app/public/medical-cases/10/claim.pdf', 'CNF PDF');
        $zip->addFromString('storage/app/public/medical-cases/10/stray_logo.png', 'PNG');
        $zip->addFromString('storage/app/public/expert-documents/5/cv_1765536411_abc.pdf', 'CV');
        $zip->addFromString('storage/app/public/expert-documents/6/ico_1771333333_xyz.pdf', 'ICO');
        $zip->addFromString('storage/framework/sessions/abc', 'session');
        $zip->close();
        $zip->open($this->dir.'/public.zip', ZipArchive::CREATE);
        $zip->addFromString('public/user-uploads/medical-cases/11/instructions.docx', 'DOCX');
        $zip->close();
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir.'/*') as $f) {
            unlink($f);
        }
        rmdir($this->dir);
        parent::tearDown();
    }

    private function sql(): string
    {
        $projectCols = ['id', 'project_name', 'case_type', 'our_ref', 'medical_ref_no', 'ip_reference_no', 'previous_reference', 'client_name', 'client_profession',
            'client_dob', 'client_address', 'address_line_1', 'address_line_2', 'city', 'county', 'postcode', 'client_landline', 'client_mobile', 'client_email',
            'file_handler_email', 'accident_date', 'accident_type', 'custom_accident_type', 'instructing_party_id', 'report_type', 'reporttype_dia', 'custom_report_type',
            'rehab_instructing_party_id', 'diagnostic_company_id', 'expert_name', 'instructions_sent_date', 'instructions_received_date', 'appointment_date',
            'appointment_time', 'appointment_status', 'appointment_duration', 'venue_address', 'venue_phone', 'special_instructions', 'venue_type', 'venue_name',
            'expert_invoice_amount', 'expert_payment_due', 'expert_payment_date', 'ip_invoice_amount', 'ip_payment_due', 'invoice_sent_date', 'invoice_paid',
            'payment_received_date', 'case_status', 'case_history', 'previous_accident_history', 'filling_type', 'filling_type_date', 'report_received_date',
            'report_sent_to_instructing_party_date', 'amendment_requested_date', 'amendment_sent_to_me_date', 'amended_report_sent_date', 'addendum_received_date',
            'addendum_sent_to_me_date', 'addendum_response_received_date', 'addendum_response_sent_date', 'report_sent_to_expert_date', 'rehab_treatment',
            'rehab_case_treatment', 'number_of_sessions', 'rehab_date_of_instruction', 'rehab_type_mc', 'custom_rehab_treatment', 'rehab_treatment_company',
            'list_of_diagnostics', 'diagnostic_date', 'diagnostic_company', 'rehab_type', 'rehab_ml_party_name', 'rehab_ml_contact_person', 'rehab_ml_email',
            'rehab_ml_phone', 'rehab_ml_address', 'rehab_ml_postcode', 'rehab_ml_report_received', 'rehab_ml_report_sent', 'rehab_ip_report_received',
            'rehab_ip_report_sent', 'diagnosis_type', 'diagnosis_ml_party_name', 'diagnosis_ml_contact_person', 'diagnosis_ml_email', 'diagnosis_ml_phone',
            'diagnosis_ml_address', 'diagnosis_ml_postcode', 'diagnosis_ml_report_received', 'diagnosis_ml_report_sent', 'diagnosis_ip_report_received',
            'diagnosis_ip_report_sent', 'report_return_reason', 'extra_data', 'titles', 'custom_document_name', 'reschedule_appointment_date',
            'reschedule_expert_name', 'reexamination_appointment_date', 'reexamination_expert_name', 'created_at', 'deleted_at'];
        $row = fn (array $v) => '('.implode(', ', array_map(fn ($c) => array_key_exists($c, $v) ? ($v[$c] === null ? 'NULL' : "'".addslashes((string) $v[$c])."'") : 'NULL', $projectCols)).')';
        $create = fn (string $t, array $cols) => "CREATE TABLE `{$t}` (\n".implode(",\n", array_map(fn ($c) => "  `{$c}` text DEFAULT NULL", $cols))."\n) ENGINE=InnoDB;\n";
        $insert = fn (string $t, array $cols, array $rows) => "INSERT INTO `{$t}` (".implode(', ', array_map(fn ($c) => "`{$c}`", $cols)).") VALUES\n"
            .implode(",\n", array_map(fn ($r) => '('.implode(', ', array_map(fn ($v) => $v === null ? 'NULL' : "'".addslashes((string) $v)."'", $r)).')', $rows)).";\n";

        $projects = [
            ['id' => 10, 'case_type' => 'medical_case', 'our_ref' => 'MLD250200', 'client_name' => 'Kashif Nawaz', 'titles' => 'Mr', 'client_dob' => '1980-02-03',
                'client_address' => '1 High St', 'city' => 'Leeds', 'postcode' => 'LS1 1AA', 'client_mobile' => '07700', 'client_landline' => '0113',
                'client_email' => 'not-an-email', 'instructing_party_id' => 1, 'accident_date' => '2025-01-02', 'accident_type' => 'rta',
                'report_type' => 'other', 'custom_report_type' => 'ent', 'expert_name' => 'Mr Robert Scott', 'instructions_sent_date' => '2025-02-01',
                'appointment_date' => '2025-03-04 00:00:00', 'appointment_time' => '10:30', 'appointment_status' => 'Attended', 'appointment_duration' => 60,
                'venue_type' => 'expert_clinic', 'venue_name' => 'Leeds Clinic', 'case_status' => 'appointment_scheduled', 'case_history' => 'Old history',
                'previous_accident_history' => 'Back pain 2019', 'invoice_paid' => 'no', 'appointment_duration' => '60',
                'extra_data' => json_encode(json_encode(['instructing_party_id' => '1', 'file_handler' => 'Usama Ali', 'file_handler_email' => 'usama@example.com'])),
                'created_at' => '2025-01-05 09:00:00'],
            ['id' => 11, 'case_type' => 'rehab_rx', 'our_ref' => 'RX0001', 'client_name' => 'Falak Sher', 'instructing_party_id' => 1, 'accident_type' => 'other',
                'custom_accident_type' => 'Bus passenger', 'rehab_instructing_party_id' => 2, 'rehab_type' => 'rehab_from_ml', 'rehab_type_mc' => 'cbt',
                'number_of_sessions' => '12', 'rehab_ml_party_name' => 'Geo Therapy', 'case_status' => 'new', 'invoice_paid' => 'no', 'appointment_duration' => '60'],
            ['id' => 12, 'case_type' => 'diagnostic', 'our_ref' => 'DX1001', 'client_name' => 'Sailab Sori', 'instructing_party_id' => 1,
                'diagnostic_company_id' => 2, 'list_of_diagnostics' => 'x_ray', 'case_status' => 'new', 'invoice_paid' => 'no'],
            ['id' => 13, 'case_type' => 'medical_case', 'our_ref' => 'MLD250174', 'client_name' => 'Muhammad Afzal', 'case_status' => 'new',
                'deleted_at' => '2026-05-12 12:02:26'],
        ];

        $sql = $create('projects', $projectCols)."INSERT INTO `projects` (`".implode('`, `', $projectCols)."`) VALUES\n"
            .implode(",\n", array_map($row, $projects)).";\n";

        $sql .= $create('instructing_parties', $c = ['id', 'name', 'contact_person', 'email', 'phone', 'address', 'reference_number', 'is_active']);
        $sql .= $insert('instructing_parties', $c, [[1, 'Harris Solicitors', 'Ann', 'ann@harris.test', '0161', '2 Law St', 'SRA123', '1'],
            [2, 'United Solicitors', null, 'first@united.test', null, null, null, '1'], [3, 'United Solicitors', null, 'second@united.test', null, null, null, '1']]);
        $sql .= $create('medical_experts', $c = ['id', 'name', 'title', 'specialization', 'custom_specialization', 'qualifications', 'email', 'phone', 'mobile',
            'secretary_email', 'secretary_phone', 'secretary_mobile', 'address', 'practice_name', 'gmc_number', 'areas_of_expertise', 'standard_rate',
            'urgent_rate', 'court_rate', 'is_active', 'notes', 'compliance_checks']);
        $sql .= $insert('medical_experts', $c, [[5, 'Robert Scott', 'Mr', 'other', 'Hand Surgery', 'FRCS', 'rs@example.com', '0207', null, null, null, null,
            '3 Clinic Rd', 'Scott Ortho', 'GMC1', null, '450.00', null, null, '1', null, '["ico","gmc_check"]'],
            [6, 'Manawar Shah', 'Dr', 'psychiatrist', null, null, null, null, null, null, null, null, null, null, null, null, null, null, null, '1', null,
                json_encode(['ico' => ['enabled' => true, 'documents' => [['filename' => 'ico_1771333333_xyz.pdf', 'original_name' => 'ICO Dr M Shah.pdf']]],
                    'agreement' => ['enabled' => true, 'documents' => []], 'cv' => ['enabled' => false, 'documents' => []]])]]);
        $coCols = ['id', 'party_name', 'contact_person', 'email', 'phone', 'address', 'postcode', 'billing_address', 'payment_terms', 'invoice_contact',
            'preferred_payment_method', 'required_document_types', 'document_preferences', 'communication_preferences', 'specializations', 'service_areas', 'status', 'deleted_at'];
        $sql .= $create('rehab_instructing_parties', array_merge($coCols, ['supported_treatment_types']));
        $sql .= $insert('rehab_instructing_parties', array_merge($coCols, ['supported_treatment_types']), [
            [1, 'Jacob Petersen', null, null, null, null, null, null, null, null, null, null, null, null, null, null, 'active', '2026-04-28 06:41:35', null],
            [2, 'Geo Therapy & Counselling Ltd', 'Survet', 'survet@geo.test', '0781', '111 Bierley Lane', 'BD4 6AL', null, null, null, null, null, null, null, null, null, 'active', null, null],
        ]);
        $sql .= $create('diagnostic_companies', array_merge($coCols, ['supported_diagnostic_types']));
        $sql .= $insert('diagnostic_companies', array_merge($coCols, ['supported_diagnostic_types']), [
            [2, 'Scan.com', 'Samuel Hall', 'samuel@scan.test', '0751', 'Level 8, 180 Strand', 'WC2R 1EA', null, null, null, null, null, null, null, null, null, 'active', null, null],
        ]);
        $sql .= $create('document_types', $c = ['id', 'name', 'category']);
        $sql .= $insert('document_types', $c, [[6, 'GP Records', 'medical_records'], [18, 'Other', 'correspondence'], [4, 'Instruction Letter from IP', 'correspondence']]);
        $sql .= $create('case_documents', $c = ['id', 'project_id', 'document_type_id', 'custom_name', 'file_name', 'file_path', 'original_name', 'uploaded_at', 'created_at']);
        $sql .= $insert('case_documents', $c, [
            [1, 10, 6, null, 'gp_records.pdf', 'medical-cases/10/gp_records.pdf', 'GP Records - Nawaz.pdf', '2025-02-10 10:00:00', '2025-02-10 10:00:00'],
            [2, 10, 18, 'Claim Notification Form', 'claim.pdf', 'medical-cases/10/claim.pdf', null, '2025-02-11 10:00:00', '2025-02-11 10:00:00'],
            [3, 11, 4, null, 'instructions.docx', 'medical-cases/11/instructions.docx', 'Instructions.docx', '2025-02-12 10:00:00', '2025-02-12 10:00:00'],
            [4, 10, 4, null, 'gone.pdf', 'medical-cases/10/gone.pdf', 'Gone.pdf', '2025-02-13 10:00:00', '2025-02-13 10:00:00'],
        ]);
        $sql .= $create('case_notes', $c = ['id', 'project_id', 'note', 'note_type', 'created_at', 'updated_at']);
        $sql .= $insert('case_notes', $c, [
            [1, 10, "Rang the client.\nLeft a message.", 'general', '2025-02-15 09:30:00', '2025-02-15 09:30:00'],
            [2, 10, 'Status changed to Instructions Sent', 'status_change', '2025-02-01 08:00:00', '2025-02-01 08:00:00'],
            [3, 13, 'Note on a deleted case', 'general', '2025-02-01 08:00:00', '2025-02-01 08:00:00'],
            [4, 11, 'Same note twice', 'general', '2025-03-01 08:00:00', '2025-03-01 08:00:00'],
            [5, 11, 'Same note twice', 'general', '2025-03-02 08:00:00', '2025-03-02 08:00:00'],
        ]);
        $sql .= $create('users', $c = ['id', 'name', 'email', 'password']);
        $sql .= $insert('users', $c, [[1, 'Old Admin', 'old@example.com', '$2y$10$secret']]);

        return $sql;
    }

    private function runImport(array $options = []): string
    {
        $this->artisan('crm:import-worksuite', array_merge([
            'sql' => $this->dir.'/dump.sql', '--storage-zip' => $this->dir.'/storage.zip', '--public-zip' => $this->dir.'/public.zip',
        ], $options))->assertSuccessful();

        return '';
    }

    private function case(string $ref): CrmRecord
    {
        return CrmRecord::withArchived()->whereIn('module', ['cases', 'rehab', 'diagnostics'])->where('reference', $ref)->firstOrFail();
    }

    public function test_sql_dump_reader_handles_escapes_and_nulls(): void
    {
        $dump = SqlDump::fromString("CREATE TABLE `t` (\n  `a` int,\n  `b` text\n) ENGINE=InnoDB;\nINSERT INTO `t` (`a`, `b`) VALUES\n(1, 'it\\'s, (fine)'),\n(2, NULL),\n(3, 'two''quotes\\nline');\n");
        $this->assertSame([['a' => '1', 'b' => "it's, (fine)"], ['a' => '2', 'b' => null], ['a' => '3', 'b' => "two'quotes\nline"]], $dump->rows('t'));
    }

    public function test_dry_run_saves_nothing(): void
    {
        $this->runImport(['--dry-run' => true]);
        $this->assertSame(0, CrmRecord::withArchived()->count());
        $this->assertSame(0, DB::table('documents')->count());
        $this->assertFalse(Storage::disk('local')->exists('medical-cases/10/gp_records.pdf'));
    }

    public function test_imports_cases_into_the_right_fields(): void
    {
        $this->runImport();
        $case = $this->case('MLD250200');

        $this->assertSame('Kashif Nawaz', $case->title);
        // Old status "appointment_scheduled" is kept as the stage; that stage counts as Active.
        $this->assertSame('Active', $case->status);
        $this->assertSame('Appointment scheduled', $case->data['stage']);
        $this->assertNull($case->archived_at);
        $this->assertSame('2025-01-05', $case->created_at->toDateString());
        $d = $case->data;
        $this->assertSame('Mr', $d['client_title']);
        $this->assertSame('1980-02-03', $d['date_of_birth']);
        $this->assertSame('Harris Solicitors', $d['instructing_party']);
        $this->assertSame('Solicitor', $d['party_type']);
        $this->assertSame('Usama Ali', $d['file_handler']);
        $this->assertSame('usama@example.com', $d['file_handler_email']);
        $this->assertArrayNotHasKey('client_email', $d, 'An invalid email is left out');
        $this->assertSame('RTA (Road Traffic Accident)', $d['accident_type']);
        $this->assertSame('ENT', $d['report_type'], 'A custom value that is on the list becomes that item');
        $this->assertArrayNotHasKey('report_type_other', $d);
        $this->assertSame('Medical report', $d['service_area']);
        $this->assertSame('Personal injury', $d['case_type']);
        $this->assertSame('Old history', $d['notes']);
        $this->assertSame('Back pain 2019', $d['past_medical_history']);
        $this->assertSame('2025-02-01', $d['expert_instructions_sent']);
        $this->assertSame('2025-03-04', $d['appointment_date']);
        $this->assertSame('10:30', $d['appointment_time']);
        $this->assertSame('1 hour', $d['appointment_duration']);
        $this->assertSame('Expert Clinic', $d['venue_type']);
        $this->assertSame('0113', $d['landline']);
        $this->assertSame('07700', $d['phone']);

        $rx = $this->case('RX0001');
        $this->assertSame('Other', $rx->data['accident_type']);
        $this->assertSame('Bus passenger', $rx->data['accident_type_other']);
        $this->assertSame('Bus passenger', $rx->shown('accident_type'));
        $this->assertSame('Rehabilitation', $rx->data['service_area']);
        $this->assertSame('CBT (Cognitive Behavioural Therapy)', $rx->data['rehab_treatment_type']);
        $this->assertSame('Geo Therapy & Counselling Ltd', $rx->data['rehab_company']);
        $this->assertSame('ml', $rx->data['rehab_source_type']);
        $this->assertSame(12, $rx->data['rehab_sessions']);
    }

    public function test_rehab_diagnostic_and_appointment_records(): void
    {
        $this->runImport();
        // RX/DX cases are Rehab/RX and Diagnostic records of their own.
        $rehab = CrmRecord::where('module', 'rehab')->sole();
        $this->assertSame('RX0001', $rehab->reference);
        $this->assertNull($rehab->case_id);
        $this->assertSame('New', $rehab->status);
        $this->assertSame('Geo Therapy & Counselling Ltd', $rehab->data['provider']);
        $this->assertSame(12, $rehab->data['sessions']);
        $this->assertSame('CBT (Cognitive Behavioural Therapy)', $rehab->data['rehab_treatment']);

        $diag = CrmRecord::where('module', 'diagnostics')->sole();
        $this->assertSame('DX1001', $diag->reference);
        $this->assertNull($diag->case_id);
        $this->assertSame(0, CrmRecord::withArchived()->where('module', 'cases')->where(fn ($q) => $q->where('reference', 'like', 'RX%')->orWhere('reference', 'like', 'DX%'))->count());
        $this->assertSame('Scan.com', $diag->data['provider']);
        $this->assertSame('X-Ray', $diag->data['diagnostic_type']);
        $this->assertSame('Diagnostics', $this->case('DX1001')->data['service_area']);

        $appt = CrmRecord::where('module', 'appointments')->firstOrFail();
        $this->assertSame($this->case('MLD250200')->id, $appt->case_id);
        $this->assertSame('2025-03-04T10:30', $appt->data['starts_at']);
        $this->assertSame('Attended', $appt->status);
        $this->assertSame('Leeds Clinic', $appt->data['location']);
        $this->assertSame('Mr Robert Scott', $appt->title);
    }

    public function test_old_data_wins_over_existing_case_but_keeps_new_only_fields(): void
    {
        $existing = CrmRecord::create(['module' => 'cases', 'reference' => 'MLD250200', 'title' => 'Wrong Name', 'status' => 'New', 'created_by' => $this->admin->id,
            'data' => ['reference' => 'MLD250200', 'client_name' => 'Wrong Name', 'postcode' => 'XX1 1XX', 'xero_ref' => 'INV-9', 'claim_number' => 'C-77']]);

        $this->runImport();
        $case = $this->case('MLD250200');
        $this->assertSame($existing->id, $case->id);
        $this->assertSame('Kashif Nawaz', $case->title);
        $this->assertSame('Active', $case->status);
        $this->assertSame('LS1 1AA', $case->data['postcode']);
        $this->assertSame('INV-9', $case->data['xero_ref']);
        $this->assertSame('C-77', $case->data['claim_number']);
        $this->assertSame('2025-01-05 09:00:00', $case->created_at->format('Y-m-d H:i:s'), 'Created date comes from the old CRM');
    }

    public function test_deleted_old_records_are_archived_and_not_created(): void
    {
        $deleted = CrmRecord::create(['module' => 'cases', 'reference' => 'MLD250174', 'title' => 'Muhammad Afzal', 'status' => 'New', 'created_by' => $this->admin->id, 'data' => []]);
        CrmRecord::create(['module' => 'contacts', 'title' => 'Jacob Petersen', 'created_by' => $this->admin->id, 'data' => ['name' => 'Jacob Petersen', 'type' => 'Rehab Company']]);

        $this->runImport();
        $this->assertNotNull($deleted->fresh()->archived_at);
        $this->assertSame(0, DB::table('case_notes')->where('body', 'Note on a deleted case')->count());
        $jacob = CrmRecord::withArchived()->where('module', 'contacts')->where('title', 'Jacob Petersen')->first();
        $this->assertNotNull($jacob->archived_at);
    }

    public function test_directories_are_matched_by_name_and_old_values_win(): void
    {
        $expert = CrmRecord::create(['module' => 'contacts', 'title' => 'Mr Robert Scott', 'created_by' => $this->admin->id,
            'data' => ['name' => 'Mr Robert Scott', 'type' => 'Expert', 'email' => 'old@x.test', 'speciality' => 'Orthopaedic Surgeon']]);

        $this->runImport();
        $expert->refresh();
        $this->assertSame('rs@example.com', $expert->data['email']);
        $this->assertSame('Other', $expert->data['speciality']);
        $this->assertSame('Hand Surgery', $expert->data['speciality_other']);
        $this->assertSame(['ICO', 'GMC Check'], $expert->data['compliance_checks']);
        $this->assertSame('450.00', $expert->data['standard_rate']);
        $this->assertSame('CV', $expert->data['compliance_documents'][0]['check']);
        Storage::disk('local')->assertExists($expert->data['compliance_documents'][0]['path']);
        $this->assertSame(2, CrmRecord::where('module', 'contacts')->where('data->type', 'Expert')->count());

        $shah = CrmRecord::where('module', 'contacts')->where('title', 'Dr Manawar Shah')->firstOrFail();
        $this->assertSame(['ICO', 'Agreement'], $shah->data['compliance_checks']);
        $this->assertSame('Consultant Psychiatrist', $shah->data['speciality']);
        $this->assertSame([['name' => 'ICO Dr M Shah.pdf', 'path' => 'contact-documents/worksuite/expert-6/ico_1771333333_xyz.pdf', 'check' => 'ICO']],
            $shah->data['compliance_documents']);

        $ip = CrmRecord::where('module', 'contacts')->where('title', 'Harris Solicitors')->firstOrFail();
        $united = CrmRecord::where('module', 'contacts')->where('title', 'United Solicitors')->get();
        $this->assertCount(1, $united, 'Same-name entries become one contact');
        $this->assertSame('first@united.test', $united[0]->data['email']);
        $this->assertSame('SRA123', $ip->data['sra_id']);
        $this->assertSame(1, CrmRecord::where('module', 'contacts')->where('data->type', 'Rehab Company')->count());
        $this->assertSame(1, CrmRecord::where('module', 'contacts')->where('data->type', 'Diagnostic Company')->count());
    }

    public function test_notes_keep_original_dates_and_type(): void
    {
        $this->runImport();
        $case = $this->case('MLD250200');
        $notes = DB::table('case_notes')->where('case_id', $case->id)->orderBy('created_at')->get();
        $this->assertCount(2, $notes);
        $this->assertSame('[Status change] Status changed to Instructions Sent', $notes[0]->body);
        $this->assertSame('2025-02-01 08:00:00', (string) $notes[0]->created_at);
        $this->assertSame("Rang the client.\nLeft a message.", $notes[1]->body);
    }

    public function test_documents_get_types_custom_other_and_files(): void
    {
        $this->runImport();
        $case = $this->case('MLD250200');
        $docs = DB::table('documents')->where('case_id', $case->id)->get()->keyBy('path');

        $gp = $docs['medical-cases/10/gp_records.pdf'];
        $this->assertSame('GP Records - Nawaz.pdf', $gp->name);
        $this->assertSame('GP Records', $gp->category);
        $this->assertSame('2025-02-10 10:00:00', (string) $gp->created_at);
        $this->assertSame('GP PDF', Storage::disk('local')->get('medical-cases/10/gp_records.pdf'));

        $cnf = $docs['medical-cases/10/claim.pdf'];
        $this->assertSame('Other', $cnf->category);
        $this->assertSame('Claim Notification Form', $cnf->category_other);
        $this->assertSame('Claim Notification Form', CrmRecord::documentType($cnf));

        // A record whose file is in neither zip is still imported.
        $this->assertTrue($docs->has('medical-cases/10/gone.pdf'));
        $this->assertFalse(Storage::disk('local')->exists('medical-cases/10/gone.pdf'));
        // Files without a document record are only added with --with-unlinked-files.
        $this->assertFalse($docs->has('medical-cases/10/stray_logo.png'));

        $rxDoc = DB::table('documents')->where('case_id', $this->case('RX0001')->id)->first();
        $this->assertSame('Instruction Letter from IP', $rxDoc->category);
        $this->assertSame('DOCX', Storage::disk('local')->get('medical-cases/11/instructions.docx'));
    }

    public function test_unlinked_files_are_added_when_asked(): void
    {
        $this->runImport(['--with-unlinked-files' => true]);
        $this->assertSame(1, DB::table('documents')->where('path', 'medical-cases/10/stray_logo.png')->count());
    }

    public function test_running_twice_changes_nothing_the_second_time(): void
    {
        $this->runImport();
        $before = [CrmRecord::withArchived()->count(), DB::table('documents')->count(), DB::table('case_notes')->count()];
        $data = $this->case('MLD250200')->data;
        $this->assertSame(2, DB::table('case_notes')->where('body', 'Same note twice')->count());
        $contacts = CrmRecord::where('module', 'contacts')->get()->mapWithKeys(fn ($c) => [$c->id => $c->data])->all();

        $this->runImport();
        $this->assertSame($contacts, CrmRecord::where('module', 'contacts')->get()->mapWithKeys(fn ($c) => [$c->id => $c->data])->all());
        $this->assertSame($before, [CrmRecord::withArchived()->count(), DB::table('documents')->count(), DB::table('case_notes')->count()]);
        $this->assertSame($data, $this->case('MLD250200')->data);
    }
}
