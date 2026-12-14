<?php

namespace Tests\Feature;

use App\Models\CrmRecord;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Directories split into Medical Experts (Expert), Clients (Solicitor) and Master Directories (everything else). */
class DirectorySectionsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private CrmRecord $expert;

    private CrmRecord $ip;

    private CrmRecord $rehabCo;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['role' => 'admin', 'active' => true]);
        $make = fn ($type, $name) => CrmRecord::create(['module' => 'contacts', 'title' => $name, 'created_by' => $this->admin->id, 'data' => ['type' => $type, 'name' => $name]]);
        $this->expert = $make('Expert', 'Dr Amir Shah');
        $this->ip = $make('Solicitor', 'Harris & Co Solicitors');
        $this->rehabCo = $make('Rehab Company', 'Simply Therapy');
    }

    private function staff(array $permissions): User
    {
        $user = User::factory()->create(['role' => 'staff', 'active' => true, 'permissions' => $permissions]);
        $this->actingAs($user);

        return $user;
    }

    public function test_experts_only_sees_experts(): void
    {
        $this->staff(['experts']);
        $this->get('/records/contacts?type=Expert')->assertOk()->assertSee('Dr Amir Shah');
        $this->get('/records/contacts?type=Solicitor')->assertForbidden();
        $this->get('/records/contacts')->assertOk()->assertSee('Dr Amir Shah')->assertDontSee('Harris &amp; Co Solicitors', false)->assertDontSee('Simply Therapy');
        $this->get('/records/contacts/'.$this->expert->id)->assertOk();
        $this->get('/records/contacts/'.$this->ip->id)->assertForbidden();
        $this->get('/records/contacts/'.$this->rehabCo->id.'/edit')->assertForbidden();

        $nav = preg_replace('/\s+/', ' ', $this->get('/records/contacts?type=Expert')->getContent());
        $this->assertStringContainsString('href="/records/contacts?type=Expert"', $nav);
        $this->assertStringNotContainsString('href="/records/contacts?type=Solicitor"', $nav);
        $this->assertStringNotContainsString('<span>MASTER DIRECTORIES</span>', $nav);
    }

    public function test_each_section_has_its_own_edit_and_delete(): void
    {
        $this->staff(['experts', 'experts:edit', 'clients', 'directories', 'directories:delete']);
        $this->put('/records/contacts/'.$this->expert->id, ['type' => 'Expert', 'name' => 'Dr Amir Shah FRCS'])->assertRedirect();
        $this->put('/records/contacts/'.$this->ip->id, ['type' => 'Solicitor', 'name' => 'Changed'])->assertForbidden();
        $this->post('/records/contacts', ['type' => 'Solicitor', 'name' => 'New Firm'])->assertForbidden();
        $this->post('/records/contacts', ['type' => 'Expert', 'name' => 'Dr New'])->assertRedirect();
        // Moving an expert into a type you can't edit is refused.
        $this->put('/records/contacts/'.$this->expert->id, ['type' => 'Solicitor', 'name' => 'Dr Amir Shah'])->assertForbidden();
        $this->post('/contacts/quick', ['type' => 'Solicitor', 'name' => 'Quick Firm'])->assertForbidden();

        $this->post('/records/contacts/'.$this->expert->id.'/archive')->assertForbidden();
        $this->post('/records/contacts/'.$this->rehabCo->id.'/archive')->assertRedirect();
        $this->assertNotNull(CrmRecord::withArchived()->find($this->rehabCo->id)->archived_at);
    }

    public function test_view_only_section_page_is_read_only(): void
    {
        $this->staff(['clients', 'experts', 'experts:edit']);
        $this->get('/records/contacts/'.$this->ip->id.'/edit')->assertOk()->assertSee('View only');
        $this->get('/records/contacts/'.$this->expert->id.'/edit')->assertOk()->assertDontSee('View only');
    }

    public function test_case_pickers_still_list_experts_and_ips_without_directory_access(): void
    {
        $this->staff(['cases', 'cases:edit']);
        $this->get('/records/cases/create')->assertOk()->assertSee('Harris &amp; Co Solicitors', false);
        $this->get('/records/contacts?type=Solicitor')->assertForbidden();
    }

    public function test_export_only_includes_allowed_sections(): void
    {
        $this->staff(['clients']);
        $csv = $this->get('/records/contacts/export')->assertOk()->streamedContent();
        $this->assertStringContainsString('Harris & Co Solicitors', $csv);
        $this->assertStringNotContainsString('Dr Amir Shah', $csv);
    }

    public function test_existing_directory_access_becomes_all_three_rows(): void
    {
        $user = User::factory()->create(['role' => 'staff', 'active' => true, 'permissions' => ['cases', 'contacts', 'contacts:edit']]);
        $migration = require database_path('migrations/2026_12_14_000006_split_directory_permissions.php');
        $migration->up();
        $migration->up();
        $this->assertEqualsCanonicalizing(['cases', 'experts', 'experts:edit', 'clients', 'clients:edit', 'directories', 'directories:edit'], $user->fresh()->permissions);
    }

    public function test_settings_shows_three_directory_rows(): void
    {
        $this->actingAs($this->admin);
        $html = $this->get('/settings/access')->assertOk()->getContent();
        foreach (['value="experts:edit"', 'value="clients:delete"', 'value="directories"'] as $box) {
            $this->assertStringContainsString($box, $html);
        }
        $this->assertStringNotContainsString('value="contacts"', $html);
    }
}
