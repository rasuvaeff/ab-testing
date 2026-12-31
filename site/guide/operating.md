---
title: Running a test from the console
description: Start, reweight, target and stop a test of a Yii3 application without a deploy.
---

# Running a test from the console

```bash
composer require rasuvaeff/yii3-ab-testing-db
```

Experiments are rows of a table, and the package binds the provider that reads them.

```bash
./yii ab-testing:create checkout '{"control":50,"green":50}' control
./yii ab-testing:enable checkout
./yii ab-testing:target checkout '{"type":"attribute","attribute":"device","value":"phone"}'
./yii ab-testing:reweight checkout '{"control":20,"green":80}'
./yii ab-testing:list
./yii ab-testing:disable checkout --by=anna
./yii ab-testing:history checkout
```

## Something is wrong: stop it

`ab-testing:disable checkout` is one statement that asks for nothing and is never refused.
Everyone sees the fallback. `enable` goes on with the same allocation, and those who had a
variant get it back.

The whole test stops, not one variant. To take one variant out and go on with the rest,
give it the weight 0 with `ab-testing:reweight`; the report then starts anew.

The command drops the cached definitions in the cache it shares with the application. A
cache that lives in one process or on one host, such as APCu, is not reached from the
console: there the test goes on for up to `cacheTtl` seconds, 60 by default.

## Let an alert stop it

Errors and latency are watched by the monitoring you have already, and it is much faster
than any A/B report. Let it call the switch:

1. Log or count errors with the name of the variant, for example as a label of the metric.
2. Alert when the variant is clearly worse than the control for some minutes, not at one
   spike.
3. The alert runs `./yii ab-testing:disable checkout --by=alert`. It may run twice: a
   stopped test stays stopped.

A slow loss is found by the [verdict](/guide/verdict): read the report by a schedule and
stop the test at `WorseThanControl`. For a goal where fewer is better, such as an error,
[say so in the plan](/guide/verdict#when-lower-is-better), or fewer errors are "worse".

There is no automatic switch in the packages: which loss is worth a stop is a decision of
the application.

## Who changed it

`ab-testing:history` shows every change with its time, the name given in `--by` and the
weights, salt and targeting after it. The history is written after the change and never
stands in the way of the switch.

## Two operators

Every change raises the revision. Give the one you saw, and the command refuses when
somebody has changed the test since.

## Two tests that must not meet

With [`share` rules](/guide/targeting#two-tests-that-must-not-meet) of one salt
`ab-testing:list` warns when the ranges of two running tests overlap.

::: warning
Update every server to `ab-testing` 0.2 before the first `share` rule is stored. An older
one does not know the rule and takes the test for one that does not exist.
:::

## The end of a test

Remove it from the code, stop it, wait for `cacheTtl`, delete it:

```bash
./yii ab-testing:disable checkout --by=anna
./yii ab-testing:delete checkout --by=anna
```

A running test is not deleted. The kept variants of its participants go with it, the
history stays. A new test with the same name, weights, salt and targeting would go on with
the old report: give it another name or another salt.

`./yii ab-testing:cleanup 30` by a schedule deletes the kept variants of tests stopped 30 or
more days ago and leaves the tests.
Do not enable such a test again: those who kept a variant through a change of the weights
would be drawn anew inside the same allocation. Start a new one.

## A row that cannot be read

It does not take the other tests down. `ab-testing:list` tells what is wrong and shows the
row as it is stored; `ab-testing:update` writes the whole definition anew.

::: warning
`ab-testing:update` replaces everything. Without `--salt` every subject is drawn again,
without `--targeting` everyone takes part, without `--run` the test is stopped.
:::

## In a release

A migration of the application can create the test with
`DbExperimentRepository::create()`. Later changes stay with the commands.
