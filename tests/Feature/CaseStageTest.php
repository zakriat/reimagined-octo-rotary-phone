<?php

namespace Tests\Feature;

use App\Models\CrmRecord;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Staff pick a case's stage (the old CRM's case status); the case status the dashboard and reports use follows it.
 */
class CaseStageTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['role' => 'admin', 'active' => true]);
        $this->actingAs($this->admin);
    }

    private function makeCase(string $ref, string $status, array $data = []): CrmRecord
    {
        return CrmRecord::create(['module' => 'cases', 'reference' => $ref, 'title' => 'Jane Doe', 'status' => $status,
            'created_by' => $this->admin->id, 'data' => ['reference' => $ref, 'client_name' => 'Jane Doe', 'status' => $status] + $data]);
    }

    private function save(CrmRecord $case, array $fields): void
    {
        $this->put('/records/cases/'.$case->id, array_merge(['client_name' => 'Jane Doe', 'status' => $case->status], $fields))
            ->assertSessionHasNoErrors();
    }

    public function test_picking_a_stage_sets_the_status_and_the_stage_is_shown(): void
    {
        $case = $this->makeCase('MLD260900', 'Awaiting report');

        $this->save($case, ['stage' => 'Appointment scheduled']);
        $case->refresh();
        $this->assertSame('Active', $case->status);
        $this->assertSame('Appointment scheduled', $case->data['stage']);
        $this->assertStringContainsString('Status — → Appointment scheduled', DB::table('audit_events')->where('record_id', $case->id)->value('action'));

        $this->save($case, ['stage' => 'Report received']);
        $this->assertSame('Awaiting report', $case->fresh()->status);
        $this->save($case->fresh(), ['stage' => 'Cancelled']);
        $this->assertSame('Archived', $case->fresh()->status);

        $this->get('/records/cases')->assertOk()->assertSee('data-status="Archived">Cancelled</span>', false);
    }

    public function test_an_unchanged_stage_leaves_the_status_alone(): void
    {
        $case = $this->makeCase('MLD260901', 'Completed', ['stage' => 'Appointment scheduled']);

        $this->save($case, ['stage' => 'Appointment scheduled']);
        $this->assertSame('Completed', $case->fresh()->status);
    }

    public function test_a_case_without_a_stage_keeps_its_status_until_one_is_picked(): void
    {
        $case = $this->makeCase('MLD260902', 'Awaiting report');

        $this->get('/records/cases/'.$case->id.'/edit')->assertOk()
            ->assertSee('Awaiting report (choose a status)')
            ->assertSee('data-status="Awaiting report">Awaiting report</span>', false);
        $this->save($case, ['stage' => '']);
        $this->assertSame('Awaiting report', $case->fresh()->status);
        $this->assertArrayNotHasKey('stage', array_filter($case->fresh()->data));
    }

    public function test_a_new_case_starts_at_stage_new(): void
    {
        $this->post('/records/cases', ['client_name' => 'New Client', 'expertise_required' => 'Orthopaedic'])->assertSessionHasNoErrors();
        $case = CrmRecord::where('module', 'cases')->where('title', 'New Client')->firstOrFail();
        $this->assertSame('New', $case->status);
        $this->assertSame('New', $case->data['stage']);
    }

    public function test_backfill_lists_then_gives_every_case_a_stage(): void
    {
        $dir = sys_get_temp_dir().'/stages-'.uniqid();
        mkdir($dir);
        file_put_contents($dir.'/dump.sql', "CREATE TABLE `projects` (\n  `id` int,\n  `case_status` varchar(40)\n);\n"
            ."INSERT INTO `projects` (`id`, `case_status`) VALUES\n(1, 'appointment_scheduled'),\n(2, 'appointment_scheduled'),\n(3, 'report_sent');\n");

        // Imported, untouched since: old status becomes the stage, "Appointment scheduled" now counts as Active.
        $imported = $this->makeCase('MLD250100', 'Awaiting report', ['legacy_source' => 'worksuite', 'legacy_id' => 'case-1']);
        // Imported, status changed in the new CRM since: that status is kept.
        $changed = $this->makeCase('MLD250101', 'Completed', ['legacy_source' => 'worksuite', 'legacy_id' => 'case-2']);
        $sent = $this->makeCase('MLD250102', 'Completed', ['legacy_source' => 'worksuite', 'legacy_id' => 'case-3']);
        $newCrm = $this->makeCase('MLD260001', 'Active');
        $staged = $this->makeCase('MLD260002', 'New', ['stage' => 'New']);

        $this->artisan('crm:backfill-case-stages', ['sql' => $dir.'/dump.sql'])
            ->expectsOutputToContain('Would give 4 case(s) a stage; 1 status change(s).')->assertSuccessful();
        $this->assertArrayNotHasKey('stage', $imported->fresh()->data);

        $this->artisan('crm:backfill-case-stages', ['sql' => $dir.'/dump.sql', '--apply' => true])->assertSuccessful();
        unlink($dir.'/dump.sql');
        rmdir($dir);

        $this->assertSame(['Appointment scheduled', 'Active'], [$imported->fresh()->data['stage'], $imported->fresh()->status]);
        $this->assertSame(['Completed', 'Completed'], [$changed->fresh()->data['stage'], $changed->fresh()->status]);
        $this->assertSame(['Report sent', 'Completed'], [$sent->fresh()->data['stage'], $sent->fresh()->status]);
        $this->assertSame(['Instructions', 'Active'], [$newCrm->fresh()->data['stage'], $newCrm->fresh()->status]);
        $this->assertSame('New', $staged->fresh()->data['stage']);
        $this->assertStringStartsWith('Updated: Status group Awaiting report → Active', DB::table('audit_events')->where('record_id', $imported->id)->value('action'));
        $this->assertSame(0, DB::table('audit_events')->where('record_id', $newCrm->id)->count());
    }

    public function test_the_case_list_and_dashboard_filter_by_stage(): void
    {
        $this->makeCase('MLD260910', 'Active', ['stage' => 'Appointment scheduled']);
        $this->makeCase('MLD260911', 'Active', ['stage' => 'Instructions']);
        $this->makeCase('MLD260912', 'New');   // no stage yet: counts as stage "New"
        $this->makeCase('MLD260913', 'Completed', ['stage' => 'Completed']); // newest: the header timer names it

        $list = $this->get('/records/cases?stage='.urlencode('Appointment scheduled'))->assertOk()
            ->assertSee('<option value="Appointment scheduled" selected>', false);
        $list->assertSee('MLD260910')->assertDontSee('MLD260911')->assertDontSee('MLD260912');
        $this->get('/records/cases?stage=New')->assertOk()->assertSee('MLD260912')->assertDontSee('MLD260910');

        $this->get('/?stage='.urlencode('Instructions'))->assertOk()
            ->assertSee('MLD260911')->assertDontSee('MLD260910');
    }

    public function test_a_booked_case_is_not_counted_as_awaiting_an_appointment(): void
    {
        $this->makeCase('MLD260930', 'Active', ['stage' => 'Appointment scheduled']);
        $this->makeCase('MLD260931', 'Active', ['stage' => 'Instructions']);
        $this->makeCase('MLD260932', 'Active'); // no stage yet
        $this->makeCase('MLD260933', 'New', ['stage' => 'New']);

        $tasks = collect($this->get('/')->assertOk()->assertSee('3 cases active or new')->viewData('taskQueue'));
        $this->assertSame(3, $tasks->firstWhere('title', 'Cases awaiting appointment')['count']);

        $listed = $this->get('/mi-reports?tab=appointment')->assertOk()->viewData('reportRecords')->pluck('reference')->sort()->values()->all();
        $this->assertSame(['MLD260931', 'MLD260932', 'MLD260933'], $listed);
    }

    public function test_snapshot_cards_count_and_filter_by_status(): void
    {
        $this->makeCase('MLD260920', 'Active', ['stage' => 'Appointment scheduled']);
        $this->makeCase('MLD260921', 'Active', ['stage' => 'Appointment scheduled']);
        $this->makeCase('MLD260922', 'Active', ['stage' => 'Instructions']);

        $html = $this->get('/records/cases')->assertOk()->getContent();
        $this->assertMatchesRegularExpression('#daily=Appointment\+scheduled">\s*<b>2</b>\s*<span>APPOINTMENT SCHEDULED</span>#', $html);
        $this->assertMatchesRegularExpression('#daily=Instructions">\s*<b>1</b>#', $html);
        $this->assertStringNotContainsString('AWAITING APPOINTMENT', $html);

        // The header timer names the current case; check the list itself.
        $list = preg_replace('#<div class="case-time-tracker">.*?</script>#s', '', $this->get('/records/cases?daily='.urlencode('Appointment scheduled'))->assertOk()->getContent());
        $this->assertStringContainsString('MLD260920', $list);
        $this->assertStringContainsString('MLD260921', $list);
        $this->assertStringNotContainsString('MLD260922', $list);
    }

    public function test_progress_follows_the_old_flow_and_money_comes_from_the_financials_tab(): void
    {
        $pct = fn (CrmRecord $c) => \App\Support\CaseWorkflow::progressPercent($c->fresh(), collect());

        $sent = $this->makeCase('MLD260930', 'Completed', ['stage' => 'Report sent']);
        $this->assertSame(80, $pct($sent));   // "Report sent" is no longer 100% on its own
        $sent->update(['data' => $sent->data + ['invoice_status' => 'Paid']]);
        $this->assertSame(90, $pct($sent));
        $sent->update(['data' => $sent->fresh()->data + ['expert_paid_date' => '2026-06-01']]);
        $this->assertSame(100, $pct($sent));

        $this->assertSame(40, $pct($this->makeCase('MLD260931', 'Active', ['stage' => 'Appointment scheduled'])));
        $this->assertSame(70, $pct($this->makeCase('MLD260932', 'Active', ['stage' => 'Appointment scheduled', 'report_received' => '2026-05-05'])));
        $this->assertSame(100, $pct($this->makeCase('MLD260933', 'Completed', ['stage' => 'Completed'])));

        $cancelled = $this->makeCase('MLD260934', 'Archived', ['stage' => 'Cancelled']);
        $this->get('/records/cases/'.$cancelled->id)->assertOk()->assertSee('Case cancelled')->assertDontSee('Case complete');
        $this->get('/records/cases')->assertOk()->assertSee('<div class="case-row-progress"><strong>Cancelled</strong></div>', false);
    }

    public function test_calendar_uses_case_appointment_report_due_and_financial_due_dates(): void
    {
        $this->makeCase('MLD260940', 'Active', ['appointment_date' => '2026-12-17', 'appointment_time' => '08:00',
            'report_due' => '2026-12-20', 'report_received' => '2026-12-21', 'invoice_due_date' => '2026-12-22', 'invoice_status' => 'Issued', 'expert_payment_due' => '2026-12-23']);
        $other = $this->makeCase('MLD260941', 'Active', ['appointment_date' => '2026-12-09',
            'report_due' => '2026-12-05', 'report_received' => '2026-12-04', 'report_sent_to_ip' => '2026-12-05', 'invoice_due_date' => '2026-12-06', 'invoice_status' => 'Paid',
            'expert_payment_due' => '2026-12-07', 'expert_paid_date' => '2026-12-07']);
        $this->makeCase('MLD260942', 'Active', ['report_due' => '2026-12-19']);
        $rec = fn (string $module, string $title, ?string $status, array $data) => CrmRecord::create(['module' => $module, 'title' => $title, 'status' => $status,
            'case_id' => $other->id, 'created_by' => $this->admin->id, 'data' => $data]);
        $rec('appointments', 'Dr Expert', 'Scheduled', ['starts_at' => '2026-12-09T07:45']);
        $rec('tasks', 'Task nnnnn', 'Done', ['due_date' => '2026-12-16']);
        $rec('reports', 'Report record', 'Drafting', ['due_date' => '2026-12-11']);
        CrmRecord::create(['module' => 'invoices', 'title' => 'INV record', 'status' => 'Issued', 'due_date' => '2026-12-12', 'created_by' => $this->admin->id, 'data' => []]);

        $this->get('/calendar?month=2026-12')->assertOk()
            ->assertSee('08:00 · MLD260940', false)                    // case-form appointment
            ->assertSee('07:45 · MLD260941', false)->assertSee('Expert: Dr Expert', false)
            ->assertDontSee('00:00 · MLD260941', false)                // no duplicate of the appointment record
            ->assertSee('Send report to IP · MLD260940', false)->assertDontSee('Send report to IP · MLD260941', false)
            ->assertDontSee('Report due · MLD260940', false)->assertSee('Report due · MLD260942', false)->assertSee('Invoice due · MLD260940', false)->assertSee('Expert payment due · MLD260940', false)
            ->assertDontSee('Report due · MLD260941', false)->assertDontSee('Invoice due · MLD260941', false)->assertDontSee('Expert payment due · MLD260941', false)
            ->assertDontSee('Report record')->assertDontSee('INV record')->assertDontSee('Task nnnnn');
    }
}
