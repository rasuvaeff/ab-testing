---
title: The report
description: Conversions and net revenue per variant from ClickHouse — windows, refunds, the cap, and who is counted.
---

# The report

```bash
composer require rasuvaeff/ab-testing-clickhouse
```

Create the tables from one deploy step:

```php
use Rasuvaeff\AbTesting\ClickHouse\AnalyticsSchema;
use Rasuvaeff\AbTesting\ClickHouse\SchemaMigrations;

$schema = new AnalyticsSchema(); // ab_exposures, ab_conversions, ab_refunds
(new SchemaMigrations($client, $schema))->apply();
```

## How many bought

```php
use Rasuvaeff\AbTesting\ClickHouse\ResultsReader;
use Rasuvaeff\Duration\Duration;

$reader = new ResultsReader($client, $schema);
$conversions = $reader->conversions(
    experiment: $abTesting->experiments()->get('checkout'),
    goal: 'purchase',
    attributionWindow: Duration::days(7),
);
```

The attribution window is the time a person has to buy after the first exposure. Whoever
came yesterday is in `assigned` and not yet in `participants`: otherwise the latest ones
would look like people who did not buy.

## How much they brought

```php
$revenue = $reader->revenue(
    experiment: $abTesting->experiments()->get('checkout'),
    goal: 'purchase',
    currency: 'EUR',
    attributionWindow: Duration::days(7),
    refundWindow: Duration::days(14),
    capPerParticipant: 100_000, // 1000.00 EUR
);

$green = $revenue->variants['green'];
$green->converted; // people who bought
$green->gross;     // what they ordered
$green->refunds;   // what went back
$green->net;       // what is left, each person up to the cap
```

- **The refund window** is the time an order has to come back. A person is counted when
  both windows have closed.
- **The cap** limits what one person counts for. One wholesale order outweighs a thousand
  usual ones, and without a cap the comparison is wrong more often than declared. Choose
  it before the start.
- **`refundWindow: Duration::zero()`** gives a preliminary sum to watch a test by. It has
  no verdict.

## Who is counted

| | |
|---|---|
| Drawn in this allocation and saw the variant | yes, from the first exposure |
| Kept from earlier weights, forced, fallback | no |
| Saw two variants | no, `mixed` tells how many |
| The same order reported again | once |

`$revenue->isSound()` is false when the amounts cannot be trusted: several currencies,
orders without an amount, refunds above the order.
