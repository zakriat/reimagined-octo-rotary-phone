<?php

namespace Tests\Feature;

use App\Models\CrmRecord;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Dashboard Team Time Tracking: period filter, per-member totals, running timers and each member's sessions. */
class TeamTimeTrackingTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $sana;

    private CrmRecord $case;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 12, 16)->setTime(15, 0)); // a Wednesday
        $this->admin = User::factory()->create(['name' => 'Admin', 'role' => 'admin', 'active' => true]);
        $this->sana = User::factory()->create(['name' => 'Sana Malik', 'role' => 'staff', 'active' => true, 'permissions' => ['cases', 'cases:edit']]);
        $this->case = CrmRecord::create(['module' => 'cases', 'reference' => 'MLD250279', 'title' => 'Jane Doe', 'status' => 'Active', 'created_by' => $this->admin->id, 'data' => []]);
        $rx = CrmRecord::create(['module' => 'rehab', 'reference' => 'RX0008', 'title' => 'Ali Khan', 'status' => 'New', 'created_by' => $this->admin->id, 'data' => []]);
        $entry = fn ($user, $caseId, $start, $seconds) => DB::table('time_entries')->insert(['case_id' => $caseId, 'user_id' => $user->id,
            'started_at' => $start, 'ended_at' => $seconds === null ? null : date('Y-m-d H:i:s', strtotime($start) + $seconds), 'seconds' => $seconds ?? 0]);
        $entry($this->sana, $this->case->id, '2026-12-16 09:00:00', 3600);     // today, 1h
        $entry($this->sana, $rx->id, '2026-12-14 10:00:00', 1800);             // Monday this week, 30m
        $entry($this->sana, $this->case->id, '2026-11-02 10:00:00', 7200);     // last month, 2h
        $entry($this->admin, $this->case->id, '2026-12-16 14:30:00', null);    // running now, 30m so far
        $this->actingAs($this->admin);
    }

    private function flat(string $url): string
    {
        return preg_replace('/\s+/', ' ', $this->get($url)->assertOk()->getContent());
    }

    public function test_all_time_totals_and_running_timer(): void
    {
        $html = $this->flat('/');
        $this->assertStringContainsString('<td><strong>Sana Malik</strong></td> <td>3h 30m</td> <td>3</td> <td>2</td>', $html);
        $this->assertStringContainsString('Running on <a href="/records/cases/'.$this->case->id.'/edit">MLD250279</a>', $html);
    }

    public function test_period_filter(): void
    {
        $this->assertStringContainsString('<td><strong>Sana Malik</strong></td> <td>1h 00m</td> <td>1</td>', $this->flat('/?time=today'));
        $this->assertStringContainsString('<td><strong>Sana Malik</strong></td> <td>1h 30m</td> <td>2</td>', $this->flat('/?time=week'));
        $this->assertStringContainsString('<td><strong>Sana Malik</strong></td> <td>2h 00m</td> <td>1</td>', $this->flat('/?time=custom&from=2026-11-01&to=2026-11-30'));
        $this->assertStringContainsString('aria-current="true">Today</a>', $this->flat('/?time=today'));
    }

    public function test_member_sessions_list_links_to_each_record(): void
    {
        $html = $this->flat('/?time=week&member='.$this->sana->id);
        $this->assertStringContainsString('Sessions · Sana Malik', $html);
        $this->assertStringContainsString('<a href="/records/rehab/', $html);
        $this->assertStringContainsString('RX0008</a> · Ali Khan', $html);
        $this->assertStringContainsString('16/12/2026 09:00 – 10:00', $html);
        $this->assertStringNotContainsString('02/11/2026', $html, 'Only sessions in the period.');
    }

    public function test_timer_works_on_rehab_and_diagnostic_pages(): void
    {
        $rx = CrmRecord::where('reference', 'RX0008')->first();
        $this->get('/records/rehab/'.$rx->id.'/edit')->assertOk()->assertSee('action="/cases/'.$rx->id.'/time"', false);
        $this->post('/cases/'.$this->case->id.'/time', ['action' => 'stop'])->assertRedirect();
        $this->post('/cases/'.$rx->id.'/time', ['action' => 'start'])->assertRedirect();
        $this->assertSame(1, DB::table('time_entries')->where('case_id', $rx->id)->whereNull('ended_at')->count());
    }

    public function test_staff_do_not_see_the_panel(): void
    {
        $this->actingAs($this->sana)->get('/')->assertOk()->assertDontSee('TEAM TIME TRACKING');
    }
}
