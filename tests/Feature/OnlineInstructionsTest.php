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
        $this->assertMatchesRegularExpression('/^MLD\d+$/', $reference);
    }

    public function test_details_reach_the_case_and_staff_see_an_alert_until_it_is_reviewed(): void
    {
        config(['online_intake.enabled' => true, 'online_intake.sample_only' => false]);
        $handler = $this->handler();
        foreach (['MLD250278', 'MLD250279'] as $reference) {
            CrmRecord::create(['module' => 'cases', 'reference' => $reference, 'title' => 'Staff Case', 'status' => 'New', 'created_by' => $handler->id, 'data' => []]);
        }
        $this->actingAs($handler)->postJson('/online-instructions', ['solicitor_phone' => '0161 888 9999'] + $this->details())
            ->assertCreated()->assertJson(['reference' => 'MLD250280']);
        $case = CrmRecord::where('reference', 'MLD250280')->sole();
        $this->assertSame('0161 888 9999', $case->data['file_handler_phone']);
        $this->assertSame('RTA (Road Traffic Accident)', $case->data['accident_type']);
        $this->assertNull($case->data['accident_type_other']);
        // Not in the CRM list: kept as "Other" with the firm's own words.
        $this->assertSame(['Other', 'Orthopaedic report'], [$case->data['report_type'], $case->data['report_type_other']]);

        $this->actingAs(User::factory()->create(['role' => 'admin', 'active' => true]));
        $this->get('/records/cases/'.$case->id.'/edit')->assertOk()->assertSee('0161 888 9999')->assertSee('1 case sent through the online form');
        $this->get('/records/cases?status=New&online=1')->assertOk()->assertSee('MLD250280')->assertDontSee('MLD250279');
        $case->update(['status' => 'Active']);
        $this->get('/')->assertOk()->assertDontSee('sent through the online form');
    }

    public function test_every_mapped_choice_exists_on_the_form_and_in_the_crm_list(): void
    {
        $controller = new \ReflectionClass(\App\Http\Controllers\OnlineInstructionsController::class);
        $form = file_get_contents(resource_path('views/online-instructions.php'));
        foreach (['ACCIDENT_TYPES' => 'accident_types', 'EXPERT_TYPES' => 'report_types'] as $map => $list) {
            foreach ($controller->getConstant($map) as $choice => $crmType) {
                $this->assertStringContainsString('<option value="'.e($choice).'">', $form);
                $this->assertContains($crmType, config('crm_lists.'.$list));
            }
        }
    }

    public function test_a_document_the_scanner_cannot_open_is_refused(): void
    {
        Storage::fake('local');
        $folder = sys_get_temp_dir().'/'.Str::uuid();
        mkdir($folder);
        touch($folder.'/daily.cvd');
        // Like clamscan: an encrypted PDF is only reported when --alert-encrypted is on.
        file_put_contents($folder.'/clamscan', "#!/bin/sh\ncase \"\$*\" in *--alert-encrypted=yes*--alert-exceeds-max=yes*) echo 'x.pdf: Heuristics.Encrypted.PDF FOUND'; exit 1;; esac\nexit 0\n");
        chmod($folder.'/clamscan', 0700);
        config(['online_intake.enabled' => true, 'online_intake.sample_only' => false,
            'online_intake.scanner' => $folder.'/clamscan', 'online_intake.signatures' => $folder]);

        $this->actingAs($this->handler())->post('/online-instructions', $this->details() + $this->attachment(), ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonPath('errors.instruction_file.0', 'A document is password-protected, so it could not be checked. Remove the password and upload it again.');
        $this->assertDatabaseMissing('crm_records', ['module' => 'cases']);
        \Illuminate\Support\Facades\File::deleteDirectory($folder);
    }

    public function test_unavailable_scanner_stops_document_submission_before_saving_a_case(): void
    {
        Storage::fake('local');
        config(['online_intake.enabled' => true, 'online_intake.sample_only' => false, 'online_intake.scanner' => '/missing-clamscan']);
        $this->actingAs($this->handler())->post('/online-instructions', $this->details() + $this->attachment(), ['Accept' => 'application/json'])->assertServiceUnavailable();

        $this->assertDatabaseMissing('crm_records', ['module' => 'cases']);
        $this->assertDatabaseCount('documents', 0);
        $this->assertSame([], Storage::disk('local')->allFiles('case-documents'));
    }

    private function attachment(): array
    {
        // Over 1 KB, the form's smallest accepted file.
        $pdf = "%PDF-1.4\n%".str_repeat('X', 1200)."\n%%EOF\n";

        return [
            'instruction_file' => [UploadedFile::fake()->createWithContent('sample.pdf', $pdf)],
            'document_category' => ['Letter of Instruction'],
        ];
    }

    public function test_website_login_is_scoped_to_intake_and_puts_a_case_in_the_staff_queue(): void
    {
        $origin = 'https://website.example.test';
        config(['online_intake.enabled' => true, 'online_intake.sample_only' => false, 'online_intake.website_origin' => $origin]);
        $handler = $this->handler();
        $credentials = ['email' => $handler->email, 'password' => 'password'];
        $headers = ['Origin' => $origin];

        $this->postJson('/api/website-instructions/sign-in', $credentials, ['Origin' => 'https://other.example.test'])
            ->assertNotFound();
        $this->postJson('/api/website-instructions', $this->details(), $headers)->assertUnauthorized();
        $token = $this->postJson('/api/website-instructions/sign-in', $credentials, $headers)
            ->assertOk()->assertJsonPath('firm', 'Example Solicitors')->json('token');
        $details = $this->details();
        $response = $this->postJson('/api/website-instructions', $details, $headers + ['Authorization' => 'Bearer '.$token])
            ->assertCreated();
        $reference = $response->json('reference');
        $this->postJson('/api/website-instructions', $details, $headers + ['Authorization' => 'Bearer '.$token])
            ->assertOk()->assertJsonPath('reference', $reference);
        $this->assertDatabaseCount('crm_records', 2);
        $case = CrmRecord::where('reference', $reference)->firstOrFail();
        $this->assertSame('New', $case->status);
        $this->assertSame($handler->id, $case->created_by);

        CrmRecord::create(['module' => 'cases', 'reference' => 'MLD250001', 'title' => 'Staff Case', 'status' => 'New', 'created_by' => $handler->id, 'data' => []]);
        $this->actingAs(User::factory()->create(['role' => 'admin', 'active' => true]))
            ->get('/unallocated-cases')->assertOk()->assertSee('UNALLOCATED CASES')
            ->assertViewHas('records', fn ($records) => $records->pluck('reference')->all() === [$reference]);
        $this->get('/records/cases')->assertOk()->assertViewHas('records', fn ($records) => $records->total() === 2);
        $case->update(['status' => 'Active']);
        $this->get('/unallocated-cases')->assertOk()->assertViewHas('records', fn ($records) => $records->total() === 0);
        $handler->update(['active' => false]);
        $this->postJson('/api/website-instructions', $this->details(), $headers + ['Authorization' => 'Bearer '.$token])
            ->assertUnauthorized();
    }

    public function test_website_sign_in_ends_when_the_password_firm_or_access_changes(): void
    {
        $origin = 'https://website.example.test';
        config(['online_intake.enabled' => true, 'online_intake.sample_only' => false, 'online_intake.website_origin' => $origin]);
        $handler = $this->handler();
        $otherFirm = CrmRecord::create(['module' => 'contacts', 'reference' => 'CON-OTHER', 'title' => 'Other Solicitors', 'status' => 'Active',
            'created_by' => $handler->id, 'data' => ['type' => 'Solicitor', 'name' => 'Other Solicitors']]);
        $changes = [
            'password' => fn () => $handler->update(['password' => 'a-new-password']),
            'firm' => fn () => $handler->update(['contact_id' => $otherFirm->id]),
            'switched off and on again' => function () use ($handler) {
                $this->travel(5)->seconds();
                $handler->update(['active' => false]);
                $handler->update(['active' => true]);
            },
        ];
        $password = 'password';
        foreach ($changes as $name => $change) {
            $this->travel(61)->seconds(); // a new minute for the request limit
            $token = $this->postJson('/api/website-instructions/sign-in', ['email' => $handler->email, 'password' => $password], ['Origin' => $origin])
                ->assertOk()->json('token');
            $headers = ['Origin' => $origin, 'Authorization' => 'Bearer '.$token];
            $this->postJson('/api/website-instructions', $this->details(), $headers)->assertSuccessful();
            $change();
            $this->assertSame(401, $this->postJson('/api/website-instructions', $this->details(), $headers)->status(), $name);
            $password = 'a-new-password';
        }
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
