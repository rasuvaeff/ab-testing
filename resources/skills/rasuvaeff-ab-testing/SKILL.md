---
name: rasuvaeff-ab-testing
description: >-
  Run A/B tests in PHP with rasuvaeff/ab-testing — AbTesting, Experiment,
  ConfigExperimentProvider, AssignmentContext, targeting rules, AssignmentStore,
  AssignmentReceipt, ConversionValue, EventTracker. Use when adding or changing an
  experiment, choosing who takes part, changing weights of a running test,
  recording exposures, conversions, order amounts or refunds, or debugging why a
  user got a certain variant in a project that has this package installed.
---

# rasuvaeff/ab-testing

Core of the A/B testing family, namespace `Rasuvaeff\AbTesting\`. The API with
examples is in `vendor/rasuvaeff/ab-testing/llms.txt`; read it before writing code.

## Check on every change

1. **Exposure where the variant is shown.** `assign()` records nothing. Call
   `expose()` in the code path that renders the variant, not where the variant is
   resolved; not in a prefetch, not for a branch that was not taken.
2. **Conversion for the variant that was seen.** In the same request pass
   `$exposure ?? $assignment`. In a later one keep the receipt with the order and
   pass it: assigning again may give another variant.
3. **Orders are idempotent.** An amount needs `key`. A repeat needs the same
   `key` and the same `occurredAt`: take the time from the order, not from now.
4. **Amount from the server.** Integer in minor units, from the order. Never from
   the browser, a form or a receipt.
5. **Every refund is reported** with the order key and its own refund key,
   whether or not the order was in an experiment.
6. **No personal data** in subject ids, keys and `DimensionAllowList`.

## Changing a running experiment

| Want | Do |
|---|---|
| Stop it | `enabled: false`. Everyone gets the fallback, forced variants included |
| Continue it | `enabled: true`: the same allocation goes on |
| Give a variant more traffic | Change the weights. With a store those already in stay where they are; the comparison starts anew, because a report covers one allocation |
| Write the same shares with other numbers (50/50 as 1/1) | Do not: without a store about half of the subjects move, and it is a new allocation either way |
| Add a variant with weight 0, such as `qa` for forcing | Before the test starts. Later it moves nobody, yet it is a new allocation: the report starts from zero, and with a store those already in are `carried_over` and stay out of it |
| Restart from zero | A new `salt`: every subject is drawn again. Changing the weights and back is no restart: the old comparison goes on |
| Record events through the log | The channel must let the level of `LoggerTracker` through (`info` by default) |
| Add or narrow targeting | The comparison starts anew as well |
| Let 50% in instead of 10% (`share`) | Targeting too: a new comparison, the variants of those already in stay. Ramp up first, then run the test at one share |
| Keep two tests on one page apart | `share` rules with one salt and ranges that do not overlap, before both start |

Do not reuse the name of a finished experiment for another idea without a new salt:
the same people would land in the same groups.

## Why did this user get this variant

Look at `Assignment::$reason` and `$source`:

| Value | Meaning |
|---|---|
| `fallback_disabled` | The experiment is off |
| `fallback_targeting_mismatch` | Targeting does not match. Check the type first: `1`, `1.0` and `"1"` are different |
| `fallback_no_subject` | There is nobody to remember: no consent to cookies. Nothing is recorded |
| `forced` | An override was passed |
| `assigned` + `computed` | Drawn from the salt, the subject and the weights |
| `assigned` + `store` | Kept from an earlier request of the same allocation |
| `assigned` + `carried_over` | Drawn under other weights or targeting and kept; not in the current report |

## Common mistakes

- `share` rules with different salts, meant to exclude each other: only one salt does.
  Overlapping ranges are not reported by the core; `ab-testing:list` of
  `yii3-ab-testing-db` warns about them.
- Tests that exclude each other on a site where guests sign in: the slot is of the id, so
  a sign-in may move a person from one test to the other. Run them among signed-in users.
- A second condition written as an extra key of a rule, such as `environment`
  inside an `attribute` rule: a built-in rule takes exactly its own keys, so
  this is an error. Wrap the two rules in `and`.
- The log or metrics tracker first in a `CompositeTracker`: `expose()` answers
  with the exposure of the first tracker that recorded it. Put the one the
  reports read first, and wrap the composite in `FailSafeExposureTracker` so
  that a failure of the others keeps the receipt.
- A log collector that forwards every line: with `LoggerTracker` a line is an
  event only when it is a JSON object with the event type in `message` and the
  row under `event` or `context.event` (Monolog `JsonFormatter`). Drop the rest
  in the collector, as `examples/vector.toml` in the repository of the package
  does: one line with unknown fields makes ClickHouse refuse the whole batch.
- U+0000 in a subject id, a key or a goal: refused with
  `InvalidArgumentException`, like an empty or too long value.
- A device or a page as a targeting attribute with a signed-in user as the
  subject: the same person is in the experiment on one device and out on another.
- One `AbTesting` for all requests of a worker without `scoped()` and without
  `experiments()->reset()`: repeated exposures, and a switch that does not work.
- Catching the exception of a tracker inside a PostgreSQL transaction and going
  on: the transaction is already broken.
