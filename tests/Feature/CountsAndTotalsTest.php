<?php

namespace Tests\Feature;

use App\Http\Controllers\CrmController;
use App\Models\CrmRecord;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Dashboard privacy, matching counts, case progress, Company Financials totals, and files of a failed save. */
class CountsAndTotalsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-15 10:00:00');
        $this->admin = User::factory()->create(['role' => 'admin', 'active' => true]);
    }

    private function make(string $module, string $title, array $attrs = []): CrmRecord
    {
        return CrmRecord::create($attrs + ['module' => $module, 'title' => $title, 'status' => 'New', 'created_by' => $this->admin->id, 'data' => []]);
    }

    public function test_latest_activity_only_names_records_the_user_may_open(): void
    {
        $log = fn (?CrmRecord $rec, string $action) => DB::table('audit_events')->insert(['user_id' => $this->admin->id, 'action' => $action, 'record_id' => $rec?->id, 'created_at' => now()]);
        $log($this->make('diagnostics', 'Dina Scan', ['due_date' => '2026-12-16']), 'Created Diagnostic Dina Scan');
        $log($this->make('invoices', 'Secret Invoice', ['due_date' => '2026-12-16']), 'Created Invoice Secret Invoice');
        $log($this->make('contacts', 'Dr Expert', ['data' => ['type' => 'Expert']]), 'Created Dr Expert');
        $log($this->make('contacts', 'Secret Firm', ['data' => ['type' => 'Solicitor']]), 'Created Secret Firm');
        $log($this->make('cases', 'Carla Case'), 'Created Medical case Carla Case');
        $log(null, 'Permanently deleted Secret Case');

        $staff = User::factory()->create(['role' => 'staff', 'active' => true, 'permissions' => ['cases', 'diagnostics', 'experts']]);
        $this->actingAs($staff)->get('/')->assertOk()->assertSee('Dina Scan')->assertSee('Carla Case')->assertSee('Dr Expert')->assertDontSee('Secret');

        // Diagnostics belong to medical cases, so without Medical Cases they can't be opened, or seen here.
        $staff->update(['permissions' => ['diagnostics', 'experts']]);
        $this->actingAs($staff->fresh())->get('/')->assertOk()->assertSee('Dr Expert')->assertDontSee('Dina Scan')->assertDontSee('Carla Case')->assertDontSee('Secret');
        $this->get('/records/diagnostics')->assertForbidden();
        $staff->update(['permissions' => ['diagnostics', 'calendar']]);
        $this->actingAs($staff->fresh())->get('/calendar')->assertOk()->assertDontSee('Dina Scan');
        $staff->update(['permissions' => ['cases', 'diagnostics', 'calendar']]);
        $this->actingAs($staff->fresh())->get('/calendar')->assertOk()->assertSee('Dina Scan');
        $this->actingAs($this->admin)->get('/')->assertSee('Secret Invoice')->assertSee('Permanently deleted Secret Case');
    }

    public function test_bell_dashboard_and_list_agree_on_cases_waiting_for_an_appointment(): void
    {
        $this->make('cases', 'Newly In');
        $this->make('cases', 'Active One', ['status' => 'Active']);
        $this->make('cases', 'Booked One', ['status' => 'Active', 'data' => ['stage' => 'Appointment scheduled']]);
        $this->make('cases', 'Finished One', ['status' => 'Completed']);
        $this->actingAs($this->admin);

        $dashboard = $this->get('/')->assertSee('2 cases active or new');
        $this->assertSame(2, collect($dashboard->viewData('taskQueue'))->firstWhere('title', 'Cases awaiting appointment')['count']);
        $this->assertEqualsCanonicalizing(['Newly In', 'Active One'], $this->get('/mi-reports?tab=appointment')->viewData('reportRecords')->pluck('title')->all());
    }

    public function test_an_appointment_without_a_date_does_not_move_the_case_on(): void
    {
        $case = $this->make('cases', 'Al');
        $appt = $this->make('appointments', 'Dr X', ['case_id' => $case->id, 'status' => 'Scheduled']);
        $this->assertSame(20, CrmController::caseProgressPercent($case));

        $appt->update(['data' => ['starts_at' => '2026-12-20T10:00']]);
        $this->assertSame(40, CrmController::caseProgressPercent($case));
    }

    public function test_company_financials_count_part_payments_and_use_the_payment_date(): void
    {
        $invoice = fn (string $status, array $data, string $due = '2026-12-01') => $this->make('invoices', 'INV', ['status' => $status, 'amount_minor' => 100000, 'due_date' => $due, 'data' => $data]);
        $invoice('Issued', ['payments_received' => '600.00', 'last_payment' => '07/12/2026, BACS']); // 400 overdue
        $invoice('Paid', ['last_payment' => '2026-11-30 · Xero']);
        $invoice('Paid', ['last_payment' => 'BACS']);
        $invoice('Paid', ['last_payment' => '10 dec 2026']);
        $invoice('Issued', ['payments_received' => '0.00'], '2027-01-09');
        $invoice('Void', ['payments_received' => '50.00', 'last_payment' => '2026-12-02']);

        $page = $this->actingAs($this->admin)->get('/records/invoices')->assertOk();
        $this->assertEquals([360000, 160000, 40000], [$page->viewData('paymentsReceivedMinor'), $page->viewData('collectedThisMonthMinor'), $page->viewData('overdueMinor')]);
    }

    public function test_a_failed_save_leaves_no_uploaded_file_behind(): void
    {
        Storage::fake('local');
        $case = $this->make('cases', 'Al', ['reference' => 'MLD250001']);
        $firm = $this->make('contacts', 'Dr X', ['data' => ['type' => 'Expert', 'name' => 'Dr X']]);
        $file = fn () => UploadedFile::fake()->create('report.pdf', 20, 'application/pdf');
        $check = config('crm_lists.compliance_checks')[0];
        $saves = [
            ['/records/cases/'.$case->id, ['client_name' => 'Al', 'status' => 'New', 'document' => $file(), 'expert_document_file' => $file()]],
            ['/records/contacts/'.$firm->id, ['type' => 'Expert', 'name' => 'Dr X', 'compliance_files' => [$check => $file()]]],
        ];
        $this->actingAs($this->admin);

        DB::statement("CREATE TRIGGER fail_audit BEFORE INSERT ON audit_events BEGIN SELECT RAISE(ABORT, 'broken'); END");
        foreach ($saves as [$url, $form]) {
            $this->put($url, $form)->assertStatus(500);
        }
        $this->assertSame([], Storage::disk('local')->allFiles());

        DB::statement('DROP TRIGGER fail_audit');
        foreach ($saves as [$url, $form]) {
            $this->put($url, $form)->assertSessionHasNoErrors()->assertRedirect();
        }
        $this->assertCount(3, Storage::disk('local')->allFiles());
    }
}
