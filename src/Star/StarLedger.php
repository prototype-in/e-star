<?php

declare(strict_types=1);

namespace PrototypeIn\EStar\Star;

/**
 * StarLedger — append-only star balance ledger.
 *
 * Stars are earned (credit) and redeemed (debit).
 * Each entry is timestamped and tagged with a source URN.
 * No persistence layer by default — bind a storage adapter via ServiceRegistry.
 */
final class StarLedger
{
    /** @var array<int, array{ts: int, urn: string, delta: int, memo: string}> */
    private array $entries = [];

    private int $balance = 0;

    public function credit(int $stars, string $urn, string $memo = ''): void
    {
        if ($stars < 1) {
            throw new \InvalidArgumentException('Credit must be ≥ 1 star.');
        }

        $this->entries[] = [
            'ts'    => time(),
            'urn'   => $urn,
            'delta' => +$stars,
            'memo'  => $memo,
        ];

        $this->balance += $stars;
    }

    public function debit(int $stars, string $urn, string $memo = ''): void
    {
        if ($stars < 1) {
            throw new \InvalidArgumentException('Debit must be ≥ 1 star.');
        }

        if ($this->balance < $stars) {
            throw new \UnderflowException(
                "Insufficient stars: have {$this->balance}, need {$stars}."
            );
        }

        $this->entries[] = [
            'ts'    => time(),
            'urn'   => $urn,
            'delta' => -$stars,
            'memo'  => $memo,
        ];

        $this->balance -= $stars;
    }

    public function balance(): int { return $this->balance; }

    /** @return array<int, array{ts: int, urn: string, delta: int, memo: string}> */
    public function history(): array { return $this->entries; }

    /** Snapshot for serialization / persistence */
    public function snapshot(): array
    {
        return [
            'balance' => $this->balance,
            'entries' => $this->entries,
            'total'   => count($this->entries),
        ];
    }
}
