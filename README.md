# prototype-in/e-star

> Loyalty reward ledger skeleton — systemd-style service registry, PSR-7/15 IO gates, `urn-router` dispatch. No web layer required (`enabled=1` console mode).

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
    ├── insmod LedgerService    (e-star.ledger)
    ├── insmod RouterService    (e-star.router → prototype-in/urn-router)
    │       ├── EARN   /stars/earn
    │       ├── REDEEM /stars/redeem
    │       └── QUERY  /stars/balance
    │
    └── ConsoleGate enabled=1   (STDIN/STDOUT, ECMA-404 JSON lines)
```

No HTTP server. No landing page. Pure IO gate.

---

## Usage

```bash
# Earn stars
echo '{"method":"EARN","path":"/stars/earn","stars":10,"memo":"Hesburger"}' | php bin/e-star
# → {"ok":true,"balance":10}

# Redeem
echo '{"method":"REDEEM","path":"/stars/redeem","stars":4,"memo":"KFC pie"}' | php bin/e-star
# → {"ok":true,"balance":6}

# Query
echo '{"method":"QUERY","path":"/stars/balance"}' | php bin/e-star
# → {"balance":6,"entries":[...],"total":2}
```

---

## systemd (insmod-style deployment)

```bash
# Copy unit file
sudo cp config/e-star.service /etc/systemd/system/

# Install to /opt
sudo mkdir -p /opt/prototype.in/e-star
sudo /usr/sbin/composer install --working-dir=/opt/prototype.in/e-star

# Enable + start
sudo systemctl daemon-reload
sudo systemctl enable --now e-star
sudo systemctl status e-star
```

---

## Service Registry

```php
use PrototypeIn\EStar\Kernel\Kernel;
use PrototypeIn\EStar\Service\ServiceRegistry;

$kernel = Kernel::create()->boot();

// lsmod — list loaded units
// ['e-star.ledger', 'e-star.router']

// Custom service insmod
$kernel->insmod(new MyCustomService());
```

---

## Related

| Package | Role |
|---|---|
| [`prototype-in/urn-router`](https://packagist.org/packages/prototype-in/urn-router) | URN routing |
| [`prototype-in/skeleton`](https://packagist.org/packages/prototype-in/skeleton) | App skeleton |
| [`prototype-in/adr`](https://packagist.org/packages/prototype-in/adr) | ADR Kernel |

---

## License

MIT © [Povilas Brilius](https://prototype.in)
