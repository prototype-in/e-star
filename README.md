# prototype-in/e-star

> Loyalty reward ledger skeleton — systemd-style service registry, PSR-7/15 IO gates, `urn-router` + `league/tactician` command bus, XCHACHA20-Poly1305 AEAD command sealing, SODA FFI speech gate. No web layer required.

[![PHP](https://img.shields.io/badge/PHP-8.1+-blue)](https://php.net)
[![License](https://img.shields.io/badge/license-MIT-green)](LICENSE)
[![Packagist](https://img.shields.io/packagist/v/prototype-in/e-star)](https://packagist.org/packages/prototype-in/e-star)

---

## Install

```bash
/usr/sbin/composer require prototype-in/e-star
```

---

## Architecture

```
Kernel::create()->boot()->run()
│
├── insmod UuidGeneratorService  (e-star.uuid)       ← ramsey/uuid v7
├── insmod LedgerService         (e-star.ledger)
├── insmod AccountService        (e-star.accounts)   ← multi-account, FileStorageAdapter
├── insmod CommandBusService     (e-star.bus)        ← league/tactician
│       ├── SodiumSealMiddleware  XCHACHA20-POLY1305 AEAD + uuid7 audit ID
│       ├── AsrCommandMiddleware  ASR/RNN-T source tagging
│       └── CommandHandlerMiddleware
│               ├── EarnStarsCommand   → EarnStarsHandler
│               ├── RedeemStarsCommand → RedeemStarsHandler
│               └── QueryBalanceCommand→ QueryBalanceHandler
│
├── insmod RouterService         (e-star.router)     ← prototype-in/urn-router
│       ├── EARN   /stars/earn    → EarnStarsCommand
│       ├── REDEEM /stars/redeem  → RedeemStarsCommand
│       └── QUERY  /stars/balance → QueryBalanceCommand
│
└── Gates (first enabled wins)
        ├── [withGate()] user-supplied  ← prepended, shadows defaults
        ├── ConsoleGate  enabled=1       STDIN/STDOUT ECMA-404 JSON lines
        └── JsonGate     enabled=0       batch file/stream (opt-in)
```

No HTTP server. No landing page. Pure IO gate.

---

## IO Protocol (ECMA-404 JSON lines)

```bash
# Earn stars (text mode)
echo '{"method":"EARN","path":"/stars/earn","account":"e-star.account.povilas","stars":10,"memo":"Hesburger"}' \
    | php bin/e-star
# → {"ok":true,"balance":10,"earned":10,"source":"manual"}

# Redeem
echo '{"method":"REDEEM","path":"/stars/redeem","account":"e-star.account.povilas","stars":4,"memo":"KFC pie"}' \
    | php bin/e-star
# → {"ok":true,"balance":6,"redeemed":4}

# Query
echo '{"method":"QUERY","path":"/stars/balance","account":"e-star.account.povilas"}' \
    | php bin/e-star
# → {"balance":6,"entries":[...],"total":2}

# Speech mode (SodaFFIGate — 320-byte 16kHz mono int16 PCM, base64)
echo '{"method":"EARN","path":"/stars/earn","account":"e-star.account.povilas","stars":5,"audio_chunk":"<base64>"}' \
    | php bin/e-star
# → {"ok":true,"balance":11,"earned":5,"source":"soda"}
```

---

## Fluent Kernel API

```php
use PrototypeIn\EStar\Kernel\Kernel;
use PrototypeIn\EStar\Gate\SodaFFIGate;
use PrototypeIn\EStar\Gate\SodaTransducerGate;
use PrototypeIn\EStar\Gate\ConsoleGate;

// Default — ConsoleGate, no speech:
Kernel::create()->boot()->run();

// With SODA FFI speech gate (nspawn bind /soda/libsoda.so):
Kernel::create()
    ->withGate(new SodaFFIGate(enabled: true, sodaPath: '/soda/libsoda.so'))
    ->boot()
    ->run();

// With transducer envelope (timestamp + version wrapper):
Kernel::create()
    ->withGate(
        (new SodaTransducerGate(new ConsoleGate(), enabled: true))
            ->xfIn(fn($p, $next)  => $next(array_merge($p, ['_ts' => time()])))
            ->xfOut(fn($p, $next) => $next(['v' => '1', 'data' => $p]))
    )
    ->insmod(new MyCustomService())   // pre-boot queue
    ->boot()
    ->run();

// Post-boot live insmod:
$kernel = Kernel::create()->boot();
$kernel->insmod(new AnotherService());
$kernel->lsmod(); // ['e-star.uuid','e-star.ledger','e-star.accounts','e-star.bus','e-star.router',...]
```

---

## IO Gates

| Gate | enabled | Description |
|---|---|---|
| `ConsoleGate` | `true` | Default. STDIN/STDOUT, ECMA-404 JSON lines |
| `JsonGate` | `false` | Batch JSON file/stream. `push(array ...$cmds)` for testing |
| `SodaTransducerGate` | configurable | Wraps any gate with stacked xfIn/xfOut transducers |
| `SodaFFIGate` | configurable | Chrome SODA RNN-T speech-to-text via PHP FFI + libsoda.so |

`withGate()` gates are prepended — first `isEnabled() === true` wins.

---

## Command Bus (league/tactician)

```php
use PrototypeIn\EStar\Bus\Command\EarnStarsCommand;
use PrototypeIn\EStar\Bus\Middleware\SodiumSealMiddleware;
use PrototypeIn\EStar\Bus\Middleware\CommandSealRegistry;

$kernel = Kernel::create()->boot();
$bus    = $kernel->registry()->get('e-star.bus');

$bus->handle(new EarnStarsCommand(
    accountUrn: 'e-star.account.povilas',
    stars:      10,
    memo:       'Starbucks latte',
    source:     'manual',
));

// Audit trail — last sealed command:
$seal = CommandSealRegistry::last();
// $seal->commandId  → '019xxx...' (uuid v7, time-ordered)
// $seal->ciphertext → hex(XCHACHA20-POLY1305 encrypted payload)
// $seal->aad        → 'EarnStarsCommand|019xxx|1742...'
```

### Middleware stack

| Middleware | Role |
|---|---|
| `SodiumSealMiddleware` | XCHACHA20-POLY1305 AEAD encrypt + `ramsey/uuid` v7 audit ID |
| `AsrCommandMiddleware` | Tags `source='soda'` commands, logs RNN-T token |
| `CommandHandlerMiddleware` | tactician dispatch to handler |

---

## Security — SodiumSealMiddleware

```bash
# Generate key (once, store securely):
export E_STAR_SODIUM_KEY=$(php -r "echo sodium_bin2hex(random_bytes(32));")

# Deploy:
E_STAR_SODIUM_KEY=<hex> php bin/e-star
```

Falls back to zero-key (dev) with `E_USER_WARNING` if `E_STAR_SODIUM_KEY` unset.

Algorithm: `sodium_crypto_aead_xchacha20poly1305_ietf_encrypt`
- 192-bit random nonce per command
- AAD: `{FQCN}|{uuid7}|{timestamp}`
- Ciphertext stored in `CommandSealRegistry` (in-process audit log)

---

## UUID Generator

```php
$gen = $kernel->registry()->get('e-star.uuid');

$gen->v7string();    // '019xxx...' — time-ordered, ms precision
$gen->v4();          // random UuidInterface
$gen->accountUrn();  // 'e-star.account.019xxx...'
$gen->commandUrn();  // 'e-star.cmd.019xxx...'
```

---

## Storage

Default: `FileStorageAdapter` — zero-dep JSONL, `flock()` safe, `/var/lib/e-star/`.

Swap adapter before boot:

```php
// SQLite/MySQL via prototype-in/orm (coming):
$kernel->registry()->bind('e-star.storage', new PdoStorageAdapter($pdo));
```

---

## systemd deployment

```bash
# Install
sudo cp config/e-star.service /etc/systemd/system/
sudo mkdir -p /opt/prototype.in/e-star
sudo E_STAR_SODIUM_KEY=<hex> /usr/sbin/composer install \
    --working-dir=/opt/prototype.in/e-star --no-dev --optimize-autoloader

# SodaFFIGate — nspawn bind mount:
systemd-nspawn \
    --bind=/opt/soda/libsoda.so:/soda/libsoda.so \
    --machine=e-star \
    -- php /opt/prototype.in/e-star/bin/e-star

# Or plain:
sudo systemctl enable --now e-star
sudo systemctl status e-star
```

---

## Dependencies

| Package | Role |
|---|---|
| `prototype-in/urn-router` | PSR-7 URN routing |
| `league/tactician` | Command bus |
| `ramsey/uuid` | UUID v7 (time-ordered) + v4 |
| `ext-sodium` | XCHACHA20-POLY1305 AEAD |
| `psr/http-message` | PSR-7 |
| `psr/http-server-middleware` | PSR-15 |
| `psr/log` | PSR-3 logging |

---

## Related

| Package | Role |
|---|---|
| [`prototype-in/urn-router`](https://packagist.org/packages/prototype-in/urn-router) | URN routing backbone |
| [`prototype-in/skeleton`](https://packagist.org/packages/prototype-in/skeleton) | App skeleton |
| [`prototype-in/adr`](https://packagist.org/packages/prototype-in/adr) | ADR Kernel |
| [`prototype-in/orm`](https://packagist.org/packages/prototype-in/orm) | ORM (PdoStorageAdapter target) |
| [`prototype-in/enigma-kernel`](https://packagist.org/packages/prototype-in/enigma-kernel) | GPG/JWT trust chain |

---

## License

MIT © [Povilas Brilius](https://prototype.in)
