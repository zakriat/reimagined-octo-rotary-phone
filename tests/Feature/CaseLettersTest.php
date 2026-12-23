<?php

namespace Tests\Feature;

use App\Models\CrmRecord;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The five case letters copied from the old system, filled from the case; the two invoices are listed but locked. */
class CaseLettersTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['name' => 'Sana Malik', 'role' => 'admin', 'active' => true]);
        $this->actingAs($this->admin);
    }

    private function record(string $module, array $data, array $extra = []): CrmRecord
    {
        return CrmRecord::create(array_merge(['module' => $module, 'title' => $data['client_name'] ?? ($data['name'] ?? 'Record'), 'status' => 'New',
            'created_by' => $this->admin->id, 'data' => $data], $extra));
    }

    private function fullCase(): CrmRecord
    {
        $this->record('contacts', ['type' => 'Solicitor', 'name' => 'Harris & Co Solicitors', 'address' => "1 Law Street\nLeeds LS1 1AA", 'phone' => '0113 000 0000', 'email' => 'files@harris.test']);
        $this->record('contacts', ['type' => 'Expert', 'name' => 'Dr Amir Khan', 'salutation' => 'Dr']);

        return $this->record('cases', [
            'client_title' => 'Mr', 'client_name' => 'Jane Doe', 'date_of_birth' => '1985-08-13', 'accident_date' => '2024-06-28',
            'address' => '25 Longshaw Close, Manchester', 'city' => 'Manchester', 'postcode' => 'M8 5XL', 'phone' => '07448184805',
            'ip_reference' => 'EX/AB/000162/1', 'instructing_party' => 'Harris & Co Solicitors', 'expert' => 'Amir Khan',
            'report_type' => 'Other', 'report_type_other' => 'Neuro Psychiatrist',
            'appointment_date' => '2026-02-17', 'appointment_time' => '17:00:00', 'venue_name' => 'Juniper Hill',
            'venue_address' => 'Barrow Lane, Hale, WA15 0DN', 'venue_type' => 'Expert Clinic',
        ], ['reference' => 'MLD250300']);
    }

    private function html(CrmRecord $case, string $code): string
    {
        return $this->get("/cases/{$case->id}/documents/preview/{$code}")->assertOk()->getContent();
    }

    /** The letter's visible text, spaces collapsed. */
    private function letter(CrmRecord $case, string $code): string
    {
        return preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($this->html($case, $code))));
    }

    public function test_instruction_letter_to_medical_expert(): void
    {
        $case = $this->fullCase();
        // The expert letter has the new navy/teal letterhead; the other letters still use the old pictures.
        $me = $this->html($case, 'instructions_letter_me');
        $this->assertStringContainsString('src="/images/ml-doctors-logo.jpg"', $me);
        $this->assertStringNotContainsString('/images/3-H.jpg"', $me);
        $this->assertStringNotContainsString('/images/3-F.jpg"', $me);
        foreach (['www.mldoctors.com', 'info@mldoctors.com', '0161 839 3703', 'Manchester, M8 8RE', 'Company No. 06848520', 'ICO No. ZA076190'] as $line) {
            $this->assertStringContainsString($line, $me);
        }
        $this->assertStringContainsString('/images/3-H.jpg', $this->html($case, 'appointment_letter_client'));
        $this->assertStringContainsString('<a href="/records/cases/'.$case->id.'/edit?tab=documents">← Back to Case</a>', $this->html($case, 'instructions_letter_me'));
        $html = $this->letter($case, 'instructions_letter_me');

        // Same layout as the old live site: title left, refs stacked right, one four-column details table.
        $this->assertStringContainsString('<strong>Harris &amp; Co Solicitors</strong><br>1 Law Street', $this->html($case, 'instructions_letter_me'));
        foreach (['INSTRUCTION LETTER FOR NEURO PSYCHIATRIST Report', 'Our Ref: MLD250300', 'IP Ref: EX/AB/000162/1',
            'Mr Jane Doe', '13/08/1985', '28/06/2024', "Client Address Client's Contact Expert Name Instructing Party Details",
            '25 Longshaw Close, Manchester, M8 5XL', '07448184805', 'Amir Khan', "Tel:\u{00A0}0113 000 0000", "Email:\u{00A0}files@harris.test",
            'comprehensive, independent medical legal report', 'Civil Procedure Rules (CPR) Part 35', 'Yours sincerely,'] as $text) {
            $this->assertStringContainsString($text, $html);
        }
    }

    public function test_appointment_letter_to_client(): void
    {
        $html = $this->letter($this->fullCase(), 'appointment_letter_client');

        foreach (['Dear Jane Doe', 'Re: Medical Appointment', 'Harris & Co Solicitors', '28th June 2024', 'Dr Amir Khan',
            '17th February 2026, Tuesday', '5:00 PM', 'Juniper Hill', 'Barrow Lane, Hale, WA15 0DN', '£150.00', 'two forms of ID',
            '25 Longshaw Close, Manchester', 'M8 5XL'] as $text) {
            $this->assertStringContainsString($text, $html);
        }
    }

    public function test_appointment_letter_to_instructing_party(): void
    {
        $case = $this->fullCase();
        $html = $this->letter($case, 'appointment_letter_ip');

        foreach (['Harris & Co Solicitors', '1 Law Street', 'Leeds LS1 1AA', 'Dear Sirs', 'Re: Jane Doe', 'Dr Amir Khan', '17th February 2026, Tuesday at 5:00 PM', 'Juniper Hill', 'Venue Type:', 'Expert Clinic', '£150.00'] as $text) {
            $this->assertStringContainsString($text, $html);
        }
        $this->assertStringNotContainsString('Tuesday &', $html);
        // Client Details / Appointment Details headings are black, not blue.
        $this->assertStringNotContainsString('#1e3a8a', $this->html($case, 'appointment_letter_ip'));
    }

    public function test_diagnostic_and_rehab_letters_use_the_linked_referrals(): void
    {
        $case = $this->fullCase();
        $this->record('diagnostics', ['diag_list' => 'X-Ray', 'diag_company' => 'Scan.com', 'notes' => 'Left wrist only'], ['case_id' => $case->id, 'reference' => 'DX1009']);
        $this->record('rehab', ['rehab_treatment_type' => 'CBT (Cognitive Behavioural Therapy)', 'rehab_company' => 'Simply Therapy', 'rehab_sessions' => 10], ['case_id' => $case->id, 'reference' => 'RX0009']);

        $dx = $this->letter($case, 'instructions_letter_diagnostic');
        foreach (['INSTRUCTION LETTER FOR X-RAY', 'Left wrist only', 'formally instruct Scan.com to arrange X-Ray as recommended by Dr Amir Khan'] as $text) {
            $this->assertStringContainsString($text, $dx);
        }

        $rx = $this->letter($case, 'instructions_letter_rehab');
        foreach (['Simply Therapy', 'INSTRUCTION LETTER FOR CBT (COGNITIVE BEHAVIOURAL THERAPY)', ' 10 ', 'formally instruct Simply Therapy to arrange a course of CBT'] as $text) {
            $this->assertStringContainsString($text, $rx);
        }
    }

    public function test_rehab_letter_uses_the_case_rehab_tab_when_there_is_no_linked_referral(): void
    {
        $case = $this->record('cases', ['client_name' => 'Jane Doe', 'rehab_treatment_type' => 'Other', 'rehab_treatment_other' => 'Equine therapy'], ['reference' => 'MLD250302']);

        $html = $this->letter($case, 'instructions_letter_rehab');
        $this->assertStringContainsString('INSTRUCTION LETTER FOR EQUINE THERAPY', $html);
        $this->assertStringContainsString('We are writing to formally instruct the rehabilitation provider to arrange a course of Equine therapy', $html);
    }

    public function test_missing_details_show_the_old_letters_fallback_text(): void
    {
        $case = $this->record('cases', ['client_name' => 'Jane Doe', 'expert' => 'TBC'], ['reference' => 'MLD250301']);

        $me = $this->letter($case, 'instructions_letter_me');
        $this->assertStringContainsString('INSTRUCTION LETTER FOR MEDICAL Report', $me);
        $this->assertGreaterThanOrEqual(6, substr_count($me, '.....................'), 'IP ref, DOB, incident date, address, contact, expert and instructing party show dots.');
        $this->assertStringContainsString('Date TBC', $this->letter($case, 'appointment_letter_client'));
        $dx = $this->letter($case, 'instructions_letter_diagnostic');
        $this->assertStringContainsString('........................', $dx);
        $this->assertStringContainsString('Diagnostic Company Name', $dx);
        $this->assertStringContainsString('the rehabilitation provider', $this->letter($case, 'instructions_letter_rehab'));
    }

    public function test_case_values_are_escaped(): void
    {
        $case = $this->record('cases', ['client_name' => '<script>alert(1)</script>'], ['reference' => 'MLD250302']);

        foreach (['instructions_letter_me', 'appointment_letter_client', 'appointment_letter_ip', 'instructions_letter_diagnostic', 'instructions_letter_rehab'] as $code) {
            $this->assertStringNotContainsString('<script>alert(1)', $this->html($case, $code));
        }
    }

    public function test_invoices_are_listed_but_cannot_be_opened(): void
    {
        $case = $this->fullCase();

        $this->get("/cases/{$case->id}/documents/preview/invoice_ip")->assertNotFound();
        $this->get("/cases/{$case->id}/documents/preview/invoice_me")->assertNotFound();

        $html = $this->get('/records/cases/'.$case->id.'/edit')->assertOk()
            ->assertSeeInOrder(['Invoice to instructing party', 'Not available yet', 'Expert fee remittance advice', 'Not available yet'])
            ->getContent();
        $this->assertStringNotContainsString('documents/preview/invoice_', $html);
        $this->assertSame(5, substr_count($html, '>Preview / Print</a>'));
    }
}
