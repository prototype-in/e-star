<?php

declare(strict_types=1);

namespace PrototypeIn\EStar\Star;

use PrototypeIn\EStar\Contract\StorageAdapterInterface;

/**
 * FileStorageAdapter — zero-dependency JSONL ledger persistence.
 *
 * Stores one JSON object per account URN in a flat directory:
 *   /var/lib/e-star/{urn-slug}.json
 *
 * Format: ECMA-404 UTF-8, pretty-printed for auditability.
 * Thread safety: advisory flock() on write.
 */
final class FileStorageAdapter implements StorageAdapterInterface
{
    public function __construct(
        private readonly string $storageDir = '/var/lib/e-star',
    ) {
        if (!is_dir($this->storageDir)) {
            mkdir($this->storageDir, 0750, recursive: true);
        }
    }

    public function save(string $urn, array $snapshot): void
    {
        $path = $this->path($urn);
        $fp   = fopen($path, 'c');

        if ($fp === false) {
            throw new \RuntimeException("FileStorageAdapter: cannot open {$path}");
        }

        flock($fp, LOCK_EX);
        ftruncate($fp, 0);
        fwrite($fp, json_encode($snapshot, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
        flock($fp, LOCK_UN);
        fclose($fp);
    }

    public function load(string $urn): ?array
    {
        $path = $this->path($urn);

        if (!file_exists($path)) {
            return null;
        }

        $raw     = file_get_contents($path);
        $decoded = json_decode($raw, associative: true);

        return json_last_error() === JSON_ERROR_NONE ? $decoded : null;
    }

    public function list(): array
    {
        $files = glob($this->storageDir . '/*.json') ?: [];

        return array_map(
            static fn(string $f): string => str_replace(['--', '.json'], ['.', ''], basename($f)),
            $files,
        );
    }

    public function delete(string $urn): void
    {
        $path = $this->path($urn);

        if (file_exists($path)) {
            unlink($path);
        }
    }

    /** URN → safe filename: 'e-star.account.42' → 'e-star--account--42.json' */
    private function path(string $urn): string
    {
        $slug = str_replace('.', '--', $urn);
        return $this->storageDir . '/' . $slug . '.json';
    }
}
