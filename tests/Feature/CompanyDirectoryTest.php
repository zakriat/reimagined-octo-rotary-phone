<?php

namespace Tests\Feature;

use App\Models\CrmRecord;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Diagnostic Companies and Rehab Companies in the contacts directory. */
class CompanyDirectoryTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['role' => 'admin', 'active' => true]);
        $this->actingAs($this->admin);
    }

    private function flat(string $url): string
    {
        $response = $this->get($url);
        $response->assertOk();

        return preg_replace('/\s+/', ' ', $response->getContent());
    }

    private function basics(string $type, string $name): array
    {
        return ['type' => $type, 'name' => $name, 'contact_person' => 'Jane Holt', 'email' => 'jane@example.test',
            'phone' => '0161 000 0000', 'address' => '1 Test Street, Manchester', 'postcode' => 'M1 1AA', 'active' => 'Yes'];
    }

    public function test_create_pages_show_the_right_tabs(): void
    {
        $dx = $this->flat('/records/contacts/create?type=Diagnostic+Company');
        $this->assertStringContainsString('Diagnostic Company Details', $dx);
        $this->assertStringContainsString('Services &amp; Specializations', $dx);
        $this->assertStringNotContainsString('Treatment Types', $dx);

        $rx = $this->flat('/records/contacts/create?type=Rehab+Company');
        foreach (['Rehab Company Details', 'Financial Details', 'Document Types', 'Treatment Types', 'Net 60 days', 'value="GP Notes"', 'value="Home Modifications"'] as $text) {
            $this->assertStringContainsString($text, $rx);
        }

        // Experts keep the plain form without the company fields.
        $expert = $this->flat('/records/contacts/create?type=Expert');
        $this->assertStringNotContainsString('name="treatment_types', $expert);
        $this->assertStringContainsString('<input type="hidden" name="type" value="Expert">', $expert);
    }

    public function test_basic_fields_are_required_for_companies(): void
    {
        $this->post('/records/contacts', ['type' => 'Diagnostic Company', 'name' => 'Scan Co'])
            ->assertSessionHasErrors(['contact_person', 'email', 'phone', 'address', 'postcode']);
        $this->assertSame(0, CrmRecord::where('module', 'contacts')->count());
    }

    public function test_rehab_company_saves_every_tab(): void
    {
        $this->post('/records/contacts', $this->basics('Rehab Company', 'Move Well Rehab') + [
            'billing_address' => 'Accounts, PO Box 1', 'payment_terms' => 'Other', 'payment_terms_other' => 'Net 45 days',
            'payment_method' => 'Bank Transfer (BACS)', 'invoice_contact' => 'Accounts Team',
            'document_types' => ['', 'GP Notes', 'Police Reports'], 'document_preferences' => 'PDF only',
            'communication_preferences' => 'Email first', 'treatment_types' => ['', 'Physiotherapy', 'Osteopathy'],
            'specializations' => 'Spinal injuries', 'service_areas' => 'North West',
        ])->assertSessionHasNoErrors();

        $company = CrmRecord::where('module', 'contacts')->firstOrFail();
        $this->assertSame('Move Well Rehab', $company->title);
        $this->assertSame(['GP Notes', 'Police Reports'], $company->data['document_types']);
        $this->assertSame(['Physiotherapy', 'Osteopathy'], $company->data['treatment_types']);
        $this->assertSame('Net 45 days', $company->shown('payment_terms'));

        $show = $this->flat('/records/contacts/'.$company->id);
        $this->assertStringContainsString('GP Notes, Police Reports', $show);
        $this->assertStringContainsString('Net 45 days', $show);
        $this->assertStringNotContainsString('Gmc Number', $show);

        // Unticking everything and switching off saves as empty / inactive.
        $this->put('/records/contacts/'.$company->id, array_merge($this->basics('Rehab Company', 'Move Well Rehab'), ['active' => 'No', 'treatment_types' => '']))
            ->assertSessionHasNoErrors();
        $company->refresh();
        $this->assertSame([], $company->data['treatment_types']);
        $this->assertSame('No', $company->data['active']);
        $this->assertSame(['GP Notes', 'Police Reports'], $company->data['document_types'], 'fields not posted are kept');

        $this->post('/records/contacts', $this->basics('Rehab Company', 'Bad') + ['treatment_types' => ['Not a treatment']])
            ->assertSessionHasErrors('treatment_types.0');
    }

    public function test_companies_are_listed_and_offered_on_the_case(): void
    {
        $this->post('/records/contacts', $this->basics('Diagnostic Company', 'Scan Co'))->assertSessionHasNoErrors();
        $this->post('/records/contacts', $this->basics('Rehab Company', 'Move Well Rehab'))->assertSessionHasNoErrors();

        $list = $this->flat('/records/contacts?type=Diagnostic+Company');
        $this->assertStringContainsString('Scan Co', $list);
        $this->assertStringNotContainsString('Move Well Rehab', $list);
        $this->assertStringContainsString('href="/records/contacts/create?type=Diagnostic+Company"', $list);

        $case = CrmRecord::create(['module' => 'cases', 'reference' => 'MLD260500', 'title' => 'Test Client', 'status' => 'New',
            'created_by' => $this->admin->id, 'data' => ['reference' => 'MLD260500', 'client_name' => 'Test Client']]);
        $edit = $this->flat('/records/cases/'.$case->id.'/edit');
        $this->assertMatchesRegularExpression('/id="diag_company".*?<option value="Scan Co"/', $edit);
        $this->assertMatchesRegularExpression('/id="rehab_company".*?<option value="Move Well Rehab"/', $edit);
        $this->assertDoesNotMatchRegularExpression('/id="diag_company"[^§]*?<option value="Move Well Rehab"[^§]*?id="diag_party_name"/', $edit);
    }

    public function test_imported_clinic_companies_get_their_proper_type(): void
    {
        $make = fn ($name, $speciality) => CrmRecord::create(['module' => 'contacts', 'title' => $name, 'status' => 'Active', 'created_by' => $this->admin->id,
            'data' => ['name' => $name, 'type' => 'Clinic', 'speciality' => $speciality]]);
        $scan = $make('Scan.com', 'Diagnostics');
        $physio = $make('Simply Therapy', 'Rehabilitation');
        $other = $make('Old Clinic', 'Physio');

        $migration = require database_path('migrations/2026_12_12_000001_type_imported_diagnostic_and_rehab_companies.php');
        $migration->up();

        $this->assertSame('Diagnostic Company', $scan->fresh()->data['type']);
        $this->assertSame('Rehab Company', $physio->fresh()->data['type']);
        $this->assertSame('Clinic', $other->fresh()->data['type']);

        // A case that already picked an old entry keeps it, marked as previously recorded.
        $case = CrmRecord::create(['module' => 'cases', 'reference' => 'MLD260501', 'title' => 'Client', 'status' => 'New', 'created_by' => $this->admin->id,
            'data' => ['reference' => 'MLD260501', 'client_name' => 'Client', 'rehab_company' => 'Old Clinic']]);
        $html = $this->flat('/records/cases/'.$case->id.'/edit');
        $this->assertStringContainsString('<option value="Old Clinic" selected>Old Clinic (previously recorded)</option>', $html);
        $this->assertMatchesRegularExpression('/id="rehab_company" data-searchable/', $html);
    }
}

