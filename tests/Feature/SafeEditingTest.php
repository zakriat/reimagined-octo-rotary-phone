<?php

namespace Tests\Feature;

use App\Models\CrmRecord;
use App\Models\User;
use App\Support\Portal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Saving over someone else's changes is stopped once, and renaming a firm keeps its cases linked. */
class SafeEditingTest extends TestCase
{
    use RefreshDatabase;

    private User $sara;

    private User $omar;

    protected function setUp(): void
    {
        parent::setUp();
        $this->sara = User::factory()->create(['name' => 'Sara', 'role' => 'admin', 'active' => true]);
        $this->omar = User::factory()->create(['name' => 'Omar', 'role' => 'admin', 'active' => true]);
    }

    private function make(string $module, string $title, array $data = [], array $attrs = []): CrmRecord
    {
        return CrmRecord::create($attrs + ['module' => $module, 'title' => $title, 'status' => 'New', 'created_by' => $this->sara->id, 'data' => $data]);
    }

    private function openedAt(string $url): string
    {
        preg_match('/name="_opened_at" value="(\d+-\w+)"/', $this->get($url)->assertOk()->getContent(), $m);

        return $m[1] ?? $this->fail('No _opened_at on '.$url);
    }

    public function test_a_save_is_stopped_once_when_someone_else_saved_the_case_meanwhile(): void
    {
        $case = $this->make('cases', 'Al', ['client_name' => 'Al', 'phone' => '1', 'city' => 'Leeds'], ['reference' => 'MLD250001']);
        $url = '/records/cases/'.$case->id;
        $form = ['client_name' => 'Al', 'status' => 'New', 'phone' => '1', 'city' => 'Leeds'];
        $opened = $this->actingAs($this->omar)->openedAt($url.'/edit');

        $this->travel(5)->minutes();
        $this->actingAs($this->sara)->put($url, ['phone' => '2', '_opened_at' => $opened] + $form)->assertSessionHasNoErrors();

        $this->actingAs($this->omar)->from($url.'/edit')->put($url, ['city' => 'York', '_opened_at' => $opened] + $form)
            ->assertRedirect($url.'/edit')->assertSessionHasErrors('_opened_at');
        $this->assertStringContainsString('Sara saved this record', session('errors')->first('_opened_at'));
        $this->assertSame(['2', 'Leeds'], [$case->fresh()->data['phone'], $case->fresh()->data['city']]);

        // The page comes back with Omar's typing and the new time, so saving again goes through.
        $page = $this->get($url.'/edit')->assertSee('value="York"', false);
        preg_match('/name="_opened_at" value="(\d+-\w+)"/', $page->getContent(), $m);
        $this->put($url, ['phone' => '2', 'city' => 'York', '_opened_at' => $m[1]] + $form)->assertSessionHasNoErrors();
        $this->assertSame(['2', 'York'], [$case->fresh()->data['phone'], $case->fresh()->data['city']]);
    }

    public function test_every_edit_page_sends_when_it_was_opened(): void
    {
        $this->actingAs($this->sara);
        foreach (['Expert', 'Solicitor', 'Diagnostic Company', 'Rehab Company', 'Insurer'] as $type) {
            $this->openedAt('/records/contacts/'.$this->make('contacts', $type, ['type' => $type, 'name' => $type])->id.'/edit');
        }
        foreach (['rehab' => 'RX0001', 'diagnostics' => 'DX1001'] as $module => $reference) {
            $this->openedAt('/records/'.$module.'/'.$this->make($module, 'Al', ['client_name' => 'Al'], ['reference' => $reference])->id.'/edit');
        }
    }

    public function test_renaming_a_firm_keeps_its_cases_in_the_portal(): void
    {
        $firm = $this->make('contacts', 'Old LLP', ['type' => 'Solicitor', 'name' => 'Old LLP']);
        $open = $this->make('cases', 'A', ['instructing_party' => 'old llp '], ['reference' => 'MLD250001']);
        $archived = $this->make('cases', 'B', ['instructing_party' => 'Old LLP'], ['reference' => 'MLD250002', 'archived_at' => now()]);
        $other = $this->make('cases', 'C', ['instructing_party' => 'Old LLP London'], ['reference' => 'MLD250003']);
        $invoice = $this->make('invoices', 'I', ['instructing_party' => 'Old LLP'], ['reference' => 'INV-1']);
        $partner = User::factory()->create(['role' => 'client', 'portal_type' => 'ip_partner', 'active' => true, 'contact_id' => $firm->id]);
        $updated = $open->updated_at->timestamp;

        $opened = $this->actingAs($this->omar)->openedAt('/records/cases/'.$open->id.'/edit');
        $this->travel(5)->minutes();
        $this->actingAs($this->sara)->put('/records/contacts/'.$firm->id, ['type' => 'Solicitor', 'name' => 'New LLP'])
            ->assertSessionHasNoErrors()->assertSessionHas('success', 'Saved successfully. The new name is also on 2 linked cases.');

        $this->assertSame([$open->id], Portal::caseIds($partner->fresh()));
        $name = fn (CrmRecord $rec) => CrmRecord::withArchived()->find($rec->id)->data['instructing_party'];
        $this->assertSame(['New LLP', 'New LLP', 'Old LLP London', 'Old LLP'], array_map($name, [$open, $archived, $other, $invoice]));
        $this->assertSame($updated, $open->fresh()->updated_at->timestamp);
        $this->assertDatabaseHas('audit_events', ['record_id' => $open->id, 'user_id' => $this->sara->id]);
        // A case page opened before the rename can't put the old name back unseen.
        $this->actingAs($this->omar)->put('/records/cases/'.$open->id, ['client_name' => 'A', 'status' => 'New', 'instructing_party' => 'Old LLP', '_opened_at' => $opened])
            ->assertSessionHasErrors('_opened_at');
        $this->assertSame('New LLP', $name($open));
    }

    public function test_a_shared_firm_name_never_moves_or_mixes_cases(): void
    {
        $firm = $this->make('contacts', 'Twin LLP', ['type' => 'Solicitor', 'name' => 'Twin LLP']);
        $this->make('contacts', 'Twin LLP', ['type' => 'Solicitor', 'name' => 'Twin LLP']);
        $this->make('contacts', 'Taken LLP', ['type' => 'Solicitor', 'name' => 'Taken LLP']);
        $case = $this->make('cases', 'A', ['instructing_party' => 'Twin LLP'], ['reference' => 'MLD250001']);
        $save = fn (string $name) => $this->actingAs($this->sara)->put('/records/contacts/'.$firm->id, ['type' => 'Solicitor', 'name' => $name]);

        $save('Twin LLP')->assertSessionHasNoErrors();
        $this->post('/records/contacts', ['type' => 'Solicitor', 'name' => 'Taken LLP'])->assertSessionHasErrors('name');
        $save('taken llp')->assertSessionHasErrors('name');
        // Changing the type in the same save, or first, doesn't get round it.
        $this->put('/records/contacts/'.$firm->id, ['type' => 'Insurer', 'name' => 'Taken LLP'])->assertSessionHasErrors('name');
        $this->make('cases', 'B', ['instructing_party' => 'Taken LLP'], ['reference' => 'MLD250002']);
        $insurer = $this->make('contacts', 'Taken LLP', ['type' => 'Insurer', 'name' => 'Taken LLP']);
        $login = User::factory()->create(['role' => 'client', 'portal_type' => 'ip_partner', 'active' => true, 'contact_id' => $insurer->id]);
        $this->assertSame([], Portal::caseIds($login));
        $save('Single LLP')->assertSessionHasNoErrors()->assertSessionHas('warning');
        $this->assertSame('Twin LLP', $case->fresh()->data['instructing_party']);
    }
}
