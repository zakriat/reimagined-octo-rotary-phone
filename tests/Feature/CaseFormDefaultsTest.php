<?php

namespace Tests\Feature;

use App\Models\CrmRecord;
use App\Models\User;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Opening a case and pressing Save Case Changes without touching anything must change nothing: values the form
 * only suggests (from the case's report or invoice, the created date, or a usual choice) are shown, not saved.
 */
class CaseFormDefaultsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['role' => 'admin', 'active' => true]);
        $this->actingAs($this->admin);
    }

    /** What a browser sends when the case overview form is submitted as it was loaded. */
    private function submitAsLoaded(string $html): array
    {
        $dom = new DOMDocument;
        libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="utf-8">'.$html);
        libxml_clear_errors();
        $xp = new DOMXPath($dom);
        $form = $xp->query('//form[@id="caseOverviewEditForm"]')->item(0);
        $this->assertNotNull($form, 'Case overview form not found');

        $fields = [];
        foreach ($xp->query('//input|//select|//textarea') as $el) {
            /** @var DOMElement $el */
            $owner = $el->getAttribute('form');
            $inForm = $owner !== '' ? $owner === 'caseOverviewEditForm' : $xp->query('ancestor::form[@id="caseOverviewEditForm"]', $el)->length > 0;
            $name = $el->getAttribute('name');
            if (! $inForm || $name === '' || $el->hasAttribute('disabled')) {
                continue;
            }
            $type = strtolower($el->getAttribute('type'));
            if ($el->tagName === 'input' && in_array($type, ['file', 'submit', 'button'], true)) {
                continue;
            }
            if ($el->tagName === 'input' && in_array($type, ['checkbox', 'radio'], true) && ! $el->hasAttribute('checked')) {
                continue;
            }
            if ($el->tagName === 'select') {
                $options = $xp->query('.//option', $el);
                $chosen = $xp->query('.//option[@selected]', $el)->item(0) ?? $options->item(0);
                $value = $chosen ? ($chosen->hasAttribute('value') ? $chosen->getAttribute('value') : trim($chosen->textContent)) : '';
            } elseif ($el->tagName === 'textarea') {
                $value = $el->textContent;
            } else {
                $value = $el->getAttribute('value');
            }
            if (str_ends_with($name, '[]')) {
                $fields[substr($name, 0, -2)][] = $value;
            } else {
                $fields[$name] = $value;
            }
        }

        return $fields;
    }

    public function test_saving_an_untouched_case_logs_and_stores_nothing(): void
    {
        $case = CrmRecord::create(['module' => 'cases', 'reference' => 'MLD250279', 'title' => 'Jane Doe', 'status' => 'New',
            'due_date' => '2026-11-16', 'created_by' => $this->admin->id, 'data' => ['client_name' => 'Jane Doe', 'due_date' => '2026-11-16']]);
        CrmRecord::create(['module' => 'reports', 'case_id' => $case->id, 'reference' => 'R1', 'title' => 'Report', 'status' => 'Sent',
            'due_date' => '2026-11-20', 'created_by' => $this->admin->id, 'data' => ['instructions_sent' => '2026-10-01', 'report_received' => '2026-11-10']]);
        CrmRecord::create(['module' => 'invoices', 'case_id' => $case->id, 'reference' => 'INV-0001', 'title' => 'Invoice', 'status' => 'Draft',
            'due_date' => '2026-12-30', 'amount_minor' => 12000, 'created_by' => $this->admin->id,
            'data' => ['expert_fee' => '50', 'xero_ref' => 'X-1', 'notes' => 'From invoice']]);
        $dataBefore = $case->fresh()->data;

        $html = $this->get('/records/cases/'.$case->id.'/edit')->assertOk()->getContent();
        $this->put('/records/cases/'.$case->id, $this->submitAsLoaded($html))->assertSessionHasNoErrors();

        $this->assertSame([], DB::table('audit_events')->where('record_id', $case->id)->pluck('action')->all());
        // reference and status are always written into data by the save (they're columns too); nothing else may appear.
        $saved = array_filter($case->fresh()->data, fn ($v, $k) => $v !== null && $v !== '' && $v !== [] && ! in_array($k, ['reference', 'status'], true), ARRAY_FILTER_USE_BOTH);
        $this->assertSame($dataBefore, $saved);
    }

    public function test_report_dates_are_offered_as_hints_but_invoice_figures_are_not(): void
    {
        $case = CrmRecord::create(['module' => 'cases', 'reference' => 'MLD250280', 'title' => 'Jane Doe', 'status' => 'New',
            'due_date' => '2026-11-16', 'created_by' => $this->admin->id, 'data' => ['client_name' => 'Jane Doe']]);
        CrmRecord::create(['module' => 'invoices', 'case_id' => $case->id, 'reference' => 'INV-0002', 'title' => 'Invoice', 'status' => 'Issued',
            'amount_minor' => 12000, 'created_by' => $this->admin->id, 'data' => ['fee_ex_vat' => '100', 'xero_ref' => 'X-2']]);

        $html = $this->get('/records/cases/'.$case->id.'/edit')->assertOk()
            ->assertSee('data-derived-fill="report_due"', false)
            ->assertSee('data-derived-value="2026-11-16"', false)
            ->getContent();
        // The Financials tab suggests nothing from the invoice for now (see todo.md).
        foreach (['fee_ex_vat', 'invoice_total_inc_vat', 'invoice_number', 'invoice_status', 'outstanding_balance', 'case_contribution', 'xero_ref', 'last_reconciliation'] as $key) {
            $this->assertStringNotContainsString('data-derived-fill="'.$key.'"', $html);
        }
        $this->assertStringNotContainsString('From the invoice', $html);
    }

    public function test_a_saved_value_is_kept_and_shown_without_a_hint(): void
    {
        $case = CrmRecord::create(['module' => 'cases', 'reference' => 'MLD250281', 'title' => 'Jane Doe', 'status' => 'New',
            'created_by' => $this->admin->id, 'data' => ['client_name' => 'Jane Doe', 'appointment_duration' => '2 hours', 'diag_source_type' => 'ip', 'invoice_status' => 'Paid']]);

        $html = $this->get('/records/cases/'.$case->id.'/edit')->assertOk()->getContent();
        $fields = $this->submitAsLoaded($html);
        $this->assertSame('2 hours', $fields['appointment_duration']);
        $this->assertSame('ip', $fields['diag_source_type']);
        $this->assertSame('Paid', $fields['invoice_status']);
        $this->assertStringNotContainsString('data-derived-fill="invoice_status"', $html);
    }

    public function test_an_imported_time_with_seconds_or_off_slot_is_kept_by_a_save(): void
    {
        $case = CrmRecord::create(['module' => 'cases', 'reference' => 'MLD250282', 'title' => 'Jane Doe', 'status' => 'New',
            'created_by' => $this->admin->id, 'data' => ['client_name' => 'Jane Doe', 'appointment_date' => '2026-12-20',
                'appointment_time' => '11:30:00', 'appointment_duration' => '45 minutes']]);
        $fields = $this->submitAsLoaded($this->get('/records/cases/'.$case->id.'/edit')->assertOk()->getContent());
        $this->assertSame('11:30', $fields['appointment_time']);
        $this->assertSame('45 minutes', $fields['appointment_duration']);

        $case->update(['data' => array_merge($case->data, ['appointment_time' => '9:15:00'])]);
        $html = $this->get('/records/cases/'.$case->id.'/edit')->assertOk()->getContent();
        $this->assertSame('09:15', $this->submitAsLoaded($html)['appointment_time']);
        $this->assertStringContainsString('09:15 (previously recorded)', $html);

        $this->put('/records/cases/'.$case->id, $this->submitAsLoaded($html))->assertSessionHasNoErrors();
        $this->assertSame('09:15', $case->fresh()->data['appointment_time']);
        $this->assertSame('45 minutes', $case->fresh()->data['appointment_duration']);
    }
}
