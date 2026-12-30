---
title: Assignment
description: How a variant is drawn, why the same subject always gets the same one, and what changes it.
---

# Assignment

## The draw

The variant depends on three things: the salt of the experiment, the id of the subject
and the weights. The first 60 bits of `sha256(salt + ":" + subject)` are taken modulo
the sum of the weights, and the variants, in the order of their names, share that range.
No storage is asked, and every server gives the same answer.

The formula is a part of the [contract](/contract): it does not change under a running
test.

## Weights

Weights are integers from 0 that add up to 1 … 1 000 000. A variant gets its weight
divided by the sum.

::: warning The numbers count, not only their ratio
50/50 written as 1/1 keeps the shares, yet it is another allocation: about half of the
subjects move.
:::

A variant with the weight 0 is given to nobody and can still be forced or be the
fallback.

## What a decision says

| `$assignment` | Values |
|---|---|
| `variant`, `is('green')` | what to show |
| `reason` | `assigned`, `forced`, `fallback_disabled`, `fallback_targeting_mismatch`, `fallback_no_subject` |
| `source` | `computed`, `store`, `carried_over` |

Only `assigned` that was not `carried_over` from earlier weights counts in the report.

## The order of the checks

1. The experiment exists and the id is within its limits. Otherwise an exception.
2. The experiment is switched off: the fallback, for everyone.
3. A variant is forced: that one.
4. Targeting does not match: the fallback.
5. There is no subject: the fallback.
6. A stored variant, or a new draw.

So the switch reaches everyone, forced and stored variants included.

## Forcing a variant

```php
$abTesting->assign('checkout', $userId, forcedVariant: 'green');
```

It is meant for testing by hand. Such exposures stay out of the report.

## Nobody to remember

Pass `null` as the subject when there is no stable id, for example when a visitor did
not allow cookies. They see the fallback and nothing is recorded. A random id instead
would change the variant on every page and count every view as a new person.
