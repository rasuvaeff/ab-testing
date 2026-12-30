---
title: Exposures, orders, refunds
description: The three events of a test, why an amount needs a key, how a repeat is counted once and how a refund finds its order.
---

# Exposures, orders, refunds

| Event | Says |
|---|---|
| Exposure | this subject saw this variant |
| Conversion | the subject reached a goal, with an amount or without |
| Refund | this money went back for this order |

## Amounts

An amount is an integer in minor units with a currency. Take it from the order on the
server, never from the browser. No amount is not zero: a sign-up without an amount does
not lower the average order.

## The key makes a repeat harmless

The key of a conversion is your id of what happened, such as the order number. A webhook
that comes twice, a job that is retried: with the same key it is the same event. Pass the
time of the order too, not the time of the call.

An amount without a key is refused: the repeat would double the revenue, and a refund
would find nothing.

## Refunds

A refund names the order and nothing else. It is made weeks later from a back office
where there is no visitor. Report every refund; the report finds out which of them belong
to a test. Several partial refunds of one order need keys of their own.

## A goal in a later request

The order is paid tomorrow, from another device or by a webhook. Keep the receipt of the
exposure with the order: the conversion then counts for the variant the person saw, not
for the one they would get now.

```php
use Rasuvaeff\AbTesting\Event\AssignmentReceipt;

$row = $exposure->receipt()->toArray(); // keep it with the order

// later, in a worker
$abTesting->convert(AssignmentReceipt::fromArray($row), 'purchase', key: $orderId, occurredAt: $paidAt);
```

When the receipt travels through the browser, in a form of the order, sign it with
`ReceiptCodec` of [the web package](/packages/web).

## What is stored about a person

The subject id as it is, so use internal ids and never an email. Attributes of the
context are not stored unless they are listed:

```php
use Rasuvaeff\AbTesting\DimensionAllowList;

new DimensionAllowList('country', 'device');
```

The columns of every event are in the [contract](/contract).
