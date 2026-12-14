<?php

namespace Tests\Feature;

use App\Models\CrmRecord;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Uploaded Case Documents: the 44 old-CRM document types, with "Other → Please specify". */
class CaseDocumentTypeTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private CrmRecord $case;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->admin = User::factory()->create(['role' => 'admin', 'active' => true]);
        $this->actingAs($this->admin);
        $this->case = CrmRecord::create(['module' => 'cases', 'reference' => 'MLD260500', 'title' => 'Robbie Flynn', 'status' => 'Active',
            'created_by' => $this->admin->id, 'data' => ['reference' => 'MLD260500', 'client_name' => 'Robbie Flynn']]);
    }

    private function flat(string $url): string
    {
        $response = $this->get($url);
        $response->assertOk();

        return preg_replace('/\s+/', ' ', $response->getContent());
    }

    public function test_list_has_all_44_old_types_with_other_last(): void
    {
        $types = config('crm_lists.case_document_types');
        $this->assertCount(44, $types);
        $this->assertSame('Other', end($types));
        foreach (['Instruction Letter from IP', 'Part 35 Response', 'X-Rays', 'Remittance Receipt', "Engineer's Report", 'Addendum'] as $type) {
            $this->assertContains($type, $types);
        }
        // Expert Documents keep their own, separate list.
        $this->assertNotContains('GP Records', config('crm_lists.expert_document_types'));
        $this->assertSame('Medical Report', config('crm_lists.expert_document_types')[0]);
    }

    public function test_documents_tab_shows_the_type_dropdown_with_other_box(): void
    {
        $html = $this->flat('/records/cases/'.$this->case->id.'/edit');
        $this->assertStringContainsString('name="document_type"', $html);
        $this->assertStringContainsString('name="document_type_other"', $html);
        $this->assertStringContainsString('<option value="GP Records"', $html);
        $this->assertStringContainsString('<option value="X-Rays"', $html);
    }

    public function test_upload_saves_a_listed_type(): void
    {
        $this->post('/cases/'.$this->case->id.'/documents', [
            'document' => UploadedFile::fake()->create('gp.pdf', 20, 'application/pdf'),
            'document_type' => 'GP Records',
            'document_type_other' => 'ignored',
        ])->assertRedirect();

        $doc = DB::table('documents')->first();
        $this->assertSame('GP Records', $doc->category);
        $this->assertNull($doc->category_other);
    }

    public function test_upload_saves_and_shows_a_custom_other_type(): void
    {
        $this->post('/cases/'.$this->case->id.'/documents', [
            'document' => UploadedFile::fake()->create('cnf.pdf', 20, 'application/pdf'),
            'document_type' => 'Other',
            'document_type_other' => 'Claim Notification Form',
        ])->assertRedirect();

        $doc = DB::table('documents')->first();
        $this->assertSame('Other', $doc->category);
        $this->assertSame('Claim Notification Form', $doc->category_other);

        $html = $this->flat('/records/cases/'.$this->case->id.'/edit');
        $this->assertStringContainsString('cnf.pdf', $html);
        $this->assertStringContainsString('· Claim Notification Form', $html);
    }

    public function test_upload_rejects_a_type_not_on_the_list(): void
    {
        $this->post('/cases/'.$this->case->id.'/documents', [
            'document' => UploadedFile::fake()->create('x.pdf', 20, 'application/pdf'),
            'document_type' => 'Made Up Type',
        ])->assertSessionHasErrors('document_type');
        $this->assertSame(0, DB::table('documents')->count());
    }

    public function test_type_can_be_changed_and_reopens_with_custom_text(): void
    {
        $id = DB::table('documents')->insertGetId(['case_id' => $this->case->id, 'user_id' => $this->admin->id, 'name' => 'old.pdf',
            'path' => 'case-documents/old.pdf', 'category' => 'Medical Records', 'created_at' => now(), 'updated_at' => now()]);

        $this->patch('/documents/'.$id, ['document_type' => 'Other', 'document_type_other' => 'Notes from the client'])->assertRedirect();
        $doc = DB::table('documents')->find($id);
        $this->assertSame('Other', $doc->category);
        $this->assertSame('Notes from the client', $doc->category_other);

        $html = $this->flat('/records/cases/'.$this->case->id.'/edit');
        $this->assertMatchesRegularExpression('/name="document_type_other"[^>]*value="Notes from the client"/', $html);

        // Back to a listed type: the custom text is cleared.
        $this->patch('/documents/'.$id, ['document_type' => 'MRI Scan'])->assertRedirect();
        $doc = DB::table('documents')->find($id);
        $this->assertSame('MRI Scan', $doc->category);
        $this->assertNull($doc->category_other);
    }

    public function test_other_without_text_shows_other(): void
    {
        DB::table('documents')->insert(['case_id' => $this->case->id, 'user_id' => $this->admin->id, 'name' => 'misc.pdf',
            'path' => 'case-documents/misc.pdf', 'category' => 'Other', 'created_at' => now(), 'updated_at' => now()]);

        $this->assertStringContainsString('misc.pdf</strong><small>', $this->flat('/records/cases/'.$this->case->id.'/edit'));
        $this->assertStringContainsString('· Other</small>', $this->flat('/records/cases/'.$this->case->id.'/edit'));
    }
}
