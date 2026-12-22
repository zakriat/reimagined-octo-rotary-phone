<?php

namespace Tests\Feature;

use App\Models\CrmRecord;
use App\Models\User;
use App\Services\Intake\IntakeFields;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Report Type (dropdown) and "Report / expertise required" (free text) are separate fields; "Other expert service" has its own box. */
class ReportTypeExpertiseTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create(['role' => 'admin', 'active' => true]));
    }

    private function flat(string $url): string
    {
        return preg_replace('/\s+/', ' ', $this->get($url)->assertOk()->getContent());
    }

    public function test_new_instructions_form_has_both_fields_and_the_service_box(): void
    {
        $html = $this->flat('/records/cases/create');

        $this->assertMatchesRegularExpression('/<input name="expertise_required" required/', $html);
        $this->assertStringNotContainsString('<input name="report_type"', $html);
        // Report Type is a dropdown inside "More client and instruction details".
        $extra = substr($html, strpos($html, 'More client and instruction details'));
        $this->assertMatchesRegularExpression('/<select name="report_type" data-other-toggle="#instructionReportTypeOther" data-searchable>/', $extra);
        $this->assertStringContainsString('<option value="Orthopaedic Surgeon"', $extra);
        $this->assertStringContainsString('name="report_type_other"', $extra);
        // "Other expert service" shows a Please specify box.
        $this->assertStringContainsString('data-other-toggle="#instructionServiceOther" data-other-value="Other expert service"', $html);
        $this->assertMatchesRegularExpression('/id="instructionServiceOther" hidden/', $html);
        $this->assertStringContainsString('name="service_area_other"', $html);
    }

    public function test_creating_a_case_keeps_report_type_and_expertise_apart(): void
    {
        $this->post('/records/cases', [
            'client_name' => 'Robbie Flynn', 'service_area' => 'Other expert service', 'service_area_other' => 'Forensic accountant',
            'expertise_required' => 'Cupiditate quia sint', 'report_type' => 'Other', 'report_type_other' => 'Podiatrist',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $case = CrmRecord::where('module', 'cases')->latest('id')->firstOrFail();
        $this->assertSame('Cupiditate quia sint', $case->data['expertise_required']);
        $this->assertSame('Forensic accountant', $case->data['service_area_other']);
        $this->assertSame('Podiatrist', $case->shown('report_type'));

        // The case page: expertise is its own box in More Details, Report Type isn't "previously recorded".
        $html = $this->flat('/records/cases/'.$case->id.'/edit');
        $this->assertStringContainsString('name="expertise_required" maxlength="255" value="Cupiditate quia sint"', $html);
        $this->assertStringNotContainsString('Cupiditate quia sint (previously recorded)', $html);
        $this->assertMatchesRegularExpression('/<label id="serviceAreaOther" >Please Specify Service<input name="service_area_other" maxlength="255" value="Forensic accountant"/', $html);

        $this->put('/records/cases/'.$case->id, ['client_name' => 'Robbie Flynn', 'status' => 'New', 'service_area' => 'Diagnostics', 'service_area_other' => '',
            'expertise_required' => 'MRI of the knee', 'report_type' => 'Radiologist'])->assertSessionHasNoErrors();
        $case->refresh();
        $this->assertSame(['MRI of the knee', 'Radiologist', 'Diagnostics'], [$case->data['expertise_required'], $case->data['report_type'], $case->data['service_area']]);
    }

    public function test_ai_puts_free_text_in_expertise_and_only_listed_values_in_report_type(): void
    {
        $f = fn ($v) => ['value' => $v, 'confidence' => 'high', 'source' => null, 'from' => null];
        $clean = IntakeFields::clean(['report_type' => $f('Orthopaedic report'), 'expertise_required' => $f('Orthopaedic report')]);
        $this->assertArrayNotHasKey('report_type', $clean);
        $this->assertSame('Orthopaedic report', $clean['expertise_required']['value']);

        $this->assertSame('Orthopaedic Surgeon', IntakeFields::clean(['report_type' => $f('Orthopaedic Surgeon')])['report_type']['value']);
        $this->assertNotContains('Other', IntakeFields::schema()['properties']['fields']['properties']['report_type']['properties']['value']['enum']);
    }

    public function test_case_tabs_highlight_the_matching_menu_item(): void
    {
        $case = CrmRecord::create(['module' => 'cases', 'reference' => 'MLD260500', 'title' => 'Robbie Flynn', 'status' => 'New', 'created_by' => auth()->id(),
            'data' => ['reference' => 'MLD260500', 'client_name' => 'Robbie Flynn']]);
        $html = $this->flat('/records/cases/'.$case->id.'/edit');

        foreach (['overview', 'appointments', 'reports', 'financials', 'experts', 'clients', 'diagnostics', 'rehab'] as $menu) {
            $this->assertStringContainsString('data-menu="'.$menu.'"', $html);
        }
        $this->assertStringContainsString("expert: ['appointments', 'experts']", $html);
        $this->assertStringContainsString('highlightMenu(target);', $html);
    }
}
