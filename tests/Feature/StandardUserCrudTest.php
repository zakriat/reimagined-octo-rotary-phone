<?php

namespace Tests\Feature;

use App\Models\CrmRecord;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * A Standard User with the default permissions (View + Edit, no Delete) can create, list, search, open
 * and edit every record type, but not delete it. Ticking Delete lets them archive and restore.
 */
class StandardUserCrudTest extends TestCase
{
    use RefreshDatabase;

    private User $staff;

    private CrmRecord $case;

    protected function setUp(): void
    {
        parent::setUp();
        $admin = User::factory()->create(['role' => 'admin', 'active' => true]);
        $this->case = CrmRecord::create(['module' => 'cases', 'reference' => 'MLD250278', 'title' => 'Alan Turner', 'status' => 'New', 'created_by' => $admin->id, 'data' => ['client_name' => 'Alan Turner']]);
        $this->staff = User::factory()->create(['role' => 'staff', 'active' => true, 'permissions' => config('crm_access.new_user_defaults')]);
        $this->actingAs($this->staff);
    }

    /** @return array<string, array{string, string, array<string, string>, array<string, string>}> module, list url, create fields, edit fields */
    public static function kinds(): array
    {
        $company = ['contact_person' => 'Jo Bloggs', 'email' => 'info@example.test', 'phone' => '0113 000 0000', 'address' => '1 Park Row', 'postcode' => 'LS1 1AA'];

        return [
            'medical case' => ['cases', '/records/cases', ['reference' => 'MLD250279', 'client_name' => 'Brenda Cole', 'status' => 'New', 'instructing_party' => 'Harris & Co'], ['client_name' => 'Brenda A Cole', 'status' => 'Awaiting report']],
            'medical expert (ME)' => ['contacts', '/records/contacts?type=Expert', ['type' => 'Expert', 'name' => 'Dr Brenda Shah', 'email' => 'shah@example.test', 'gmc_number' => '2815455'], ['name' => 'Dr Brenda Shah FRCS']],
            'instructing party (IP)' => ['contacts', '/records/contacts?type=Solicitor', ['type' => 'Solicitor', 'name' => 'Brenda Law LLP', 'email' => 'ap@brendalaw.test'], ['name' => 'Brenda Law Solicitors']],
            'rehab company' => ['contacts', '/records/contacts?type=Rehab+Company', ['type' => 'Rehab Company', 'name' => 'Brenda Physio'] + $company, ['name' => 'Brenda Physio Ltd']],
            'diagnostic company' => ['contacts', '/records/contacts?type=Diagnostic+Company', ['type' => 'Diagnostic Company', 'name' => 'Brenda Scans'] + $company, ['name' => 'Brenda Scans Ltd']],
            'rehab' => ['rehab', '/records/rehab', ['client_name' => 'Brenda Cole', 'rehab_treatment' => 'Physiotherapy / Physical Therapy', 'status' => 'Active'], ['client_name' => 'Brenda A Cole', 'status' => 'Completed']],
            'diagnostics' => ['diagnostics', '/records/diagnostics', ['client_name' => 'Brenda Cole', 'diagnostic_type' => 'CT Scan (Computed Tomography)', 'status' => 'Booked'], ['client_name' => 'Brenda A Cole', 'status' => 'Completed']],
        ];
    }

    #[DataProvider('kinds')]
    public function test_standard_user_creates_views_edits_but_cannot_delete_by_default(string $module, string $listUrl, array $create, array $edit): void
    {
        if (in_array($module, ['rehab', 'diagnostics'], true)) {
            $create['case_id'] = $this->case->id;
        }
        $createUrl = '/records/'.$module.'/create'.(isset($create['type']) ? '?type='.urlencode($create['type']) : '');

        // Create
        $this->get($createUrl)->assertOk()->assertDontSee('View only');
        $this->post('/records/'.$module, $create)->assertRedirect()->assertSessionHasNoErrors();
        $record = CrmRecord::where('module', $module)->latest('id')->firstOrFail();
        $name = $create['name'] ?? $create['client_name'];
        $this->assertSame($name, $record->title);

        // Read: list, search, view and edit pages
        $this->get($listUrl)->assertOk()->assertSee($record->title);
        $this->get($listUrl.(str_contains($listUrl, '?') ? '&' : '?').'q=Brenda')->assertOk()->assertSee($record->title);
        $this->get('/records/'.$module.'/'.$record->id)->assertOk()->assertSee($record->title);
        $this->get('/records/'.$module.'/'.$record->id.'/edit')->assertOk()->assertSee($record->title)->assertDontSee('View only');

        // Update
        $this->put('/records/'.$module.'/'.$record->id, array_merge($create, ['reference' => $record->reference], $edit))->assertRedirect()->assertSessionHasNoErrors();
        $record->refresh();
        $this->assertSame($edit['name'] ?? $edit['client_name'], $record->title);
        if (isset($edit['status'])) {
            $this->assertSame($edit['status'], $record->status);
        }

        // Delete (archive) is off by default
        $this->post('/records/'.$module.'/'.$record->id.'/archive')->assertForbidden();
        $this->assertNull(CrmRecord::withArchived()->find($record->id)->archived_at);

        // With Delete ticked: archive hides it, restore brings it back
        $section = $module === 'contacts' ? User::contactSection($create['type']) : $module;
        $this->staff->update(['permissions' => array_merge($this->staff->permissions, [$section.':delete'])]);
        $this->actingAs($this->staff->fresh());
        $this->post('/records/'.$module.'/'.$record->id.'/archive')->assertRedirect();
        $this->assertNotNull(CrmRecord::withArchived()->find($record->id)->archived_at);
        $this->get($listUrl); // shows the one-off "… archived" message, which names the record
        $this->get($listUrl)->assertDontSee($record->title);
        $this->post('/records/'.$module.'/'.$record->id.'/restore')->assertRedirect();
        $this->assertNull(CrmRecord::withArchived()->find($record->id)->archived_at);
        $this->get($listUrl)->assertSee($record->title);
    }

    public function test_saving_an_imported_record_keeps_what_its_form_does_not_show(): void
    {
        $this->actingAs(User::where('role', 'admin')->first());
        $make = fn (array $attrs) => CrmRecord::create($attrs + ['created_by' => $this->staff->id]);
        $expert = $make(['module' => 'contacts', 'title' => 'Mr Qamar Lodhi', 'status' => 'Active', 'data' => ['name' => 'Mr Qamar Lodhi', 'type' => 'Expert']]);
        $long = str_repeat('FRCS ', 90);
        $this->put('/records/contacts/'.$expert->id, ['name' => 'Mr Qamar Lodhi', 'type' => 'Expert', 'qualifications' => $long])->assertSessionHasNoErrors();
        $this->assertSame('Active', $expert->fresh()->status);

        // Rehab: the expert is matched without the title, so saving doesn't clear it.
        $rehab = $make(['module' => 'rehab', 'reference' => 'RX250001', 'title' => 'Al', 'status' => 'New', 'data' => ['client_name' => 'Al', 'expert' => 'Qamar Lodhi']]);
        $this->assertMatchesRegularExpression('/<option value="Mr Qamar Lodhi"\s+selected/', $this->get('/records/rehab/'.$rehab->id.'/edit')->getContent());

        // Appointments imported onto a rehab record, with and without a date.
        $undated = $make(['module' => 'appointments', 'case_id' => $rehab->id, 'title' => 'Al', 'status' => 'Scheduled', 'data' => ['expert' => 'Qamar Lodhi']]);
        $this->get('/records/appointments/'.$undated->id.'/edit')->assertRedirect('/records/rehab/'.$rehab->id);
        $this->put('/records/appointments/'.$undated->id, ['case_id' => $rehab->id, 'status' => 'Cancelled'])->assertSessionHasNoErrors();
        $this->assertSame('Cancelled', $undated->fresh()->status);
        $dated = $make(['module' => 'appointments', 'case_id' => $this->case->id, 'title' => 'Al', 'status' => 'Scheduled', 'due_date' => '2026-02-01', 'data' => ['starts_at' => '2026-02-01T10:00']]);
        $this->put('/records/appointments/'.$dated->id, ['case_id' => $this->case->id, 'status' => 'Scheduled', 'starts_at' => '2026-02-05T10:00'])->assertSessionHasNoErrors();
        $this->assertSame('2026-02-05', $dated->fresh()->due_date->toDateString());
        $this->put('/records/appointments/'.$dated->id, ['case_id' => $this->case->id, 'status' => 'Scheduled', 'starts_at' => ''])->assertSessionHasErrors('starts_at');

        $invoice = $make(['module' => 'invoices', 'case_id' => $this->case->id, 'reference' => 'INV-1', 'title' => 'INV-1', 'status' => 'Draft', 'data' => ['account_code' => '220']]);
        $this->assertMatchesRegularExpression('/<option value="220"\s+selected/', $this->get('/records/invoices/'.$invoice->id.'/edit')->getContent());
    }

    public function test_the_separate_appointment_pages_open_the_case_instead(): void
    {
        $appt = CrmRecord::create(['module' => 'appointments', 'case_id' => $this->case->id, 'title' => 'Al', 'status' => 'Scheduled', 'created_by' => $this->staff->id, 'data' => ['starts_at' => '2026-02-01T10:00']]);
        $tab = '/records/cases/'.$this->case->id.'/edit?tab=expert';
        $this->get('/records/appointments/'.$appt->id)->assertRedirect($tab);
        $this->get('/records/appointments/'.$appt->id.'/edit')->assertRedirect($tab);
        $this->get($tab)->assertOk();
        $this->get('/records/appointments')->assertRedirect('/records/cases');
        $this->get('/records/appointments/create')->assertRedirect('/records/cases');
        $this->get('/records/appointments/999999')->assertNotFound();

        // An archived case has no edit page, so its own page opens.
        $this->case->forceFill(['archived_at' => now()])->save();
        $this->get('/records/appointments/'.$appt->id)->assertRedirect('/records/cases/'.$this->case->id);
        $this->get('/records/cases/'.$this->case->id)->assertOk();

        $this->actingAs(User::factory()->create(['role' => 'staff', 'active' => true, 'permissions' => ['reports']]));
        $this->get('/records/appointments/'.$appt->id)->assertForbidden();
    }

    public function test_new_case_page_suggests_the_next_mld_reference(): void
    {
        $archived = CrmRecord::create(['module' => 'cases', 'reference' => 'MLD250280', 'title' => 'Archived', 'created_by' => $this->staff->id, 'data' => []]);
        $archived->forceFill(['archived_at' => now()])->save();
        $this->get('/records/cases/create')->assertOk()->assertSee('Next reference: MLD250281');

        // Saving gives the case that number.
        $this->post('/records/cases', ['client_name' => 'Brenda Cole', 'instructing_party' => 'Harris & Co'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('MLD250281', CrmRecord::where('title', 'Brenda Cole')->value('reference'));
        $this->get('/records/cases/create')->assertSee('Next reference: MLD250282');
    }
}
