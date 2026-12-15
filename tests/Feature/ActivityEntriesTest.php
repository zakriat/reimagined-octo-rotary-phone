<?php

namespace Tests\Feature;

use App\Models\CrmRecord;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Activity History entries say what happened: created / which fields changed (old → new) / which document, by whom and when. */
class ActivityEntriesTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->admin = User::factory()->create(['name' => 'Sana Malik', 'role' => 'admin', 'active' => true]);
        $this->actingAs($this->admin);
    }

    /** @return list<string> newest last */
    private function actions(int $recordId): array
    {
        return DB::table('audit_events')->where('record_id', $recordId)->orderBy('id')->pluck('action')->all();
    }

    public function test_create_then_update_lists_changed_fields_with_old_and_new_values(): void
    {
        $this->post('/records/rehab', ['client_name' => 'Harwider Singh', 'status' => 'New', 'provider' => 'Simply Therapy', 'sessions' => 6])->assertSessionHasNoErrors();
        $rx = CrmRecord::where('module', 'rehab')->sole();
        $this->assertSame(['Created Rehab/RX RX0001'], $this->actions($rx->id));

        $this->put('/records/rehab/'.$rx->id, ['client_name' => 'Harwider Singh', 'status' => 'Active', 'provider' => 'Geo Therapy', 'sessions' => 10,
            'accident_date' => '2024-06-28', 'amount' => '66', 'notes' => str_repeat('Long note. ', 20)])->assertSessionHasNoErrors();
        $this->assertSame('Updated: Rehab company Simply Therapy → Geo Therapy · Accident date — → 28/06/2024 · Sessions 6 → 10 · Invoice amount — → £66.00 · Status New → Active · Case notes (changed)',
            $this->actions($rx->id)[1]);

        // Saving again with nothing changed writes nothing.
        $this->put('/records/rehab/'.$rx->id, ['client_name' => 'Harwider Singh', 'status' => 'Active', 'provider' => 'Geo Therapy', 'sessions' => '10',
            'accident_date' => '2024-06-28', 'amount' => '66.00', 'notes' => str_repeat('Long note. ', 20)])->assertSessionHasNoErrors();
        $this->assertCount(2, $this->actions($rx->id));
    }

    public function test_entry_shows_who_and_when_on_the_activity_history(): void
    {
        $this->post('/records/diagnostics', ['client_name' => 'Sailab Sori', 'status' => 'New'])->assertSessionHasNoErrors();
        $dx = CrmRecord::where('module', 'diagnostics')->sole();
        $this->get('/records/diagnostics/'.$dx->id)->assertOk()
            ->assertSeeInOrder(['Today', 'Created Diagnostic DX1001', 'Sana Malik', now()->format('H:i')]);
    }

    public function test_medical_case_and_contact_labels(): void
    {
        $this->post('/records/cases', ['client_name' => 'Jane Doe'])->assertSessionHasNoErrors();
        $case = CrmRecord::where('module', 'cases')->sole();
        $this->assertSame('Created Medical case '.$case->reference, $this->actions($case->id)[0]);

        $this->post('/records/contacts', ['type' => 'Solicitor', 'name' => 'Harris & Co'])->assertSessionHasNoErrors();
        $ip = CrmRecord::where('module', 'contacts')->sole();
        $this->assertSame('Created Instructing party Harris & Co', $this->actions($ip->id)[0]);
    }

    public function test_document_and_archive_entries_name_the_file_and_type(): void
    {
        $rx = CrmRecord::create(['module' => 'rehab', 'reference' => 'RX0002', 'title' => 'Harwider Singh', 'status' => 'New', 'created_by' => $this->admin->id, 'data' => []]);
        $this->post('/cases/'.$rx->id.'/documents', ['document' => UploadedFile::fake()->create('letter.pdf', 5, 'application/pdf'), 'document_type' => 'GP Records']);
        $doc = DB::table('documents')->sole();
        $this->patch('/documents/'.$doc->id, ['document_type' => 'Other', 'document_type_other' => 'Court bundle']);
        $this->get('/documents/'.$doc->id.'/view');
        $this->get('/documents/'.$doc->id);
        $this->delete('/documents/'.$doc->id);
        $this->post('/records/rehab/'.$rx->id.'/archive');
        $this->post('/records/rehab/'.$rx->id.'/restore');

        $this->assertSame([
            'Uploaded document “letter.pdf” (GP Records)',
            'Changed document type of “letter.pdf”: GP Records → Court bundle',
            'Viewed document “letter.pdf”',
            'Downloaded document “letter.pdf”',
            'Deleted document “letter.pdf”',
            'Archived Rehab/RX RX0002',
            'Restored Rehab/RX RX0002',
        ], $this->actions($rx->id));
    }

    public function test_reschedule_entry_says_when(): void
    {
        $case = CrmRecord::create(['module' => 'cases', 'reference' => 'MLD250279', 'title' => 'Jane Doe', 'status' => 'Active', 'created_by' => $this->admin->id,
            'data' => ['client_name' => 'Jane Doe', 'expert' => 'Dr Shah', 'appointment_date' => '2026-03-04', 'appointment_time' => '10:30']]);
        $this->post('/cases/'.$case->id.'/appointments/reschedule', ['appt' => ['appointment_date' => '2026-03-11', 'appointment_time' => '14:00', 'reason' => 'Client ill']]);
        $this->assertContains('Rescheduled appointment to 11/03/2026 14:00', $this->actions($case->id));
    }
}
