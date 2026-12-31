# Contract v1

What other code, other processes and stored data rely on. Everything here is
frozen for the life of v1: a change of any value below is a new version of the
contract, not a fix.

`fixtures/contract-v1.json` holds reference values. They are produced by
`fixtures/generate.py` from this text alone, never by the PHP code they check.

## 1. Names and limits

| Value | Rule |
|---|---|
| Experiment name, variant name | `[a-z][a-z0-9_-]*`, at most 64 characters |
| Salt | `[A-Za-z0-9._-]+`, at most 128 characters; the experiment name when not set |
| Subject id | valid UTF-8, 1 to 190 bytes, any characters but U+0000 |
| Conversion key, refund key | valid UTF-8, 1 to 190 bytes, no U+0000; no personal data in it |
| Goal | valid UTF-8, 1 to 64 bytes, no U+0000 |
| Weight | integer, 0 or more; the sum over the variants is 1 to 1 000 000 |
| Amount | integer in minor units, 0 to 9 007 199 254 740 991 (the largest integer every JSON reader keeps exact) |
| Currency | three upper-case letters, ISO 4217 |

U+0000 is valid UTF-8 and still not allowed in any text above: a store may cut
a value at it, and two subjects, or two orders, would then be one. A value
outside these limits is refused where it enters, never shortened.

## 2. Variant of a subject

1. `digest` = lower-case hex SHA-256 of `salt + ":" + subject id`.
2. `bucket` = the first 15 hex digits of `digest` (60 bits) as an integer,
   modulo the sum of the weights.
3. The variants are taken in the byte order of their names; the chosen one is
   the first whose running sum of weights is greater than `bucket`.

A salt has no colon, so the first colon always ends it: two different
(salt, subject) pairs never share an input string.

## 3. Canonical JSON

Used wherever a hash is taken of structured data.

- UTF-8, no whitespace. Non-ASCII characters and `/` are written as they are;
  `"`, `\` and control characters below U+0020 are escaped the JSON way
  (`\b \f \n \r \t`, otherwise `\u00xx`, lower-case).
- Object keys in byte order. Lists keep their order.
- Integers, strings, booleans and null as in JSON.
- A float becomes `{"$float":"<16 lower-case hex digits>"}`, the big-endian
  IEEE 754 bits; negative zero is written as zero; NaN and infinities are not
  allowed. So `1`, `1.0` and `"1"` stay three different values, and the result
  does not depend on how a runtime prints floats.
- An empty PHP array is written as `[]`.

A **fingerprint** of a string is the first 16 hex digits of its SHA-256.

## 4. Targeting rules

| Rule | Record |
|---|---|
| Attribute equals | `{"type":"attribute","attribute":"country","value":"DE"}` |
| Attribute in a list | `{"type":"in","attribute":"country","values":["AT","DE"]}` |
| Not | `{"type":"not","rule":{…}}` |
| All / any | `{"type":"and","rules":[…]}`, `{"type":"or","rules":[…]}` |
| Environment | `{"type":"environment","values":["production"]}` |
| Share, since 0.2 | `{"type":"share","salt":"checkout","from":0,"to":5000}` |

Values are compared strictly: type and value. The order inside `values` and
`rules` has no meaning, so a built-in rule writes them in the byte order of
their canonical JSON, without duplicates. Reordering a list in a config
therefore changes nothing.

A record of these rules has exactly the keys shown. Any other key is an error,
as an unknown key of an experiment is: a condition under a key the rule does not
read would be dropped without a word. A rule type of the application decides
about its own keys.

**Share.** `salt` follows section 1; `from` and `to` are integers,
0 ≤ `from` < `to` ≤ 10 000. The slot of a subject is the first 15 hex digits of the
SHA-256 of `"share/" + salt + ":" + subject id` as an integer, modulo 10 000. The rule
matches when `from` ≤ slot < `to`, and never without a subject id. A salt has no `/`, so
the hashed text is never one of section 2: the slot and the variant are independent.

## 5. Allocation id

The identity of one way of splitting the traffic: the fingerprint of the
canonical JSON of

```json
{"salt": "…", "targeting": null, "v": 1, "variants": {"a": 50, "b": 50}}
```

`targeting` is the rule record or `null`. The on/off switch, the schedule, the
fallback variant and the experiment name are not part of it: switching an
experiment off and on again continues the same allocation.

## 6. Decision

| `decision_reason` | Meaning |
|---|---|
| `assigned` | the experiment is on, targeting matches, the variant was drawn |
| `forced` | an explicit override, such as QA |
| `fallback_disabled` | the experiment is off |
| `fallback_targeting_mismatch` | targeting does not match the context |
| `fallback_no_subject` | there is nobody to remember; never recorded |

| `assignment_source` | Meaning |
|---|---|
| `computed` | drawn during this request |
| `store` | read from a store; it was drawn in the current allocation |
| `carried_over` | read from a store; it was drawn in an earlier allocation and kept |

The checks come in this order:

1. The experiment exists, and the subject id, when there is one, is within the
   limits of section 1. Otherwise the call is an error, whether the experiment
   is on or off.
2. A switched-off experiment answers with the fallback variant, a forced
   variant included.
3. A forced variant is returned as `forced`; one the experiment does not have
   is an error. It skips targeting and the store, and it is returned when there
   is no subject as well.
4. Targeting that does not match gives the fallback variant.
5. No subject gives the fallback variant.
6. The store, then the draw.

Nothing is recorded for an assignment without a subject, whatever its reason.

A stored variant is kept while the experiment is on, targeting matches, the
variant still exists with a weight above zero, and the salt is the one it was
drawn with.

## 7. Events

`occurred_at` is UTC, `YYYY-MM-DD hh:mm:ss.mmm`, cut to milliseconds, and it is
the time of the event, not of its delivery.

Row of an exposure, message type `ab.exposure.v1`, table `ab_exposures`:

`v` (1), `event_id`, `occurred_at`, `experiment`, `variant`, `subject_id`,
`decision_reason`, `assignment_source`, `allocation_id`, `variant_weight`,
`total_weight`, `environment`, `dimensions`

Row of a conversion, message type `ab.conversion.v1`, table `ab_conversions`:

`v` (1), `event_id`, `occurred_at`, `experiment`, `variant`, `subject_id`,
`goal`, `decision_reason`, `assignment_source`, `allocation_id`,
`exposure_event_id`, `conversion_key`, `value_minor`, `currency`,
`environment`, `dimensions`

Row of a refund, message type `ab.refund.v1`, table `ab_refunds`:

`v` (1), `event_id`, `occurred_at`, `conversion_key`, `value_minor`, `currency`

- `variant_weight` and `total_weight` are for information only: the weight of
  the variant and the sum of the weights in the definition as it was when the
  decision was made. For an `assigned` decision that is `computed` or `store`
  these are the weights of the draw. For `carried_over` they are the weights at
  the time of the decision, not the ones the variant was drawn with. For a
  forced or a fallback variant there was no draw. No report of the family reads
  them: a share check is given the planned weights of the allocation it looks
  at.
- `value_minor` is `null` when the conversion has no amount; that is not zero.
  `currency` is then the empty string. `exposure_event_id`, `conversion_key`
  and `environment` are the empty string when there is none.
- An amount requires a conversion key. A refund amount is above zero.
- `dimensions` is a JSON object in a string: keys in byte order, no whitespace,
  Unicode and `/` as they are, `{}` when empty, invalid UTF-8 replaced by
  U+FFFD.
- A new field is a new message type (`ab.exposure.v2`) with its own route.

## 8. Event ids

| Event | `event_id` |
|---|---|
| Exposure | opaque, unique; UUIDv7 by default |
| Conversion without a key | the same |
| Conversion with a key | first 32 hex digits of the SHA-256 of the canonical JSON list `["ab.conversion.v1", experiment, goal, conversion key]` |
| Refund | first 32 hex digits of the SHA-256 of the canonical JSON list `["ab.refund.v1", conversion key, refund key]` |

Recording the same conversion or refund again gives the same id. The caller
passes the same event time as well.

## 9. Signed values

A signed value is `payload "." signature`.

- `payload` is base64url without padding of a JSON document.
- `signature` is base64url without padding of
  HMAC-SHA256(key, purpose + "." + `payload`).
- The first key signs; every key of the list is tried when checking. A key is
  at least 32 bytes.

| Value | Purpose | JSON document |
|---|---|---|
| Exposure receipt | `ab-testing.receipt.v1` | `{"a": allocation id, "at": exposure time in Unix milliseconds, "e": experiment, "id": exposure event id, "r": decision reason, "s": subject id, "src": assignment source, "v": variant}` |
| Subject cookie | `ab-testing.subject.v1:` + cookie name | `{"id": visitor id}`, the id being 32 lowercase hexadecimal characters |
| Assignment cookie | `ab-testing.assignments.v1:` + cookie name | `{"s": fingerprint of the subject id, "x": [[experiment, variant, fingerprint of the salt, allocation id], …]}`, the oldest entry first |

The purpose keeps one kind of value from being accepted as another, and a
cookie from being accepted under another name. A value with a good signature
whose document does not have the shape above is treated as absent, never as an
error. A subject cookie without a good signature, or with an `id` of another
form, is treated as absent and the visitor gets a new id: the only ids taken
from a browser are the ones the accepting side has issued. A receipt is refused
once it is older than the accepting side allows, or dated more than five minutes
ahead of its clock. Assignments bound to another
subject are ignored.
