---
title: Choosing packages
description: Which packages to install for which application — definitions, visitors, delivery, report and verdict.
---

# Choosing packages

Every package answers one question. Take the ones you have the question for.

## Where the experiments are

| | Install | Take it when |
|---|---|---|
| In the config | the core | a change comes with a deploy anyway |
| In the database | `yii3-ab-testing-db` | weights, targeting and the kill switch must change without a deploy (Yii3) |
| Elsewhere | implement `ExperimentProvider` | you have an admin of your own |

## Who takes part

| | Install |
|---|---|
| Signed-in users, a console, an API with ids | the core: pass the id |
| Guests on a site | `ab-testing-web` |

## What keeps the variant

| | Survives new weights | Survives another device |
|---|---|---|
| Nothing | no | yes, the draw is the same everywhere |
| `AssignmentCookie` of `ab-testing-web` | yes | no |
| `DbAssignmentStore` of `yii3-ab-testing-db` | yes | yes, for signed-in users |

## How the events travel

| | Install | Take it when |
|---|---|---|
| Through a queue | `ab-testing-outbox` and a storage of `outbox` | an event must not be lost, and there are workers already |
| Through the log | the core and a collector such as Vector | there is a log pipeline already |

Both produce the same rows. Neither touches the analytics database while the page is
being made.

## Who won

| | Install |
|---|---|
| Events in ClickHouse | `ab-testing-clickhouse`; the verdict comes with it |
| Numbers of your own from any database | `ab-testing-stats` alone |

## Common sets

| Application | Packages |
|---|---|
| A PSR-15 shop | `ab-testing-web`, `ab-testing-outbox`, `ab-testing-clickhouse` |
| The same on Yii3 | `yii3-ab-testing`, `yii3-ab-testing-db`, `yii3-ab-testing-outbox`, `ab-testing-clickhouse` |
| A log pipeline, no workers | `ab-testing-web`, `ab-testing-clickhouse` |
| Another A/B tool, no statistics in it | `ab-testing-stats` |
