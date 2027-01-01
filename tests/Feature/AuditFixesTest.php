<?php

namespace Tests\Feature;

use App\Models\CrmRecord;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Fixes from the UI audit of 30 Dec 2026: dashboard and bell counts, Needs Attention, labels, paging, unsaved changes. */
class AuditFixesTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-31 10:00:00');
        $this->admin = User::factory()->create(['role' => 'admin', 'active' => true]);
        $this->actingAs($this->admin);
    }

    private function make(string $module, string $title, array $attrs = []): CrmRecord
    {
        return CrmRecord::create($attrs + ['module' => $module, 'title' => $title, 'status' => 'New', 'created_by' => $this->admin->id, 'data' => []]);
    }

    private function appointment(CrmRecord $case, string $status, array $attrs = []): CrmRecord
    {
        return $this->make('appointments', 'Dr Expert', $attrs + ['case_id' => $case->id, 'status' => $status, 'data' => ['starts_at' => '2027-01-05T10:00']]);
    }

    public function test_a_dated_appointment_takes_the_case_off_the_waiting_list_unless_it_fell_through(): void
    {
        $this->make('cases', 'Nothing Booked');
        $this->appointment($this->make('cases', 'Booked Record', ['status' => 'Active']), 'Scheduled');
        $this->make('cases', 'Booked Field', ['data' => ['appointment_date' => '2027-01-05']]);
        $this->appointment($this->make('cases', 'Cancelled Record'), 'Cancelled');
        $this->make('appointments', 'Dr Expert', ['case_id' => $this->make('cases', 'No Date Yet')->id, 'status' => 'Scheduled']);
        $this->appointment($this->make('cases', 'Did Not Attend', ['data' => ['appointment_date' => '2026-12-01', 'appointment_status' => 'DNA']]), 'Scheduled');

        $titles = $this->get('/mi-reports?tab=appointment')->assertOk()->viewData('reportRecords')->pluck('title')->all();
        $this->assertEqualsCanonicalizing(['Nothing Booked', 'Cancelled Record', 'No Date Yet', 'Did Not Attend'], $titles);
    }

    public function test_the_task_total_counts_each_case_once_and_the_bell_matches_the_dashboard(): void
    {
        $this->make('cases', 'New One');
        $this->make('cases', 'Active One', ['status' => 'Active']);
        $this->make('cases', 'Report One', ['status' => 'Awaiting report']);
        $this->make('invoices', 'Fee', ['status' => 'Issued']);
        $this->make('reports', 'Old draft', ['status' => 'Drafting', 'due_date' => '2026-12-01']);

        $page = $this->get('/')->assertOk()->assertSee('4 open')->assertSee('1 case waiting for a report')
            ->assertSee('href="/settings/access"', false)->assertDontSee('/settings#access-users', false);
        $this->assertSame(1, collect($page->viewData('taskQueue'))->firstWhere('title', 'Cases awaiting expert report')['count']);
    }

    public function test_needs_attention_skips_finished_appointments_and_names_the_client(): void
    {
        $due = ['due_date' => '2026-12-20'];
        $this->appointment($this->make('cases', 'Client Open', ['reference' => 'MLD260001', 'status' => 'Active']), 'Scheduled', $due);
        $this->appointment($this->make('cases', 'Client Seen'), 'Attended', $due);
        $this->appointment($this->make('cases', 'Client Marked', ['data' => ['appointment_status' => 'Attended']]), 'Scheduled', $due);
        $this->appointment($this->make('cases', 'Client Finished', ['status' => 'Completed']), 'Scheduled', $due);

        $page = $this->get('/')->assertOk()->assertSee('MLD260001 · Client Open');
        $this->assertSame(['Client Open'], $page->viewData('due')->map(fn ($item) => $item->parentCase->title)->all());
    }

    public function test_the_completed_tile_counts_and_lists_every_finished_case(): void
    {
        $this->make('cases', 'Sent One', ['reference' => 'MLD260001', 'status' => 'Completed', 'data' => ['stage' => 'Report sent']]);
        $this->make('cases', 'Done One', ['reference' => 'MLD260002', 'status' => 'Completed', 'data' => ['stage' => 'Completed']]);
        $this->make('cases', 'Open One', ['reference' => 'MLD260003']);

        $page = $this->get('/records/cases?daily=Completed')->assertOk();
        $this->assertSame([2, 1], [$page->viewData('dailyCounts')['Completed'], $page->viewData('dailyCounts')['Report sent']]);
        $this->assertEqualsCanonicalizing(['Sent One', 'Done One'], $page->viewData('records')->pluck('title')->all());
    }

    public function test_labels_and_messages_say_what_is_shown(): void
    {
        $this->get('/financials')->assertOk()->assertSee('All time · live ledger')->assertSee('Total case costs')->assertDontSee('Current period')->assertDontSee('Due this month');
        $this->get('/records/cases')->assertSee('Create a record to get started');
        $this->get('/records/cases?q=nobody')->assertSee('No records match your search')->assertDontSee('Create a record to get started');
        $this->get('/records/contacts')->assertSee('<th>Type</th>', false)->assertDontSee('<th>Status</th>', false);
        $this->get('/no-such-page')->assertNotFound()->assertSee('PAGE NOT FOUND')->assertSee('href="/"', false);
    }

    public function test_reports_and_portal_lists_have_pages_and_the_portal_search_covers_all_of_them(): void
    {
        foreach (range(1, 25) as $n) {
            $this->make('cases', "Client $n", ['reference' => 'MLD2600'.str_pad((string) $n, 2, '0', STR_PAD_LEFT), 'data' => ['instructing_party' => $n === 1 ? 'Harris LLP' : 'Other Firm']]);
        }

        $report = $this->get('/mi-reports?tab=appointment')->assertOk()->assertSee('of 25 matching records');
        $this->assertCount(20, $report->viewData('reportRecords'));
        $this->get('/mi-reports?tab=appointment&page=2')->assertSee('21–25 of 25')->assertSee('tab=appointment', false);

        $this->assertCount(20, $this->get('/portal?preview=ip')->assertSee('of 25 cases')->viewData('cases'));
        $this->assertCount(5, $this->get('/portal?preview=ip&page=2')->assertSee('preview=ip', false)->viewData('cases'));
        $this->assertSame(['Client 1'], $this->get('/portal?preview=ip&q=hARRIS')->viewData('cases')->pluck('title')->all());
        $this->get('/portal?preview=ip&q=nobody')->assertSee('No cases match your search.');
    }

    public function test_portal_search_never_reaches_another_firms_cases(): void
    {
        $firm = $this->make('contacts', 'Harris LLP', ['data' => ['type' => 'Solicitor']]);
        $this->make('cases', 'Ours', ['data' => ['instructing_party' => 'Harris LLP']]);
        $this->make('cases', 'Theirs', ['data' => ['instructing_party' => 'Other Firm']]);
        $this->actingAs(User::factory()->create(['role' => 'client', 'portal_type' => 'ip_partner', 'contact_id' => $firm->id, 'active' => true]));

        $this->assertSame(['Ours'], $this->get('/portal?q=e')->assertOk()->viewData('cases')->pluck('title')->all() ?: $this->get('/portal')->viewData('cases')->pluck('title')->all());
        $this->assertSame([], $this->get('/portal?q=other')->viewData('cases')->pluck('title')->all());
    }

    public function test_case_forms_warn_about_unsaved_changes_and_a_refused_save_marks_the_box(): void
    {
        $case = $this->make('cases', 'Ann', ['reference' => 'MLD260001']);
        $this->get("/records/cases/$case->id/edit")->assertOk()->assertSee('id="caseOverviewEditForm" data-warn-unsaved', false)->assertDontSee('data-refused', false)
            ->assertSee('data-warn-draft="Case note not added"', false)->assertSee('data-warn-draft="Document not uploaded"', false)->assertSee('data-warn-draft="Appointment not booked"', false);
        $this->followingRedirects()->from("/records/cases/$case->id/edit")
            ->put("/records/cases/$case->id", ['_opened_at' => $case->fresh()->version(), 'reference' => 'MLD260001', 'client_name' => '', 'status' => 'New'])
            ->assertSee('Please check the form')->assertSee('"client_name"', false)->assertSeeInOrder(['id="caseOverviewEditForm"', 'data-refused', 'action="/records/cases/'], false);

        // A refused reschedule is about the pop-up only: the case itself has nothing unsaved.
        $html = $this->followingRedirects()->from("/records/cases/$case->id/edit")->post("/cases/$case->id/appointments/reschedule", ['_appointment_kind' => 'reschedule', 'appt' => []])->getContent();
        $this->assertSame(1, substr_count($html, 'data-refused'));
        $this->assertMatchesRegularExpression('/data-warn-draft="Appointment not booked"\s+data-refused/', $html);
    }
}
