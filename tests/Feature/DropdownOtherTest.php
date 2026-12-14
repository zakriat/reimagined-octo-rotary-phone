<?php

namespace Tests\Feature;

use App\Models\CrmRecord;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Dropdown lists and their "Other → Please specify" boxes on the case, diagnostic and rehab forms. */
class DropdownOtherTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['role' => 'admin', 'active' => true]);
        $this->actingAs($this->admin);
    }

    private function makeCase(array $data = []): CrmRecord
    {
        return CrmRecord::create(['module' => 'cases', 'reference' => 'MLD260400', 'title' => 'Robbie Flynn', 'status' => 'Active', 'created_by' => $this->admin->id,
            'data' => array_merge(['reference' => 'MLD260400', 'client_name' => 'Robbie Flynn'], $data)]);
    }

    private function flat(string $url): string
    {
        $response = $this->get($url);
        $response->assertOk();

        return preg_replace('/\s+/', ' ', $response->getContent());
    }

    public function test_lists_have_the_new_options(): void
    {
        $this->assertSame(['Cllr', 'Dr', 'Lady', 'Lord', 'Mr', 'Mrs', 'Ms', 'Miss', 'Master', 'Sir'], config('crm_lists.titles'));
        $this->assertCount(14, config('crm_lists.accident_types'));
        $this->assertCount(44, config('crm_lists.report_types'));
        $this->assertContains('Pain Assessment Scales / Quantitative Sensory Testing (QST)', config('crm.diagnostics.options'));
        foreach (['crm_lists.accident_types', 'crm_lists.report_types', 'crm.diagnostics.options', 'crm.rehab.options'] as $list) {
            $this->assertSame('Other', collect(config($list))->last(), $list.' ends with Other');
        }

        $case = $this->makeCase();
        $html = $this->flat('/records/cases/'.$case->id.'/edit');
        foreach (['<option value="Cllr"', '<option value="Sir"', '<option value="Vascular Surgeon"', '<option value="Gait Analysis"',
            'name="diag_list_other"', 'name="rehab_treatment_other"'] as $expected) {
            $this->assertStringContainsString($expected, $html);
        }
    }

    public function test_case_saves_other_values_and_keeps_old_values(): void
    {
        $case = $this->makeCase(['report_type' => 'Orthopaedic', 'diag_list' => 'MRI Knee']);

        // Values saved before the lists changed stay selected.
        $html = $this->flat('/records/cases/'.$case->id.'/edit');
        $this->assertStringContainsString('<option value="Orthopaedic" selected>Orthopaedic (previously recorded)', $html);
        $this->assertStringContainsString('<option value="MRI Knee" selected>MRI Knee (previously recorded)', $html);

        $this->put('/records/cases/'.$case->id, [
            'reference' => 'MLD260400', 'client_name' => 'Robbie Flynn', 'status' => 'Active', 'client_title' => 'Cllr',
            'accident_type' => 'Other', 'accident_type_other' => 'Horse riding fall',
            'report_type' => 'Other', 'report_type_other' => 'Podiatrist',
            'diag_list' => 'Other', 'diag_list_other' => 'Allergy panel',
            'rehab_treatment_type' => 'Other', 'rehab_treatment_other' => 'Equine therapy',
        ])->assertSessionHasNoErrors();

        $data = $case->fresh()->data;
        $this->assertSame('Cllr', $data['client_title']);
        $this->assertSame('Horse riding fall', $data['accident_type_other']);
        $this->assertSame('Podiatrist', $data['report_type_other']);
        $this->assertSame('Allergy panel', $data['diag_list_other']);
        $this->assertSame('Equine therapy', $data['rehab_treatment_other']);

        $this->put('/records/cases/'.$case->id, ['reference' => 'MLD260400', 'client_name' => 'Robbie Flynn', 'status' => 'Active', 'client_title' => 'Duke'])
            ->assertSessionHasErrors('client_title');
    }

    public function test_diagnostic_and_rehab_forms_save_other_values(): void
    {
        $case = $this->makeCase();

        $this->post('/records/diagnostics', ['case_id' => $case->id, 'client_name' => 'Robbie Flynn',
            'diagnostic_type' => 'Other', 'diagnostic_type_other' => 'Allergy panel', 'report_type' => 'Other', 'report_type_other' => 'Podiatrist'])
            ->assertSessionHasNoErrors();
        $dx = CrmRecord::where('module', 'diagnostics')->firstOrFail();
        $this->assertSame('Allergy panel', $dx->data['diagnostic_type_other']);
        $this->assertSame('Podiatrist', $dx->data['report_type_other']);

        $this->post('/records/rehab', ['case_id' => $case->id, 'client_name' => 'Robbie Flynn',
            'rehab_treatment' => 'Other', 'rehab_treatment_other' => 'Equine therapy', 'report_type' => 'Neurologist'])
            ->assertSessionHasNoErrors();
        $rx = CrmRecord::where('module', 'rehab')->firstOrFail();
        $this->assertSame('Equine therapy', $rx->data['rehab_treatment_other']);
        $this->assertSame('Neurologist', $rx->data['report_type']);

        $html = $this->flat('/records/diagnostics/'.$dx->id.'/edit');
        $this->assertStringContainsString('name="diagnostic_type_other" type="text" maxlength="255" value="Allergy panel"', $html);
        $this->assertStringContainsString('<option value="Other" selected>Other</option>', $html);
    }

    public function test_pages_show_the_typed_value_instead_of_other(): void
    {
        $case = $this->makeCase(['report_type' => 'Other', 'report_type_other' => 'Podiatrist Report',
            'accident_type' => 'Other', 'accident_type_other' => 'Horse riding fall']);

        $this->assertSame('Podiatrist Report', $case->shown('report_type'));
        $this->assertSame('Neurologist', (new CrmRecord(['data' => ['report_type' => 'Neurologist']]))->shown('report_type'));

        $show = $this->flat('/records/cases/'.$case->id);
        $this->assertStringContainsString('Podiatrist Report', $show);
        $this->assertStringNotContainsString('>Other</strong>', $show);

        $this->assertStringContainsString('Podiatrist Report', $this->flat('/records/cases'));
    }
}
