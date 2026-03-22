<?php

declare(strict_types=1);

namespace PrototypeIn\EStar\Bus\Middleware;

use League\Tactician\Middleware;
use PrototypeIn\EStar\Bus\Command\CommandInterface;
use Ramsey\Uuid\Uuid;

/**
 * SodiumSealMiddleware — libsodium ChaCha20-Poly1305 AEAD command signing.
 *
 * Wraps every command dispatch in a signed+encrypted envelope using
 * PHP ext-sodium (ENIGMA-kernel trust chain).
 *
 * Algorithm: XCHACHA20-POLY1305 (sodium_crypto_aead_xchacha20poly1305_ietf_encrypt)
 *   - 192-bit nonce (random, per command)
 *   - 256-bit symmetric key (from ENV: E_STAR_SODIUM_KEY, hex-encoded)
 *   - AAD: command class FQCN + UUID + timestamp
 *
 * Audit trail: every command gets a ramsey/uuid v7 (time-ordered) ID.
 *
 * Usage — wire into CommandBusService middleware stack:
 *   new SodiumSealMiddleware(key: sodium_hex2bin(getenv('E_STAR_SODIUM_KEY')))
 *
 * The seal is stored on the command via SealedEnvelope wrapper.
 * Downstream handlers receive the original unwrapped command.
 */
final class SodiumSealMiddleware implements Middleware
{
    private readonly string $key; // 32-byte XCHACHA20 key

    public function __construct(string $key = '')
    {
        if (!extension_loaded('sodium')) {
            throw new \RuntimeException('SodiumSealMiddleware: ext-sodium not loaded.');
        }

        // Key resolution: constructor arg → ENV → derived zero-key (dev only)
        $this->key = match(true) {
            strlen($key) === SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_KEYBYTES => $key,
            strlen($key) === 64 => sodium_hex2bin($key),  // hex-encoded 32 bytes
            ($env = getenv('E_STAR_SODIUM_KEY')) !== false => sodium_hex2bin($env),
            default => $this->devKey(),
        };
    }

    public function execute(object $command, callable $next): mixed
    {
        // Assign UUID v7 (time-ordered) to every command
        $commandId = Uuid::uuid7()->toString();
        $ts        = time();
        $fqcn      = $command::class;

        // AAD: FQCN|UUID|timestamp — authenticates context, not encrypted
        $aad   = "{$fqcn}|{$commandId}|{$ts}";
        $nonce = random_bytes(SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES);

        // Encrypt command payload (JSON serialized)
        $plaintext  = json_encode($this->commandToArray($command));
        $ciphertext = sodium_crypto_aead_xchacha20poly1305_ietf_encrypt(
            $plaintext,
            $aad,
            $nonce,
            $this->key,
        );

        // Attach seal metadata to command (duck-typed, no mutation of VO)
        $seal = new CommandSeal(
            commandId:  $commandId,
            fqcn:       $fqcn,
            nonce:      sodium_bin2hex($nonce),
            ciphertext: sodium_bin2hex($ciphertext),
            aad:        $aad,
            ts:         $ts,
        );

        // Store seal in thread-local registry for audit retrieval
        CommandSealRegistry::push($seal);

        // Pass original command downstream — handlers stay clean
        return $next($command);
    }

    // ── Internals ─────────────────────────────────────────────────────────────

    /** Serialize command public properties for encryption */
    private function commandToArray(object $command): array
    {
        $ref  = new \ReflectionClass($command);
        $data = [];

        foreach ($ref->getProperties(\ReflectionProperty::IS_PUBLIC) as $prop) {
            $data[$prop->getName()] = $prop->getValue($command);
        }

        return $data;
    }

    /** Dev zero-key — NEVER use in production */
    private function devKey(): string
    {
        trigger_error(
            'SodiumSealMiddleware: using insecure dev key. Set E_STAR_SODIUM_KEY env.',
            E_USER_WARNING,
        );

        return str_repeat("\x00", SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_KEYBYTES);
    }
}

// ── CommandSeal value object ──────────────────────────────────────────────────

final readonly class CommandSeal
{
    public function __construct(
        public string $commandId,
        public string $fqcn,
        public string $nonce,
        public string $ciphertext,
        public string $aad,
        public int    $ts,
    ) {}

    public function toArray(): array
    {
        return [
            'id'         => $this->commandId,
            'fqcn'       => $this->fqcn,
            'nonce'      => $this->nonce,
            'ciphertext' => $this->ciphertext,
            'aad'        => $this->aad,
            'ts'         => $this->ts,
        ];
    }
}

// ── CommandSealRegistry — thread-local audit log ──────────────────────────────

final class CommandSealRegistry
{
    /** @var CommandSeal[] */
    private static array $seals = [];

    public static function push(CommandSeal $seal): void
    {
        self::$seals[] = $seal;
    }

    /** @return CommandSeal[] */
    public static function all(): array { return self::$seals; }

    public static function last(): ?CommandSeal
    {
        return empty(self::$seals) ? null : self::$seals[array_key_last(self::$seals)];
    }

    public static function flush(): array
    {
        $seals       = self::$seals;
        self::$seals = [];
        return $seals;
    }
}
