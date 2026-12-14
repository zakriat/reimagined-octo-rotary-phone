<?php

namespace Tests\Feature;

use App\Models\CrmRecord;
use App\Models\User;
use App\Support\PriorCases;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Prior-case matching scores name, date of birth, phone, claim (IP ref / accident), postcode and email. */
class SmartPriorCasesTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['role' => 'admin', 'active' => true]);
        $this->actingAs($this->admin);
    }

    private function makeCase(string $ref, string $name, array $data = []): CrmRecord
    {
        return CrmRecord::create(['module' => 'cases', 'reference' => $ref, 'title' => $name, 'status' => 'New',
            'data' => array_merge(['reference' => $ref, 'client_name' => $name], $data), 'created_by' => $this->admin->id]);
    }

    /** @return array<string, array{0: string, 1: list<string>}> ref => [kind, reasons] */
    private function found(CrmRecord $case): array
    {
        return PriorCases::for($case)->mapWithKeys(fn ($p) => [$p['case']->reference => [$p['kind'], $p['reasons']]])->sortKeys()->all();
    }

    private function harwider(): array
    {
        $claim = ['accident_date' => '2024-06-28', 'ip_reference' => 'EX/AB/000162/1', 'instructing_party' => 'Excellum Legal Solicitors', 'postcode' => 'LE4 9WT'];

        return [
            $this->makeCase('MLD250155', 'Harwider Singh', $claim + ['date_of_birth' => '1991-08-13', 'phone' => '07448184805 - 07440012345']),
            $this->makeCase('MLD250163', 'Harwinder Singh', $claim + ['date_of_birth' => '1985-08-13', 'phone' => '07448184805 and 07440012345']),
            $this->makeCase('MLD250183', 'Harwider Singh', $claim + ['date_of_birth' => '1985-08-13', 'phone' => '07448184805']),
            $this->makeCase('RX0002', 'Harwider Singh', $claim + ['date_of_birth' => '1985-08-13', 'phone' => '0744 818 4805', 'client_email' => 'jan@simplytherapy.co.uk']),
            $this->makeCase('MLD250238', 'Mr Harwinder Singh', array_diff_key($claim, ['postcode' => 1]) + ['date_of_birth' => '1985-08-13', 'phone' => '+44 7448 184805']),
        ];
    }

    public function test_every_harwider_case_finds_the_other_four(): void
    {
        $cases = $this->harwider();
        foreach ($cases as $case) {
            $others = collect($cases)->reject(fn ($c) => $c->is($case))->pluck('reference')->sort()->values()->all();
            $this->assertSame($others, array_keys($this->found($case)), $case->reference);
        }
    }

    public function test_spelling_difference_with_same_dob_and_claim_is_a_match_with_reasons(): void
    {
        [, $mld163, $mld183] = $this->harwider();
        [$kind, $reasons] = $this->found($mld183)['MLD250163'];
        $this->assertSame('match', $kind);
        $this->assertContains('Name spelt differently (Harwinder Singh)', $reasons);
        $this->assertContains('Same date of birth', $reasons);
        $this->assertContains('Same phone', $reasons);
        $this->assertContains('Same claim (IP ref)', $reasons);
        $this->assertContains('Same postcode', $reasons);
    }

    public function test_dob_typo_is_a_likely_match_that_shows_both_dates(): void
    {
        [$mld155, , $mld183] = $this->harwider();
        [$kind, $reasons] = $this->found($mld183)['MLD250155'];
        $this->assertSame('possible', $kind);
        $this->assertContains('DOB differs (13/08/1991 vs 13/08/1985)', $reasons);
        $this->assertContains('Same phone', $reasons);

        [$kind] = $this->found($mld155)['MLD250183'];
        $this->assertSame('possible', $kind, 'A DOB conflict always needs checking.');
    }

    public function test_title_punctuation_and_name_order_are_ignored(): void
    {
        $a = $this->makeCase('MLD250001', "Mrs Siobhan O'Neill", ['date_of_birth' => '1970-02-01']);
        $this->makeCase('MLD250002', 'oneill siobhan', ['date_of_birth' => '1970-02-01']);
        $this->assertSame(['MLD250002' => ['match', ['Same name', 'Same date of birth']]], $this->found($a));
    }

    public function test_misspelt_surname_is_found_through_the_phone_number(): void
    {
        $a = $this->makeCase('MLD250001', 'Mohammed Rashid', ['date_of_birth' => '1980-01-01', 'phone' => '07700 900123']);
        $this->makeCase('MLD250002', 'Mohammed Rasheed', ['date_of_birth' => '1980-01-01', 'phone' => '07700900123']);
        $this->assertSame('match', $this->found($a)['MLD250002'][0] ?? null);
    }

    public function test_different_people_stay_hidden(): void
    {
        $a = $this->makeCase('MLD250001', 'John Smith', ['date_of_birth' => '1980-01-01', 'phone' => '07700900123', 'postcode' => 'M1 1AA']);
        $this->makeCase('MLD250002', 'John Smith', ['date_of_birth' => '1962-07-30']);                                   // other DOB, nothing else
        $this->makeCase('MLD250003', 'John Smith', ['date_of_birth' => '1980-01-02']);                                   // near DOB, nothing else
        $this->makeCase('MLD250004', 'Jane Smith', ['date_of_birth' => '1980-01-01', 'phone' => '07700900123']);       // family: other name
        $this->makeCase('MLD250005', 'Jon Smyth', ['date_of_birth' => '1975-05-05', 'postcode' => 'M1 1AA']);          // similar name, other DOB
        $this->assertSame([], $this->found($a));
    }

    public function test_similar_name_and_dob_without_other_evidence_is_only_likely(): void
    {
        $a = $this->makeCase('MLD250001', 'Harwider Singh', ['date_of_birth' => '1985-08-13']);
        $this->makeCase('MLD250002', 'Harwinder Singh', ['date_of_birth' => '1985-08-13']);
        $this->assertSame('possible', $this->found($a)['MLD250002'][0]);
    }

    public function test_missing_dob_with_phone_and_claim_is_a_match(): void
    {
        $a = $this->makeCase('MLD250001', 'Wynne Bridges', ['phone' => '07700900123', 'ip_reference' => 'AB/1']);
        $this->makeCase('MLD250002', 'Wynne Bridges', ['date_of_birth' => '1975-03-03', 'phone' => '07700 900 123', 'ip_reference' => 'ab/1']);
        $this->makeCase('MLD250003', 'Wynne Bridges', []);
        $found = $this->found($a);
        $this->assertSame('match', $found['MLD250002'][0]);
        $this->assertSame(['possible', ['Same name', 'No date of birth']], $found['MLD250003']);
    }

    public function test_case_page_shows_likely_matches_with_reasons(): void
    {
        [, , $mld183] = $this->harwider();
        $html = preg_replace('/\s+/', ' ', $this->get('/records/cases/'.$mld183->id.'/edit')->assertOk()->getContent());
        $this->assertStringContainsString('3 found', $html);
        $this->assertStringContainsString('1 likely', $html);
        $this->assertStringContainsString('Likely matches – please check', $html);
    }

    public function test_card_shows_one_matched_line_and_differences_next_to_their_field(): void
    {
        [, , $mld183] = $this->harwider();
        $found = PriorCases::for($mld183)->keyBy(fn ($p) => $p['case']->reference);
        $this->assertSame(['date of birth', 'phone', 'IP ref', 'postcode'], $found['MLD250163']['matched']);
        $this->assertSame('similar', $found['MLD250163']['name']);
        $this->assertSame('differs', $found['MLD250155']['dob']);
        $this->assertSame(['phone', 'IP ref', 'postcode'], $found['MLD250155']['matched']);

        $html = preg_replace('/\s+/', ' ', $this->get('/records/cases/'.$mld183->id.'/edit')->assertOk()->getContent());
        $this->assertStringNotContainsString('class="prior-reason"', $html, 'No tag row.');
        $this->assertStringNotContainsString('Same name', $html);
        $this->assertStringContainsString('Matched on: date of birth · phone · IP ref · postcode', $html);
        $this->assertStringContainsString('Matched on: phone · IP ref · postcode', $html);
        $this->assertStringContainsString('<span class="prior-spelling">· spelt differently</span>', $html);
        $this->assertStringContainsString('<span class="prior-dob is-differs">DOB 13/08/1991 ≠ 13/08/1985 (this case)</span>', $html);
        $this->assertStringContainsString('<span class="prior-dob is-same">DOB 13/08/1985 ✓</span>', $html);
    }

    public function test_long_case_history_is_cut_with_show_more(): void
    {
        $a = $this->makeCase('MLD250001', 'Ganesh Thakur', ['date_of_birth' => '1982-03-14']);
        $this->makeCase('MLD250002', 'Ganesh Thakur', ['date_of_birth' => '1982-03-14', 'notes' => str_repeat('The claimant was a passenger. ', 20)]);
        $this->makeCase('MLD250003', 'Ganesh Thakur', ['date_of_birth' => '1982-03-14', 'notes' => 'Short history.']);

        $html = $this->get('/records/cases/'.$a->id.'/edit')->assertOk()->getContent();
        $this->assertSame(1, substr_count($html, 'data-prior-more aria-expanded'), 'Only the long history gets Show more.');
        $this->assertStringContainsString('Matched on: date of birth', $html);
    }
}
