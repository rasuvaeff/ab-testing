---
title: Targeting
description: Run a test for one country, one kind of device or one page — rules, combinations and rules of your own.
---

# Targeting

Targeting decides who takes part, not which variant they get. Those outside see the
fallback variant and stay out of the report.

The library detects nothing: the application says what it knows about the request.

```php
use Rasuvaeff\AbTesting\AssignmentContext;

$assignment = $abTesting->assign('checkout', $userId, new AssignmentContext(
    environment: 'production',
    attributes: ['country' => 'DE', 'device' => 'phone', 'page' => 'cart'],
));
```

On a site do it once, in a `ContextProvider` of
[the web package](/packages/web).

## Rules

| Rule | Matches when |
|---|---|
| `['type' => 'attribute', 'attribute' => 'country', 'value' => 'DE']` | the attribute is equal, type included |
| `['type' => 'in', 'attribute' => 'country', 'values' => ['DE', 'AT']]` | it is one of the values |
| `['type' => 'not', 'rule' => […]]` | the nested rule does not match; an unknown attribute does not match either |
| `['type' => 'and', 'rules' => […]]` | every nested rule matches |
| `['type' => 'or', 'rules' => […]]` | at least one does |
| `['type' => 'environment', 'values' => ['production']]` | the environment is one of these |

Phones in Germany and Austria:

```php
'targeting' => ['type' => 'and', 'rules' => [
    ['type' => 'attribute', 'attribute' => 'device', 'value' => 'phone'],
    ['type' => 'in', 'attribute' => 'country', 'values' => ['DE', 'AT']],
]],
```

An unknown key in a rule is an error. A condition written under a key that the rule does
not read would otherwise be dropped, and the test would be open wider than meant.

## A device is not a person

Targeting by device looks at the request. A signed-in user gets the variant on the phone
and the fallback on the laptop. For such a test make the browser the subject.

## A rule of your own

Implement `TargetingRule` and a `RuleDecoder` that reads it back from its record, and
pass the decoder to `new RuleParser($decoder)`.

## Changing the rule of a running test

A change of targeting starts a new allocation, and the report starts from zero: people
who came under different rules cannot be compared.
