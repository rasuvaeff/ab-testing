# AGENTS.md — ab-testing

Guidance for AI agents working on this package. Read before changing code.

## What this is

Framework-agnostic core of the A/B testing family, namespace
`Rasuvaeff\AbTesting`. `AbTesting` is the entry point: assign a variant, record
the exposure, the conversion and the refund. `Experiment` holds the definition
and draws; `AssignmentResolver` applies the switch, targeting and the store;
`EventTracker` implementations deliver finished events.

The other packages of the family (`ab-testing-web`, `-outbox`, `-clickhouse`,
`yii3-ab-testing*`) build on this one; `ab-testing-stats` does not need it.

## Golden rules

1. **Verification is mandatory.** Never claim "done" without a fresh green
   `composer build`. "Should work" does not count.
2. **No suppressions.** No `@psalm-suppress`, no baseline. Fix the root cause.
3. **`docs/contract-v1.md` is frozen.** The draw, the allocation id, the event
   rows and the derived event ids are relied on by stored assignments and by
   collected data. `fixtures/contract-v1.json` comes from `fixtures/generate.py`,
   written from the document and not from this code. When `ContractTest` is red,
   fix the code; regenerating the file to make it green is how data gets lost.
4. **Preserve the public contract.** Update README + tests with any API change.

## Commands

No PHP/Composer on the host — run in Docker via the `composer:2` image.

```bash
docker run --rm -v "$PWD":/app -w /app composer:2 composer build
docker run --rm -v "$PWD":/app -w /app composer:2 composer cs:fix
docker run --rm -v "$PWD":/app -w /app composer:2 composer psalm
docker run --rm -v "$PWD":/app -w /app composer:2 composer test
docker run --rm -v "$PWD":/app -w /app composer:2 composer release-check
```

Or with Make:

```bash
make build
make cs-fix
make psalm
make test
make test-coverage
make mutation
make release-check
```

`composer.lock` is gitignored (library).
`make test-coverage` and `make mutation` bootstrap `pcov` inside the
`composer:2` container because the base image has no coverage driver.

## Invariants & gotchas

- **The order in `AssignmentResolver` is the contract:** the limits of the
  subject id, switch, forced variant, targeting, subject, store. The switch
  reaches everyone; a stored variant never brings back a subject targeting has
  excluded.
- **`assign()` records nothing.** An exposure is recorded by `expose()` only.
- **No subject is `null`, never a random id:** a random one is a new participant
  on every request. Nothing is recorded for it.
- **An event that was not recorded is `null`,** not an event with a fresh id: a
  receipt must name an exposure that exists.
- **`CanonicalJson` is not `json_encode()`:** floats are hashed by their bits, so
  the allocation id does not depend on `serialize_precision`.
- **Rules describe themselves without order:** `values` and `rules` are sorted
  in the constructor, so reordering a config does not start a new allocation.
- **A built-in rule record takes exactly its own keys** (`RuleParser::KEYS`): a
  key the rule does not read is an error, not something to skip. A `RuleDecoder`
  decides about the keys of its own type.
- **A `CompositeTracker` that fails still says what was recorded:**
  `TrackingFailedException::$recorded`. `FailSafeExposureTracker` returns it, so
  a recorded exposure never loses its receipt to the failure of another tracker.
- **`examples/vector.toml` drops what is not an event with `abort`.** A line
  that reaches a ClickHouse sink with a field the table does not have makes the
  server refuse the whole batch. After a change, run it with a real Vector
  against a log that mixes events with plain text and other JSON.
- A new event field is a new event type (`ab.exposure.v2`): a queue exporter
  refuses a message without a column its route names.
- Code: `declare(strict_types=1)`, `final readonly class`, `#[\Override]`,
  explicit types.
- **Validation patterns anchor with `\z`, never `$`.** In PCRE `$` also matches
  immediately before a trailing newline, so `/^…$/` silently accepts one `\n` —
  the value the whitelist was supposed to reject then travels on as if it were
  clean. `/D` does the same job. Cover it with a data-provider case carrying
  `"value\n"`, or the regression comes back unnoticed.
- `examples/` is part of the public contract: keep scripts runnable and update
  `examples/README.md` when example usage changes.
- **CI workflows are SHA-pinned.** Every `uses:` in `.github/workflows/*.yml`
  references a 40-char commit SHA with a `# vN` trailing comment
  (e.g. `actions/checkout@<sha> # v4`). Never revert to floating `@vN` tags.
  Updates go through Dependabot, which bumps the SHA and preserves the comment.
  Workflows also carry `permissions: { contents: read }` at workflow level and
  `persist-credentials: false` on every `actions/checkout` step. Verify with
  `zizmor --persona=auditor .github/` — must report no `unpinned-uses`,
  `excessive-permissions`, or `artipacked` findings.

- **`site/` is the documentation site of the whole family** (VitePress, English). The guide
  is written by hand; `packages/`, `llms/`, `api/` and `contract.md` in it are built from the
  packages. Not in the distribution. Build: `site/scripts/reflect.sh`, then `npm ci` and
  `npm run docs:build` in `site/`.

## When you finish

- Update `README.md` **and `README.ru.md`** (both languages, same commit), and
  `examples/`, `llms.txt` and `resources/skills/` if usage changed; update
  `CHANGELOG.md` when releasing.
- Re-run `composer build`; if the change affects the public API or release
  process, also run `make release-check`. Paste the output.
