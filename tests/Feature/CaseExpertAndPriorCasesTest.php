<?php

namespace Tests\Feature;

use App\Models\CrmRecord;
use App\Models\User;
use App\Support\PriorCases;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CaseExpertAndPriorCasesTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private int $n = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['role' => 'admin', 'active' => true]);
        $this->actingAs($this->admin);
    }

    private function makeCase(string $name, array $data = [], ?string $ref = null): CrmRecord
    {
        $ref ??= 'MLD26'.str_pad((string) ++$this->n, 4, '0', STR_PAD_LEFT);

        return CrmRecord::create(['module' => 'cases', 'reference' => $ref, 'title' => $name, 'status' => 'Active',
            'data' => array_merge(['reference' => $ref, 'client_name' => $name], $data), 'created_by' => $this->admin->id]);
    }

    private function refs(CrmRecord $case): array
    {
        return PriorCases::for($case)->map(fn ($p) => $p['case']->reference)->sort()->values()->all();
    }

    public function test_prior_cases_need_name_and_date_of_birth_and_name_only_is_possible(): void
    {
        $current = $this->makeCase('Sashikant Mangela', ['client_email' => 'sm@example.test', 'date_of_birth' => '1980-01-02'], 'MLD260100');
        $this->makeCase('sashikant  MANGELA', ['date_of_birth' => '1980-01-02'], 'MLD260101');                              // match
        $this->makeCase('Sashikant Mangela', ['date_of_birth' => '1980-01-02', 'client_email' => 'SM@example.test'], 'MLD260106'); // match + email
        $this->makeCase('Sashikant Mangela', [], 'MLD260102');                                                               // possible: no DOB
        $this->makeCase('S. Mangela', ['client_email' => 'sm@example.test', 'date_of_birth' => '1980-01-02'], 'MLD260103');   // email + DOB only: not shown
        $this->makeCase('Sashikant Mangela', ['date_of_birth' => '1991-05-05'], 'MLD260104');                                // different DOB: not shown
        $this->makeCase('Somebody Else', ['date_of_birth' => '1980-01-02'], 'MLD260105');                                    // DOB only: not shown

        $found = PriorCases::for($current)->mapWithKeys(fn ($p) => [$p['case']->reference => [$p['kind'], $p['reasons']]])->sortKeys()->all();
        $this->assertSame([
            'MLD260101' => ['match', ['Same name', 'Same date of birth']],
            'MLD260102' => ['possible', ['Same name', 'No date of birth']],
            'MLD260106' => ['match', ['Same name', 'Same date of birth', 'Same email']],
        ], $found);
        $this->assertSame('match', PriorCases::for($current)->first()['kind'], 'Confirmed matches are listed first.');

        // A case with no date of birth only ever gets possible matches.
        $noDob = $this->makeCase('Wynne Bridges', [], 'MLD260200');
        $this->makeCase('Wynne Bridges', ['date_of_birth' => '1975-03-03'], 'MLD260201');
        $this->assertSame(['possible'], PriorCases::for($noDob)->pluck('kind')->all());
    }

    public function test_case_details_tab_shows_prior_cases_with_copy_buttons(): void
    {
        $current = $this->makeCase('Sashikant Mangela', ['date_of_birth' => '1980-01-02']);
        $this->makeCase('Sashikant Mangela', ['date_of_birth' => '1980-01-02', 'accident_date' => '2025-05-25',
            'notes' => 'Passenger in a coach that overturned.', 'past_medical_history' => 'Asthma'], 'MLD250205');

        $html = $this->flatHtml('/records/cases/'.$current->id.'/edit');
        foreach (['Prior Case Records Detected', '1 found', '#MLD250205', 'DOB 02/01/1980', 'Accident: 25/05/2025',
            'data-prior-append="notes" data-prior-text="Passenger in a coach that overturned."',
            'data-prior-append="past_medical_history" data-prior-text="Asthma"'] as $expected) {
            $this->assertStringContainsString($expected, $html);
        }
        $this->assertStringNotContainsString('Likely matches – please check', $html);

        $alone = $this->makeCase('Unique Person');
        $this->get('/records/cases/'.$alone->id.'/edit')->assertOk()->assertDontSee('Prior Case Records Detected');
    }

    public function test_expert_card_data_and_unlisted_expert_is_kept(): void
    {
        CrmRecord::create(['module' => 'contacts', 'title' => 'Mr Ahmed Ibrahim Hegab', 'status' => 'Active', 'created_by' => $this->admin->id,
            'data' => ['name' => 'Mr Ahmed Ibrahim Hegab', 'type' => 'Expert', 'speciality' => 'Occupational therapy', 'gmc_number' => '2815455',
                'standard_rate' => 225, 'email' => 'ah@example.test']]);
        $case = $this->makeCase('Jane Doe', ['expert' => 'Mr Ahmed Ibrahim Hegab']);

        $this->get('/records/cases/'.$case->id.'/edit')->assertOk()
            ->assertSee('data-expert-card', false)
            ->assertSee('data-speciality="Occupational therapy"', false)
            ->assertSee('data-gmc="2815455"', false)
            ->assertSee('data-standard-rate="225"', false);

        $legacy = $this->makeCase('John Roe', ['expert' => 'Dr Old Name']);
        $this->assertStringContainsString('<option value="Dr Old Name" selected>Dr Old Name (not in directory) </option>',
            str_replace('(not in directory)</option>', '(not in directory) </option>', $this->flatHtml('/records/cases/'.$legacy->id.'/edit')));
    }

    public function test_expert_is_matched_without_the_title(): void
    {
        foreach (['Mr Mohammed Iqbal', 'Dr Sam Lee', 'Mr Sam Lee'] as $name) {
            CrmRecord::create(['module' => 'contacts', 'title' => $name, 'status' => 'Active', 'created_by' => $this->admin->id, 'data' => ['name' => $name, 'type' => 'Expert']]);
        }
        foreach (['Mohammed Iqbal', 'Dr. mohammed  iqbal'] as $saved) {
            $html = $this->flatHtml('/records/cases/'.$this->makeCase('Jane Doe', ['expert' => $saved])->id.'/edit');
            $this->assertStringContainsString('<option value="Mr Mohammed Iqbal" selected', $html);
            $this->assertStringNotContainsString('not in directory)', $html);
        }
        // Two experts that differ only by title: nobody is guessed. "TBC" isn't a missing expert.
        $this->assertStringContainsString('Sam Lee (not in directory)', $this->flatHtml('/records/cases/'.$this->makeCase('A B', ['expert' => 'Sam Lee'])->id.'/edit'));
        $this->assertStringNotContainsString('not in directory)', $this->flatHtml('/records/cases/'.$this->makeCase('C D', ['expert' => 'TBC'])->id.'/edit'));

        $this->get('/records/cases?field=expert&q='.urlencode('Mr Mohammed Iqbal'))->assertOk()->assertSee('Jane Doe');
    }

    public function test_rehab_form_keeps_its_expert(): void
    {
        CrmRecord::create(['module' => 'contacts', 'title' => 'Mr Qamar Lodhi', 'status' => 'Active', 'created_by' => $this->admin->id, 'data' => ['name' => 'Mr Qamar Lodhi', 'type' => 'Expert']]);
        foreach (['Qamar Lodhi' => ['Mr Qamar Lodhi', 'Mr Qamar Lodhi'], 'Dr Gone Away' => ['Dr Gone Away', 'Dr Gone Away (not in directory)'], 'TBC' => ['TBC', 'TBC']] as $saved => [$value, $label]) {
            $rehab = CrmRecord::create(['module' => 'rehab', 'title' => 'Al', 'status' => 'Requested', 'created_by' => $this->admin->id, 'data' => ['client_name' => 'Al', 'expert' => $saved]]);
            $html = $this->flatHtml('/records/rehab/'.$rehab->id.'/edit');
            $this->assertMatchesRegularExpression('/<option value="'.$value.'" selected\s*>'.preg_quote($label, '/').'<\/option>/', $html);
        }
    }

    /** Page HTML with runs of whitespace collapsed, so checks don't depend on how the Blade file is line-wrapped. */
    private function flatHtml(string $url): string
    {
        $response = $this->get($url);
        $response->assertOk();

        return preg_replace('/\s+/', ' ', $response->getContent());
    }
}
