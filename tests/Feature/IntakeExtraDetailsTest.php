<?php

namespace Tests\Feature;

use App\Models\CrmRecord;
use App\Models\User;
use App\Services\Intake\IntakeFields;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** New Instructions' "More client and instruction details": Case History, the AI notice and the "Save these details" option. */
class IntakeExtraDetailsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create(['role' => 'admin', 'active' => true]));
    }

    private function details(array $extra = []): array
    {
        return array_merge([
            'client_name' => 'Robbie Flynn', 'service_area' => 'Medical report', 'expertise_required' => 'Orthopaedic report', 'phone' => '07700 900123',
            'client_title' => 'Mr', 'date_of_birth' => '1985-02-14', 'postcode' => 'LS1 4AB', 'report_type' => 'Orthopaedic Surgeon',
            'notes' => 'Neck and lower back pain since the collision; six sessions of physiotherapy.',
        ], $extra);
    }

    public function test_section_has_case_history_the_save_option_and_a_hidden_ai_notice(): void
    {
        $html = preg_replace('/\s+/', ' ', $this->get('/records/cases/create')->assertOk()->getContent());
        $section = substr($html, strpos($html, 'More client and instruction details'));

        $this->assertStringContainsString('Case history <textarea name="notes"', $section);
        $this->assertStringContainsString('<input type="checkbox" name="save_extra_details" value="1" data-ai-extra-save checked>', $section);
        $this->assertStringContainsString('Save these details with the case', $section);
        $this->assertStringContainsString('<p class="ai-extra-notice" data-ai-extra-notice hidden>', $section);
        $this->assertStringContainsString('The details below were identified by AI. Please verify each entry against the source document before saving.', $section);
    }

    public function test_ticked_saves_the_section_including_case_history(): void
    {
        $this->post('/records/cases', $this->details(['save_extra_details' => '1']))->assertRedirect()->assertSessionHasNoErrors();

        $data = CrmRecord::where('module', 'cases')->latest('id')->firstOrFail()->data;
        $this->assertSame('Neck and lower back pain since the collision; six sessions of physiotherapy.', $data['notes']);
        $this->assertSame(['Mr', '1985-02-14', 'LS1 4AB', 'Orthopaedic Surgeon'], [$data['client_title'], $data['date_of_birth'], $data['postcode'], $data['report_type']]);
    }

    public function test_unticked_leaves_the_whole_section_out(): void
    {
        $this->post('/records/cases', $this->details(['save_extra_details' => '0']))->assertRedirect()->assertSessionHasNoErrors();

        $data = CrmRecord::where('module', 'cases')->latest('id')->firstOrFail()->data;
        foreach (IntakeFields::EXTRA as $key) {
            $this->assertEmpty($data[$key] ?? null, $key.' should not be saved');
        }
        // Fields outside the section are still saved.
        $this->assertSame(['Robbie Flynn', '07700 900123', 'Orthopaedic report'], [$data['client_name'], $data['phone'], $data['expertise_required']]);
    }

    public function test_unticked_stays_unticked_after_a_form_error(): void
    {
        $this->from('/records/cases/create')->post('/records/cases', $this->details(['save_extra_details' => '0', 'client_name' => '']))
            ->assertRedirect('/records/cases/create');
        $html = preg_replace('/\s+/', ' ', $this->get('/records/cases/create')->getContent());
        $this->assertStringContainsString('data-ai-extra-save >', $html);
        $this->assertStringContainsString('data-ai-extra-fields data-skipped', $html);
    }

    public function test_ai_is_asked_for_case_history(): void
    {
        $this->assertArrayHasKey('notes', IntakeFields::all());
        $f = ['value' => "Whiplash injury.\nPhysiotherapy x6.", 'confidence' => 'medium', 'source' => null, 'from' => null];
        $this->assertSame("Whiplash injury.\nPhysiotherapy x6.", IntakeFields::clean(['notes' => $f])['notes']['value']);
    }
}
