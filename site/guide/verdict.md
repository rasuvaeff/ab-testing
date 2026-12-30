---
title: The verdict
description: Plan the test, look every day, stop at the first decision — and what "no decision" means.
---

# The verdict

The ClickHouse report brings it along. With numbers from another database install
`rasuvaeff/ab-testing-stats` alone.

## Plan before the start

```php
use Rasuvaeff\AbTesting\Stats\TestPlan;

$plan = TestPlan::forConversion(
    control: 'control',
    weights: ['control' => 1, 'green' => 1],
    decidingMetrics: ['purchase'],
    baselineRate: 0.03, // 3% buy now
    minimalLift: 0.10,  // 3.0% -> 3.3% is worth finding
);

$plan->plannedParticipants; // 203 766 for the whole test
```

Store the plan with the test. Changing it after a look at the results voids the error
level.

## Look

```php
$report = $conversions->verdict($plan, 'purchase');

$green = $report->comparisons['green'];
$green->outcome; // Outcome::BetterThanControl
$green->reason;  // why there is no decision, or null
$green->difference?->lower;
```

| Outcome | Meaning |
|---|---|
| `BetterThanControl` | the whole interval of the difference is above zero |
| `WorseThanControl` | it is below zero |
| `NoDecisionYet` | too few data, the interval covers zero, or the amounts cannot be trusted |
| `SampleRatioMismatch` | people are not split as the weights say |

**The first look with a decision ends the test.** Store that report and stop: a later look
may again say "no decision".

## Why you may look every day

An ordinary significance test is made for one look at a size chosen in advance. Looked at
every day, it finds a winner between two identical variants far more often than its 5%.
Here the interval is valid at every look. In simulations of identical variants with 28 to
300 looks a declared 5% gave at most 2.3% of false decisions.

It has a price: the planned test is 1.9 times larger than one that is looked at once. With
the planned effect half of the tests end at about 60% of the plan.

## A split that went wrong

A redirect loses people of one variant, a script does not load, a bot sees only the
control. Then the variants have different people, and the numbers mean nothing. The check
compares the split with the weights at every look. At 50/50 a variant that lost half of
its participants is seen from about 150 of them, one that lost a tenth from about 5000.

## Several variants

Variants are compared with the control, not with each other. `betterThanControl()` lists
those that beat it; which of them is the best the package does not say.

How it is computed and measured:
[docs/method.md](https://github.com/rasuvaeff/ab-testing-stats/blob/master/docs/method.md).
