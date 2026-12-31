# rasuvaeff/ab-testing

[![Latest Stable Version](https://poser.pugx.org/rasuvaeff/ab-testing/v)](https://packagist.org/packages/rasuvaeff/ab-testing)
[![Total Downloads](https://poser.pugx.org/rasuvaeff/ab-testing/downloads)](https://packagist.org/packages/rasuvaeff/ab-testing)
[![Build](https://github.com/rasuvaeff/ab-testing/actions/workflows/build.yml/badge.svg)](https://github.com/rasuvaeff/ab-testing/actions/workflows/build.yml)
[![Static analysis](https://github.com/rasuvaeff/ab-testing/actions/workflows/static-analysis.yml/badge.svg)](https://github.com/rasuvaeff/ab-testing/actions/workflows/static-analysis.yml)
[![Psalm level](https://img.shields.io/badge/psalm-level_1-blue.svg)](https://github.com/rasuvaeff/ab-testing/actions/workflows/static-analysis.yml)
[![PHP](https://img.shields.io/packagist/dependency-v/rasuvaeff/ab-testing/php)](https://packagist.org/packages/rasuvaeff/ab-testing)
[![License](https://img.shields.io/badge/license-BSD--3--Clause-blue.svg)](LICENSE.md)
[Русская версия](README.ru.md)

A/B testing for PHP without a framework and without a SaaS: which variant a
subject gets, who takes part, and the events a report needs — exposures,
conversions with money, refunds. The variant is computed, not looked up, so
the same subject gets the same one in every process with no storage at all.

> **Documentation:** [rasuvaeff.github.io/ab-testing](https://rasuvaeff.github.io/ab-testing/), a guide to the whole family.
>
> Using an AI coding assistant? [llms.txt](llms.txt) contains a compact API reference you can share with the model.
> Projects with the [llm/skills](https://github.com/roxblnfk/skills) Composer plugin also get the package's agent skill in `.agents/skills/` on install.

Part of a family: `rasuvaeff/ab-testing-web` (PSR-15: subject and assignment
cookies, signed receipts), `rasuvaeff/ab-testing-outbox` (events through a
transactional outbox), `rasuvaeff/ab-testing-clickhouse` (tables and the results
query), `rasuvaeff/ab-testing-stats` (the verdict).

## Requirements

- PHP 8.3 – 8.6, 64-bit
- `psr/clock` ^1.0
- `psr/log` ^3.0

## Installation

```bash
composer require rasuvaeff/ab-testing
```

## Usage

```php
use Rasuvaeff\AbTesting\AbTesting;
use Rasuvaeff\AbTesting\ConfigExperimentProvider;
use Rasuvaeff\AbTesting\Event\ConversionValue;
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

$assignment = $abTesting->assign('checkout', $userId);

if ($assignment->is('green')) {
    // render the green button
}

$exposure = $abTesting->expose($assignment); // the subject saw it

$abTesting->convert(
    source: $exposure ?? $assignment,
    goal: 'purchase',
    key: $orderId,
    value: new ConversionValue(minor: 129_900, currency: 'RUB'),
    occurredAt: $order->paidAt,
);

$abTesting->refund(
    conversionKey: $orderId,
    refundKey: $refundId,
    value: new ConversionValue(minor: 29_900, currency: 'RUB'),
    occurredAt: $refund->createdAt,
);
```

`assign()` records nothing. `expose()` is a separate step on purpose: a variant
resolved for a prefetch or for a branch nobody saw is not an exposure.

| Method of `AbTesting` | What it does |
|---|---|
| `assign($experiment, $subjectId, $context, $forcedVariant)` | The variant. Throws `UnknownExperimentException`. Subject `null`: the fallback, or the forced variant when one is passed; nothing is recorded |
| `tryAssign(…)` | The same, `null` when the experiment does not exist: a page may outlive it |
| `expose($assignment)` | Records that the variant was shown; `null` when nothing was recorded |
| `convert($source, $goal, $key, $value, $context, $occurredAt)` | Records a goal for an assignment, an exposure or a receipt |
| `refund($conversionKey, $refundKey, $value, $occurredAt)` | Records money given back |
| `scoped($store)` | A copy for one request: a repeated exposure is recorded once |
| `experiments()`, `store()` | The `ExperimentRegistry` and the store it was given |

A subject id, a conversion key and a refund key are 1 to 190 bytes of valid
UTF-8, a goal is 1 to 64 bytes, and none of them may hold U+0000. Anything else
is an `InvalidArgumentException`, for a switched-off experiment too: nothing is
cut to fit.

### Experiments

```php
'checkout' => [
    'variants' => ['control' => 90, 'green' => 10],
    'fallbackVariant' => 'control',
    'enabled' => true,          // default
    'salt' => 'checkout.2',     // default: the name
    'targeting' => ['type' => 'in', 'attribute' => 'country', 'values' => ['DE', 'AT']],
],
```

| Rule | Why |
|---|---|
| Names: `[a-z][a-z0-9_-]*`, 64 characters at most | They are stored with every event |
| Weights: integers from 0, adding up to 1 … 1 000 000 | A variant gets its weight divided by the sum. The numbers count, not only their ratio: 1/1 instead of 50/50 keeps the shares, yet it is another allocation, and without a store about half of the subjects move. 0 keeps the variant for forcing or as a fallback |
| Salt: `[A-Za-z0-9._-]`, 128 characters at most | A new salt draws every subject again |
| An unknown key is an error, in a definition and in a built-in targeting rule | A misspelt `targeting`, or a condition under a key the rule does not read, would open the experiment wider than meant |

A switched-off experiment answers everyone with the fallback variant, a forced
one included.

The salt, the variants with their weights and targeting make one allocation,
`Experiment::$allocationId`, and a report covers one allocation: changing any of
them in a running test starts the comparison anew, and putting the old values
back goes on with the old one: the id depends on nothing else. For a real restart
take a new salt. A variant with weight 0 is
part of it as well. Adding `'qa' => 0` moves nobody, yet the report of the new
allocation starts empty, and with a store those already in are `carried_over`
and stay out of it. Add such a variant before the test starts.

Definitions may come from anywhere: implement `ExperimentProvider`, or
`LazyExperimentProvider` when there are hundreds of them and building each one costs:
then only the experiments a request asks for are built.
`ExperimentRegistry` reads it once; a long-running worker calls
`$abTesting->experiments()->reset()` between requests, or an experiment switched
off in the source stays on until the worker restarts.

### Who takes part

Targeting decides who is in the experiment, not which variant they get. Those it
excludes get the fallback variant and stay out of the report. The library does
not detect a country or a device: the application passes what it knows.

```php
use Rasuvaeff\AbTesting\AssignmentContext;

$assignment = $abTesting->assign('checkout', $userId, new AssignmentContext(
    environment: 'production',
    attributes: ['country' => 'DE', 'device' => 'phone', 'page' => 'cart'],
));
```

| Rule | Matches when |
|---|---|
| `['type' => 'attribute', 'attribute' => 'country', 'value' => 'DE']` | the attribute is strictly equal, type included |
| `['type' => 'in', 'attribute' => 'country', 'values' => ['DE', 'AT']]` | it is one of the values |
| `['type' => 'not', 'rule' => […]]` | the nested rule does not match, an unknown attribute included |
| `['type' => 'and', 'rules' => […]]`, `['type' => 'or', 'rules' => […]]` | every nested rule matches / at least one does |
| `['type' => 'environment', 'values' => ['production']]` | the environment is one of these |
| `['type' => 'share', 'salt' => 'checkout', 'from' => 0, 'to' => 1000]` | the slot of the subject for this salt, one of 10 000, is in the range; `to` is not included |

Anything but a tablet or a TV, in the cart, in production or for the staff:

```php
'targeting' => ['type' => 'and', 'rules' => [
    ['type' => 'attribute', 'attribute' => 'page', 'value' => 'cart'],
    ['type' => 'not', 'rule' => ['type' => 'in', 'attribute' => 'device', 'values' => ['tablet', 'tv']]],
    ['type' => 'or', 'rules' => [
        ['type' => 'environment', 'values' => ['production']],
        ['type' => 'attribute', 'attribute' => 'staff', 'value' => true],
    ]],
]],
```

#### A part of the traffic, and tests that exclude each other

`share` lets a part of the subjects in: 1000 slots of 10 000 are 10%. Rules with one
salt and ranges that do not overlap never let the same subject in, so two tests on
one page can be kept apart:

```php
'price' => [/* … */ 'targeting' => ['type' => 'share', 'salt' => 'checkout-page', 'from' => 0, 'to' => 5000]],
'button' => [/* … */ 'targeting' => ['type' => 'share', 'salt' => 'checkout-page', 'from' => 5000, 'to' => 10000]],
```

- Keep apart only what gets in each other's way. Experiments have different salts and
  already divide people independently, and two tests on half of the traffic each take
  about twice as long.
- The slot belongs to the subject id, not to the person. A guest who signs in has another
  id and another slot: they may leave one test and enter the other, and a stored variant
  does not change that. The variants stay comparable, some participants are lost. Run such
  tests among signed-in users, or by the browser before and after the sign-in.
- Ranges are part of the targeting, so 10% turned into 50% is a new allocation: the report
  starts anew, and those already in keep their variants.
- An overlap by mistake is not an error here: the core sees one experiment at a time.
- Without a subject id the rule does not match.

For a rule of your own implement `TargetingRule` and a `RuleDecoder`, and pass
the decoder to `new RuleParser($decoder)`.

A device is a property of the request, not of the person: a signed-in user gets
the variant on the phone and the fallback on the laptop. For such an experiment
make the browser the subject.

When there is nobody to remember — a visitor did not allow cookies — pass `null`
as the subject. They see the fallback variant on every page and nothing is
recorded. A random id instead would change the variant on every page and count
every page view as a new participant.

### Sticky variants

Without a store the variant depends on the weights, so a change from 50/50 to
90/10 moves some of those who are already in. An `AssignmentStore` keeps them in
place:

| What changes | What happens to a subject in the store |
|---|---|
| Weights | Stays |
| The variant is removed or its weight becomes 0 | Drawn again |
| Salt | Drawn again |
| The experiment is switched off, or targeting stops matching | Fallback; the variant is back when the experiment is |

Stores: `AssignmentCookie` in `ab-testing-web`, a database one in
`yii3-ab-testing-db`, `InMemoryAssignmentStore` for tests and scripts. A
`TransferableAssignmentStore` can also hand the variants of a visitor to the
user they sign in as.

`Assignment::$source` says where the variant came from: `computed`, `store`, or
`carried_over` — drawn under other weights and kept. A report counts the first
two only.

### Events

Every event is one flat row: the layout is in [docs/contract-v1.md](docs/contract-v1.md).

- **`$key` of a conversion** is your id of what happened, such as the order
  number. With it a repeat is the same event with the same `event_id`; pass the
  same `$occurredAt` too. An amount requires a key.
- **An amount** is an integer in minor units. Take it from the order on the
  server, not from the browser. No amount is not zero.
- **A refund** names only the order. It is made weeks later from a back office
  where there is no visitor; report every refund, the results query finds out
  which of them belong to an experiment.
- **Context attributes** are not stored with events unless listed in
  `new DimensionAllowList('country', 'device')`.

When the goal is reached in a later request, keep a receipt of the exposure. The
conversion then counts for the variant the subject saw, not for the one they
would get now:

```php
$receipt = $exposure->receipt();
$row = $receipt->toArray();                  // keep it with the order

$abTesting->convert(AssignmentReceipt::fromArray($row), 'purchase', key: $orderId);
```

### Trackers

| Class | What it does |
|---|---|
| `LoggerTracker` | One PSR-3 record per event: the message is the event type, the row is under `event` in the context |
| `CompositeTracker` | Calls every tracker, then throws one `TrackingFailedException` with all failures and, for an exposure, with the event the other trackers recorded (`$recorded`) |
| `FailSafeExposureTracker` | A failed exposure goes to the log instead of taking the page down. It answers with the event a tracker of the `CompositeTracker` inside did record, and with `null` when none did. Conversions and refunds still throw |
| `DeduplicatingExposureTracker` | Records an exposure once and answers a repeat with the first one; `scoped()` adds it |
| `NullTracker` | Records nothing |

```php
$tracker = new FailSafeExposureTracker(
    new CompositeTracker($outboxTracker, new LoggerTracker($logger)),
    $logger,
);
```

Put the tracker your reports read first: `CompositeTracker` answers with the
exposure of the first tracker that recorded it. When the outbox takes the
exposure and the log fails, the exposure exists: `expose()` returns it, it has a
receipt, and a repeat within the same `scoped()` object is not recorded again. A
logger of `FailSafeExposureTracker` that fails too is ignored.

Inside an open PostgreSQL transaction `FailSafeExposureTracker` does not help:
after a failed statement the transaction is already broken.

`LoggerTracker` writes at the level `info` by default. A handler that drops this
level drops the events, and nobody is told: set the level of the channel, or pass
another one to the constructor.

`LoggerTracker` with a log collector is delivery without a queue.
[examples/vector.toml](examples/vector.toml) loads the log into ClickHouse. It
reads a line that is a JSON object with the event type in `message` and the row
under `event` (the context at the top level) or under `context.event` (Monolog
`JsonFormatter`). Every other line of the same log, plain text or other JSON, is
skipped; for another shape of the line change the transforms.

### One object per request

```php
$abTesting = $shared->scoped($storeOfThisRequest); // or scoped() to keep the shared store
```

`ab-testing-web` does this for you.

### Public API

| Class | Description |
|---|---|
| `AbTesting` | Entry point |
| `Experiment`, `ExperimentProvider`, `LazyExperimentProvider`, `ConfigExperimentProvider`, `ExperimentRegistry` | Definitions and where they come from |
| `Assignment`, `DecisionReason`, `AssignmentSource` | The variant and why |
| `AssignmentResolver`, `AssignmentStore`, `TransferableAssignmentStore`, `StoredAssignment`, `InMemoryAssignmentStore` | The decision and what keeps it |
| `AssignmentContext`, `DimensionAllowList` | What targeting sees and what analytics may store |
| `Targeting\TargetingRule`, `Targeting\RuleParser`, `Targeting\RuleDecoder` | Rules and their records |
| `Targeting\AttributeRule`, `Targeting\InRule`, `Targeting\NotRule`, `Targeting\AndRule`, `Targeting\OrRule`, `Targeting\EnvironmentRule`, `Targeting\ShareRule` | Built-in rules |
| `Event\ExposureEvent`, `Event\ConversionEvent`, `Event\RefundEvent`, `Event\ConversionValue`, `Event\AssignmentReceipt` | Events |
| `Event\EventType`, `Event\EventSerializer`, `Event\EventIdGenerator`, `Event\Uuid7EventIdGenerator` | Message types, rows and ids |
| `Tracking\EventTracker` and the trackers above | Delivery |
| `SystemClock` | PSR-20 clock |
| `Exception\InvalidExperimentException`, `Exception\UnknownExperimentException`, `Exception\UnknownVariantException`, `Exception\TrackingFailedException` | Errors |

## Security

- The variant is not a secret: anyone who knows the salt and the id can compute
  it. Do not use an experiment as access control.
- `$forcedVariant` is for QA. Taking it from a query string lets a visitor pick
  a variant; forced exposures stay out of the report.
- A receipt is not signed. Sign it before it leaves the server:
  `ab-testing-web` does.
- Do not put personal data into subject ids, conversion keys or the listed
  attributes: they are stored as they are.

## Examples

See [examples/](examples/) for runnable scripts.

## Development

No PHP/Composer on the host — run in Docker via the `composer:2` image:

```bash
docker run --rm -v "$PWD":/app -w /app composer:2 composer install
docker run --rm -v "$PWD":/app -w /app composer:2 composer build
docker run --rm -v "$PWD":/app -w /app composer:2 composer cs:fix
docker run --rm -v "$PWD":/app -w /app composer:2 composer test
docker run --rm -v "$PWD":/app -w /app composer:2 composer release-check
```

Or with Make:

```bash
make install
make build
make cs-fix
make test
make test-coverage
make mutation
make release-check
```

`make test-coverage` and `make mutation` bootstrap `pcov` inside the
`composer:2` container because the base image has no coverage driver.

## License

[BSD-3-Clause](LICENSE.md)
