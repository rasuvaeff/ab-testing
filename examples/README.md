# Examples

| Script | Shows | Needs server? |
|---|---|---|
| `basic.php` | Choice, exposure, conversion from a receipt, a repeated webhook, refund | No |
| `targeting.php` | Who takes part: country, device, page | No |
| `exclusive.php` | Two tests that never share a visitor, and a test for a part of the traffic | No |
| `sticky.php` | A change of weights with a store and without one | No |
| `log-shipping.php` | Events as JSON lines for a log collector | No |
| `vector.toml` | [Vector](https://vector.dev) configuration that loads those lines into the ClickHouse tables of `ab-testing-clickhouse` | Vector, ClickHouse |

`vector.toml` reads a line when it is a JSON object with the event type in
`message` and the row under `event`, as `log-shipping.php` writes it, or under
`context.event`, as Monolog's `JsonFormatter` does. Every other line of the same
log — plain text, other JSON, an event type without a row — is dropped in the
collector and never reaches ClickHouse. For a logger that writes another shape,
change the lines of the three transforms that find the row.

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
docker run --rm -v "$PWD":/app -w /app composer:2 php examples/exclusive.php
docker run --rm -v "$PWD":/app -w /app composer:2 php examples/sticky.php
docker run --rm -v "$PWD":/app -w /app composer:2 php examples/log-shipping.php
```
