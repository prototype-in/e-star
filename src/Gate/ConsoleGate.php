<?php

declare(strict_types=1);

namespace PrototypeIn\EStar\Gate;

use PrototypeIn\EStar\Contract\IoGateInterface;

/**
 * ConsoleGate — STDIN/STDOUT IO gate.
 *
 * enabled=1 by default (no web layer needed).
 * Reads JSON lines from STDIN, writes JSON to STDOUT.
 * ECMA-404 compliant payload serialization.
 */
final class ConsoleGate implements IoGateInterface
{
    public function __construct(
        private readonly bool   $enabled = true,
        private readonly mixed  $stdin   = STDIN,
        private readonly mixed  $stdout  = STDOUT,
    ) {}

    public function name(): string    { return 'e-star.gate.console'; }
    public function isEnabled(): bool { return $this->enabled; }

    /**
     * Read one JSON line from STDIN.
     * Returns decoded array or raw string if not valid JSON.
     */
    public function read(): mixed
    {
        $line = fgets($this->stdin);

        if ($line === false) {
            return null;
        }

        $line = rtrim($line);
        $decoded = json_decode($line, associative: true);

        return json_last_error() === JSON_ERROR_NONE ? $decoded : $line;
    }

    /**
     * Write payload as ECMA-404 JSON line to STDOUT.
     */
    public function write(mixed $payload): void
    {
        fwrite(
            $this->stdout,
            json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL,
        );
    }
}
