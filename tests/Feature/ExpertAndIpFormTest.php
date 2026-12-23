<?php

namespace Tests\Feature;

use App\Models\CrmRecord;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** The Medical Expert and Instructing Party add/edit forms. */
class ExpertAndIpFormTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->admin = User::factory()->create(['role' => 'admin', 'active' => true]);
        $this->actingAs($this->admin);
    }

    private function flat(string $url): string
    {
        $response = $this->get($url);
        $response->assertOk();

        return preg_replace('/\s+/', ' ', $response->getContent());
    }

    public function test_expert_form_has_the_old_system_fields(): void
    {
        $html = $this->flat('/records/contacts/create?type=Expert');
        foreach (['Professional Identity', 'Practice &amp; Contacts', 'Fee Rates &amp; Compliance', '<option value="Prof"', '<option value="">No title</option>', '<option value="Dr" >',
            '<option value="Pain Management Specialist"', 'name="secretary_mobile"', 'value="Consulting Room Pictures"', 'name="compliance_files[CV]"',
            'Create &amp; create another'] as $text) {
            $this->assertStringContainsString($text, $html);
        }
    }

    public function test_expert_saves_with_other_specialisation_and_compliance_files(): void
    {
        $this->post('/records/contacts', ['type' => 'Expert', '_expert_form' => '1', 'name' => 'Sarah Ahmed'])
            ->assertSessionHasErrors('speciality');

        $this->post('/records/contacts', [
            'type' => 'Expert', '_expert_form' => '1', 'salutation' => 'Prof', 'name' => 'Sarah Ahmed', 'gmc_number' => '7654321',
            'speciality' => 'Other', 'speciality_other' => 'Consultant Rheumatologist', 'secretary_mobile' => '07700 900000',
            'standard_rate' => '450', 'compliance_checks' => ['', 'CV', 'Indemnity Insurance'], 'active' => 'Yes',
            'compliance_files' => ['CV' => UploadedFile::fake()->create('cv.pdf', 20, 'application/pdf')],
            'after' => 'another',
        ])->assertSessionHasNoErrors()->assertRedirect('/records/contacts/create?type=Expert');

        $expert = CrmRecord::where('module', 'contacts')->firstOrFail();
        $this->assertSame('Consultant Rheumatologist', $expert->shown('speciality'));
        $this->assertSame(['CV', 'Indemnity Insurance'], $expert->data['compliance_checks']);
        $this->assertSame('CV', $expert->data['compliance_documents'][0]['check']);
        $oldPath = $expert->data['compliance_documents'][0]['path'];
        Storage::disk('local')->assertExists($oldPath);

        // Uploading a new CV replaces the old one.
        $this->put('/records/contacts/'.$expert->id, ['type' => 'Expert', '_expert_form' => '1', 'name' => 'Sarah Ahmed', 'speciality' => 'Radiologist',
            'compliance_files' => ['CV' => UploadedFile::fake()->create('cv-2026.pdf', 20, 'application/pdf')]])->assertSessionHasNoErrors();
        $expert->refresh();
        $this->assertCount(1, $expert->data['compliance_documents']);
        $this->assertSame('cv-2026.pdf', $expert->data['compliance_documents'][0]['name']);
        Storage::disk('local')->assertMissing($oldPath);

        $edit = $this->flat('/records/contacts/'.$expert->id.'/edit');
        $this->assertStringContainsString('Current file: cv-2026.pdf', $edit);
        $show = $this->flat('/records/contacts/'.$expert->id);
        $this->assertStringContainsString('CV:</strong>', $show);
        $this->assertStringNotContainsString('Sra Id', $show);
    }

    public function test_instructing_party_form_saves_sra_id(): void
    {
        $html = $this->flat('/records/contacts/create?type=Solicitor');
        $this->assertStringContainsString('Instructing Party Details', $html);
        $this->assertStringContainsString('name="sra_id"', $html);

        $this->post('/records/contacts', ['type' => 'Solicitor', 'name' => 'Harris & Co', 'sra_id' => 'SRA123456', 'active' => 'No'])
            ->assertSessionHasNoErrors();
        $ip = CrmRecord::where('module', 'contacts')->firstOrFail();
        $this->assertSame('SRA123456', $ip->data['sra_id']);
        $this->assertSame('No', $ip->data['active']);
    }
}
