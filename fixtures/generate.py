"""Reference values of contract v1 (docs/contract-v1.md), sections 2-8.

Standard library only. Written from the text of the contract, before and
independently of the PHP implementation: when the two disagree, read the
contract, do not regenerate.

    python3 fixtures/generate.py > fixtures/contract-v1.json
"""

import hashlib
import json
import struct
from datetime import datetime, timezone


def sha(text: str) -> str:
    return hashlib.sha256(text.encode("utf-8")).hexdigest()


def fingerprint(text: str) -> str:
    return sha(text)[:16]


def canonical(value) -> str:
    if value is None:
        return "null"
    if value is True:
        return "true"
    if value is False:
        return "false"
    if isinstance(value, int):
        return str(value)
    if isinstance(value, float):
        bits = struct.pack(">d", 0.0 if value == 0 else value).hex()
        return '{"$float":"' + bits + '"}'
    if isinstance(value, str):
        return json.dumps(value, ensure_ascii=False)
    if isinstance(value, list):
        return "[" + ",".join(canonical(item) for item in value) + "]"
    keys = sorted(value, key=lambda key: key.encode("utf-8"))
    return "{" + ",".join(canonical(key) + ":" + canonical(value[key]) for key in keys) + "}"


def variant_of(salt: str, subject: str, variants: dict) -> tuple:
    bucket = int(sha(salt + ":" + subject)[:15], 16) % sum(variants.values())
    running = 0
    for name in sorted(variants):
        running += variants[name]
        if bucket < running:
            return name, bucket
    raise AssertionError("unreachable")


def slot_of(salt: str, subject: str) -> int:
    return int(sha("share/" + salt + ":" + subject)[:15], 16) % 10_000


def normalised(rule):
    """Members of `values` and `rules` in the byte order of their canonical JSON, no duplicates."""

    def ordered(items):
        return [item for _, item in sorted({canonical(i): i for i in items}.items(), key=lambda p: p[0].encode("utf-8"))]

    if rule is None:
        return None
    rule = dict(rule)
    if "values" in rule:
        rule["values"] = ordered(rule["values"])
    if "rules" in rule:
        rule["rules"] = ordered([normalised(nested) for nested in rule["rules"]])
    if "rule" in rule:
        rule["rule"] = normalised(rule["rule"])
    return rule


def allocation(salt: str, variants: dict, targeting) -> dict:
    text = canonical({"salt": salt, "targeting": normalised(targeting), "v": 1, "variants": variants})
    return {"canonical": text, "id": fingerprint(text)}


def moment(milliseconds: int) -> str:
    seconds, rest = divmod(milliseconds, 1000)
    return datetime.fromtimestamp(seconds, timezone.utc).strftime("%Y-%m-%d %H:%M:%S") + ".%03d" % rest


def event_id(*parts: str) -> str:
    return sha(canonical(list(parts)))[:32]


HALVES = {"a": 50, "b": 50}

ASSIGNMENTS = [
    ("checkout", "user-1", HALVES),
    ("checkout", "user-2", HALVES),
    ("checkout", "user-3", HALVES),
    ("checkout.v2", "user-1", HALVES),
    ("checkout", "a:b:c", HALVES),
    ("checkout", "Пётр 🙂", HALVES),
    ("checkout", " ", HALVES),
    ("checkout", "user-1", {"control": 34, "green": 33, "blue": 33}),
    ("checkout", "user-2", {"control": 34, "green": 33, "blue": 33}),
    ("checkout", "user-1", {"b": 0, "a": 1}),
    ("checkout", "user-1", {"a": 0, "b": 1}),
    ("checkout", "user-7", {"a": 999_999, "b": 1}),
    ("A-1_z.9", "user-7", {"a-1": 1, "a_1": 1, "a1": 1, "a": 1}),
]

SEQUENCES = [
    ("checkout", HALVES),
    ("checkout", {"control": 90, "green": 10}),
    ("pricing-2026", {"control": 34, "green": 33, "blue": 33}),
    ("wide", {"a": 1, "b": 499_999, "c": 500_000}),
]

CANONICAL = [
    None, True, False, 0, -7, 9007199254740991, "", "a/b", 'q"\\', "\n\t\r\b\f", "\x01\x1f\x7f", "ё\u2028🙂",
    1.0, 0.1, -0.0, -2.5, 1e300, [], [3, 1, 2], {"b": 1, "a": [True, None]}, {"ё": 1, "z": 2, "Z": 3},
    {"n": [1, 1.0, "1"]},
]

TARGETINGS = [
    None,
    {"type": "attribute", "attribute": "country", "value": "DE"},
    {"type": "attribute", "attribute": "age", "value": 1},
    {"type": "attribute", "attribute": "age", "value": 1.0},
    {"type": "attribute", "attribute": "age", "value": True},
    {"type": "in", "attribute": "country", "values": ["DE", "AT", "DE"]},
    {"type": "in", "attribute": "country", "values": ["AT", "DE"]},
    {"type": "in", "attribute": "mixed", "values": ["10", 9, 2.5, False]},
    {"type": "environment", "values": ["staging", "production"]},
    {"type": "not", "rule": {"type": "in", "attribute": "device", "values": ["tablet", "phone"]}},
    {
        "type": "or",
        "rules": [
            {"type": "not", "rule": {"type": "environment", "values": ["dev"]}},
            {
                "type": "and",
                "rules": [
                    {"type": "attribute", "attribute": "страна", "value": "Россия"},
                    {"type": "attribute", "attribute": "device", "value": "phone"},
                ],
            },
        ],
    },
]

SHARE = {"type": "share", "salt": "checkout", "from": 0, "to": 5000}

SHARE_TARGETINGS = [
    SHARE,
    {"type": "share", "salt": "checkout", "from": 5000, "to": 10_000},
    {"type": "and", "rules": [{"type": "attribute", "attribute": "device", "value": "phone"}, SHARE]},
]

SLOTS = [
    ("checkout", "user-1"), ("checkout", "user-2"), ("checkout", "user-3"), ("checkout.v2", "user-1"),
    ("checkout", "a:b:c"), ("checkout", "Пётр 🙂"), ("checkout", " "), ("A-1_z.9", "user-7"),
]

AT = 1767225599_999  # 2025-12-31 23:59:59.999 UTC

EXPOSURE = {
    "eventId": "0198f2c1-4d3a-7c9e-8b21-6f4a2d9e0c17",
    "occurredAtMs": AT,
    "experiment": "checkout",
    "variant": "b",
    "subjectId": "Пётр/7",
    "reason": "assigned",
    "source": "store",
    "allocationId": allocation("checkout", HALVES, None)["id"],
    "variantWeight": 50,
    "totalWeight": 100,
    "environment": "production",
    "dimensions": {"plan": "pro", "country": "RU", "returning": True, "visits": 3},
}

CONVERSION = {
    "occurredAtMs": AT + 86_400_000,
    "experiment": "checkout",
    "variant": "b",
    "subjectId": "Пётр/7",
    "goal": "purchase",
    "reason": "assigned",
    "source": "store",
    "allocationId": EXPOSURE["allocationId"],
    "exposureEventId": EXPOSURE["eventId"],
    "conversionKey": "order:10/7",
    "valueMinor": 129900,
    "currency": "RUB",
    "environment": "",
    "dimensions": {},
}

REFUND = {
    "occurredAtMs": AT + 864_000_000,
    "conversionKey": "order:10/7",
    "refundKey": "refund-1",
    "valueMinor": 29900,
    "currency": "RUB",
}


def dimensions(values: dict) -> str:
    return json.dumps(dict(sorted(values.items())), ensure_ascii=False, separators=(",", ":"))


def exposure_row(e: dict) -> dict:
    return {
        "v": 1, "event_id": e["eventId"], "occurred_at": moment(e["occurredAtMs"]), "experiment": e["experiment"],
        "variant": e["variant"], "subject_id": e["subjectId"], "decision_reason": e["reason"],
        "assignment_source": e["source"], "allocation_id": e["allocationId"], "variant_weight": e["variantWeight"],
        "total_weight": e["totalWeight"], "environment": e["environment"], "dimensions": dimensions(e["dimensions"]),
    }


def conversion_row(c: dict) -> dict:
    return {
        "v": 1, "event_id": event_id("ab.conversion.v1", c["experiment"], c["goal"], c["conversionKey"]),
        "occurred_at": moment(c["occurredAtMs"]), "experiment": c["experiment"], "variant": c["variant"],
        "subject_id": c["subjectId"], "goal": c["goal"], "decision_reason": c["reason"],
        "assignment_source": c["source"], "allocation_id": c["allocationId"],
        "exposure_event_id": c["exposureEventId"], "conversion_key": c["conversionKey"],
        "value_minor": c["valueMinor"], "currency": c["currency"], "environment": c["environment"],
        "dimensions": dimensions(c["dimensions"]),
    }


def refund_row(r: dict) -> dict:
    return {
        "v": 1, "event_id": event_id("ab.refund.v1", r["conversionKey"], r["refundKey"]),
        "occurred_at": moment(r["occurredAtMs"]), "conversion_key": r["conversionKey"],
        "value_minor": r["valueMinor"], "currency": r["currency"],
    }


def sequence(salt: str, variants: dict) -> dict:
    drawn = [variant_of(salt, "user-%d" % n, variants)[0] for n in range(5000)]
    return {
        "salt": salt, "variants": variants, "subjects": "user-0 … user-4999", "count": 5000,
        "totals": {name: drawn.count(name) for name in sorted(variants)}, "sha256": sha(",".join(drawn)),
    }


def slots(salt: str) -> dict:
    drawn = [slot_of(salt, "user-%d" % n) for n in range(5000)]
    return {
        "salt": salt, "subjects": "user-0 … user-4999", "count": 5000,
        "below5000": sum(slot < 5000 for slot in drawn), "sha256": sha(",".join(map(str, drawn))),
    }


print(json.dumps({
    "contract": 1,
    "assignments": [
        {"salt": s, "subject": u, "variants": w, "bucket": variant_of(s, u, w)[1], "variant": variant_of(s, u, w)[0]}
        for s, u, w in ASSIGNMENTS
    ],
    "sequences": [sequence(s, w) for s, w in SEQUENCES],
    "canonical": [{"value": v, "json": canonical(v)} for v in CANONICAL],
    "fingerprints": [{"value": v, "fingerprint": fingerprint(v)} for v in ("checkout", "", "Пётр")],
    "allocations": [
        {"salt": "checkout", "variants": HALVES, "targeting": t, **allocation("checkout", HALVES, t)}
        for t in TARGETINGS
    ] + [
        {"salt": s, "variants": w, "targeting": None, **allocation(s, w, None)}
        for s, w in (("checkout.v2", HALVES), ("checkout", {"b": 10, "a": 90}), ("checkout", {"b": 50, "a": 50, "c": 0}))
    ],
    "slots": [{"salt": s, "subject": u, "slot": slot_of(s, u)} for s, u in SLOTS],
    "slotSequences": [slots(s) for s in ("checkout", "pricing-2026")],
    "shareAllocations": [
        {"salt": "checkout", "variants": HALVES, "targeting": t, **allocation("checkout", HALVES, t)}
        for t in SHARE_TARGETINGS
    ],
    "eventIds": {
        "conversion": [
            {"experiment": e, "goal": g, "key": k, "id": event_id("ab.conversion.v1", e, g, k)}
            for e, g, k in (
                ("checkout", "purchase", "order-1"), ("checkout", "purchase", "order-2"),
                ("checkout", "signup", "order-1"), ("pricing", "purchase", "order-1"),
                ("checkout", "a", "b\",\"c"), ("checkout", "a\",\"b", "c"),
            )
        ],
        "refund": [
            {"conversionKey": c, "refundKey": r, "id": event_id("ab.refund.v1", c, r)}
            for c, r in (("order-1", "1"), ("order-2", "1"), ("order-1", "2"), ("order", "1-1"))
        ],
    },
    "events": {
        "exposure": {"input": EXPOSURE, "row": exposure_row(EXPOSURE)},
        "conversion": {"input": CONVERSION, "row": conversion_row(CONVERSION)},
        "refund": {"input": REFUND, "row": refund_row(REFUND)},
    },
}, ensure_ascii=False, indent=2))
