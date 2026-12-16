<?php

namespace Tests\Feature;

use App\Models\CrmRecord;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RepairAppointmentTimesTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['role' => 'admin', 'active' => true]);
    }

    private function makeCase(string $ref, array $data): CrmRecord
    {
        return CrmRecord::create(['module' => 'cases', 'reference' => $ref, 'title' => 'Client', 'status' => 'New',
            'created_by' => $this->admin->id, 'data' => ['client_name' => 'Client'] + $data]);
    }

    private function log(CrmRecord $case, string $action, ?array $changes, string $at): void
    {
        DB::table('audit_events')->insert(['user_id' => $this->admin->id, 'action' => $action,
            'changes' => $changes ? json_encode($changes) : null, 'record_id' => $case->id, 'created_at' => $at]);
    }

    public function test_it_lists_without_changing_then_tidies_and_restores_with_apply(): void
    {
        $tidy = $this->makeCase('MLD1', ['appointment_time' => '11:30:00']);
        // Emptied by a save that kept its changes as JSON.
        $wiped = $this->makeCase('MLD2', ['appointment_time' => '']);
        $this->log($wiped, 'Updated: Appointment time 11:30:00 → —', [['field' => 'Appointment time', 'old' => '11:30:00', 'new' => '—']], '2026-12-16 03:52:00');
        // Emptied before changes were kept: read from the entry's text, duration too.
        $old = $this->makeCase('MLD3', []);
        $this->log($old, 'Updated: Fee ex vat — → £53.00 · Appointment time 9:15:00 → — · Appointment duration 45 minutes → —', null, '2026-12-10 09:00:00');
        // Emptied, then a new time set since: the later change wins and the case is left alone.
        $later = $this->makeCase('MLD4', ['appointment_time' => '14:00']);
        $this->log($later, 'Updated: Appointment time 10:00:00 → —', [['field' => 'Appointment time', 'old' => '10:00:00', 'new' => '—']], '2026-12-10 09:00:00');
        $this->log($later, 'Updated: Appointment time — → 14:00', [['field' => 'Appointment time', 'old' => '—', 'new' => '14:00']], '2026-12-11 09:00:00');

        $this->artisan('crm:repair-appointment-times')->expectsOutputToContain('Would restore 3 value(s)')->assertSuccessful();
        $this->assertSame('11:30:00', $tidy->fresh()->data['appointment_time']);
        $this->assertSame('', $wiped->fresh()->data['appointment_time']);

        $this->artisan('crm:repair-appointment-times', ['--apply' => true])->assertSuccessful();
        $this->assertSame('11:30', $tidy->fresh()->data['appointment_time']);
        $this->assertSame('11:30', $wiped->fresh()->data['appointment_time']);
        $this->assertSame('09:15', $old->fresh()->data['appointment_time']);
        $this->assertSame('45 minutes', $old->fresh()->data['appointment_duration']);
        $this->assertSame('14:00', $later->fresh()->data['appointment_time']);
        $this->assertStringStartsWith('Restored: Appointment time — → 11:30', DB::table('audit_events')->where('record_id', $wiped->id)->latest('id')->value('action'));

        // Running it again finds nothing more to do.
        $this->artisan('crm:repair-appointment-times', ['--apply' => true])->expectsOutputToContain('No emptied appointment times')->assertSuccessful();
    }
}
