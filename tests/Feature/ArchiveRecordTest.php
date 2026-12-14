<?php

namespace Tests\Feature;

use App\Models\CrmRecord;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Records are archived (hidden but kept) rather than deleted, and can be restored. */
class ArchiveRecordTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['role' => 'admin', 'active' => true]);
        $this->actingAs($this->admin);
    }

    private function make(string $module, array $attrs = []): CrmRecord
    {
        return CrmRecord::create(array_merge(['module' => $module, 'title' => 'Alan Turner', 'status' => 'New', 'data' => [], 'created_by' => $this->admin->id], $attrs));
    }

    /** @return array<string, array{0: string, 1: array<string, mixed>, 2: string}> */
    public static function archivable(): array
    {
        return [
            'medical case' => ['cases', ['reference' => 'MLD260001', 'title' => 'Alan Turner'], '/records/cases'],
            'instructing party' => ['contacts', ['title' => 'Northgate Legal', 'status' => 'Active', 'data' => ['name' => 'Northgate Legal', 'type' => 'Solicitor']], '/records/contacts?type=Solicitor'],
            'medical expert' => ['contacts', ['title' => 'Dr Shah', 'status' => 'Active', 'data' => ['name' => 'Dr Shah', 'type' => 'Expert']], '/records/contacts?type=Expert'],
            'diagnostic company' => ['contacts', ['title' => 'Scan Centre', 'status' => 'Active', 'data' => ['name' => 'Scan Centre', 'type' => 'Diagnostic Company']], '/records/contacts?type=Diagnostic+Company'],
            'rehab company' => ['contacts', ['title' => 'Physio Plus', 'status' => 'Active', 'data' => ['name' => 'Physio Plus', 'type' => 'Rehab Company']], '/records/contacts?type=Rehab+Company'],
            'diagnostics' => ['diagnostics', ['reference' => 'DX1001', 'title' => 'Alan Turner'], '/records/diagnostics'],
            'rehab' => ['rehab', ['reference' => 'RX0001', 'title' => 'Alan Turner'], '/records/rehab'],
        ];
    }

    #[DataProvider('archivable')]
    public function test_archive_hides_and_restore_brings_back(string $module, array $attrs, string $listUrl): void
    {
        $record = $this->make($module, $attrs);
        $this->get('/records/'.$module.'/'.$record->id)->assertOk()->assertSee('Archive');

        $this->post('/records/'.$module.'/'.$record->id.'/archive')->assertRedirect()->assertSessionHas('success');
        $this->flushSession(); // the "archived" message names the record; check the pages without it
        $this->actingAs($this->admin);
        $record->refresh();
        $this->assertNotNull($record->archived_at);
        $this->assertSame($this->admin->id, $record->archived_by);
        $this->assertDatabaseHas('crm_records', ['id' => $record->id]); // archived, not deleted
        $this->assertDatabaseHas('audit_events', ['record_id' => $record->id, 'user_id' => $this->admin->id]);

        // Hidden from the normal list, search and the edit page; shown in the archived list and its own page.
        $this->get($listUrl)->assertOk()->assertDontSee($attrs['title']);
        $this->get($listUrl.(str_contains($listUrl, '?') ? '&' : '?').'archived=1')->assertOk()->assertSee($attrs['title'])->assertSee('Restore');
        $this->get('/records/'.$module.'/'.$record->id)->assertOk()->assertSee('Archived')->assertDontSee('/records/'.$module.'/'.$record->id.'/edit', false);
        $this->get('/records/'.$module.'/'.$record->id.'/edit')->assertNotFound();
        $this->put('/records/'.$module.'/'.$record->id, ['client_name' => 'X', 'name' => 'X', 'type' => 'Expert', 'status' => 'New'])->assertNotFound();
        $this->post('/records/'.$module.'/'.$record->id.'/archive')->assertNotFound();

        $this->post('/records/'.$module.'/'.$record->id.'/restore')->assertRedirect('/records/'.$module.'/'.$record->id);
        $this->assertNull($record->fresh()->archived_at);
        $this->get($listUrl)->assertSee($attrs['title']);
        $this->get('/records/'.$module.'/'.$record->id.'/edit')->assertOk();
    }

    public function test_archived_directory_entries_leave_the_case_pickers(): void
    {
        $case = $this->make('cases', ['reference' => 'MLD260001']);
        $expert = $this->make('contacts', ['title' => 'Dr Archived Shah', 'status' => 'Active', 'data' => ['name' => 'Dr Archived Shah', 'type' => 'Expert']]);
        $ip = $this->make('contacts', ['title' => 'Gone Legal LLP', 'status' => 'Active', 'data' => ['name' => 'Gone Legal LLP', 'type' => 'Solicitor']]);
        $this->get('/records/cases/'.$case->id.'/edit')->assertSee('Dr Archived Shah')->assertSee('Gone Legal LLP');

        $this->post('/records/contacts/'.$expert->id.'/archive');
        $this->post('/records/contacts/'.$ip->id.'/archive');
        $this->flushSession();
        $this->actingAs($this->admin);
        $this->get('/records/cases/'.$case->id.'/edit')->assertDontSee('Dr Archived Shah')->assertDontSee('Gone Legal LLP');

        // Adding the same name again points to the archived entry instead of making a duplicate.
        $this->postJson('/contacts/quick', ['type' => 'Expert', 'name' => 'dr archived shah'])
            ->assertStatus(422)->assertJsonFragment(['message' => 'A medical expert with this name is archived. Restore it from the archived list in Master directories.']);
    }

    public function test_archiving_a_case_archives_its_referrals_and_restore_brings_them_back(): void
    {
        $case = $this->make('cases', ['reference' => 'MLD260001']);
        $dx = $this->make('diagnostics', ['reference' => 'DX1001', 'case_id' => $case->id]);
        $rx = $this->make('rehab', ['reference' => 'RX0001', 'case_id' => $case->id]);
        $inv = $this->make('invoices', ['reference' => 'INV-1', 'case_id' => $case->id, 'status' => 'Issued']);
        $separatelyArchived = $this->make('rehab', ['reference' => 'RX0002', 'case_id' => $case->id]);
        $this->post('/records/rehab/'.$separatelyArchived->id.'/archive');
        $this->travel(5)->seconds();

        $this->post('/records/cases/'.$case->id.'/archive')->assertSessionHas('success', 'MLD260001 archived with 2 linked record(s). You can restore it from the archived list.');
        $this->assertNotNull($dx->fresh()->archived_at);
        $this->assertNotNull($rx->fresh()->archived_at);
        $this->assertNull($inv->fresh()->archived_at, 'Invoices are financial records and stay.');
        $this->get('/records/diagnostics')->assertDontSee('DX1001');

        // A referral can't be restored while its case is archived.
        $this->post('/records/diagnostics/'.$dx->id.'/restore')->assertSessionHasErrors('archive');

        $this->post('/records/cases/'.$case->id.'/restore');
        $this->assertNull($case->fresh()->archived_at);
        $this->assertNull($dx->fresh()->archived_at);
        $this->assertNull($rx->fresh()->archived_at);
        $this->assertNotNull($separatelyArchived->fresh()->archived_at, 'Records archived on their own stay archived.');
    }

    public function test_reference_numbers_are_never_reused_after_archiving(): void
    {
        $case = $this->make('cases', ['reference' => 'MLD260001']);
        $this->post('/records/diagnostics', ['case_id' => $case->id, 'client_name' => 'A'])->assertSessionHasNoErrors();
        $this->post('/records/diagnostics', ['case_id' => $case->id, 'client_name' => 'B'])->assertSessionHasNoErrors();
        $first = CrmRecord::where('reference', 'DX1001')->firstOrFail();
        $this->post('/records/diagnostics/'.$first->id.'/archive');

        $this->post('/records/diagnostics', ['case_id' => $case->id, 'client_name' => 'C'])->assertSessionHasNoErrors();
        $this->assertSame('DX1003', CrmRecord::where('title', 'C')->value('reference'));

        // Numbers already taken by other records are skipped too (e.g. old cases using DX references).
        $this->make('cases', ['reference' => 'DX1004']);
        $this->post('/records/diagnostics', ['case_id' => $case->id, 'client_name' => 'D'])->assertSessionHasNoErrors();
        $this->assertSame('DX1005', CrmRecord::where('title', 'D')->value('reference'));
    }

    public function test_invoices_and_other_modules_cannot_be_archived(): void
    {
        $inv = $this->make('invoices', ['reference' => 'INV-1', 'status' => 'Issued']);
        $this->post('/records/invoices/'.$inv->id.'/archive')->assertNotFound();
        $this->assertNull($inv->fresh()->archived_at);
    }

    public function test_staff_without_access_cannot_archive(): void
    {
        $case = $this->make('cases', ['reference' => 'MLD260001']);
        $staff = User::factory()->create(['role' => 'staff', 'active' => true, 'permissions' => ['appointments']]);
        $this->actingAs($staff)->post('/records/cases/'.$case->id.'/archive')->assertForbidden();
        $this->assertNull($case->fresh()->archived_at);
    }

    public function test_dashboard_and_exports_leave_out_archived_records(): void
    {
        $this->make('cases', ['reference' => 'MLD260001', 'title' => 'Kept Client', 'data' => ['client_name' => 'Kept Client']]);
        $gone = $this->make('cases', ['reference' => 'MLD260002', 'title' => 'Archived Client', 'data' => ['client_name' => 'Archived Client']]);
        $this->post('/records/cases/'.$gone->id.'/archive');

        $csv = $this->get('/records/cases/export')->assertOk()->streamedContent();
        $this->assertStringContainsString('Kept Client', $csv);
        $this->assertStringNotContainsString('Archived Client', $csv);
        $this->get('/')->assertOk();
        $this->assertSame(1, CrmRecord::where('module', 'cases')->count());
        $this->assertSame(2, CrmRecord::withArchived()->where('module', 'cases')->count());
    }

    public function test_archive_asks_with_the_in_app_confirm_box(): void
    {
        $case = $this->make('cases', ['reference' => 'MLD260009']);
        $html = preg_replace('/\s+/', ' ', $this->get('/records/cases/'.$case->id)->getContent());
        $this->assertStringContainsString('data-confirm-title="Archive case MLD260009"', $html);
        $this->assertStringContainsString('id="confirmDialog"', $html);
        $this->assertStringNotContainsString('return confirm(', $html);
    }
}

