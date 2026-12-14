<?php

namespace App\Services\Intake;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * New Instructions: read a dropped email or document, let the AI fill the case fields,
 * and keep the email's attachments until the case is saved.
 *
 * Attachments wait in storage/app/private/intake/{token}/ (never public) and are moved onto
 * the case when it is created. Unused folders are deleted after a day.
 */
class IntakeService
{
    private const DISK = 'local';

    private const KEEP_HOURS = 24;

    public function __construct(
        private DocumentReader $reader,
        private AiExtractor $ai,
        private DirectoryMatcher $matcher,
    ) {}

    public function read(UploadedFile $file, int $userId): array
    {
        @set_time_limit(240);
        $this->cleanUp();

        $parts = $this->reader->read((string) file_get_contents($file->getRealPath()), $file->getClientOriginalName());
        $top = $parts[0];
        $token = (string) Str::uuid();
        $saved = $this->keepAttachments($token, $userId, $parts);

        $result = [
            'token' => $saved ? $token : null,
            'ai' => false,
            'model' => null,
            'email' => $top['email'] ? array_intersect_key($top['email'], array_flip(['from', 'to', 'subject', 'date'])) : null,
            'files' => array_map(fn ($p) => [
                'name' => $p['name'],
                'label' => $p['label'],
                'depth' => $p['depth'],
                'pages' => $p['pages'],
                'has_text' => $p['text'] !== '',
                'warnings' => $p['warnings'],
            ], $parts),
            'fields' => [],
            'matches' => [],
            'warnings' => [],
            'notes' => [],
            'is_instruction' => null,
            'error' => null,
        ];

        if ($this->ai->configured()) {
            try {
                $answer = $this->ai->extract($parts);
                $result['ai'] = true;
                $result['model'] = $answer['model'];
                $result['fields'] = $answer['fields'];
                $result['warnings'] = $answer['warnings'];
                $result['notes'] = $answer['notes'];
                $result['is_instruction'] = $answer['is_instruction'];
            } catch (Throwable $e) {
                if (! $e instanceof \RuntimeException) {
                    report($e);
                }
                $result['error'] = $e instanceof \RuntimeException ? $e->getMessage() : 'The AI could not read this file. Please fill the form in by hand.';
            }
        } else {
            $result['error'] = 'AI reading is not switched on yet (no OpenAI key on the server), so only the email details were filled in.';
        }

        // Without the AI (or when it misses them) the email itself still gives the date and sender.
        if ($top['email']) {
            if (! isset($result['fields']['instructions_received']) && preg_match('/^\d{4}-\d{2}-\d{2}/', $top['email']['date'], $d)) {
                $result['fields']['instructions_received'] = ['value' => $d[0], 'confidence' => 'high', 'source' => 'Email date', 'from' => $top['name']];
            }
            if (! isset($result['fields']['ip_email']) && filter_var($top['email']['from_email'] ?? '', FILTER_VALIDATE_EMAIL)) {
                $result['fields']['ip_email'] = ['value' => $top['email']['from_email'], 'confidence' => 'medium', 'source' => 'Email sender', 'from' => $top['name']];
            }
        }
        $result['matches'] = array_filter($this->matcher->match($result['fields'], (string) ($top['email']['from_email'] ?? '')));

        Log::info('AI intake: read a '.$top['type'].' with '.(count($parts) - 1).' attachment(s)', ['user' => $userId, 'ai' => $result['ai']]);

        return $result;
    }

    /** Moves the email's attachments onto a newly saved case. Returns how many were added. */
    public function attachToCase(?string $token, int $userId, int $caseId): int
    {
        $meta = $this->meta($token, $userId);
        if (! $meta) {
            return 0;
        }
        $added = 0;
        foreach ($meta['files'] as $f) {
            $from = "intake/{$token}/{$f['stored']}";
            if (! Storage::disk(self::DISK)->exists($from)) {
                continue;
            }
            $to = 'case-documents/'.Str::random(40).($f['ext'] ? '.'.$f['ext'] : '');
            Storage::disk(self::DISK)->move($from, $to);
            DB::table('documents')->insert([
                'case_id' => $caseId,
                'user_id' => $userId,
                'name' => $f['name'],
                'path' => $to,
                'source' => 'email_attachment',
                'category' => 'Email attachment',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $added++;
        }
        Storage::disk(self::DISK)->deleteDirectory("intake/{$token}");

        return $added;
    }

    private function keepAttachments(string $token, int $userId, array $parts): bool
    {
        $files = [];
        foreach ($parts as $i => $p) {
            if ($p['depth'] === 0 || $p['raw'] === null || $p['raw'] === '') {
                continue;
            }
            $ext = strtolower(preg_replace('/[^a-z0-9]/i', '', pathinfo($p['name'], PATHINFO_EXTENSION)));
            $stored = sprintf('%02d.bin', $i);
            Storage::disk(self::DISK)->put("intake/{$token}/{$stored}", $p['raw']);
            $files[] = ['name' => $p['name'], 'stored' => $stored, 'ext' => substr($ext, 0, 10)];
        }
        if (! $files) {
            return false;
        }
        Storage::disk(self::DISK)->put("intake/{$token}/meta.json", json_encode(['user_id' => $userId, 'files' => $files]));

        return true;
    }

    private function meta(?string $token, int $userId): ?array
    {
        if (! $token || ! Str::isUuid($token) || ! Storage::disk(self::DISK)->exists("intake/{$token}/meta.json")) {
            return null;
        }
        $meta = json_decode((string) Storage::disk(self::DISK)->get("intake/{$token}/meta.json"), true);

        // Only the person who dropped the email can attach its files.
        return is_array($meta) && ($meta['user_id'] ?? null) === $userId && is_array($meta['files'] ?? null) ? $meta : null;
    }

    /** Deletes attachment folders nobody saved a case from. */
    private function cleanUp(): void
    {
        $disk = Storage::disk(self::DISK);
        foreach ($disk->directories('intake') as $dir) {
            $meta = "{$dir}/meta.json";
            $stamp = $disk->exists($meta) ? $disk->lastModified($meta) : 0;
            if ($stamp < now()->subHours(self::KEEP_HOURS)->getTimestamp()) {
                $disk->deleteDirectory($dir);
            }
        }
    }
}
