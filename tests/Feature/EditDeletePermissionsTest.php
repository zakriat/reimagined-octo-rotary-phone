<?php

namespace Tests\Feature;

use App\Models\CrmRecord;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Settings: per module View / Edit / Delete. Stored in users.permissions as "rehab", "rehab:edit", "rehab:delete". */
class EditDeletePermissionsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private CrmRecord $rx;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->admin = User::factory()->create(['role' => 'admin', 'active' => true]);
        $this->rx = CrmRecord::create(['module' => 'rehab', 'reference' => 'RX0001', 'title' => 'Ali Khan', 'status' => 'New', 'created_by' => $this->admin->id, 'data' => ['client_name' => 'Ali Khan']]);
    }

    private function staff(array $permissions): User
    {
        return User::factory()->create(['role' => 'staff', 'active' => true, 'permissions' => $permissions]);
    }

    private function document(): object
    {
        $id = DB::table('documents')->insertGetId(['case_id' => $this->rx->id, 'user_id' => $this->admin->id, 'name' => 'a.pdf', 'path' => 'case-documents/a.pdf', 'created_at' => now(), 'updated_at' => now()]);
        Storage::disk('local')->put('case-documents/a.pdf', '%PDF-1.4');

        return DB::table('documents')->find($id);
    }

    public function test_view_only_can_open_but_not_change_anything(): void
    {
        $this->actingAs($this->staff(['cases', 'rehab']));
        $doc = $this->document();
        $this->get('/records/rehab')->assertOk();
        $this->get('/records/rehab/'.$this->rx->id.'/edit')->assertOk()->assertSee('View only', false)->assertDontSee('Save Rehab/RX');
        $this->get('/documents/'.$doc->id.'/view')->assertOk();

        $this->get('/records/rehab/create')->assertForbidden();
        $this->post('/records/rehab', ['client_name' => 'New'])->assertForbidden();
        $this->put('/records/rehab/'.$this->rx->id, ['client_name' => 'Changed', 'status' => 'New'])->assertForbidden();
        $this->post('/cases/'.$this->rx->id.'/documents', ['document' => UploadedFile::fake()->create('b.pdf', 5, 'application/pdf')])->assertForbidden();
        $this->patch('/documents/'.$doc->id, ['document_type' => 'GP Records'])->assertForbidden();
        $this->delete('/documents/'.$doc->id)->assertForbidden();
        $this->post('/records/rehab/'.$this->rx->id.'/archive')->assertForbidden();
        $this->assertSame('Ali Khan', $this->rx->fresh()->title);
    }

    public function test_edit_without_delete(): void
    {
        $this->actingAs($this->staff(['cases', 'rehab', 'rehab:edit']));
        $doc = $this->document();
        $this->put('/records/rehab/'.$this->rx->id, ['client_name' => 'Ali Khan', 'status' => 'Active'])->assertRedirect();
        $this->assertSame('Active', $this->rx->fresh()->status);
        $this->get('/records/rehab/'.$this->rx->id.'/edit')->assertOk()->assertDontSee('formaction="/documents/'.$doc->id.'"', false);
        $this->delete('/documents/'.$doc->id)->assertForbidden();
        $this->post('/records/rehab/'.$this->rx->id.'/archive')->assertForbidden();
    }

    public function test_delete_allows_archive_restore_and_document_delete(): void
    {
        $this->actingAs($this->staff(['cases', 'rehab', 'rehab:delete']));
        $doc = $this->document();
        $this->delete('/documents/'.$doc->id)->assertRedirect();
        $this->post('/records/rehab/'.$this->rx->id.'/archive')->assertRedirect();
        $this->post('/records/rehab/'.$this->rx->id.'/restore')->assertRedirect();
        $this->assertNull($this->rx->fresh()->archived_at);
    }

    public function test_medical_case_notes_and_appointments_need_edit(): void
    {
        $case = CrmRecord::create(['module' => 'cases', 'reference' => 'MLD250279', 'title' => 'Jane', 'status' => 'Active', 'created_by' => $this->admin->id, 'data' => []]);
        $this->actingAs($this->staff(['cases']));
        $this->post('/cases/'.$case->id.'/notes', ['body' => 'Hi'])->assertForbidden();
        $this->post('/cases/'.$case->id.'/appointments/reschedule', ['appt' => ['appointment_date' => '2026-03-11', 'appointment_time' => '14:00', 'reason' => 'x']])->assertForbidden();
        // The case timer is not editing: view access can track time.
        $this->post('/cases/'.$case->id.'/time', ['action' => 'start'])->assertRedirect();
    }

    public function test_settings_saves_three_levels_and_edit_or_delete_implies_view(): void
    {
        $user = $this->staff([]);
        $this->actingAs($this->admin)->put('/settings/users/'.$user->id, ['active' => 1, 'permissions' => ['cases', 'cases:edit', 'rehab:delete']])->assertRedirect();
        $this->assertEqualsCanonicalizing(['cases', 'cases:edit', 'rehab', 'rehab:delete'], $user->fresh()->permissions);
        $this->put('/settings/users/'.$user->id, ['active' => 1, 'permissions' => ['cases:bogus']])->assertSessionHasErrors('permissions.0');

        $html = $this->get('/settings/access?user='.$user->id)->assertOk()->getContent();
        $this->assertStringContainsString('name="permissions[]" value="cases:edit" checked', $html);
        $this->assertStringContainsString('<th>View</th>', $html);
    }

    public function test_existing_staff_keep_full_rights_after_upgrade(): void
    {
        $user = $this->staff(['cases', 'rehab']);
        $migration = require database_path('migrations/2026_12_14_000003_split_permissions_into_view_edit_delete.php');
        $migration->up();
        $this->assertEqualsCanonicalizing(['cases', 'cases:edit', 'cases:delete', 'rehab', 'rehab:edit', 'rehab:delete'], $user->fresh()->permissions);
        $migration->up(); // safe to run twice
        $this->assertCount(6, $user->fresh()->permissions);
    }

    public function test_admin_can_do_everything(): void
    {
        $this->assertTrue($this->admin->canEdit('rehab'));
        $this->assertTrue($this->admin->canDelete('cases'));
    }
}
