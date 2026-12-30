---
title: Getting started
description: Install the core, define an experiment, show a variant, record the order and the refund.
---

# Getting started

The core needs no framework, no database and no queue. PHP 8.3 – 8.6, 64-bit.

```bash
composer require rasuvaeff/ab-testing
```

## Define an experiment

```php
use Rasuvaeff\AbTesting\AbTesting;
use Rasuvaeff\AbTesting\ConfigExperimentProvider;
use Rasuvaeff\AbTesting\Tracking\LoggerTracker;

$abTesting = new AbTesting(
    experiments: new ConfigExperimentProvider([
        'checkout' => [
            'variants' => ['control' => 50, 'green' => 50],
            'fallbackVariant' => 'control',
        ],
    ]),
    tracker: new LoggerTracker($logger), // any PSR-3 logger
);
```

The numbers are weights. `fallbackVariant` is what everyone sees who takes no part.

## Show the variant

```php
$assignment = $abTesting->assign('checkout', $userId);

if ($assignment->is('green')) {
    // render the green button
}

$exposure = $abTesting->expose($assignment);
```

`assign()` records nothing. Call `expose()` when the person has really seen the
variant: one resolved for a prefetch or for a hidden block is not an exposure.

## Record the order

```php
use Rasuvaeff\AbTesting\Event\ConversionValue;

$abTesting->convert(
    source: $exposure ?? $assignment,
    goal: 'purchase',
    key: $orderId,
    value: new ConversionValue(minor: 129_900, currency: 'EUR'),
    occurredAt: $paidAt,
);
```

An order is usually paid in another request, or by a webhook with no visitor at all.
Keep a [receipt](/guide/events#a-goal-in-a-later-request) with the order for that.

## What next

| You have | Add |
|---|---|
| A web page with guests | [Visitors, cookies, sign-in](/guide/visitors) |
| A question who should take part | [Targeting](/guide/targeting) |
| Events that must not be lost | [Delivery](/guide/delivery) |
| Events, and a wish to know who won | [The report](/guide/report) and [the verdict](/guide/verdict) |
| A Yii3 application | [Wiring](/guide/yii3) |

Runnable scripts are in
[examples/](https://github.com/rasuvaeff/ab-testing/tree/master/examples) of the core;
[shop.php](https://github.com/rasuvaeff/ab-testing-web/blob/master/examples/shop.php)
of the web package plays a whole shop from the page to the refund.
