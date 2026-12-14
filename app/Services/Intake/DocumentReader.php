<?php

namespace App\Services\Intake;

use Hfig\MAPI\MapiMessageFactory;
use Hfig\MAPI\Message\Message as MapiMessage;
use Hfig\MAPI\OLE\Pear\DocumentFactory;
use Illuminate\Support\Str;
use Smalot\PdfParser\Config as PdfConfig;
use Smalot\PdfParser\Parser as PdfParser;
use Throwable;
use ZBateson\MailMimeParser\Header\AddressHeader;
use ZBateson\MailMimeParser\Header\DateHeader;
use ZBateson\MailMimeParser\Message as MimeMessage;
use ZipArchive;

/**
 * Turns a dropped file into "parts" the AI can read: text, a PDF of the pages, or pictures.
 * Emails (.eml and Outlook .msg) are opened up and each attachment becomes its own part.
 * Everything runs in plain PHP, so it works on shared hosting; Gotenberg (if set up) adds
 * a PDF of Word/RTF/ODT files so letterheads drawn as pictures can be read as well.
 *
 * A part is an array:
 *   name, type (detected extension), label, size, depth (0 = the dropped file),
 *   email (null or from/to/cc/subject/date), text, pdf (binary or null), pages (int or null),
 *   images (list of [mime, bytes]), warnings (list of strings), raw (bytes, attachments only)
 */
class DocumentReader
{
    public const MAX_DEPTH = 3;

    public const MAX_ATTACHMENTS = 25;

    public const MAX_TEXT = 200000;

    private const VISION_IMAGES = ['jpg' => 'image/jpeg', 'png' => 'image/png', 'gif' => 'image/gif', 'webp' => 'image/webp'];

    private const LABELS = [
        'eml' => 'Email', 'msg' => 'Outlook email', 'pdf' => 'PDF', 'doc' => 'Word 97–2003', 'docx' => 'Word',
        'rtf' => 'Rich text', 'odt' => 'OpenDocument text', 'xls' => 'Excel 97–2003', 'xlsx' => 'Excel',
        'jpg' => 'JPEG image', 'png' => 'PNG image', 'gif' => 'GIF image', 'webp' => 'WebP image', 'tiff' => 'TIFF image',
        'bmp' => 'Bitmap image', 'heic' => 'iPhone photo (HEIC)', 'txt' => 'Text', 'csv' => 'CSV', 'html' => 'Web page',
        'pptx' => 'PowerPoint', 'winmail' => 'Outlook winmail.dat', 'locked' => 'Password-protected file', 'bin' => 'Unknown file',
    ];

    /** Word/ODT/TIFF files waiting for their PDF: part index => [bytes, filename, extension]. */
    private array $toConvert = [];

    public function __construct(private Gotenberg $gotenberg) {}

    /** @return list<array> the dropped file first, then any attachments found inside it */
    public function read(string $bytes, string $filename): array
    {
        $parts = [];
        $this->toConvert = [];
        $this->readInto($parts, $bytes, $filename, 0);

        // Every file that needs a PDF is converted at the same time, then finished off.
        $pdfs = $this->gotenberg->toPdfMany($this->toConvert);
        $this->toConvert = [];
        foreach ($parts as $i => &$part) {
            if (array_key_exists($i, $pdfs)) {
                $part['pdf'] = $pdfs[$i];
            }
            $this->finish($part);
        }
        unset($part);

        return $parts;
    }

    /** What depends on whether a PDF was made: fallback pictures and warnings. */
    private function finish(array &$part): void
    {
        $fallback = $part['fallback_images'] ?? [];
        $docUnreadable = $part['doc_unreadable'] ?? false;
        unset($part['fallback_images'], $part['doc_unreadable']);
        if ($part['type'] === 'docx' && ! $part['pdf']) {
            // Letterheads drawn as pictures: without the PDF, send the header pictures themselves.
            $part['images'] = array_merge($part['images'], $fallback);
        }
        if ($docUnreadable) {
            $part['warnings'][] = $part['pdf'] ? 'Text read from the converted pages only.' : 'This old Word file could not be read (it may be password-protected).';
        }
        if ($part['type'] === 'tiff' && ! $part['pdf']) {
            $part['warnings'][] = 'TIFF scans need the conversion server (Gotenberg), which isn’t available, so this file is stored only.';
        }
        if ($part['text'] === '' && ! $part['pdf'] && ! $part['images'] && ! $part['warnings'] && $part['type'] !== 'eml' && $part['type'] !== 'msg') {
            $part['warnings'][] = 'No readable text was found in this file.';
        }
    }

    /** Asks for a PDF of this part; it arrives in read() once every file has been looked at. */
    private function convertLater(array $part, string $bytes, string $extension): void
    {
        $this->toConvert[$part['index']] = [$bytes, $part['name'], $extension];
    }

    private function readInto(array &$parts, string $bytes, string $filename, int $depth): void
    {
        $type = self::detect($bytes, $filename);
        $part = [
            'name' => self::cleanName($filename, $type),
            'type' => $type,
            'label' => self::LABELS[$type] ?? strtoupper($type),
            'size' => strlen($bytes),
            'depth' => $depth,
            'email' => null,
            'text' => '',
            'pdf' => null,
            'pages' => null,
            'images' => [],
            'warnings' => [],
            'raw' => $depth > 0 ? $bytes : null,
            'index' => count($parts),
        ];
        $index = count($parts);
        $parts[] = &$part;
        $children = [];

        try {
            match ($type) {
                'eml' => $children = $this->readEml($part, $bytes),
                'msg' => $children = $this->readMsg($part, $bytes),
                'pdf' => $this->readPdf($part, $bytes),
                'docx' => $this->readDocx($part, $bytes),
                'doc' => $this->readDoc($part, $bytes),
                'odt' => $this->readOdt($part, $bytes),
                'rtf' => $part['text'] = self::rtfToText($bytes),
                'xlsx' => $part['text'] = self::xlsxText($bytes),
                'xls' => $part['warnings'][] = 'Old Excel (.xls) files are stored but not read. Save it as .xlsx to have it read.',
                'pptx' => $part['text'] = self::zipXmlText($bytes, '#^ppt/slides/slide\d+\.xml$#'),
                'txt', 'csv' => $part['text'] = self::toUtf8($bytes),
                'html' => $part['text'] = self::htmlToText(self::toUtf8($bytes)),
                'jpg', 'png', 'gif', 'webp', 'bmp' => $this->readImage($part, $bytes),
                'tiff' => $this->readTiff($part, $bytes),
                'heic' => $part['warnings'][] = 'iPhone HEIC photos can’t be read here. Export it as JPEG to have it read.',
                'locked' => $part['warnings'][] = 'This '.self::officeKind($filename).' file is password-protected, so it can’t be read. Ask the sender for a copy without a password.',
                'winmail' => $part['warnings'][] = 'winmail.dat (Outlook rich-text wrapper) can’t be opened. Ask the sender to resend as normal attachments.',
                default => $part['warnings'][] = 'This file type can’t be read, so it is stored only.',
            };
        } catch (Throwable $e) {
            report($e);
            $part['warnings'][] = 'The file could not be read (it may be damaged or password-protected).';
        }

        $part['text'] = Str::limit(self::tidy($part['text']), self::MAX_TEXT, "\n[… rest of the text cut …]");
        if ($type === 'locked') {
            $part['label'] = 'Password-protected '.self::officeKind($filename).' file';
        }
        unset($part['index'], $part);

        foreach ($children as $i => [$childBytes, $childName]) {
            if ($depth + 1 > self::MAX_DEPTH) {
                $parts[$index]['warnings'][] = 'Emails nested more than '.self::MAX_DEPTH.' deep were not opened.';
                break;
            }
            if (count($parts) > self::MAX_ATTACHMENTS) {
                $parts[$index]['warnings'][] = 'Only the first '.self::MAX_ATTACHMENTS.' attachments were read.';
                break;
            }
            $this->readInto($parts, $childBytes, $childName, $depth + 1);
        }
    }

    // ── Type detection ─────────────────────────────────────────────────────────────────────

    /** Works out the real file type from its first bytes, falling back to the name's extension. */
    public static function detect(string $bytes, string $filename): string
    {
        $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        $ext = ['jpeg' => 'jpg', 'tif' => 'tiff', 'htm' => 'html', 'text' => 'txt', 'dot' => 'doc', 'dotx' => 'docx', 'ott' => 'odt'][$ext] ?? $ext;
        $head = substr($bytes, 0, 8192);

        if (strtolower(basename($filename)) === 'winmail.dat') {
            return 'winmail';
        }
        if (str_contains(substr($bytes, 0, 1024), '%PDF-')) {
            return 'pdf';
        }
        if (str_starts_with($bytes, "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1")) {
            $u16 = fn (string $s) => implode("\0", str_split($s))."\0";
            $dir = substr($bytes, 0, 2 * 1024 * 1024);
            if (str_contains($dir, $u16('__substg1.0_'))) {
                return 'msg';
            }
            // A password-protected .docx/.xlsx/.pptx is an encrypted package inside this older container.
            if (str_contains($dir, $u16('EncryptedPackage'))) {
                return 'locked';
            }
            if (str_contains($dir, $u16('WordDocument'))) {
                return 'doc';
            }
            if (str_contains($dir, $u16('Workbook')) || str_contains($dir, $u16('Book'))) {
                return 'xls';
            }

            return in_array($ext, ['doc', 'xls', 'msg'], true) ? $ext : 'bin';
        }
        $pk = strpos(substr($bytes, 0, 64), "PK\x03\x04");
        if ($pk !== false) {
            $zipHead = substr($bytes, 0, 65536);
            if (str_contains($zipHead, 'word/')) {
                return 'docx';
            }
            if (str_contains($zipHead, 'xl/')) {
                return 'xlsx';
            }
            if (str_contains($zipHead, 'ppt/')) {
                return 'pptx';
            }
            if (str_contains($zipHead, 'application/vnd.oasis.opendocument.text')) {
                return 'odt';
            }

            return in_array($ext, ['docx', 'xlsx', 'pptx', 'odt'], true) ? $ext : 'bin';
        }
        if (str_starts_with(ltrim($head), '{\rtf')) {
            return 'rtf';
        }
        $magic = [
            "\xFF\xD8\xFF" => 'jpg', "\x89PNG" => 'png', 'GIF8' => 'gif', "II*\0" => 'tiff', "MM\0*" => 'tiff', 'BM' => 'bmp',
        ];
        foreach ($magic as $sig => $type) {
            if (str_starts_with($bytes, $sig) && ($type !== 'bmp' || in_array($ext, ['bmp', ''], true))) {
                return $type;
            }
        }
        if (str_starts_with($bytes, 'RIFF') && substr($bytes, 8, 4) === 'WEBP') {
            return 'webp';
        }
        if (in_array(substr($bytes, 4, 8), ['ftypheic', 'ftypheix', 'ftypmif1', 'ftyphevc', 'ftypmsf1'], true)) {
            return 'heic';
        }
        // An email starts with header lines ("From: …", "Received: …") and then a blank line.
        if (preg_match('/^(?:[\w-]+:[^\r\n]*\r?\n(?:[ \t][^\r\n]*\r?\n)*){2,}/', $head)
            && preg_match('/^(?:from|received|subject|message-id|mime-version|return-path|delivered-to|date|to):/im', $head)) {
            return 'eml';
        }
        if (preg_match('/^\s*(?:<!doctype html|<html)/i', $head)) {
            return 'html';
        }
        if (in_array($ext, ['txt', 'csv', 'eml', 'html', 'md', 'log'], true) || ($ext === '' && ! preg_match('/[\x00-\x08\x0E-\x1F]/', $head))) {
            return $ext === 'csv' ? 'csv' : ($ext === 'html' ? 'html' : ($ext === 'eml' ? 'eml' : 'txt'));
        }

        return $ext !== '' && isset(self::LABELS[$ext]) ? $ext : 'bin';
    }

    // ── Emails ─────────────────────────────────────────────────────────────────────────────

    /** @return list<array{0:string,1:string}> attachments as [bytes, filename] */
    private function readEml(array &$part, string $bytes): array
    {
        $message = MimeMessage::from($bytes, false);
        $addresses = function (string $name) use ($message): string {
            $header = $message->getHeader($name);
            if (! $header instanceof AddressHeader) {
                return trim((string) $message->getHeaderValue($name));
            }

            return collect($header->getAddresses())
                ->map(fn ($a) => $a->getName() ? $a->getName().' <'.$a->getEmail().'>' : $a->getEmail())
                ->implode(', ');
        };
        $date = $message->getHeader('Date');
        $part['email'] = [
            'from' => $addresses('From'),
            'from_email' => $message->getHeader('From') instanceof AddressHeader ? strtolower((string) $message->getHeader('From')->getEmail()) : '',
            'to' => $addresses('To'),
            'cc' => $addresses('Cc'),
            'subject' => trim((string) $message->getSubject()),
            'date' => $date instanceof DateHeader && $date->getDateTime() ? $date->getDateTime()->format('Y-m-d H:i') : '',
        ];
        $text = (string) $message->getTextContent();
        $html = (string) $message->getHtmlContent();
        $part['text'] = trim($text) !== '' ? $text : self::htmlToText($html);

        $children = [];
        $skippedLogos = 0;
        foreach ($message->getAllAttachmentParts() as $attachment) {
            $content = (string) $attachment->getContent();
            if ($content === '') {
                continue;
            }
            $name = (string) ($attachment->getFilename() ?: '');
            $mime = strtolower((string) $attachment->getContentType());
            $inline = strtolower((string) $attachment->getContentDisposition()) === 'inline' || filled($attachment->getContentId());
            if ($mime === 'message/rfc822') {
                $name = $name ?: 'forwarded-email.eml';
            }
            // Small pictures shown inside the email are signatures and logos, not documents.
            if ($inline && str_starts_with($mime, 'image/') && strlen($content) < 150 * 1024) {
                $skippedLogos++;

                continue;
            }
            $children[] = [$content, $name ?: 'attachment-'.(count($children) + 1).self::extensionFor($mime)];
        }
        if ($skippedLogos) {
            $part['warnings'][] = $skippedLogos.' small picture'.($skippedLogos > 1 ? 's' : '').' in the email (logos or signatures) were skipped.';
        }

        return $children;
    }

    private function readMsg(array &$part, string $bytes): array
    {
        $tmp = tempnam(sys_get_temp_dir(), 'msg');
        file_put_contents($tmp, $bytes);
        try {
            $document = (new DocumentFactory)->createFromFile($tmp);
            $message = (new MapiMessageFactory)->parseMessage($document);

            return $this->readMapiMessage($part, $message);
        } finally {
            @unlink($tmp);
        }
    }

    private function readMapiMessage(array &$part, MapiMessage $message): array
    {
        $props = $message->properties();
        $sender = (string) $message->getSender();
        preg_match('/<([^>]+@[^>]+)>|^(\S+@\S+)$/', $sender, $m);
        $part['email'] = [
            'from' => $sender,
            'from_email' => strtolower($m[1] ?? $m[2] ?? ''),
            'to' => (string) ($props['display_to'] ?? ''),
            'cc' => (string) ($props['display_cc'] ?? ''),
            'subject' => (string) ($props['subject'] ?? ''),
            'date' => $message->getSendTime()?->format('Y-m-d H:i') ?? '',
        ];
        $body = '';
        try {
            $body = (string) $message->getBody();
        } catch (Throwable) {
        }
        if (trim($body) === '') {
            try {
                $body = self::htmlToText((string) $message->getBodyHTML());
            } catch (Throwable) {
            }
        }
        $part['text'] = self::toUtf8($body);

        $children = [];
        foreach ($message->getAttachments() as $attachment) {
            $data = $attachment->getData();
            $name = (string) $attachment->getFilename();
            if ($data instanceof MapiMessage) {
                // A forwarded Outlook email inside this one: read it straight away as its own part.
                $child = ['name' => ($name ?: 'forwarded email').'.msg', 'type' => 'msg', 'label' => self::LABELS['msg'], 'size' => 0,
                    'depth' => $part['depth'] + 1, 'email' => null, 'text' => '', 'pdf' => null, 'pages' => null, 'images' => [], 'warnings' => [], 'raw' => null];
                $grand = $this->readMapiMessage($child, $data);
                $children[] = [$child, $grand];

                continue;
            }
            if (! is_string($data) || $data === '') {
                continue;
            }
            $mime = strtolower((string) $attachment->getMimeType());
            if (filled($attachment->getContentId()) && str_starts_with($mime, 'image/') && strlen($data) < 150 * 1024) {
                continue;
            }
            $children[] = [$data, $name ?: 'attachment-'.(count($children) + 1).self::extensionFor($mime)];
        }

        // Embedded messages were read in place; hand back plain [bytes, name] pairs for the rest.
        return $this->flattenEmbedded($part, $children);
    }

    /** Embedded Outlook messages arrive already read; text-merge them into the parent so nothing is lost. */
    private function flattenEmbedded(array &$part, array $children): array
    {
        $plain = [];
        foreach ($children as $child) {
            if (is_array($child[0])) {
                [$read, $grand] = $child;
                $email = $read['email'];
                $part['text'] .= "\n\n----- Attached email -----\nFrom: {$email['from']}\nTo: {$email['to']}\nDate: {$email['date']}\nSubject: {$email['subject']}\n\n".$read['text'];
                foreach ($grand as $g) {
                    if (! is_array($g[0])) {
                        $plain[] = $g;
                    }
                }

                continue;
            }
            $plain[] = $child;
        }

        return $plain;
    }

    // ── Documents ──────────────────────────────────────────────────────────────────────────

    private function readPdf(array &$part, string $bytes): void
    {
        $part['pdf'] = $bytes;
        $part['pages'] = self::pdfPageCount($bytes);
        if (str_contains(substr($bytes, 0, 4096), '/Encrypt') || preg_match('/\/Encrypt\s+\d+\s+\d+\s+R/', substr($bytes, -4096))) {
            $part['warnings'][] = 'This PDF is protected; its text may not be readable.';
        }
        if (strlen($bytes) <= 30 * 1024 * 1024) {
            try {
                // Pictures are not needed for the text (the AI sees the pages): keeping them made
                // picture-heavy PDFs use hundreds of MB and crash the read.
                $config = new PdfConfig;
                $config->setRetainImageContent(false);
                $config->setDecodeMemoryLimit(64 * 1024 * 1024);
                $pdf = (new PdfParser([], $config))->parseContent($bytes);
                $part['pages'] = count($pdf->getPages()) ?: $part['pages'];
                $part['text'] = $pdf->getText();
            } catch (Throwable) {
                // Scanned or unusual PDFs: the AI reads the pages as pictures instead.
            }
        }
        if (trim($part['text']) === '') {
            $part['warnings'][] = 'No text layer (probably scanned): the AI reads it from the page images.';
        }
    }

    private function readDocx(array &$part, string $bytes): void
    {
        $this->convertLater($part, $bytes, 'docx');
        $zip = self::openZip($bytes);
        if (! $zip) {
            $part['warnings'][] = 'The Word file is damaged and could not be opened.';

            return;
        }
        $headers = $footers = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $entry = $zip->getNameIndex($i);
            if (preg_match('#^word/(header|footer)\d*\.xml$#', $entry, $m)) {
                $text = trim(self::wordXmlToText((string) $zip->getFromIndex($i)));
                if ($text !== '') {
                    ${$m[1].'s'}[] = $text;
                }
            }
        }
        $body = self::wordXmlToText((string) $zip->getFromName('word/document.xml'));
        foreach (['footnotes' => 'FOOTNOTES', 'endnotes' => 'ENDNOTES'] as $file => $title) {
            $notes = self::wordNotesText((string) $zip->getFromName('word/'.$file.'.xml'));
            if ($notes !== '') {
                $body .= "\n\n".$title.":\n".$notes;
            }
        }
        $part['text'] = self::withLetterhead($body, $headers, $footers);

        // Letterhead pictures, used only if the PDF can't be made (see finish()).
        $part['fallback_images'] = [];
        for ($i = 0; $i < $zip->numFiles && count($part['fallback_images']) < 3; $i++) {
            $entry = $zip->getNameIndex($i);
            if (! preg_match('#^word/_rels/header\d*\.xml\.rels$#', $entry)) {
                continue;
            }
            preg_match_all('#Target="(media/[^"]+\.(png|jpe?g|gif))"#i', (string) $zip->getFromIndex($i), $media, PREG_SET_ORDER);
            foreach ($media as [, $target, $ext]) {
                $img = $zip->getFromName('word/'.$target);
                if ($img !== false && strlen($img) < 4 * 1024 * 1024) {
                    $part['fallback_images'][] = [self::VISION_IMAGES[strtolower($ext) === 'jpeg' ? 'jpg' : strtolower($ext)], $img];
                }
            }
        }
        $zip->close();
    }

    private function readDoc(array &$part, string $bytes): void
    {
        $this->convertLater($part, $bytes, 'doc');
        $text = self::legacyWordText($bytes);
        if ($text === null) {
            $part['doc_unreadable'] = true;

            return;
        }
        $part['text'] = $text;
    }

    private function readOdt(array &$part, string $bytes): void
    {
        $this->convertLater($part, $bytes, 'odt');
        $zip = self::openZip($bytes);
        if (! $zip) {
            return;
        }
        $styles = (string) $zip->getFromName('styles.xml');
        preg_match_all('#<style:(header|footer)[^>]*>(.*?)</style:\1>#s', $styles, $m, PREG_SET_ORDER);
        $headers = array_values(array_filter(array_map(fn ($x) => $x[1] === 'header' ? trim(self::odfXmlToText($x[2])) : '', $m)));
        $footers = array_values(array_filter(array_map(fn ($x) => $x[1] === 'footer' ? trim(self::odfXmlToText($x[2])) : '', $m)));
        $part['text'] = self::withLetterhead(self::odfXmlToText((string) $zip->getFromName('content.xml')), $headers, $footers);
        $zip->close();
    }

    private function readImage(array &$part, string $bytes): void
    {
        $type = $part['type'];
        $tooBig = strlen($bytes) > 4 * 1024 * 1024;
        if (isset(self::VISION_IMAGES[$type]) && ! $tooBig) {
            $part['images'][] = [self::VISION_IMAGES[$type], $bytes];

            return;
        }
        // Bitmaps and very large photos: shrink to a JPEG the AI accepts.
        $jpeg = self::shrinkToJpeg($bytes);
        if ($jpeg) {
            $part['images'][] = ['image/jpeg', $jpeg];
        } else {
            $part['warnings'][] = 'This picture could not be prepared for reading.';
        }
    }

    private function readTiff(array &$part, string $bytes): void
    {
        $this->convertLater($part, $bytes, 'tiff');
    }

    // ── Format helpers ─────────────────────────────────────────────────────────────────────

    /**
     * Text of a Word 97–2003 (.doc) file, read from the piece table inside the file.
     * Letterhead (header/footer) text is labelled separately from the body.
     */
    public static function legacyWordText(string $bytes): ?string
    {
        $tmp = tempnam(sys_get_temp_dir(), 'doc');
        file_put_contents($tmp, $bytes);
        try {
            $root = (new DocumentFactory)->createFromFile($tmp);
            $streams = [];
            foreach ($root->getChildren() as $child) {
                if (in_array($child->getName(), ['WordDocument', '0Table', '1Table'], true)) {
                    $streams[$child->getName()] = (string) $child->getData();
                }
            }
        } catch (Throwable) {
            return null;
        } finally {
            @unlink($tmp);
        }
        $wd = $streams['WordDocument'] ?? '';
        if (strlen($wd) < 0x1AA || unpack('v', $wd, 0)[1] !== 0xA5EC) {
            return null;
        }
        $flags = unpack('v', $wd, 0x0A)[1];
        if ($flags & 0x0100) {
            return null; // encrypted
        }
        $table = $streams[($flags & 0x0200) ? '1Table' : '0Table'] ?? '';
        [$fcClx, $lcbClx] = array_values(unpack('V2', $wd, 0x01A2));
        $ccpText = unpack('V', $wd, 0x4C)[1];
        $ccpFtn = unpack('V', $wd, 0x50)[1];
        $ccpHdd = unpack('V', $wd, 0x54)[1];

        $clx = substr($table, $fcClx, $lcbClx);
        $pos = 0;
        $plc = null;
        while ($pos < strlen($clx)) {
            $kind = ord($clx[$pos]);
            if ($kind === 1) {
                $pos += 3 + unpack('v', $clx, $pos + 1)[1];
            } elseif ($kind === 2) {
                $lcb = unpack('V', $clx, $pos + 1)[1];
                $plc = substr($clx, $pos + 5, $lcb);
                break;
            } else {
                break;
            }
        }
        if ($plc === null || strlen($plc) < 16) {
            return null;
        }
        $n = intdiv(strlen($plc) - 4, 12);
        $cps = array_values(unpack('V'.($n + 1), $plc));
        $text = '';
        for ($i = 0; $i < $n; $i++) {
            $fc = unpack('V', $plc, 4 * ($n + 1) + 8 * $i + 2)[1];
            $len = $cps[$i + 1] - $cps[$i];
            if ($len <= 0) {
                continue;
            }
            if ($fc & 0x40000000) {
                $chunk = mb_convert_encoding(substr($wd, intdiv($fc & 0x3FFFFFFF, 2), $len), 'UTF-8', 'Windows-1252');
            } else {
                $chunk = mb_convert_encoding(substr($wd, $fc, $len * 2), 'UTF-8', 'UTF-16LE');
            }
            $text .= $chunk;
        }

        $body = mb_substr($text, 0, $ccpText);
        $headersText = $ccpHdd > 0 ? mb_substr($text, $ccpText + $ccpFtn, $ccpHdd) : '';

        return self::withLetterhead(self::cleanWordChars($body), array_filter([trim(self::cleanWordChars($headersText))]), []);
    }

    /** Word's special characters: fields, cell marks, page breaks. */
    private static function cleanWordChars(string $s): string
    {
        // Field codes look like \x13 INSTRUCTION \x14 shown-result \x15: keep only the shown result.
        $out = '';
        $skipping = [];
        foreach (mb_str_split($s) as $ch) {
            if ($ch === "\x13") {
                $skipping[] = true;

                continue;
            }
            if ($ch === "\x14") {
                if ($skipping) {
                    $skipping[count($skipping) - 1] = false;
                }

                continue;
            }
            if ($ch === "\x15") {
                array_pop($skipping);

                continue;
            }
            if ($skipping && end($skipping)) {
                continue;
            }
            $out .= match ($ch) {
                "\r", "\x0B", "\x0C", "\x0E" => "\n",
                "\x07" => "\t",
                "\x1E" => '-',
                "\u{A0}" => ' ',
                default => preg_match('/[\x00-\x08\x1F]/', $ch) ? '' : $ch,
            };
        }

        return $out;
    }

    private static function withLetterhead(string $body, array $headers, array $footers): string
    {
        $out = [];
        if ($headers = array_unique(array_filter(array_map('trim', $headers)))) {
            $out[] = "=== LETTERHEAD / PAGE HEADER ===\n".implode("\n", $headers);
        }
        $out[] = "=== LETTER BODY ===\n".trim($body);
        if ($footers = array_unique(array_filter(array_map('trim', $footers)))) {
            $out[] = "=== PAGE FOOTER ===\n".implode("\n", $footers);
        }

        return implode("\n\n", $out);
    }

    private static function wordXmlToText(string $xml): string
    {
        // Tracked changes: text that was deleted or moved away is not part of the letter.
        $xml = preg_replace('#<w:(del|moveFrom)\b[^>]*/>|<w:(del|moveFrom)\b[^>]*>.*?</w:\2>#s', '', $xml);
        $xml = preg_replace('#<w:delText[^>]*>.*?</w:delText>#s', '', $xml);
        $xml = preg_replace('#<w:instrText[^>]*>.*?</w:instrText>#s', '', $xml);
        $xml = preg_replace('#<w:tab/>|<w:tab [^>]*/>#', "\t", $xml);
        $xml = preg_replace('#<w:(br|cr)(?: [^>]*)?/>#', "\n", $xml);
        $xml = str_replace(['</w:p>', '</w:tc>', '</w:tr>'], ["\n", "\t", "\n"], $xml);

        return html_entity_decode(strip_tags($xml), ENT_QUOTES | ENT_XML1, 'UTF-8');
    }

    /** Text of word/footnotes.xml or endnotes.xml, without Word's separator notes. */
    private static function wordNotesText(string $xml): string
    {
        if ($xml === '') {
            return '';
        }
        preg_match_all('#<w:(footnote|endnote)\b([^>]*)>(.*?)</w:\1>#s', $xml, $m, PREG_SET_ORDER);
        $notes = [];
        foreach ($m as [, , $attrs, $inner]) {
            if (preg_match('#w:type="(separator|continuationSeparator|continuationNotice)"#', $attrs)) {
                continue;
            }
            $text = trim(self::wordXmlToText($inner));
            if ($text !== '') {
                $notes[] = $text;
            }
        }

        return implode("\n", $notes);
    }

    /** "Word", "Excel" or "PowerPoint" from the file name, for messages about Office files. */
    private static function officeKind(string $filename): string
    {
        return match (strtolower(pathinfo($filename, PATHINFO_EXTENSION))) {
            'xlsx', 'xlsm', 'xls' => 'Excel',
            'pptx', 'ppt' => 'PowerPoint',
            default => 'Word',
        };
    }

    private static function odfXmlToText(string $xml): string
    {
        $xml = preg_replace('#<text:tab/>#', "\t", $xml);
        $xml = preg_replace('#<text:line-break/>#', "\n", $xml);
        $xml = preg_replace_callback('#<text:s(?: text:c="(\d+)")?/>#', fn ($m) => str_repeat(' ', (int) ($m[1] ?? 1) ?: 1), $xml);
        $xml = preg_replace('#</text:(p|h)>#', "\n", $xml);
        $xml = str_replace('</table:table-cell>', "\t", $xml);

        return html_entity_decode(strip_tags($xml), ENT_QUOTES | ENT_XML1, 'UTF-8');
    }

    private static function xlsxText(string $bytes): string
    {
        $zip = self::openZip($bytes);
        if (! $zip) {
            return '';
        }
        $shared = [];
        if (($xml = $zip->getFromName('xl/sharedStrings.xml')) !== false) {
            preg_match_all('#<si>(.*?)</si>#s', $xml, $m);
            $shared = array_map(fn ($si) => html_entity_decode(strip_tags($si), ENT_QUOTES | ENT_XML1, 'UTF-8'), $m[1]);
        }
        $lines = [];
        for ($i = 0; $i < $zip->numFiles && count($lines) < 3000; $i++) {
            if (! preg_match('#^xl/worksheets/sheet\d+\.xml$#', $zip->getNameIndex($i))) {
                continue;
            }
            preg_match_all('#<row[^>]*>(.*?)</row>#s', (string) $zip->getFromIndex($i), $rows);
            foreach ($rows[1] as $row) {
                preg_match_all('#<c ([^>]*?)(?:/>|>(.*?)</c>)#s', $row, $cells, PREG_SET_ORDER);
                $values = [];
                foreach ($cells as $cell) {
                    $inner = $cell[2] ?? '';
                    if (str_contains($cell[1], 't="s"') && preg_match('#<v>(\d+)</v>#', $inner, $v)) {
                        $values[] = $shared[(int) $v[1]] ?? '';
                    } elseif (preg_match('#<t[^>]*>(.*?)</t>#s', $inner, $t)) {
                        $values[] = html_entity_decode($t[1], ENT_QUOTES | ENT_XML1, 'UTF-8');
                    } elseif (preg_match('#<v>(.*?)</v>#s', $inner, $v)) {
                        $values[] = $v[1];
                    }
                }
                if (array_filter($values, 'strlen')) {
                    $lines[] = implode("\t", $values);
                }
            }
        }
        $zip->close();

        return implode("\n", $lines);
    }

    private static function zipXmlText(string $bytes, string $pattern): string
    {
        $zip = self::openZip($bytes);
        if (! $zip) {
            return '';
        }
        $out = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            if (preg_match($pattern, $zip->getNameIndex($i))) {
                $out[] = html_entity_decode(strip_tags(str_replace('</a:p>', "\n", (string) $zip->getFromIndex($i))), ENT_QUOTES | ENT_XML1, 'UTF-8');
            }
        }
        $zip->close();

        return implode("\n", $out);
    }

    /** Plain text from an RTF file, skipping font tables, pictures and other hidden groups. */
    public static function rtfToText(string $rtf): string
    {
        $out = '';
        $skipStack = [false];
        $ucSkip = 1;
        $len = strlen($rtf);
        $pendingSkip = 0;
        $skipDestinations = ['fonttbl', 'colortbl', 'stylesheet', 'info', 'pict', 'object', 'themedata', 'colorschememapping',
            'latentstyles', 'datastore', 'xmlnstbl', 'listtable', 'listoverridetable', 'rsidtbl', 'generator', 'filetbl', 'revtbl', 'pgdsctbl'];
        for ($i = 0; $i < $len; $i++) {
            $c = $rtf[$i];
            $skipping = end($skipStack);
            if ($c === '{') {
                $skipStack[] = $skipping;

                continue;
            }
            if ($c === '}') {
                if (count($skipStack) > 1) {
                    array_pop($skipStack);
                }

                continue;
            }
            if ($c === '\\') {
                $next = $rtf[$i + 1] ?? '';
                if ($next === '\\' || $next === '{' || $next === '}') {
                    if (! $skipping) {
                        $out .= $next;
                    }
                    $i++;

                    continue;
                }
                if ($next === "\n" || $next === "\r") {
                    // "\" at the end of a line is a paragraph break (written this way by macOS).
                    if (! $skipping) {
                        $out .= "\n";
                    }
                    $i++;

                    continue;
                }
                if ($next === '*') {
                    $skipStack[count($skipStack) - 1] = true;
                    $i++;

                    continue;
                }
                if ($next === "'") {
                    $hex = substr($rtf, $i + 2, 2);
                    $i += 3;
                    if ($pendingSkip > 0) {
                        $pendingSkip--;
                    } elseif (! $skipping) {
                        $out .= mb_convert_encoding(chr(hexdec($hex)), 'UTF-8', 'Windows-1252');
                    }

                    continue;
                }
                if (! preg_match('/\G\\\\([a-zA-Z]+)(-?\d+)? ?/', $rtf, $m, 0, $i)) {
                    $i++;

                    continue;
                }
                $i += strlen($m[0]) - 1;
                [$word, $arg] = [$m[1], $m[2] ?? null];
                if (in_array($word, $skipDestinations, true)) {
                    $skipStack[count($skipStack) - 1] = true;
                } elseif ($word === 'uc') {
                    $ucSkip = (int) $arg;
                } elseif ($word === 'u' && ! $skipping) {
                    $code = (int) $arg;
                    $out .= mb_chr($code < 0 ? $code + 65536 : $code, 'UTF-8');
                    $pendingSkip = $ucSkip;
                } elseif (! $skipping) {
                    $out .= match ($word) {
                        'par', 'line', 'sect', 'page' => "\n",
                        'tab', 'cell' => "\t",
                        'row' => "\n",
                        'emdash' => '—', 'endash' => '–', 'bullet' => '•',
                        'lquote' => '‘', 'rquote' => '’', 'ldblquote' => '“', 'rdblquote' => '”',
                        default => '',
                    };
                }

                continue;
            }
            if ($c === "\r" || $c === "\n") {
                continue;
            }
            if ($pendingSkip > 0) {
                $pendingSkip--;

                continue;
            }
            if (! $skipping) {
                $out .= $c;
            }
        }

        return self::toUtf8($out);
    }

    public static function htmlToText(string $html): string
    {
        $html = preg_replace('#<(script|style|head)[^>]*>.*?</\1>#is', '', $html);
        $html = preg_replace('#<br\s*/?>#i', "\n", $html);
        $html = preg_replace('#</(p|div|tr|li|h[1-6]|table|blockquote)>#i', "\n", $html);
        $html = preg_replace('#</t[dh]>#i', "\t", $html);

        return html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    public static function pdfPageCount(string $pdf): int
    {
        if (preg_match_all('#/Type\s*/Page(?!s)\b#', $pdf, $m)) {
            return count($m[0]);
        }

        return 0;
    }

    private static function openZip(string $bytes): ?ZipArchive
    {
        // Some systems add a stray byte before the zip; cut it off so the file still opens.
        $start = strpos(substr($bytes, 0, 64), "PK\x03\x04");
        if ($start) {
            $bytes = substr($bytes, $start);
        }
        $tmp = tempnam(sys_get_temp_dir(), 'zip');
        file_put_contents($tmp, $bytes);
        $zip = new ZipArchive;
        $ok = $zip->open($tmp, ZipArchive::RDONLY) === true;
        // The archive keeps reading the file until it is closed, so delete it when PHP finishes.
        register_shutdown_function(fn () => @unlink($tmp));

        return $ok ? $zip : null;
    }

    private static function shrinkToJpeg(string $bytes, int $max = 2000): ?string
    {
        if (! function_exists('imagecreatefromstring')) {
            return null;
        }
        $img = @imagecreatefromstring($bytes);
        if (! $img) {
            return null;
        }
        [$w, $h] = [imagesx($img), imagesy($img)];
        $scale = min(1, $max / max($w, $h));
        if ($scale < 1) {
            $img = imagescale($img, (int) round($w * $scale), (int) round($h * $scale)) ?: $img;
        }
        ob_start();
        imagejpeg($img, null, 82);

        return ob_get_clean() ?: null;
    }

    public static function toUtf8(string $s): string
    {
        if (str_starts_with($s, "\xEF\xBB\xBF")) {
            $s = substr($s, 3);
        } elseif (str_starts_with($s, "\xFF\xFE")) {
            $s = mb_convert_encoding(substr($s, 2), 'UTF-8', 'UTF-16LE');
        } elseif (str_starts_with($s, "\xFE\xFF")) {
            $s = mb_convert_encoding(substr($s, 2), 'UTF-8', 'UTF-16BE');
        }

        return mb_check_encoding($s, 'UTF-8') ? $s : mb_convert_encoding($s, 'UTF-8', 'Windows-1252');
    }

    private static function tidy(string $s): string
    {
        $s = self::toUtf8($s);
        $s = preg_replace('/[^\P{C}\n\t]/u', '', $s) ?? $s;
        $s = preg_replace("/[ \t]+\n/", "\n", $s);
        $s = preg_replace("/\n{3,}/", "\n\n", $s);

        return trim($s);
    }

    private static function cleanName(string $name, string $type): string
    {
        $name = trim(str_replace(["\0", '/', '\\'], '', $name)) ?: 'document';
        $name = Str::limit($name, 150, '');
        if ($type !== 'bin' && $type !== 'winmail' && ! pathinfo($name, PATHINFO_EXTENSION)) {
            $name .= '.'.$type;
        }

        return $name;
    }

    private static function extensionFor(string $mime): string
    {
        return match (true) {
            $mime === 'application/pdf' => '.pdf',
            $mime === 'message/rfc822' => '.eml',
            str_contains($mime, 'wordprocessingml') => '.docx',
            $mime === 'application/msword' => '.doc',
            str_starts_with($mime, 'image/') => '.'.str_replace(['jpeg', 'svg+xml'], ['jpg', 'svg'], substr($mime, 6)),
            str_starts_with($mime, 'text/html') => '.html',
            str_starts_with($mime, 'text/') => '.txt',
            default => '',
        };
    }
}
