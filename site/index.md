---
layout: home
title: A/B testing for PHP
description: A/B testing for PHP from the first page view to the verdict — deterministic assignment, targeting, events with revenue and refunds, a ClickHouse report and statistics that may be looked at every day.
hero:
  name: A/B testing for PHP
  text: From the first page view to the verdict.
  tagline: Who sees which variant, what they bought, what they returned, and whether the difference is real. Plain PHP and PSR interfaces; Yii3 wiring included.
  image:
    src: /logo-mark.svg
    alt: Logo
  actions:
    - theme: brand
      text: Getting started
      link: /guide/getting-started
    - theme: alt
      text: Choose packages
      link: /guide/choosing
    - theme: alt
      text: View on GitHub
      link: https://github.com/rasuvaeff/ab-testing
features:
  - title: The same variant, without storage
    details: A hash of the salt and the subject picks the variant on every server alike. A store or a cookie is needed only to keep people in place when the weights change.
    link: /guide/assignment
  - title: Country, device, page
    details: Rules decide who takes part, never which variant they get. In the database they change with one console command, without a deploy.
    link: /guide/targeting
  - title: Refunds are part of the result
    details: A refund names the order and is taken off the revenue of the variant. A variant that sells more and gets more of it back is not called better.
    link: /guide/events
  - title: Look every day
    details: The declared error level covers all the looks together. When the data does not support a decision, the answer is "no decision", with the reason.
    link: /guide/verdict
  - title: A broken split is found
    details: When one variant loses its participants on the way, the numbers mean nothing. The check runs before every verdict.
    link: /guide/verdict#a-split-that-went-wrong
  - title: No framework needed
    details: The core needs PSR-3 and PSR-20, the web part PSR-7 and PSR-15. Yii3 gets ready DI definitions.
    link: /guide/choosing
---

## A test in one screen

```php
$assignment = $abTesting->assign('checkout', $userId);

if ($assignment->is('green')) {
    // render the green button
}

$exposure = $abTesting->expose($assignment);

// the order is paid
$abTesting->convert(
    source: $exposure ?? $assignment,
    goal: 'purchase',
    key: $orderId,
    value: new ConversionValue(minor: 129_900, currency: 'EUR'),
    occurredAt: $paidAt,
);

// a part of it comes back two weeks later
$abTesting->refund(
    conversionKey: $orderId,
    refundKey: $refundId,
    value: new ConversionValue(minor: 29_900, currency: 'EUR'),
    occurredAt: $refundedAt,
);
```

## The packages

| Package | What it does |
|---|---|
| [ab-testing](/packages/core) | Experiments, assignment, targeting, events, trackers |
| [ab-testing-web](/packages/web) | Middleware, cookies, consent, sign-in, signed receipts |
| [ab-testing-outbox](/packages/outbox) | Events in the transaction of the order |
| [ab-testing-clickhouse](/packages/clickhouse) | Tables and the report of a test |
| [ab-testing-stats](/packages/stats) | The verdict, from numbers of any source |
| [yii3-ab-testing](/packages/yii3), [-db](/packages/yii3-db), [-outbox](/packages/yii3-outbox) | Yii3: wiring, experiments in the database, the outbox tracker |
