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
./yii ab-testing:disable checkout
```

## Something is wrong: stop it

`ab-testing:disable checkout` is one statement that asks for nothing and is never refused.
Everyone sees the fallback. `enable` goes on with the same allocation, and those who had a
variant get it back.

## Two operators

Every change raises the revision. Give the one you saw, and the command refuses when
somebody has changed the test since.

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
