<?php

declare(strict_types=1);

namespace PrototypeIn\EStar\Contract;

/**
 * IoGateInterface — PSR-7 / ECMA-404 JSON IO contract.
 *
 * Gates are the edge I/O layer:
 *   - ConsoleGate  → STDIN/STDOUT
 *   - HttpGate     → PSR-7 ServerRequest/Response (enabled=0 by default)
 *   - JsonGate     → ECMA-404 JSON payload in/out
 *
 * enabled=1 activates the gate during Kernel::boot().
 */
interface IoGateInterface
{
    public function name(): string;

    /** Whether this gate is active. Toggle via config: enabled=1|0 */
    public function isEnabled(): bool;

    /** Read input — returns raw payload (string, array, PSR-7 Request, etc.) */
    public function read(): mixed;

    /** Write output — accepts any serializable payload */
    public function write(mixed $payload): void;
}
