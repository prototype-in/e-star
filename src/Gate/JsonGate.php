<?php

declare(strict_types=1);

namespace PrototypeIn\EStar\Gate;

use PrototypeIn\EStar\Contract\IoGateInterface;

/**
 * JsonGate — ECMA-404 JSON file/stream IO gate.
 *
 * Reads from a JSON file (batch mode) or a stream.
 * enabled=0 by default — activate via Kernel config.
 *
 * Useful for:
 *   - Batch import: feed a JSON array of commands from a file
 *   - Pipeline integration: read from named pipe / FIFO
 *   - Test fixtures: replay recorded command sequences
 */
final class JsonGate implements IoGateInterface
{
    /** @var list<array<string,mixed>> */
    private array $queue = [];

    private int $cursor = 0;

    public function __construct(
        private readonly bool   $enabled  = false,
        private readonly string $filePath = '',
    ) {
        if ($this->enabled && $this->filePath !== '') {
            $this->load();
        }
    }

    public function name(): string    { return 'e-star.gate.json'; }
    public function isEnabled(): bool { return $this->enabled; }

    /**
     * Read next command from the loaded queue.
     * Returns null when exhausted.
     */
    public function read(): mixed
    {
        if ($this->cursor >= count($this->queue)) {
            return null;
        }

        return $this->queue[$this->cursor++];
    }

    /**
     * Write ECMA-404 JSON to STDOUT (or append to file if configured).
     */
    public function write(mixed $payload): void
    {
        $line = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        if ($this->filePath !== '' && str_ends_with($this->filePath, '.out.json')) {
            file_put_contents($this->filePath, $line . PHP_EOL, FILE_APPEND);
        } else {
            echo $line . PHP_EOL;
        }
    }

    /** Load a JSON file — supports single object or array of commands */
    private function load(): void
    {
        if (!file_exists($this->filePath)) {
            throw new \RuntimeException("JsonGate: file not found: {$this->filePath}");
        }

        $raw     = file_get_contents($this->filePath);
        $decoded = json_decode($raw, associative: true);

        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new \RuntimeException('JsonGate: invalid JSON — ' . json_last_error_msg());
        }

        // Accept either a single command object or an array of commands
        $this->queue = isset($decoded[0]) ? $decoded : [$decoded];
    }

    /** Inject commands programmatically (test/pipeline use) */
    public function push(array ...$commands): void
    {
        array_push($this->queue, ...$commands);
    }

    public function remaining(): int
    {
        return max(0, count($this->queue) - $this->cursor);
    }
}
