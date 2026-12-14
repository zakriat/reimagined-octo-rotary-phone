<?php

namespace App\Services\Intake;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Talks to the Gotenberg server (LibreOffice in a container) that turns Word, RTF, ODT and
 * scanner images into PDF, and cuts the first pages out of long PDFs.
 * Every method returns null when Gotenberg is not set up or fails, so reading carries on without it.
 */
class Gotenberg
{
    /** File types LibreOffice can turn into a PDF that keeps the page layout and letterhead. */
    public const CONVERTIBLE = ['doc', 'docx', 'rtf', 'odt', 'ott', 'dot', 'dotx', 'wpd', 'tif', 'tiff', 'bmp'];

    public function configured(): bool
    {
        return filled(config('services.gotenberg.url'));
    }

    private function client(?PendingRequest $base = null): PendingRequest
    {
        $client = ($base ?? Http::withOptions([]))->connectTimeout((int) config('services.gotenberg.connect_timeout', 5))
            ->timeout((int) config('services.gotenberg.timeout', 45));
        if (! config('services.gotenberg.verify_tls', true)) {
            $client = $client->withoutVerifying();
        }
        if (filled($user = config('services.gotenberg.username'))) {
            $client = $client->withBasicAuth((string) $user, (string) config('services.gotenberg.password', ''));
        }

        return $client;
    }

    private function url(string $path): string
    {
        return rtrim((string) config('services.gotenberg.url'), '/').$path;
    }

    public function toPdf(string $bytes, string $filename, string $extension): ?string
    {
        return $this->toPdfMany(['one' => [$bytes, $filename, $extension]])['one'];
    }

    /**
     * Converts several files at the same time (an email's Word attachments), so five files take
     * about as long as one.
     *
     * @param  array<array-key, array{0: string, 1: string, 2: string}>  $jobs  [bytes, filename, extension]
     * @return array<array-key, ?string> the PDF for each job, or null
     */
    public function toPdfMany(array $jobs): array
    {
        $results = array_map(fn () => null, $jobs);
        $send = array_filter($jobs, fn ($job) => $this->configured() && in_array($job[2], self::CONVERTIBLE, true) && $job[0] !== '');
        if (! $send) {
            return $results;
        }
        try {
            $responses = Http::pool(function (Pool $pool) use ($send) {
                foreach ($send as $key => [$bytes, $filename, $extension]) {
                    // LibreOffice picks the importer from the file name, so make sure it ends in the real type.
                    $name = preg_replace('/[^\w\- .]+/u', '_', pathinfo($filename, PATHINFO_FILENAME) ?: 'document').'.'.$extension;
                    $this->client($pool->as((string) $key))->attach('files', $bytes, $name)->post($this->url('/forms/libreoffice/convert'));
                }
            }, concurrency: 6);
        } catch (Throwable $e) {
            Log::warning('Gotenberg: conversion failed: '.$e->getMessage());

            return $results;
        }
        foreach ($send as $key => $job) {
            $response = $responses[(string) $key] ?? null;
            if ($response instanceof Response && $response->successful() && str_starts_with($response->body(), '%PDF')) {
                $results[$key] = $response->body();
            } else {
                Log::warning('Gotenberg: conversion of .'.$job[2].' failed'.($response instanceof Response ? ' with HTTP '.$response->status() : ': '.($response instanceof Throwable ? $response->getMessage() : 'no answer')));
            }
        }

        return $results;
    }

    /** A new PDF holding only pages 1..$pages of the given PDF. */
    public function firstPages(string $pdf, int $pages): ?string
    {
        if (! $this->configured() || $pdf === '') {
            return null;
        }

        return $this->post('/forms/pdfengines/split', $pdf, 'document.pdf', [
            'splitMode' => 'pages',
            'splitSpan' => '1-'.max(1, $pages),
            'splitUnify' => 'true',
        ], 'PDF split');
    }

    private function post(string $path, string $bytes, string $name, array $fields, string $label): ?string
    {
        try {
            $response = $this->client()->attach('files', $bytes, $name)->post($this->url($path), $fields);
            if ($response->successful() && str_starts_with($response->body(), '%PDF')) {
                return $response->body();
            }
            Log::warning('Gotenberg: '.$label.' failed with HTTP '.$response->status());
        } catch (Throwable $e) {
            Log::warning('Gotenberg: '.$label.' failed: '.$e->getMessage());
        }

        return null;
    }
}
