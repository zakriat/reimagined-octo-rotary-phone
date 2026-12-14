<?php

namespace Tests\Feature;

use App\Models\CrmRecord;
use App\Models\User;
use App\Support\CaseWorkflow;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The case timeline shows workflow steps reached (most recent stage first); notes stay out of it. */
class CaseTimelineTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['role' => 'admin', 'active' => true, 'name' => 'Admin']);
        $this->actingAs($this->admin);
    }

    private function makeCase(array $data = []): CrmRecord
    {
        return CrmRecord::create(['module' => 'cases', 'reference' => 'MLD260001', 'title' => 'Jane Doe', 'status' => 'Active',
            'data' => array_merge(['reference' => 'MLD260001', 'client_name' => 'Jane Doe'], $data), 'created_by' => $this->admin->id]);
    }

    private function timelineTitles(CrmRecord $case): array
    {
        return array_column(CaseWorkflow::completed($case->fresh(), CrmRecord::where('case_id', $case->id)->get()), 'title');
    }

    public function test_new_case_shows_only_case_created(): void
    {
        $case = $this->makeCase();
        $steps = CaseWorkflow::completed($case, collect());

        $this->assertSame(['Case Created'], array_column($steps, 'title'));
        $this->assertSame('Medical case created with reference: MLD260001', $steps[0]['description']);
    }

    public function test_only_reached_steps_show_in_the_set_order(): void
    {
        // Filled in "out of order" on purpose: the timeline still follows the step order.
        $case = $this->makeCase([
            'report_sent_to_ip' => '2026-03-10',
            'instructions_received' => '2026-01-02',
            'expert_instructions_sent' => '2026-01-05',
            'appointment_date' => '2026-02-01',
            'appointment_status' => 'Attended',
            'report_received' => '2026-03-01',
            'addendum_received' => '2026-04-01',
        ]);
        CrmRecord::create(['module' => 'invoices', 'case_id' => $case->id, 'reference' => 'INV-1', 'title' => 'INV-1', 'status' => 'Issued',
            'data' => ['invoice_date' => '2026-03-11'], 'created_by' => $this->admin->id]);

        $this->assertSame([
            'Addendum/Part 35 Qs Received',
            'Invoice Sent to IP',
            'Report Sent to IP',
            'Report Received from ME',
            'Appointment Attended',
            'Appointment Arranged',
            'ME Instructed',
            'Instructions Received from IP',
            'Case Created',
        ], $this->timelineTitles($case));
    }

    public function test_draft_or_void_invoices_and_unattended_appointments_do_not_count(): void
    {
        $case = $this->makeCase(['appointment_date' => '2026-02-01', 'appointment_status' => 'DNA (Did Not Attend)']);
        foreach (['Draft', 'Void'] as $i => $status) {
            CrmRecord::create(['module' => 'invoices', 'case_id' => $case->id, 'reference' => 'INV-'.$i, 'title' => 'x', 'status' => $status, 'data' => [], 'created_by' => $this->admin->id]);
        }

        $titles = $this->timelineTitles($case);
        $this->assertContains('Appointment Arranged', $titles);
        $this->assertNotContains('Appointment Attended', $titles);
        $this->assertNotContains('Invoice Sent to IP', $titles);
    }

    public function test_dates_are_formatted_and_text_values_kept(): void
    {
        $case = $this->makeCase(['report_received' => 'Received', 'report_sent_to_ip' => '10 Mar 2026']);
        $steps = collect(CaseWorkflow::completed($case, collect()))->keyBy('key');

        $this->assertSame('10 Mar 2026', $steps['report_sent_to_ip']['when']);
        $this->assertSame('Received', $steps['report_received_from_me']['when']);
    }

    public function test_amendment_and_addendum_dates_save_from_report_tracking(): void
    {
        $case = $this->makeCase();
        $dates = [
            'amendment_requested' => '2026-05-01', 'amendment_sent_to_me' => '2026-05-02', 'amended_report_sent_to_ip' => '2026-05-03',
            'addendum_received' => '2026-06-01', 'addendum_sent_to_me' => '2026-06-02', 'addendum_response_received' => '2026-06-03',
            'addendum_response_sent_to_ip' => '2026-06-04',
        ];
        $this->put('/records/cases/'.$case->id, array_merge(['reference' => 'MLD260001', 'client_name' => 'Jane Doe', 'status' => 'Active'], $dates))
            ->assertSessionHasNoErrors();

        foreach ($dates as $key => $value) {
            $this->assertSame($value, $case->fresh()->data[$key], $key);
        }
        $titles = $this->timelineTitles($case);
        $this->assertSame('Addendum/Part 35 Responses Sent to IP with Invoice', $titles[0]);
        $this->assertSame(8, count($titles));

        $this->put('/records/cases/'.$case->id, ['reference' => 'MLD260001', 'client_name' => 'Jane Doe', 'status' => 'Active', 'addendum_received' => 'not a date'])
            ->assertSessionHasErrors('addendum_received');
    }

    public function test_case_page_timeline_has_no_notes_or_saves_and_notes_collapse(): void
    {
        $case = $this->makeCase(['report_received' => '2026-03-01']);
        foreach (range(1, 5) as $i) {
            $this->post('/cases/'.$case->id.'/notes', ['body' => "Note number {$i}"])->assertRedirect();
        }
        $this->put('/records/cases/'.$case->id, ['reference' => 'MLD260001', 'client_name' => 'Jane Doe', 'status' => 'Active'])->assertSessionHasNoErrors();

        $html = $this->get('/records/cases/'.$case->id.'/edit')->assertOk()->getContent();
        $timeline = substr($html, strpos($html, '<section class="card timeline">'));
        $timeline = substr($timeline, 0, strpos($timeline, '</section>'));

        $this->assertStringContainsString('Report Received from ME', $timeline);
        $this->assertStringContainsString('Case Created', $timeline);
        $this->assertStringNotContainsString('Added case note', $timeline);
        $this->assertStringNotContainsString('Saved cases', $timeline);
        $this->assertStringNotContainsString('Note number', $timeline);

        // Notes: count shown, newest 3 visible, the other 2 behind "Show all".
        $this->assertStringContainsString('5 notes', $html);
        $this->assertSame(2, substr_count($html, 'data-note-extra hidden'));
        $this->assertStringContainsString('Show all 5 notes', $html);

        // Adding notes is still recorded in the audit log.
        $this->assertSame(5, \DB::table('audit_events')->where('record_id', $case->id)->where('action', 'Added case note')->count());
    }

    public function test_running_timer_is_shown_live_and_stops_counting_when_stopped(): void
    {
        $case = $this->makeCase();
        $this->post('/cases/'.$case->id.'/time', ['action' => 'start'])->assertRedirect();
        $this->travel(75)->seconds();

        foreach (['/records/cases/'.$case->id, '/records/cases/'.$case->id.'/edit'] as $url) {
            $html = $this->flatHtml($url);
            $this->assertStringContainsString('data-seconds="75" data-running="1"', $html);
            $this->assertStringContainsString('00:01:15', $html);
        }

        $this->post('/cases/'.$case->id.'/time', ['action' => 'stop'])->assertRedirect();
        $this->travel(30)->seconds();
        $html = $this->flatHtml('/records/cases/'.$case->id);
        $this->assertStringContainsString('data-seconds="75" data-running="0"', $html);
        $this->assertStringContainsString('00:01:15', $html);
    }

    /** Page HTML with runs of whitespace collapsed, so checks don't depend on how the Blade file is line-wrapped. */
    private function flatHtml(string $url): string
    {
        $response = $this->get($url);
        $response->assertOk();

        return preg_replace('/\s+/', ' ', $response->getContent());
    }
}
