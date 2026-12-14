<?php

namespace App\Services\Worksuite;

use RuntimeException;
use ZipArchive;

/**
 * Finds the old CRM's uploaded files inside storage.zip and public.zip, by the path the old database stored.
 */
class FileArchive
{
    /** @var list<array{zip: ZipArchive, prefixes: list<string>}> */
    private array $sources = [];

    /** @var array<string, array{0: ZipArchive, 1: string}> lower-cased entry name => [zip, real entry name] */
    private array $index = [];

    /**
     * @param  string  $zipPath  The zip file
     * @param  list<string>  $prefixes  Folders inside the zip that the stored paths are relative to,
     *                                  e.g. storage/app/public/ in storage.zip
     */
    public function add(string $zipPath, array $prefixes): void
    {
        $zip = new ZipArchive;
        if ($zip->open($zipPath, ZipArchive::RDONLY) !== true) {
            throw new RuntimeException("Cannot open zip file: {$zipPath}");
        }
        $this->sources[] = ['zip' => $zip, 'prefixes' => $prefixes];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = (string) $zip->getNameIndex($i);
            if (! str_ends_with($name, '/')) {
                $this->index[strtolower($name)] ??= [$zip, $name];
            }
        }
    }

    /** @return array{0: ZipArchive, 1: string}|null */
    public function locate(string $storedPath): ?array
    {
        $storedPath = ltrim(str_replace('\\', '/', $storedPath), '/');
        foreach ($this->sources as $source) {
            foreach ($source['prefixes'] as $prefix) {
                $hit = $this->index[strtolower($prefix.$storedPath)] ?? null;
                if ($hit && $hit[0] === $source['zip']) {
                    return $hit;
                }
            }
        }

        return null;
    }

    public function exists(string $storedPath): bool
    {
        return $this->locate($storedPath) !== null;
    }

    /** @return resource|null A read stream for the file, or null when it is not in any zip. */
    public function stream(string $storedPath)
    {
        $hit = $this->locate($storedPath);

        return $hit ? ($hit[0]->getStream($hit[1]) ?: null) : null;
    }

    /**
     * Every file under a folder (relative to the zip prefixes), as stored paths.
     *
     * @return list<string>
     */
    public function filesUnder(string $folder): array
    {
        $folder = trim($folder, '/').'/';
        $found = [];
        foreach ($this->sources as $source) {
            foreach ($source['prefixes'] as $prefix) {
                $start = strtolower($prefix.$folder);
                foreach ($this->index as $lower => [$zip, $name]) {
                    if ($zip === $source['zip'] && str_starts_with($lower, $start) && ! str_ends_with($lower, '.ds_store')) {
                        $found[substr($name, strlen($prefix))] = true;
                    }
                }
            }
        }

        return array_keys($found);
    }
}
