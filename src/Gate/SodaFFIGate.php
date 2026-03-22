<?php

declare(strict_types=1);

namespace PrototypeIn\EStar\Gate;

use FFI;
use PrototypeIn\EStar\Contract\IoGateInterface;

/**
 * SodaFFIGate — Chrome SODA speech-on-device via PHP FFI.
 *
 * Wraps libsoda.so (gasr reverse-engineered API surface).
 * Runs inside systemd-nspawn with libsoda.so bind-mounted:
 *   --bind=/opt/soda/libsoda.so:/soda/libsoda.so
 *
 * Protocol:
 *   Input JSON line:  {"method":"EARN","path":"/stars/earn","audio_chunk":"<base64 PCM>"}
 *   If audio_chunk present (320 bytes, 16kHz mono int16 PCM):
 *     → processChunk() → SODA RNN-T token → inject as payload['transcribed']
 *   Else: pass through as-is (text-mode fallback).
 *
 * libchrome.so hell notes:
 *   - Real SodaCreateSession takes serialized ExtendedSodaConfigMsg (proto3), not JSON.
 *   - config_json here is a pseudo-proto shim — replace with proto serialization
 *     (google/protobuf or hand-packed bytes) for production.
 *   - SodaGetTranscription is not in public API; real flow uses callback registration.
 *     See gasr PoC: SodaStartRecognizing / OnSodaEvent callback.
 *
 * @see https://chromium.googlesource.com/chromium/src/+/main/chrome/browser/speech/
 */
final class SodaFFIGate implements IoGateInterface
{
    private FFI $ffi;

    /** @var \FFI\CData SodaSession* */
    private \FFI\CData $session;

    private bool $sessionActive = false;

    /**
     * Minimal reverse-engineered SODA API surface.
     * Real proto-based API differs — this is gasr-PoC compatible stub.
     */
    private const CDEF = <<<CDEF
        typedef struct SodaSession SodaSession;

        SodaSession* SodaCreateSession(const char* config_json);
        void         SodaDestroySession(SodaSession* session);
        int          SodaProcessAudio(SodaSession* session, const void* audio_buffer, size_t len);
        const char*  SodaGetTranscription(SodaSession* session);
        CDEF;

    public function __construct(
        private readonly bool   $enabled     = true,
        private readonly string $sodaPath    = '/soda/libsoda.so',
        private readonly int    $sampleRate  = 16000,
        private readonly string $language    = 'lt-LT',
        private readonly int    $chunkBytes  = 320,   // 10ms @ 16kHz mono int16
    ) {
        if ($this->enabled) {
            $this->initFfi();
        }
    }

    public function name(): string    { return 'e-star.gate.soda-ffi'; }
    public function isEnabled(): bool { return $this->enabled; }

    // ── IoGateInterface ───────────────────────────────────────────────────────

    /**
     * Read one JSON line from STDIN.
     * If payload contains 'audio_chunk' (base64 PCM):
     *   → decode → processChunk() → inject 'transcribed' into payload.
     * Falls back gracefully if audio absent or SODA returns null.
     */
    public function read(): mixed
    {
        $line = fgets(STDIN);
        if ($line === false) return null;

        $line    = trim($line);
        $payload = json_decode($line, associative: true);

        if (json_last_error() !== JSON_ERROR_NONE || !is_array($payload)) {
            return ['error' => 'Invalid JSON input', '_raw' => $line];
        }

        // Audio transcription path
        if (isset($payload['audio_chunk']) && $this->sessionActive) {
            $pcm = base64_decode($payload['audio_chunk'], strict: true);

            if ($pcm !== false && strlen($pcm) === $this->chunkBytes) {
                $transcribed = $this->processChunk($pcm);
                if ($transcribed !== null && $transcribed !== '') {
                    $payload['transcribed'] = $transcribed;
                }
            }

            unset($payload['audio_chunk']); // don't forward raw PCM downstream
        }

        return $payload;
    }

    /**
     * Write ECMA-404 JSON to STDOUT + flush (real-time streaming).
     */
    public function write(mixed $payload): void
    {
        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
        flush();
    }

    // ── SODA FFI ──────────────────────────────────────────────────────────────

    /**
     * Process a raw 16kHz mono int16 PCM chunk through SODA RNN-T.
     * Returns partial/final transcription token or null on blank arc.
     */
    public function processChunk(string $audioBytes): ?string
    {
        if (!$this->sessionActive) {
            return null;
        }

        $len    = strlen($audioBytes);
        $buffer = FFI::new("char[{$len}]", owned: true);
        FFI::memcpy($buffer, $audioBytes, $len);

        $status = $this->ffi->SodaProcessAudio(
            $this->session,
            FFI::addr($buffer),
            $len,
        );

        if ($status <= 0) {
            return null; // blank arc — no token emitted
        }

        $cstr = $this->ffi->SodaGetTranscription($this->session);
        if ($cstr === null) {
            return null;
        }

        return FFI::string($cstr); // copy C string → PHP string (caller does NOT free)
    }

    // ── Internals ─────────────────────────────────────────────────────────────

    private function initFfi(): void
    {
        if (!extension_loaded('ffi')) {
            throw new \RuntimeException('SodaFFIGate: ext-ffi not loaded. Add ffi.enable=true to php.ini.');
        }

        if (!file_exists($this->sodaPath)) {
            throw new \RuntimeException("SodaFFIGate: libsoda.so not found at {$this->sodaPath}. Check nspawn bind mount.");
        }

        try {
            $this->ffi = FFI::cdef(self::CDEF, $this->sodaPath);
        } catch (\Throwable $e) {
            throw new \RuntimeException('SodaFFIGate: FFI plasma breach — ' . $e->getMessage(), previous: $e);
        }

        // Pseudo-proto config (replace with real ExtendedSodaConfigMsg serialization)
        $config = json_encode([
            'sample_rate' => $this->sampleRate,
            'channels'    => 1,
            'language'    => $this->language,
            'locale'      => str_replace('-', '_', $this->language) . '.UTF-8',
        ]);

        $this->session = $this->ffi->SodaCreateSession($config);

        // Null pointer check
        if (FFI::cast('uintptr_t', $this->session)->cdata === 0) {
            throw new \RuntimeException('SodaFFIGate: SodaCreateSession lattice bootstrap failed — black-box denial.');
        }

        $this->sessionActive = true;
    }

    public function __destruct()
    {
        if ($this->sessionActive && isset($this->ffi, $this->session)) {
            $this->ffi->SodaDestroySession($this->session);
            $this->sessionActive = false;
        }
    }
}
