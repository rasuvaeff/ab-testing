---
title: Delivery
description: Two ways of the events to analytics — an outbox in the transaction of the order, or the log and a collector. Both write the same rows.
---

# Delivery

A page must not wait for the analytics database. The event is written down next to the
page, and something else carries it.

| | Queue | Log |
|---|---|---|
| Tracker | `OutboxTracker` | `LoggerTracker` |
| An event is lost when | the transaction is rolled back, and then the order is too | the log line is |
| Needs | a table and a worker | a collector such as Vector |

## Through the outbox

```bash
composer require rasuvaeff/ab-testing-outbox
```

```php
use Rasuvaeff\AbTesting\AbTesting;
use Rasuvaeff\AbTesting\Outbox\OutboxTracker;

$abTesting = new AbTesting(
    experiments: $experiments,
    tracker: new OutboxTracker($outbox), // Rasuvaeff\Outbox\Outbox
);
```

Call `convert()` and `refund()` in the transaction that changes the order: there is then
no order without its event and no event without its order.

## Through the log

`LoggerTracker` writes one record per event at the level `info`. A handler that drops
this level drops the events.
[vector.toml](https://github.com/rasuvaeff/ab-testing/blob/master/examples/vector.toml)
of the core loads them into ClickHouse and skips everything else in the log.

## Both, and failures

```php
use Rasuvaeff\AbTesting\Tracking\CompositeTracker;
use Rasuvaeff\AbTesting\Tracking\FailSafeExposureTracker;
use Rasuvaeff\AbTesting\Tracking\LoggerTracker;

$tracker = new FailSafeExposureTracker(
    new CompositeTracker($outboxTracker, new LoggerTracker($logger)),
    $logger,
);
```

`FailSafeExposureTracker` keeps the page alive when an exposure cannot be written.
Conversions and refunds still throw. Inside a PostgreSQL transaction it does not help: a
failed statement has already broken the transaction.

An event may arrive twice on either way. The report counts it once.
