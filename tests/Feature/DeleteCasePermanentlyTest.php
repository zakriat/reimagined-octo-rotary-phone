<?php

namespace Tests\Feature;

use App\Models\CrmRecord;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Archived cases can be deleted for good by a Super Admin who re-enters their password. */
class DeleteCasePermanentlyTest extends TestCase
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

    /** An archived test case with a linked DX referral, appointment and invoice, notes, time, documents and activity. */
    private function archivedCase(array $invoiceData = []): CrmRecord
    {
        $case = CrmRecord::create(['module' => 'cases', 'reference' => 'MLD250300', 'title' => 'Test Client', 'status' => 'New',
            'created_by' => $this->admin->id, 'data' => ['client_name' => 'Test Client'], 'archived_at' => now(), 'archived_by' => $this->admin->id]);
        $dx = CrmRecord::create(['module' => 'diagnostics', 'reference' => 'DX1050', 'title' => 'Test Client', 'status' => 'New', 'case_id' => $case->id,
            'created_by' => $this->admin->id, 'data' => [], 'archived_at' => now()]);
        CrmRecord::create(['module' => 'appointments', 'title' => 'Appointment', 'status' => 'Scheduled', 'case_id' => $case->id, 'created_by' => $this->admin->id, 'data' => []]);
        CrmRecord::create(['module' => 'invoices', 'title' => 'Invoice', 'status' => 'Draft', 'case_id' => $case->id, 'created_by' => $this->admin->id, 'data' => $invoiceData]);

        foreach ([[$case->id, 'case-documents/letter.pdf'], [$dx->id, 'case-documents/scan.pdf']] as [$owner, $path]) {
            Storage::disk('local')->put($path, 'file');
            DB::table('documents')->insert(['case_id' => $owner, 'user_id' => $this->admin->id, 'name' => basename($path), 'path' => $path, 'created_at' => now(), 'updated_at' => now()]);
        }
        DB::table('case_notes')->insert(['case_id' => $case->id, 'user_id' => $this->admin->id, 'body' => 'Test note', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('audit_events')->insert(['user_id' => $this->admin->id, 'record_id' => $case->id, 'action' => 'Created Medical case MLD250300', 'created_at' => now()]);

        return $case;
    }

    public function test_super_admin_deletes_an_archived_case_and_everything_linked_to_it(): void
    {
        CrmRecord::create(['module' => 'cases', 'reference' => 'MLD250299', 'title' => 'Real Client', 'status' => 'New', 'created_by' => $this->admin->id, 'data' => []]);
        $case = $this->archivedCase();
        $ids = CrmRecord::withArchived()->where('case_id', $case->id)->pluck('id')->push($case->id);

        $this->post('/records/cases/'.$case->id.'/delete-permanently', ['password' => 'password'])
            ->assertRedirect('/records/cases?archived=1')->assertSessionHas('success', 'MLD250300 and 3 linked records were deleted permanently.');

        $this->assertSame(0, CrmRecord::withArchived()->whereIn('id', $ids)->count());
        $this->assertSame(0, DB::table('documents')->count());
        $this->assertSame(0, DB::table('case_notes')->count());
        Storage::disk('local')->assertMissing('case-documents/letter.pdf');
        Storage::disk('local')->assertMissing('case-documents/scan.pdf');
        $this->assertSame(0, DB::table('audit_events')->whereIn('record_id', $ids)->count());
        $this->assertDatabaseHas('audit_events', ['user_id' => $this->admin->id, 'record_id' => null, 'action' => 'Permanently deleted Medical case MLD250300']);

        // The number is free again when it was the newest, and the dashboard still opens.
        $this->assertSame('MLD250300', CrmRecord::nextCaseReference('MLD'));
        $this->get('/')->assertOk()->assertSee('Permanently deleted Medical case MLD250300');
    }

    public function test_wrong_password_deletes_nothing(): void
    {
        $case = $this->archivedCase();

        $this->from('/records/cases/'.$case->id)->post('/records/cases/'.$case->id.'/delete-permanently', ['password' => 'wrong-password'])
            ->assertRedirect('/records/cases/'.$case->id)->assertSessionHasErrors('password');
        $this->post('/records/cases/'.$case->id.'/delete-permanently', [])->assertSessionHasErrors('password');

        $this->assertSame(4, CrmRecord::withArchived()->count(), 'Nothing was deleted.');
        Storage::disk('local')->assertExists('case-documents/letter.pdf');
    }

    public function test_only_archived_cases_can_be_deleted(): void
    {
        $case = $this->archivedCase();
        $case->forceFill(['archived_at' => null])->save();

        $this->post('/records/cases/'.$case->id.'/delete-permanently', ['password' => 'password'])->assertNotFound();
        $this->assertNotNull(CrmRecord::find($case->id));
        $this->get('/records/cases/'.$case->id)->assertOk()->assertDontSee('Delete permanently');
    }

    public function test_only_super_admins_see_and_use_it(): void
    {
        $case = $this->archivedCase();
        $this->get('/records/cases/'.$case->id)->assertOk()
            ->assertSee('Delete permanently')->assertSee('id="purgeCaseDialog"', false)->assertSee('name="password"', false)
            ->assertSee('This cannot be undone');

        $staff = User::factory()->create(['role' => 'staff', 'active' => true, 'permissions' => ['cases', 'cases:edit', 'cases:delete']]);
        $this->actingAs($staff);
        $this->get('/records/cases/'.$case->id)->assertOk()->assertSee('Restore')->assertDontSee('Delete permanently');
        $this->post('/records/cases/'.$case->id.'/delete-permanently', ['password' => 'password'])->assertForbidden();
        $this->assertNotNull(CrmRecord::withArchived()->find($case->id));
    }

    public function test_a_case_with_an_invoice_in_xero_is_not_deleted(): void
    {
        $case = $this->archivedCase(['xero_invoice_id' => 'abc-123']);

        $this->from('/records/cases/'.$case->id)->post('/records/cases/'.$case->id.'/delete-permanently', ['password' => 'password'])
            ->assertRedirect('/records/cases/'.$case->id)->assertSessionHasErrors('password');
        $this->assertSame(4, CrmRecord::withArchived()->count(), 'Nothing was deleted.');
    }

    public function test_only_cases_have_it(): void
    {
        $dx = CrmRecord::create(['module' => 'diagnostics', 'reference' => 'DX1051', 'title' => 'X', 'status' => 'New', 'created_by' => $this->admin->id, 'data' => [], 'archived_at' => now()]);

        $this->post('/records/diagnostics/'.$dx->id.'/delete-permanently', ['password' => 'password'])->assertNotFound();
    }
}
