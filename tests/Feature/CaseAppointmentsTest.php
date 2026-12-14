<?php

namespace Tests\Feature;

use App\Models\CrmRecord;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Reschedule / re-examination from a case's Expert Assignment tab, and the appointment history. */
class CaseAppointmentsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['role' => 'admin', 'active' => true]);
        $this->actingAs($this->admin);
    }

    private function caseWithAppointment(): CrmRecord
    {
        return CrmRecord::create(['module' => 'cases', 'reference' => 'MLD260300', 'title' => 'Jane Doe', 'status' => 'Active', 'created_by' => $this->admin->id,
            'data' => ['reference' => 'MLD260300', 'client_name' => 'Jane Doe', 'expert' => 'Mr Hegab', 'appointment_date' => '2026-12-01',
                'appointment_time' => '09:30', 'appointment_duration' => '1 hour', 'appointment_status' => 'DNA', 'venue_type' => 'Expert Clinic',
                'venue_name' => 'ML House', 'venue_address' => '9 North Street']]);
    }

    private function book(CrmRecord $case, string $kind, array $fields = [])
    {
        return $this->post('/cases/'.$case->id.'/appointments/'.$kind, ['_appointment_kind' => $kind, 'appt' => array_merge([
            'expert' => 'Mr Hegab', 'appointment_date' => '2026-12-20', 'appointment_time' => '10:00', 'appointment_duration' => '0.5 hour',
            'venue_type' => 'Expert Clinic', 'venue_name' => 'ML House', 'venue_address' => '9 North Street', 'reason' => 'Claimant unwell',
        ], $fields)]);
    }

    public function test_reschedule_keeps_old_appointment_as_rescheduled_and_makes_new_one_current(): void
    {
        $case = $this->caseWithAppointment();

        $this->book($case, 'reschedule')->assertRedirect('/records/cases/'.$case->id.'/edit?tab=expert')
            ->assertSessionHas('success', 'Appointment rescheduled to 20 Dec 2026 at 10:00.');

        $appts = CrmRecord::where('module', 'appointments')->where('case_id', $case->id)->orderBy('id')->get();
        $this->assertCount(2, $appts);
        [$old, $new] = $appts->all();
        $this->assertSame('Rescheduled', $old->status);
        $this->assertSame('Initial', $old->data['kind']);
        $this->assertSame('2026-12-01', $old->data['appointment_date']);
        $this->assertSame('ML House', $old->data['venue_name']);
        $this->assertSame('Reschedule', $new->data['kind']);
        $this->assertSame('Claimant unwell', $new->data['reason']);
        $this->assertSame($old->id, $new->data['replaces_id']);
        $this->assertSame('2026-12-20T10:00', $new->data['starts_at']);

        $data = $case->fresh()->data;
        $this->assertSame('2026-12-20', $data['appointment_date']);
        $this->assertSame('10:00', $data['appointment_time']);
        $this->assertSame('', $data['appointment_status']);
        $this->assertSame($new->id, $data['current_appointment_id']);
    }

    public function test_re_examination_leaves_first_appointment_unchanged(): void
    {
        $case = $this->caseWithAppointment();
        $case->update(['data' => array_merge($case->data, ['appointment_status' => 'Attended'])]);

        $this->book($case, 're-examination', ['reason' => 'Follow-up review of symptoms'])->assertSessionHas('success', 'Re-examination booked for 20 Dec 2026 at 10:00.');

        [$first, $reexam] = CrmRecord::where('module', 'appointments')->where('case_id', $case->id)->orderBy('id')->get()->all();
        $this->assertSame('Attended', $first->data['appointment_status']);
        $this->assertNotSame('Rescheduled', $first->status);
        $this->assertSame('Re-examination', $reexam->data['kind']);
        $this->assertSame('Follow-up review of symptoms', $reexam->data['reason']);
    }

    public function test_imported_appointment_is_reused_not_duplicated(): void
    {
        $case = $this->caseWithAppointment();
        $imported = CrmRecord::create(['module' => 'appointments', 'case_id' => $case->id, 'title' => 'Mr Hegab', 'status' => 'Scheduled',
            'data' => ['expert' => 'Mr Hegab', 'starts_at' => '2026-12-01T09:30', 'legacy_id' => 'appt-1'], 'created_by' => $this->admin->id]);

        $this->book($case, 'reschedule');
        $this->book($case->fresh(), 'reschedule', ['appointment_date' => '2026-12-28', 'reason' => 'Expert on leave']);

        $appts = CrmRecord::where('module', 'appointments')->where('case_id', $case->id)->orderBy('id')->get();
        $this->assertCount(3, $appts, 'Imported appointment + two reschedules.');
        $this->assertSame($imported->id, $appts[0]->id);
        $this->assertSame('Rescheduled', $appts[0]->status);
        $this->assertSame('Rescheduled', $appts[1]->status, 'The first reschedule is itself rescheduled.');
        $this->assertSame('Scheduled', $appts[2]->status);
        $this->assertSame($appts[2]->id, $case->fresh()->data['current_appointment_id']);
    }

    public function test_date_time_and_reason_are_required_and_nothing_changes_on_error(): void
    {
        $case = $this->caseWithAppointment();

        $this->book($case, 'reschedule', ['appointment_date' => '', 'appointment_time' => '9am', 'reason' => ''])
            ->assertSessionHasErrorsIn('appointment', ['appt.appointment_date', 'appt.appointment_time', 'appt.reason']);
        $this->assertSame(0, CrmRecord::where('module', 'appointments')->count());
        $this->assertSame('2026-12-01', $case->fresh()->data['appointment_date']);

        $this->post('/cases/'.$case->id.'/appointments/cancel', [])->assertNotFound();
    }

    public function test_expert_tab_shows_buttons_and_history(): void
    {
        $case = $this->caseWithAppointment();
        $this->book($case, 'reschedule');
        $this->book($case->fresh(), 're-examination', ['appointment_date' => '2027-01-15', 'reason' => 'Follow-up']);

        $html = preg_replace('/\s+/', ' ', $this->get('/records/cases/'.$case->id.'/edit')->assertOk()->getContent());
        foreach (['data-appointment-open="reschedule"', 'data-appointment-open="re-examination"', 'id="appointmentModal"',
            'Appointment history', '3 records', '1 reschedule', '1 re-exam', 'Reason: Claimant unwell', 'Justification: Follow-up',
            'Fri 15 Jan 2027'] as $expected) {
            $this->assertStringContainsString($expected, $html);
        }
    }
}
