<?php

declare(strict_types=1);

namespace PrototypeIn\EStar\Contract;

/**
 * StorageAdapterInterface — ledger persistence contract.
 *
 * Swap in any backend:
 *   - FileStorageAdapter  (default, zero-dep, JSONL)
 *   - PdoStorageAdapter   (MySQL/SQLite via prototype-in/orm)
 *   - RedisStorageAdapter (via prototype-in/got)
 */
interface StorageAdapterInterface
{
    /** Persist a snapshot keyed by account URN */
    public function save(string $urn, array $snapshot): void;

    /** Load snapshot by account URN — returns null if not found */
    public function load(string $urn): ?array;

    /** List all stored account URNs */
    public function list(): array;

    /** Wipe an account's stored data */
    public function delete(string $urn): void;
}
