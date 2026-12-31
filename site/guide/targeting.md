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
| `['type' => 'share', 'salt' => 'checkout', 'from' => 0, 'to' => 1000]` | the visitor is in this part of the traffic, see below |

Phones in Germany and Austria:

```php
'targeting' => ['type' => 'and', 'rules' => [
    ['type' => 'attribute', 'attribute' => 'device', 'value' => 'phone'],
    ['type' => 'in', 'attribute' => 'country', 'values' => ['DE', 'AT']],
]],
```

An unknown key in a rule is an error. A condition written under a key that the rule does
not read would otherwise be dropped, and the test would be open wider than meant.

## A part of the traffic

Every subject has one of 10 000 slots for a salt. `share` lets a range of them in, so
1000 slots are 10%:

```php
'targeting' => ['type' => 'share', 'salt' => 'search', 'from' => 0, 'to' => 1000],
```

`to` is not included. The slot has nothing to do with the variant: inside the 10% the
variants are still split by their weights.

Moving from 10% to 50% starts the report from zero; those already in keep their variants.
Ramp up first, then run the test at one share.

## Two tests that must not meet

One test changes the price, another the button next to it. Give both rules one salt and
ranges that do not overlap, and no subject is ever in both:

```php
'price' => [
    'variants' => ['control' => 50, 'new' => 50],
    'fallbackVariant' => 'control',
    'targeting' => ['type' => 'share', 'salt' => 'checkout-page', 'from' => 0, 'to' => 5000],
],
'button' => [
    'variants' => ['control' => 50, 'new' => 50],
    'fallbackVariant' => 'control',
    'targeting' => ['type' => 'share', 'salt' => 'checkout-page', 'from' => 5000, 'to' => 10000],
],
```

Do it only for tests that get in each other's way. Any two experiments already divide
people independently, so half of the people of one variant see each variant of the other
test. Two tests on half of the traffic each take about twice as long.

::: warning
The rule keeps **ids** apart, not people. A guest who signs in gets another id, another
slot and maybe the other test, whatever variant was stored. The variants stay comparable,
but participants are lost and the page may change. Run such tests
[among signed-in users](/guide/visitors#one-variant-on-every-device).
:::

An overlap by mistake is silent in the core. With experiments in the database
`ab-testing:list` warns about it.

## A device is not a person

Targeting by device looks at the request. A signed-in user gets the variant on the phone
and the fallback on the laptop. For such a test make the browser the subject.

## A rule of your own

Implement `TargetingRule` and a `RuleDecoder` that reads it back from its record, and
pass the decoder to `new RuleParser($decoder)`. The rule gets the context and the subject id,
`null` when there is nobody to remember.

## Changing the rule of a running test

A change of targeting starts a new allocation, and the report starts from zero: people
who came under different rules cannot be compared.
