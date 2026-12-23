<?php

namespace Tests\Feature;

use App\Models\CrmRecord;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** The eye button previews a document in a pop-up; Word files are turned into PDF by Gotenberg first. */
class DocumentPreviewTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private CrmRecord $case;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        config(['services.gotenberg.url' => 'https://gotenberg.test', 'services.gotenberg.username' => null]);
        $this->admin = User::factory()->create(['role' => 'admin', 'active' => true]);
        $this->actingAs($this->admin);
        $this->case = CrmRecord::create(['module' => 'cases', 'reference' => 'MLD250183', 'title' => 'Harwider Singh', 'status' => 'Active',
            'created_by' => $this->admin->id, 'data' => ['reference' => 'MLD250183', 'client_name' => 'Harwider Singh']]);
    }

    private function doc(string $name, string $bytes = 'PK fake word file'): int
    {
        $path = 'case-documents/'.$this->case->id.'/'.$name;
        Storage::disk('local')->put($path, $bytes);

        return DB::table('documents')->insertGetId(['case_id' => $this->case->id, 'user_id' => $this->admin->id, 'name' => $name,
            'path' => $path, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_word_document_is_shown_as_pdf_and_the_conversion_is_kept(): void
    {
        Http::fake(['gotenberg.test/*' => Http::response('%PDF-1.7 converted', 200)]);
        $id = $this->doc('Harwinder_Singh_13-08-1985.docx');

        $first = $this->get('/documents/'.$id.'/view')->assertOk();
        $this->assertSame('application/pdf', $first->headers->get('Content-Type'));
        $this->assertStringContainsString('inline', $first->headers->get('Content-Disposition'));
        $this->assertStringContainsString('Harwinder_Singh_13-08-1985.pdf', $first->headers->get('Content-Disposition'));
        $this->assertSame('%PDF-1.7 converted', $first->streamedContent());

        $this->get('/documents/'.$id.'/view')->assertOk();
        Http::assertSentCount(1);
        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/forms/libreoffice/convert'));
    }

    public function test_failed_conversion_shows_a_message_with_download_link(): void
    {
        Http::fake(['gotenberg.test/*' => Http::response('boom', 500)]);
        $id = $this->doc('letter.docx');

        $this->get('/documents/'.$id.'/view')->assertOk()
            ->assertHeader('Content-Type', 'text/html; charset=UTF-8')
            ->assertSee("This document can't be shown here", false)
            ->assertSee('href="/documents/'.$id.'"', false);
        $this->assertSame([], Storage::disk('local')->files('previews'));
    }

    public function test_pdf_is_shown_as_it_is_without_conversion(): void
    {
        Http::fake();
        $id = $this->doc('instruction-letter-RX0002.pdf', '%PDF-1.4 original');

        $this->assertSame('%PDF-1.4 original', $this->get('/documents/'.$id.'/view')->assertOk()->streamedContent());
        Http::assertNothingSent();
    }

    public function test_eye_button_opens_the_viewer_for_previewable_files_only(): void
    {
        $this->doc('report.docx');
        $this->doc('report.pdf');
        $this->doc('scan.png');
        $this->doc('email.msg');

        $html = $this->get('/records/cases/'.$this->case->id.'/edit')->assertOk()->getContent();
        $this->assertSame(3, substr_count($html, 'data-doc-view='), 'docx, pdf and png open in the viewer');
        $this->assertStringContainsString('data-doc-view="report.docx" data-doc-converted', $html);
        $this->assertStringContainsString('id="docViewer"', $html);
    }

    public function test_downloading_a_document_whose_file_is_missing_goes_back_with_a_message(): void
    {
        $id = $this->doc('lost.pdf');
        $page = '/records/cases/'.$this->case->id.'/edit?tab=documents';
        $this->get('/documents/'.$id)->assertOk();
        Storage::disk('local')->delete('case-documents/'.$this->case->id.'/lost.pdf');

        $this->from($page)->get('/documents/'.$id)->assertRedirect($page)->assertSessionHas('error');
        $this->get($page)->assertOk()->assertSee('The file for “lost.pdf” is missing');

        $contact = CrmRecord::create(['module' => 'contacts', 'title' => 'Dr A', 'created_by' => $this->admin->id,
            'data' => ['type' => 'Expert', 'name' => 'Dr A', 'compliance_documents' => [['check' => 'CV', 'name' => 'cv.pdf', 'path' => 'contact-documents/gone.pdf']]]]);
        $this->from('/records/contacts/'.$contact->id)->get('/contacts/'.$contact->id.'/documents/0')
            ->assertRedirect('/records/contacts/'.$contact->id)->assertSessionHas('error');
    }

    public function test_deleting_a_document_removes_its_preview(): void
    {
        Http::fake(['gotenberg.test/*' => Http::response('%PDF-1.7 converted', 200)]);
        $id = $this->doc('letter.docx');
        $this->get('/documents/'.$id.'/view')->assertOk();
        $this->assertCount(1, Storage::disk('local')->files('previews'));

        $this->delete('/documents/'.$id)->assertRedirect();
        $this->assertSame([], Storage::disk('local')->files('previews'));
    }
}
