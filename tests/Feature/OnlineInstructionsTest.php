<?php

namespace Tests\Feature;

use App\Models\CrmRecord;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class OnlineInstructionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_route_requires_an_active_approved_instructing_party_and_feature_flag(): void
    {
        $this->get('/online-instructions')->assertRedirect('/login');
        $handler = $this->handler();
        $this->actingAs($handler)->get('/online-instructions')->assertNotFound();

        config(['online_intake.enabled' => true, 'online_intake.sample_only' => false]);
        $this->get('/online-instructions')->assertOk()->assertSee('Online Instructions Portal');
        $client = User::factory()->create(['role' => 'client', 'active' => true]);
        $this->actingAs($client)->postJson('/online-instructions', $this->details())->assertForbidden();
    }

    public function test_only_supported_report_types_are_preselected(): void
    {
        config(['online_intake.enabled' => true, 'online_intake.sample_only' => false]);
        $this->actingAs($this->handler());

        $reportTypes = [
            'condition-and-prognosis' => 'Condition & Prognosis Report',
            'causation-and-apportionment' => 'Causation & Apportionment Report',
            'breach-of-duty-and-causation' => 'Breach of Duty & Causation Report',
            'records-only-desktop' => 'Records-Only Desktop Report',
        ];

        foreach ($reportTypes as $key => $label) {
            $this->get('/online-instructions?report_type='.$key)
                ->assertOk()
                ->assertViewHas('selectedReportType', $label)
                ->assertSee('value="'.e($label).'" selected', false);
        }

        foreach (['/online-instructions', '/online-instructions?report_type=unknown', '/online-instructions?report_type[]=records-only-desktop'] as $url) {
            $this->get($url)
                ->assertOk()
                ->assertSee('value="" selected>Select a report type or specialism', false);
        }
    }

    public function test_repeated_submission_creates_one_new_instruction_from_the_signed_in_firm(): void
    {
        config(['online_intake.enabled' => true, 'online_intake.sample_only' => false]);
        $handler = $this->handler();
        $this->actingAs($handler);
        $details = $this->details() + ['instructing_party_name' => 'Ignored free text'];

        $reference = $this->postJson('/online-instructions', $details)->assertCreated()->json('reference');
        $this->postJson('/online-instructions', $details)->assertOk()->assertJson(['reference' => $reference]);

        $case = CrmRecord::where('module', 'cases')->sole();
        $this->assertSame('New', $case->status);
        $this->assertSame('Example Solicitors', $case->data['instructing_party']);
        $this->assertSame($handler->id, $case->created_by);
    }

    public function test_unavailable_scanner_stops_document_submission_before_saving_a_case(): void
    {
        Storage::fake('local');
        config(['online_intake.enabled' => true, 'online_intake.sample_only' => false, 'online_intake.scanner' => '/missing-clamscan']);
        $file = UploadedFile::fake()->createWithContent('sample.pdf', "%PDF-1.4\n% Fictional sample\n%%EOF\n");
        $this->actingAs($this->handler())->post('/online-instructions', $this->details() + [
            'instruction_file' => [$file],
            'document_category' => ['Letter of Instruction'],
        ], ['Accept' => 'application/json'])->assertServiceUnavailable();

        $this->assertDatabaseMissing('crm_records', ['module' => 'cases']);
        $this->assertDatabaseCount('documents', 0);
        $this->assertSame([], Storage::disk('local')->allFiles('case-documents'));
    }

    private function handler(): User
    {
        $creator = User::factory()->create();
        $firm = CrmRecord::create([
            'module' => 'contacts', 'title' => 'Example Solicitors', 'created_by' => $creator->id,
            'data' => ['name' => 'Example Solicitors', 'type' => 'Solicitor'],
        ]);
        return User::factory()->create([
            'role' => 'client', 'portal_type' => 'ip_handler', 'active' => true, 'contact_id' => $firm->id,
        ]);
    }

    private function details(): array
    {
        return [
            'submission_id' => (string) Str::uuid(), 'ip_reference_number' => 'EXAMPLE-001',
            'client_name' => 'Sam Example', 'client_dob' => '1980-06-15', 'client_postcode' => 'M8 8RE',
            'claim_type' => 'Road Traffic Accident (RTA)', 'report_type' => 'Orthopaedic report',
            'electronic_signature' => 'Alex Example', 'agree_terms' => 'on', 'agree_data_protection' => 'on',
        ];
    }
}
