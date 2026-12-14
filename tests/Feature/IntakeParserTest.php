<?php

namespace Tests\Feature;

use App\Services\Intake\AiExtractor;
use App\Services\Intake\DocumentReader;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;
use ZipArchive;

/** Email tracker reading: heavy PDFs, long scans, Word conversions in parallel, protected files, tracked changes. */
class IntakeParserTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        config(['services.gotenberg.url' => null]);
    }

    private function fixture(string $name): string
    {
        return (string) file_get_contents(base_path('tests/Fixtures/intake/'.$name));
    }

    /** A one-page PDF with a line of text and a large (but well compressed) picture. */
    private function pdfWithBigPicture(int $pictureBytes): string
    {
        $image = gzcompress(str_repeat("\0", $pictureBytes), 9);
        $text = "BT /F1 12 Tf 72 700 Td (Claimant Jonathan Smith) Tj ET\nq 100 0 0 100 72 500 cm /Im1 Do Q";
        $objects = [
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> /XObject << /Im1 6 0 R >> >> >>',
            "<< /Length ".strlen($text)." >>\nstream\n{$text}\nendstream",
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
            "<< /Type /XObject /Subtype /Image /Width 4000 /Height ".intdiv($pictureBytes, 4000)." /ColorSpace /DeviceGray /BitsPerComponent 8 /Filter /FlateDecode /Length ".strlen($image)." >>\nstream\n{$image}\nendstream",
        ];
        $pdf = "%PDF-1.4\n";
        $offsets = [];
        foreach ($objects as $i => $body) {
            $offsets[] = strlen($pdf);
            $pdf .= ($i + 1)." 0 obj\n{$body}\nendobj\n";
        }
        $xref = strlen($pdf);
        $pdf .= "xref\n0 ".(count($objects) + 1)."\n0000000000 65535 f \n";
        foreach ($offsets as $o) {
            $pdf .= sprintf("%010d 00000 n \n", $o);
        }

        return $pdf."trailer\n<< /Size ".(count($objects) + 1)." /Root 1 0 R >>\nstartxref\n{$xref}\n%%EOF";
    }

    private function docx(string $body, ?string $footnotes = null): string
    {
        $tmp = tempnam(sys_get_temp_dir(), 'docx');
        $zip = new ZipArchive;
        $zip->open($tmp, ZipArchive::OVERWRITE);
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"/>');
        $zip->addFromString('word/document.xml', '<?xml version="1.0"?><w:document xmlns:w="w"><w:body>'.$body.'</w:body></w:document>');
        if ($footnotes !== null) {
            $zip->addFromString('word/footnotes.xml', '<?xml version="1.0"?><w:footnotes xmlns:w="w">'
                .'<w:footnote w:type="separator" w:id="-1"><w:p><w:r><w:t>----</w:t></w:r></w:p></w:footnote>'
                .'<w:footnote w:id="1"><w:p><w:r><w:t>'.$footnotes.'</w:t></w:r></w:p></w:footnote></w:footnotes>');
        }
        $zip->close();
        $bytes = (string) file_get_contents($tmp);
        unlink($tmp);

        return $bytes;
    }

    public function test_pdf_pictures_are_not_held_in_memory_while_reading_text(): void
    {
        ini_set('memory_limit', '512M'); // room to build the test file; the reading itself is measured below
        $pdf = $this->pdfWithBigPicture(24 * 1024 * 1024);
        gc_collect_cycles();
        memory_reset_peak_usage();
        $before = memory_get_usage();
        $part = app(DocumentReader::class)->read($pdf, 'bundle.pdf')[0];
        $used = memory_get_peak_usage() - $before;

        $this->assertStringContainsString('Jonathan Smith', $part['text']);
        $this->assertLessThan(12 * 1024 * 1024, $used, 'A 24 MB picture must not be decoded and kept.');
    }

    public function test_long_scans_send_as_many_pages_as_the_budget_allows(): void
    {
        config(['services.gotenberg.url' => 'https://gotenberg.example.test']);
        Http::fake(['gotenberg.example.test/*' => Http::response('%PDF-1.7 cut', 200)]);
        $scan = ['name' => 'bundle.pdf', 'label' => 'PDF', 'depth' => 0, 'email' => null, 'text' => '', 'pdf' => '%PDF-1.4 scan', 'pages' => 103, 'images' => []];

        [$content, $notes] = app(AiExtractor::class)->buildContent([$scan]);

        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), '/forms/pdfengines/split') && str_contains($r->body(), '1-'.AiExtractor::PAGE_BUDGET));
        $this->assertSame('file', $content[1]['type']);
        $this->assertContains('“bundle.pdf” is a 103-page scan: the AI read pages 1–'.AiExtractor::PAGE_BUDGET.'.', $notes);
    }

    public function test_short_scans_are_sent_whole(): void
    {
        $scan = ['name' => 'scan.pdf', 'label' => 'PDF', 'depth' => 0, 'email' => null, 'text' => '', 'pdf' => '%PDF-1.4 scan', 'pages' => 30, 'images' => []];
        [$content, $notes] = app(AiExtractor::class)->buildContent([$scan]);

        $this->assertSame('data:application/pdf;base64,'.base64_encode('%PDF-1.4 scan'), $content[1]['file']['file_data']);
        $this->assertSame([], $notes);
    }

    public function test_every_word_attachment_in_an_email_is_converted_in_one_batch(): void
    {
        config(['services.gotenberg.url' => 'https://gotenberg.example.test', 'services.gotenberg.username' => 'gb-user', 'services.gotenberg.password' => 'gb-pass']);
        Http::fake(['gotenberg.example.test/*' => Http::response('%PDF-1.7 converted', 200)]);
        $attach = fn ($name, $bytes) => "--b\r\nContent-Type: application/octet-stream; name=\"{$name}\"\r\nContent-Disposition: attachment; filename=\"{$name}\"\r\nContent-Transfer-Encoding: base64\r\n\r\n".chunk_split(base64_encode($bytes))."\r\n";
        $eml = "From: Harris & Co <cases@harris.test>\r\nTo: services@mldoctors.test\r\nSubject: New instruction\r\nDate: Mon, 14 Dec 2026 10:00:00 +0000\r\nMIME-Version: 1.0\r\nContent-Type: multipart/mixed; boundary=\"b\"\r\n\r\n"
            ."--b\r\nContent-Type: text/plain\r\n\r\nPlease see attached.\r\n"
            .$attach('letter.doc', $this->fixture('letter.doc')).$attach('letterhead.docx', $this->fixture('letterhead.docx')).$attach('letter.odt', $this->fixture('letter.odt'))."--b--\r\n";

        $parts = app(DocumentReader::class)->read($eml, 'instruction.eml');

        $this->assertCount(4, $parts);
        foreach (array_slice($parts, 1) as $part) {
            $this->assertSame('%PDF-1.7 converted', $part['pdf'], $part['name']);
            $this->assertStringContainsString('Jonathan', $part['text']);
        }
        Http::assertSentCount(3);
        Http::assertSent(fn (HttpRequest $r) => $r->hasHeader('Authorization', 'Basic '.base64_encode('gb-user:gb-pass')));
    }

    public function test_when_conversion_fails_word_header_pictures_and_warnings_still_apply(): void
    {
        config(['services.gotenberg.url' => 'https://gotenberg.example.test']);
        Http::fake(['gotenberg.example.test/*' => Http::response('down', 503)]);
        $part = app(DocumentReader::class)->read($this->fixture('letterhead.docx'), 'letterhead.docx')[0];
        $this->assertNull($part['pdf']);
        $this->assertStringContainsString('Jonathan Peter Smith', $part['text']);
    }

    public function test_password_protected_word_file_says_so(): void
    {
        $u16 = fn (string $s) => implode("\0", str_split($s))."\0";
        $bytes = "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1".str_repeat("\0", 500).$u16('EncryptionInfo').str_repeat("\0", 40).$u16('EncryptedPackage').str_repeat("\0", 600);

        $part = app(DocumentReader::class)->read($bytes, 'letter.docx')[0];

        $this->assertSame('Password-protected Word file', $part['label']);
        $this->assertSame(['This Word file is password-protected, so it can’t be read. Ask the sender for a copy without a password.'], $part['warnings']);
    }

    public function test_deleted_tracked_changes_are_left_out_and_footnotes_are_read(): void
    {
        $body = '<w:p><w:r><w:t xml:space="preserve">Claimant: </w:t></w:r>'
            .'<w:del w:id="1" w:author="x"><w:r><w:delText>Jon Smyth</w:delText></w:r></w:del>'
            .'<w:ins w:id="2" w:author="x"><w:r><w:t>Jonathan Smith</w:t></w:r></w:ins></w:p>'
            .'<w:p><w:moveFrom w:id="3" w:author="x"><w:r><w:t>Moved away text</w:t></w:r></w:moveFrom></w:p>';
        $part = app(DocumentReader::class)->read($this->docx($body, 'Accident date 28/06/2024'), 'letter.docx')[0];

        $this->assertStringContainsString('Claimant: Jonathan Smith', $part['text']);
        $this->assertStringNotContainsString('Jon Smyth', $part['text']);
        $this->assertStringNotContainsString('Moved away text', $part['text']);
        $this->assertStringContainsString("FOOTNOTES:\nAccident date 28/06/2024", $part['text']);
        $this->assertStringNotContainsString('----', $part['text']);
    }
}
