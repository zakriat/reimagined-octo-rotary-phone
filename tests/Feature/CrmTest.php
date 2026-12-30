<?php

namespace Tests\Feature;

use App\Models\CrmRecord;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CrmTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['role' => 'admin', 'active' => true]);
    }

    private function record(User $user, string $ref = 'MLD-001'): CrmRecord
    {
        return CrmRecord::create(['module' => 'cases', 'reference' => $ref, 'title' => 'Test Client', 'status' => 'New', 'data' => ['reference' => $ref, 'client_name' => 'Test Client', 'status' => 'New'], 'created_by' => $user->id]);
    }

    public function test_guests_are_redirected_and_login_is_real(): void
    {
        $this->get('/')->assertRedirect('/login');
        $user = $this->admin();
        $this->post('/login', ['email' => $user->email, 'password' => 'wrong'])->assertSessionHasErrors('email');
        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect('/');
        $this->assertAuthenticatedAs($user);
        $this->post('/logout')->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_inactive_user_cannot_login(): void
    {
        $user = User::factory()->create();
        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_case_create_update_and_detail_persist(): void
    {
        $user = $this->admin();
        $this->actingAs($user)->post('/records/cases', ['reference' => 'MLD-001', 'client_name' => 'Jane Test', 'status' => 'New'])->assertRedirect();
        $record = CrmRecord::firstOrFail();
        $this->assertDatabaseHas('crm_records', ['title' => 'Jane Test']);
        $this->get('/records/cases/'.$record->id)->assertOk()->assertSee('Jane Test');
        $this->put('/records/cases/'.$record->id, ['reference' => 'MLD-001', 'client_name' => 'Jane Changed', 'status' => 'Active'])->assertRedirect();
        $this->assertDatabaseHas('crm_records', ['title' => 'Jane Changed', 'status' => 'Active']);
        $this->assertDatabaseCount('audit_events', 2);
    }

    public function test_staff_permissions_enforced_for_reads_and_writes(): void
    {
        $user = User::factory()->create(['active' => true, 'permissions' => ['cases']]);
        $this->actingAs($user)->get('/records/cases')->assertOk();
        $this->get('/records/invoices')->assertForbidden();
        $this->post('/records/invoices', [])->assertForbidden();
        $this->get('/settings')->assertForbidden();
    }

    public function test_validation_rejects_duplicates_invalid_status_and_non_case_links(): void
    {
        $user = $this->admin();
        $case = $this->record($user);
        $this->actingAs($user)->post('/records/cases', ['reference' => $case->reference, 'client_name' => 'Another', 'status' => 'Unknown'])->assertSessionHasErrors(['reference', 'status']);
        $this->post('/records/reports', ['case_id' => 9999, 'title' => 'Report', 'status' => 'Requested'])->assertSessionHasErrors('case_id');
    }

    public function test_documents_stay_private_and_download_requires_permission(): void
    {
        Storage::fake('local');
        $user = $this->admin();
        $case = $this->record($user);
        $this->actingAs($user)->post('/cases/'.$case->id.'/documents', ['document' => UploadedFile::fake()->create('report.pdf', 10, 'application/pdf')])->assertRedirect();
        $doc = DB::table('documents')->first();
        Storage::disk('local')->assertExists($doc->path);
        $this->get('/documents/'.$doc->id)->assertDownload('report.pdf');
        $staff = User::factory()->create(['active' => true]);
        $this->actingAs($staff)->get('/documents/'.$doc->id)->assertForbidden();
    }

    public function test_client_portal_is_scoped_and_excludes_internal_records(): void
    {
        $admin = $this->admin();
        $case = $this->record($admin);
        $other = $this->record($admin, 'OTHER');
        $client = User::factory()->create(['role' => 'client', 'active' => true]);
        DB::table('case_access')->insert(['case_id' => $case->id, 'user_id' => $client->id]);
        $this->actingAs($client)->get('/portal/'.$case->id)->assertOk()->assertSee('MLD-001')->assertDontSee('OTHER');
        $this->get('/portal/'.$other->id)->assertNotFound();
        $this->get('/records/cases/'.$case->id)->assertForbidden();
        $this->post('/portal/'.$case->id.'/messages', ['body' => 'Client update'])->assertNotFound();
        $this->assertDatabaseMissing('case_messages', ['body' => 'Client update']);
    }

    public function test_notes_escape_html_and_csv_neutralises_formulas(): void
    {
        $user = $this->admin();
        $case = $this->record($user);
        $this->actingAs($user)->post('/cases/'.$case->id.'/notes', ['body' => '<script>alert(1)</script>'])->assertRedirect();
        $this->get('/records/cases/'.$case->id.'/edit')->assertSee('&lt;script&gt;', false)->assertDontSee('<script>alert(1)</script>', false);
        $case->update(['data' => ['reference' => 'MLD-001', 'client_name' => '=1+1', 'status' => 'New']]);
        $csv = $this->get('/records/cases/export')->assertOk()->streamedContent();
        $this->assertStringContainsString("'=1+1", $csv);
    }

    public function test_timer_rejects_multiple_starts_and_records_elapsed_time(): void
    {
        $user = $this->admin();
        $case = $this->record($user);
        $this->actingAs($user)->post('/cases/'.$case->id.'/time', ['action' => 'start'])->assertRedirect();
        $this->post('/cases/'.$case->id.'/time', ['action' => 'start'])->assertUnprocessable();
        $this->travel(2)->minutes();
        $this->post('/cases/'.$case->id.'/time', ['action' => 'stop'])->assertRedirect();
        $this->assertDatabaseHas('time_entries', ['seconds' => 120]);
    }

    public function test_all_module_forms_and_reporting_pages_render(): void
    {
        $this->actingAs($this->admin());
        foreach (array_keys(config('crm')) as $module) {
            // Appointments are worked on inside their case; their old pages redirect (StandardUserCrudTest).
            $status = $module === 'appointments' ? 302 : 200;
            $this->get('/records/'.$module)->assertStatus($status);
            $this->get('/records/'.$module.'/create')->assertStatus($status);
        }$this->get('/calendar')->assertOk();
        $this->get('/mi-reports')->assertOk();
        $this->get('/settings')->assertOk();
        $this->get('/profile')->assertOk();
        $this->get('/')->assertOk();
    }

    public function test_invoice_amount_is_stored_as_integer_pence(): void
    {
        $admin = $this->admin();
        $case = $this->record($admin);
        $this->actingAs($admin)->post('/records/invoices', ['case_id' => $case->id, 'reference' => 'INV-001', 'amount' => '123.45', 'status' => 'Issued'])->assertRedirect();
        $this->assertDatabaseHas('crm_records', ['module' => 'invoices', 'amount_minor' => 12345]);
    }

    public function test_admin_can_create_and_approve_staff(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->post('/settings/users', ['name' => 'Staff', 'email' => 'staff@example.test', 'password' => 'LongPassword123!', 'password_confirmation' => 'LongPassword123!', 'role' => 'staff'])->assertRedirect();
        $staff = User::where('email', 'staff@example.test')->firstOrFail();
        $this->assertFalse($staff->active);
        $this->put('/settings/users/'.$staff->id, ['active' => 1, 'permissions' => ['cases']])->assertRedirect();
        $this->assertTrue($staff->fresh()->canAccess('cases'));
        $this->put('/settings/users/'.$admin->id, ['active' => 0])->assertUnprocessable();
    }

    public function test_inactive_sessions_are_blocked_on_every_route(): void
    {
        $user = User::factory()->create(['role' => 'admin', 'active' => false]);
        $this->actingAs($user)->get('/profile')->assertForbidden();
        $this->get('/portal')->assertForbidden();
        $this->get('/records/cases')->assertForbidden();
    }

    public function test_every_workflow_module_persists_and_links_to_its_case(): void
    {
        $admin = $this->admin();
        $case = $this->record($admin);
        $this->actingAs($admin);
        foreach (config('crm') as $module => $definition) {
            if ($module === 'cases') {
                continue;
            }
            $data = [];
            foreach ($definition['fields'] as $field => $type) {
                $data[$field] = match (true) {
                    $type === 'case' => $case->id,
                    str_starts_with($type, 'select:') => explode(',', substr($type, 7))[0],
                    str_starts_with($type, 'list:') => [config('crm_lists.'.substr($type, 5))[0]],
                    $type === 'email' => 'test@example.test',
                    $type === 'date' => '2026-12-15',
                    $type === 'datetime-local' => '2026-12-15T09:30',
                    $type === 'number' => '3',
                    $type === 'money' => '120.50',
                    default => 'Test '.$module,
                };
            }
            $this->post('/records/'.$module, $data)->assertSessionHasNoErrors()->assertRedirect();
            $record = CrmRecord::where('module', $module)->firstOrFail();
            $this->get('/records/'.$module.'/'.$record->id)->assertStatus($module === 'appointments' ? 302 : 200);
            if (isset($definition['fields']['case_id'])) {
                $this->assertEquals($case->id, $record->case_id);
            }
        }
    }

    public function test_clients_cannot_escalate_their_role_or_change_internal_cases(): void
    {
        $admin = $this->admin();
        $case = $this->record($admin);
        $client = User::factory()->create(['role' => 'client', 'active' => true]);
        $this->actingAs($client)->post('/profile', ['name' => 'Client', 'current_password' => 'password', 'role' => 'admin', 'permissions' => ['cases']])->assertRedirect();
        $this->assertEquals('client', $client->fresh()->role);
        $this->put('/records/cases/'.$case->id, ['status' => 'Completed'])->assertForbidden();
        $this->post('/settings/users', ['name' => 'X', 'email' => 'x@mail.test', 'role' => 'client', 'case_id' => $case->id])->assertForbidden();
    }

    public function test_non_case_record_cannot_be_used_as_parent(): void
    {
        $admin = $this->admin();
        $contact = CrmRecord::create(['module' => 'contacts', 'title' => 'Clinic', 'data' => [], 'created_by' => $admin->id]);
        $this->actingAs($admin)->post('/records/reports', ['case_id' => $contact->id, 'title' => 'Report', 'status' => 'Requested'])->assertSessionHasErrors('case_id');
    }
}
