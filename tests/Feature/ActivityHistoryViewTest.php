<?php

namespace Tests\Feature;

use App\Models\CrmRecord;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** The record page's Activity History: a timeline by day, with a Before → After table for field changes. */
class ActivityHistoryViewTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->admin = User::factory()->create(['name' => 'Sana Malik', 'role' => 'admin', 'active' => true]);
        $this->actingAs($this->admin);
    }

    private function event(CrmRecord $record, string $action, string $at, ?array $changes = null): void
    {
        DB::table('audit_events')->insert(['user_id' => $this->admin->id, 'record_id' => $record->id, 'action' => $action,
            'changes' => $changes === null ? null : json_encode($changes), 'created_at' => $at]);
    }

    public function test_an_update_saves_each_change_and_shows_a_before_after_table(): void
    {
        $this->post('/records/rehab', ['client_name' => 'Harwider Singh', 'status' => 'New', 'provider' => 'Simply Therapy', 'sessions' => 6])->assertSessionHasNoErrors();
        $rx = CrmRecord::where('module', 'rehab')->sole();
        $this->put('/records/rehab/'.$rx->id, ['client_name' => 'Harwider Singh', 'status' => 'Active', 'provider' => 'Geo Therapy', 'sessions' => 10,
            'notes' => str_repeat('Long note. ', 20)])->assertSessionHasNoErrors();

        $saved = json_decode(DB::table('audit_events')->where('action', 'like', 'Updated:%')->value('changes'), true);
        $this->assertSame([
            ['field' => 'Rehab company', 'old' => 'Simply Therapy', 'new' => 'Geo Therapy'],
            ['field' => 'Sessions', 'old' => '6', 'new' => '10'],
            ['field' => 'Status', 'old' => 'New', 'new' => 'Active'],
            ['field' => 'Case notes', 'old' => '—', 'new' => trim(str_repeat('Long note. ', 20)), 'long' => true],
        ], $saved);

        $this->get('/records/rehab/'.$rx->id)->assertOk()
            ->assertSee('Updated 4 fields')
            ->assertSeeInOrder(['Rehab company', 'Simply Therapy', 'Geo Therapy', 'Sessions', '6', '10', 'Status', 'New', 'Active', 'Case notes', 'Text changed', 'Show', 'Long note.'])
            ->assertSeeInOrder(['Today', 'Updated 4 fields', 'Created Rehab/RX RX0001'])
            ->assertSee('Sana Malik');
    }

    public function test_entries_are_grouped_by_day_and_repeats_are_merged(): void
    {
        $case = CrmRecord::create(['module' => 'rehab', 'reference' => 'RX0009', 'title' => 'Jane Doe', 'status' => 'New', 'created_by' => $this->admin->id, 'data' => []]);
        $this->event($case, 'Created Rehab/RX RX0009', now()->subDays(3)->setTime(9, 15)->toDateTimeString());
        foreach ([1, 2, 3] as $minute) {
            $this->event($case, 'Viewed document “GP notes.pdf”', now()->subDay()->setTime(11, $minute)->toDateTimeString());
        }
        $this->event($case, 'Added case note', now()->setTime(8, 0)->toDateTimeString());

        $page = $this->get('/records/rehab/'.$case->id)->assertOk();
        $page->assertSeeInOrder(['Today', 'Added case note', 'Yesterday', 'Viewed document “GP notes.pdf”', '×3', now()->subDays(3)->format('j M Y'), 'Created Rehab/RX RX0009'], false);
        $this->assertSame(1, substr_count($page->getContent(), 'Viewed document “GP notes.pdf”'), 'Three views in a row show as one line.');
        $page->assertSee('data-kind="viewed"', false)->assertSee('data-kind="note"', false)->assertSee('data-kind="created"', false);
    }

    public function test_older_text_only_entries_still_show_each_change_on_its_own_line(): void
    {
        $case = CrmRecord::create(['module' => 'rehab', 'reference' => 'RX0009', 'title' => 'Jane Doe', 'status' => 'New', 'created_by' => $this->admin->id, 'data' => []]);
        $this->event($case, 'Updated: Status New → Active · Sessions 6 → 10', now()->toDateTimeString());

        $this->get('/records/rehab/'.$case->id)->assertOk()
            ->assertSee('Updated')
            ->assertSeeInOrder(['Status New → Active', 'Sessions 6 → 10']);
    }

    public function test_an_update_that_mentions_an_invoice_field_is_still_a_change(): void
    {
        $this->assertSame('updated', \App\Support\Activity::kind('Updated: Invoice amount — → £120.00 · Appointment duration 1 hour → 2 hours'));
        $this->assertSame('created', \App\Support\Activity::kind('Created Invoice INV-MLD260003'));
        $this->assertSame('document', \App\Support\Activity::kind('Changed document type of “a.pdf”: GP Records → Other'));
        $this->assertSame('invoice', \App\Support\Activity::kind('Recorded payment of £20.00 in Xero'));
        $this->assertSame('appointment', \App\Support\Activity::kind('Rescheduled appointment to 11/03/2026 14:00'));
    }

    public function test_dashboard_latest_activity_shows_a_short_title_linked_to_the_record(): void
    {
        $rx = CrmRecord::create(['module' => 'rehab', 'reference' => 'RX0009', 'title' => 'Jane Doe', 'status' => 'New', 'created_by' => $this->admin->id, 'data' => []]);
        $this->event($rx, 'Updated: Status New → Active · Sessions 6 → 10', now()->toDateTimeString(),
            [['field' => 'Status', 'old' => 'New', 'new' => 'Active'], ['field' => 'Sessions', 'old' => '6', 'new' => '10']]);
        $this->event($rx, 'Created Rehab/RX RX0009', now()->subMinute()->toDateTimeString());

        $page = $this->get('/')->assertOk()
            ->assertSeeInOrder(['Latest Activity', 'Updated 2 fields', 'RX0009', 'Sana Malik', 'Created Rehab/RX RX0009'])
            ->assertSee('href="/records/rehab/'.$rx->id.'"', false)
            ->assertDontSee('Status New → Active');
        $this->assertStringNotContainsString('Created Rehab/RX RX0009 · RX0009', $page->getContent(), 'The reference is not repeated.');
    }

    public function test_a_short_address_shows_its_old_and_new_text(): void
    {
        $dx = CrmRecord::create(['module' => 'diagnostics', 'reference' => 'DX1009', 'title' => 'Jane Doe', 'status' => 'New', 'created_by' => $this->admin->id,
            'data' => ['client_name' => 'Jane Doe', 'address' => '1 Old Road, Leicester']]);
        $this->put('/records/diagnostics/'.$dx->id, ['client_name' => 'Jane Doe', 'status' => 'New', 'address' => '2 Brangate Close, Leicester, LE4 3GF'])->assertSessionHasNoErrors();

        $this->assertSame([['field' => 'Address', 'old' => '1 Old Road, Leicester', 'new' => '2 Brangate Close, Leicester, LE4 3GF']],
            json_decode(DB::table('audit_events')->where('record_id', $dx->id)->value('changes'), true));
        $this->get('/records/diagnostics/'.$dx->id)->assertOk()
            ->assertSeeInOrder(['Address', '1 Old Road, Leicester', '2 Brangate Close, Leicester, LE4 3GF'])
            ->assertDontSee('Text changed');
    }

    public function test_very_long_text_is_kept_up_to_a_limit(): void
    {
        $rx = CrmRecord::create(['module' => 'rehab', 'reference' => 'RX0009', 'title' => 'Jane Doe', 'status' => 'New', 'created_by' => $this->admin->id, 'data' => ['client_name' => 'Jane Doe']]);
        $this->put('/records/rehab/'.$rx->id, ['client_name' => 'Jane Doe', 'status' => 'New', 'notes' => str_repeat('a', 2500)])->assertSessionHasNoErrors();

        $change = json_decode(DB::table('audit_events')->where('record_id', $rx->id)->value('changes'), true)[0];
        $this->assertTrue($change['long']);
        $this->assertSame(2001, mb_strlen($change['new']), '2,000 characters and an ellipsis.');
        $this->assertStringEndsWith('…', $change['new']);
    }

    public function test_up_to_three_changes_show_in_full_and_bigger_entries_show_three_then_more(): void
    {
        $rx = CrmRecord::create(['module' => 'rehab', 'reference' => 'RX0009', 'title' => 'Jane Doe', 'status' => 'New', 'created_by' => $this->admin->id, 'data' => []]);
        $this->event($rx, 'Updated: Sessions 6 → 10 · Status New → Active', now()->subMinute()->toDateTimeString(),
            [['field' => 'Sessions', 'old' => '6', 'new' => '10'], ['field' => 'Status', 'old' => 'New', 'new' => 'Active']]);
        $this->event($rx, 'Updated: five fields', now()->toDateTimeString(), array_map(
            fn ($i) => ['field' => 'Field '.$i, 'old' => '—', 'new' => 'Value '.$i], range(1, 5)));

        $html = $this->get('/records/rehab/'.$rx->id)->assertOk()
            ->assertSee('Expand all')->assertSee('Collapse all')
            ->assertSeeInOrder(['Updated 5 fields', 'Sana Malik, ', 'Field 1', 'Value 1', 'Field 5', 'Show 2 more', 'Updated 2 fields', 'Sessions', '6', '10', 'Status'])
            ->getContent();
        $this->assertSame(2, substr_count($html, 'class="activity-extra"'), 'Rows after the third start hidden.');
        $this->assertSame(1, substr_count($html, 'data-show-more data-more-label'), 'Only the bigger entry has a Show more button.');
        $this->assertStringNotContainsString('Hide changes', $html);
    }

    public function test_no_expand_buttons_when_every_entry_fits(): void
    {
        $rx = CrmRecord::create(['module' => 'rehab', 'reference' => 'RX0009', 'title' => 'Jane Doe', 'status' => 'New', 'created_by' => $this->admin->id, 'data' => []]);
        $this->event($rx, 'Updated: Sessions 6 → 10', now()->toDateTimeString(), [['field' => 'Sessions', 'old' => '6', 'new' => '10']]);

        $this->get('/records/rehab/'.$rx->id)->assertOk()->assertDontSee('Expand all')->assertSeeInOrder(['Sessions', '6', '10']);
    }

    public function test_medical_case_page_has_activity_history(): void
    {
        $this->post('/records/cases', ['client_name' => 'Jane Doe', 'past_medical_history' => 'None'])->assertSessionHasNoErrors();
        $case = CrmRecord::where('module', 'cases')->sole();
        $this->put('/records/cases/'.$case->id, ['reference' => $case->reference, 'client_name' => 'Jane Doe', 'status' => 'New', 'past_medical_history' => 'Asthma since childhood'])->assertSessionHasNoErrors();

        $this->get('/records/cases/'.$case->id)->assertOk()
            ->assertSeeInOrder(['CURRENT CASE', 'Activity History', 'Updated 1 field', 'Past medical history', 'None', 'Asthma since childhood', 'Created Medical case '.$case->reference]);
    }

    public function test_old_entries_without_details_say_so(): void
    {
        $rx = CrmRecord::create(['module' => 'rehab', 'reference' => 'RX0009', 'title' => 'Jane Doe', 'status' => 'New', 'created_by' => $this->admin->id, 'data' => []]);
        $this->event($rx, 'Saved rehab', now()->subMinutes(2)->toDateTimeString());
        $this->event($rx, 'Viewed document', now()->subMinute()->toDateTimeString());

        $this->get('/records/rehab/'.$rx->id)->assertOk()
            ->assertSeeInOrder(['Viewed a document (name not recorded)', 'Saved (details not recorded)']);
        $this->assertSame('Saved (details not recorded)', \App\Support\Activity::title('Saved cases'));
        $this->assertSame('Saved diagnostics report', \App\Support\Activity::title('Saved diagnostics report'), 'Only the old two-word form is reworded.');
    }

    public function test_diagnostic_and_rehab_edit_pages_link_to_the_record(): void
    {
        foreach (['diagnostics' => 'DX1009', 'rehab' => 'RX0009'] as $module => $ref) {
            $record = CrmRecord::create(['module' => $module, 'reference' => $ref, 'title' => 'Jane Doe', 'status' => 'New', 'created_by' => $this->admin->id, 'data' => ['client_name' => 'Jane Doe']]);
            $this->get('/records/'.$module.'/'.$record->id.'/edit')->assertOk()
                ->assertSee('<a class="btn primary" href="/records/'.$module.'/'.$record->id.'">View Case</a>', false);
            $this->get('/records/'.$module.'/create')->assertOk()->assertDontSee('View Case');
        }
    }

    public function test_no_activity_message(): void
    {
        $case = CrmRecord::create(['module' => 'rehab', 'reference' => 'RX0009', 'title' => 'Jane Doe', 'status' => 'New', 'created_by' => $this->admin->id, 'data' => []]);
        $this->get('/records/rehab/'.$case->id)->assertOk()->assertSee('No activity recorded yet.')->assertDontSee('data-activity-toggle', false);
    }

    public function test_card_has_a_collapse_button_that_hides_the_entries(): void
    {
        $rx = CrmRecord::create(['module' => 'rehab', 'reference' => 'RX0009', 'title' => 'Jane Doe', 'status' => 'New', 'created_by' => $this->admin->id, 'data' => []]);
        $this->event($rx, 'Updated: Sessions 6 → 10', now()->toDateTimeString(), [['field' => 'Sessions', 'old' => '6', 'new' => '10']]);

        $res = $this->get('/records/rehab/'.$rx->id)->assertOk()
            // Cases, rehab and diagnostics start with the history folded.
            ->assertSee('<button type="button" class="activity-toggle" data-activity-toggle aria-expanded="false" aria-controls="activity-entries">', false)
            ->assertSeeInOrder(['Activity History', 'Expand', 'id="activity-entries"', 'Sessions'], false);
        $this->assertMatchesRegularExpression('/id="activity-entries"\s+hidden/', $res->getContent());
    }
}
