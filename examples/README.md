# Examples

| Script | Shows | Needs server? |
|---|---|---|
| `basic.php` | Choice, exposure, conversion from a receipt, a repeated webhook, refund | No |
| `targeting.php` | Who takes part: country, device, page | No |
| `sticky.php` | A change of weights with a store and without one | No |
| `log-shipping.php` | Events as JSON lines for a log collector | No |
| `vector.toml` | [Vector](https://vector.dev) configuration that loads those lines into the ClickHouse tables of `ab-testing-clickhouse` | Vector, ClickHouse |

The scripts load `vendor/autoload.php`, so a clean checkout needs dependencies
installed first:

```bash
make install
# or
docker run --rm -v "$PWD":/app -w /app composer:2 composer install
```

Run with Docker:

```bash
docker run --rm -v "$PWD":/app -w /app composer:2 php examples/basic.php
docker run --rm -v "$PWD":/app -w /app composer:2 php examples/targeting.php
docker run --rm -v "$PWD":/app -w /app composer:2 php examples/sticky.php
docker run --rm -v "$PWD":/app -w /app composer:2 php examples/log-shipping.php
```
