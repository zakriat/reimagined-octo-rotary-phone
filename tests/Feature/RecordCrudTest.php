<?php

namespace Tests\Feature;

use App\Models\CrmRecord;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Create → list → search → view → edit form → update, for every record type staff manage:
 * medical cases, instructing parties, medical experts, diagnostic and rehab companies, diagnostics and rehab.
 */
class RecordCrudTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create(['role' => 'admin', 'active' => true]));
    }

    private function latest(string $module): CrmRecord
    {
        return CrmRecord::where('module', $module)->latest('id')->firstOrFail();
    }

    private function caseRecord(): CrmRecord
    {
        $this->post('/records/cases', ['reference' => 'MLD260050', 'client_name' => 'Alan Turner', 'status' => 'New', 'instructing_party' => 'Harris & Co'])
            ->assertSessionHasNoErrors();

        return $this->latest('cases');
    }

    /** List, search, view and edit pages all show the record. */
    private function assertReadable(CrmRecord $record, string $listUrl, string $searchTerm, array $visible): void
    {
        $this->get($listUrl)->assertOk()->assertSee($record->title);
        $sep = str_contains($listUrl, '?') ? '&' : '?';
        $this->get($listUrl.$sep.'q='.urlencode($searchTerm))->assertOk()->assertSee($record->title);
        $this->get($listUrl.$sep.'q=zzz-no-match')->assertOk()->assertDontSee($record->title);

        $show = $this->get('/records/'.$record->module.'/'.$record->id)->assertOk();
        foreach ($visible as $text) {
            $show->assertSee($text);
        }
        $this->get('/records/'.$record->module.'/'.$record->id.'/edit')->assertOk()->assertSee($record->title);
    }

    private function assertAudited(CrmRecord $record): void
    {
        $this->assertDatabaseHas('audit_events', ['record_id' => $record->id]);
    }

    public function test_lists_have_page_numbers_and_a_picker_that_keep_the_search(): void
    {
        foreach (range(1, 85) as $n) {
            CrmRecord::create(['module' => 'cases', 'reference' => 'MLD27'.str_pad((string) $n, 4, '0', STR_PAD_LEFT), 'title' => 'Paged Person', 'status' => 'New',
                'created_by' => auth()->id(), 'data' => ['client_name' => 'Paged Person']]);
        }

        $html = $this->get('/records/cases?q=Paged&page=2')->assertOk()->assertSee('Showing 21–40 of 85 records')->getContent();
        $this->assertMatchesRegularExpression('#<option value="[^"]*page=2" selected>2</option>#', $html);
        $this->assertMatchesRegularExpression('#<option value="[^"]*q=Paged&amp;page=3" *>3</option>#', $html);
        $this->assertStringContainsString('of 5</span>', $html);
        $numbers = function (int $page) {
            preg_match_all('#pager-page[^>]*>(\d+)<#', $this->get('/records/cases?q=Paged&page='.$page)->getContent(), $m);

            return implode(' ', $m[1]);
        };
        $this->assertSame(['1 2 3', '2 3 4', '3 4 5'], [$numbers(1), $numbers(3), $numbers(5)]);
        $this->get('/records/tasks')->assertOk()->assertDontSee('class="pager"', false);
    }

    public function test_medical_case_crud(): void
    {
        $case = $this->caseRecord();
        $this->assertReadable($case, '/records/cases', 'Alan', ['MLD260050', 'Alan Turner']);

        $this->put('/records/cases/'.$case->id, ['reference' => 'MLD260050', 'client_name' => 'Alan B Turner', 'status' => 'Awaiting report', 'expert' => 'Dr Shah'])
            ->assertSessionHasNoErrors();
        $case->refresh();
        $this->assertSame('Alan B Turner', $case->title);
        $this->assertSame('Awaiting report', $case->status);
        $this->assertSame('Dr Shah', $case->data['expert']);
        $this->assertSame('Harris & Co', $case->data['instructing_party'], 'Untouched fields are kept.');
        $this->get('/records/cases?status=Awaiting+report')->assertSee('Alan B Turner');
        $this->assertAudited($case);

        // A second case cannot take the same reference.
        $this->post('/records/cases', ['reference' => 'MLD260050', 'client_name' => 'Other', 'status' => 'New'])->assertSessionHasErrors();
        $this->assertSame(1, CrmRecord::where('module', 'cases')->count());
    }

    /** @return array<string, array{0: array<string, string>, 1: string, 2: string}> */
    public static function directoryEntries(): array
    {
        return [
            'instructing party' => [['name' => 'Northgate Legal', 'type' => 'Solicitor', 'email' => 'ap@northgate.test', 'contact_person' => 'Sam Smith', 'reference_number' => 'SLA-9'], '/records/contacts?type=Solicitor', 'Sam Smith'],
            'medical expert' => [['name' => 'Ahmed Hegab', 'type' => 'Expert', 'salutation' => 'Mr', 'email' => 'ah@example.test', 'speciality' => 'Orthopaedics', 'gmc_number' => '2815455', 'standard_rate' => '225'], '/records/contacts?type=Expert', '2815455'],
            'diagnostic company' => [['name' => 'Scan Centre', 'type' => 'Diagnostic Company', 'email' => 'scan@example.test', 'contact_person' => 'Jo', 'phone' => '0200', 'address' => '1 Road', 'postcode' => 'LS1 1AA'], '/records/contacts?type=Diagnostic+Company', 'LS1 1AA'],
            'rehab company' => [['name' => 'Physio Plus', 'type' => 'Rehab Company', 'email' => 'physio@example.test', 'contact_person' => 'Pat', 'phone' => '0200', 'address' => '1 Road', 'postcode' => 'LS2 2BB'], '/records/contacts?type=Rehab+Company', 'Pat'],
        ];
    }

    #[DataProvider('directoryEntries')]
    public function test_directory_entry_crud(array $fields, string $listUrl, string $shownOnPage): void
    {
        $this->post('/records/contacts', $fields)->assertRedirect()->assertSessionHasNoErrors();
        $entry = $this->latest('contacts');
        $this->assertSame($fields['name'], $entry->title);
        foreach ($fields as $key => $value) {
            $this->assertSame($value, (string) $entry->data[$key], $key);
        }
        $this->assertReadable($entry, $listUrl, substr($fields['name'], 0, 5), [$fields['name'], $shownOnPage]);

        // Other directory lists don't show it.
        $other = $fields['type'] === 'Expert' ? '/records/contacts?type=Solicitor' : '/records/contacts?type=Expert';
        $this->get($other)->assertDontSee($fields['name']);

        $updated = array_merge($fields, ['name' => $fields['name'].' Ltd', 'phone' => '0113 222 3333']);
        $this->put('/records/contacts/'.$entry->id, $updated)->assertSessionHasNoErrors();
        $entry->refresh();
        $this->assertSame($fields['name'].' Ltd', $entry->title);
        $this->assertSame('0113 222 3333', $entry->data['phone']);
        $this->assertSame($fields['email'], $entry->data['email']);
        $this->assertAudited($entry);

        // It is offered on the case form for the right job.
        $case = $this->caseRecord();
        $this->get('/records/cases/'.$case->id.'/edit')->assertSee($fields['name'].' Ltd');
    }

    public function test_directory_entry_validation(): void
    {
        $this->post('/records/contacts', ['name' => '', 'type' => 'Expert'])->assertSessionHasErrors('name');
        $this->post('/records/contacts', ['name' => 'X', 'type' => 'Expert', 'email' => 'bad'])->assertSessionHasErrors('email');
        $this->post('/records/contacts', ['name' => 'X', 'type' => 'Wizard'])->assertSessionHasErrors('type');
        $this->assertSame(0, CrmRecord::where('module', 'contacts')->count());
    }

    /** @return array<string, array{0: string, 1: string, 2: array<string, string>}> */
    public static function referrals(): array
    {
        return [
            'diagnostics' => ['diagnostics', 'DX1001', ['diagnostic_type' => 'CT Scan (Computed Tomography)', 'provider' => 'Scan Centre', 'status' => 'Booked']],
            'rehab' => ['rehab', 'RX0001', ['rehab_treatment' => 'Physiotherapy / Physical Therapy', 'provider' => 'Physio Plus', 'sessions' => '6', 'status' => 'Active']],
        ];
    }

    #[DataProvider('referrals')]
    public function test_referral_crud(string $module, string $reference, array $fields): void
    {
        $case = $this->caseRecord();
        $this->get('/records/'.$module.'/create?case_id='.$case->id)->assertOk();

        $this->post('/records/'.$module, array_merge(['case_id' => $case->id, 'client_name' => 'Alan Turner', 'amount' => '120.50'], $fields))
            ->assertRedirect()->assertSessionHasNoErrors();
        $record = $this->latest($module);
        $this->assertSame($reference, $record->reference);
        $this->assertSame($case->id, $record->case_id);
        $this->assertSame(12050, $record->amount_minor);
        foreach ($fields as $key => $value) {
            $this->assertSame($value, $key === 'status' ? $record->status : (string) $record->data[$key], $key);
        }
        $this->assertReadable($record, '/records/'.$module, 'Alan', [$reference, $fields['provider']]);


        $this->put('/records/'.$module.'/'.$record->id, array_merge(['case_id' => $case->id, 'reference' => $reference, 'client_name' => 'Alan Turner'], $fields, ['status' => 'Completed', 'amount' => '99']))
            ->assertSessionHasNoErrors();
        $record->refresh();
        $this->assertSame($reference, $record->reference, 'Reference is kept on edit.');
        $this->assertSame('Completed', $record->status);
        $this->assertSame(9900, $record->amount_minor);
        $this->assertSame($fields['provider'], $record->data['provider']);
        $this->assertAudited($record);

        // A second referral gets the next number.
        $this->post('/records/'.$module, ['case_id' => $case->id, 'client_name' => 'Alan Turner'])->assertSessionHasNoErrors();
        $this->assertNotSame($reference, $this->latest($module)->reference);
    }
}
