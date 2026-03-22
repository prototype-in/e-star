<?php

declare(strict_types=1);

namespace PrototypeIn\EStar\Gate;

use PrototypeIn\EStar\Contract\IoGateInterface;

/**
 * SodaTransducerGate — composable transducer IO gate.
 *
 * Wraps any inner IoGateInterface and applies stacked transform
 * functions (transducers) to read/write payloads.
 *
 * Transducer signature:
 *   fn(mixed $payload, callable $next): mixed
 *
 * Stack executes left-to-right (outer-first) on READ.
 * Stack executes right-to-left (inner-first) on WRITE.
 * This mirrors the standard onion/middleware model.
 *
 * Usage:
 *   $gate = new SodaTransducerGate(
 *       inner: new ConsoleGate(),
 *       enabled: true,
 *   );
 *
 *   // Enrich every inbound payload with a timestamp
 *   $gate->xfIn(fn($p, $next) => $next(array_merge($p, ['_ts' => time()])));
 *
 *   // Wrap every outbound payload in an envelope
 *   $gate->xfOut(fn($p, $next) => $next(['v' => '1', 'data' => $p]));
 *
 *   $kernel->withGate($gate); // overrides ConsoleGate
 */
final class SodaTransducerGate implements IoGateInterface
{
    /** @var list<callable> read transducers (applied left-to-right) */
    private array $xfIn = [];

    /** @var list<callable> write transducers (applied right-to-left) */
    private array $xfOut = [];

    public function __construct(
        private readonly IoGateInterface $inner,
        private readonly bool            $enabled = true,
    ) {}

    public function name(): string    { return 'e-star.gate.soda-transducer'; }
    public function isEnabled(): bool { return $this->enabled; }

    // ── Transducer registration ───────────────────────────────────────────────

    /** Add an inbound (read) transducer. Stacks left-to-right. */
    public function xfIn(callable $transducer): static
    {
        $this->xfIn[] = $transducer;
        return $this;
    }

    /** Add an outbound (write) transducer. Stacks right-to-left. */
    public function xfOut(callable $transducer): static
    {
        $this->xfOut[] = $transducer;
        return $this;
    }

    // ── IO ────────────────────────────────────────────────────────────────────

    /**
     * Read from inner gate, then run inbound transducer stack (left-to-right).
     */
    public function read(): mixed
    {
        $raw = $this->inner->read();

        if ($raw === null) {
            return null;
        }

        return $this->applyStack($this->xfIn, $raw, static fn($p) => $p);
    }

    /**
     * Run outbound transducer stack (right-to-left), then write to inner gate.
     */
    public function write(mixed $payload): void
    {
        $transformed = $this->applyStack(
            array_reverse($this->xfOut),
            $payload,
            fn($p) => $p, // terminal: identity (inner->write called below)
        );

        $this->inner->write($transformed);
    }

    // ── Internals ─────────────────────────────────────────────────────────────

    /**
     * Apply a stack of transducers to a payload.
     *
     * Each transducer: fn(mixed $payload, callable $next): mixed
     * The terminal callable is the identity or write sink.
     */
    private function applyStack(array $stack, mixed $payload, callable $terminal): mixed
    {
        if ($stack === []) {
            return $terminal($payload);
        }

        // Build onion: last transducer wraps terminal, first wraps that
        $handler = $terminal;

        foreach (array_reverse($stack) as $xf) {
            $next    = $handler;
            $handler = static fn(mixed $p): mixed => $xf($p, $next);
        }

        return $handler($payload);
    }

    /** Expose inner gate for inspection / testing */
    public function inner(): IoGateInterface { return $this->inner; }
}
