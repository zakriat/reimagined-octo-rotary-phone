<?php

namespace Tests\Feature;

use App\Models\CrmRecord;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** New MLD / RX / DX references continue from the highest existing number (MLD250278 → MLD250279). */
class ReferenceNumberingTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['role' => 'admin', 'active' => true]);
        $this->actingAs($this->admin);
    }

    private function make(string $module, ?string $reference, bool $archived = false): CrmRecord
    {
        $r = CrmRecord::create(['module' => $module, 'reference' => $reference, 'title' => 'X', 'status' => 'New', 'created_by' => $this->admin->id, 'data' => []]);
        if ($archived) {
            $r->forceFill(['archived_at' => now()])->save();
        }

        return $r;
    }

    public function test_continues_from_the_highest_number(): void
    {
        foreach (['MLD250151', 'MLD250278', 'MLD250200', 'INV-MLD250999'] as $ref) {
            $this->make('cases', $ref);
        }
        $this->assertSame('MLD250279', CrmRecord::nextCaseReference('MLD'));

        $this->make('cases', 'RX0007');
        $this->make('rehab', null);
        $this->make('rehab', null);
        $this->assertSame('RX0008', CrmRecord::nextCaseReference('RX'));

        $this->make('cases', 'DX1002');
        $this->assertSame('DX1003', CrmRecord::nextCaseReference('DX'));
    }

    public function test_archived_numbers_are_never_reused(): void
    {
        $this->make('cases', 'MLD250278', archived: true);
        $this->assertSame('MLD250279', CrmRecord::nextCaseReference('MLD'));
    }

    public function test_first_numbers_when_there_are_none(): void
    {
        $this->assertSame('MLD'.now()->format('y').'0001', CrmRecord::nextCaseReference('MLD'));
        $this->assertSame('RX0001', CrmRecord::nextCaseReference('RX'));
        $this->assertSame('DX1001', CrmRecord::nextCaseReference('DX'));
    }

    public function test_new_case_form_and_save_use_the_next_number(): void
    {
        $this->make('cases', 'MLD250278');
        $this->get('/records/cases/create')->assertOk();

        $this->post('/records/cases', ['client_name' => 'Jane Doe'])->assertSessionHasNoErrors();
        $this->assertSame('MLD250279', CrmRecord::where('module', 'cases')->latest('id')->first()->reference);
    }

    public function test_new_rehab_and_diagnostic_records_continue_after_rx_and_dx_cases(): void
    {
        $case = $this->make('cases', 'MLD250278');
        $this->make('cases', 'RX0007');
        $this->make('cases', 'DX1002');

        $this->post('/records/rehab', ['case_id' => $case->id, 'client_name' => 'Jane Doe'])->assertSessionHasNoErrors();
        $this->assertSame('RX0008', CrmRecord::where('module', 'rehab')->latest('id')->first()->reference);

        $this->post('/records/diagnostics', ['case_id' => $case->id, 'client_name' => 'Jane Doe'])->assertSessionHasNoErrors();
        $this->assertSame('DX1003', CrmRecord::where('module', 'diagnostics')->latest('id')->first()->reference);
    }
}
