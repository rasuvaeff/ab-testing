---
title: Visitors, cookies, sign-in
description: The PSR-15 middleware — an id for a guest, a cookie with the variants, consent, signed-in users and HTTP caches.
---

# Visitors, cookies, sign-in

```bash
composer require rasuvaeff/ab-testing-web
```

```php
use Rasuvaeff\AbTesting\Web\AbTestingMiddleware;
use Rasuvaeff\AbTesting\Web\AssignmentCookie;
use Rasuvaeff\AbTesting\Web\Experiments;
use Rasuvaeff\AbTesting\Web\ValueSigner;

$signer = new ValueSigner([$key]); // 32 bytes or more

$middleware = new AbTestingMiddleware(
    abTesting: $abTesting,
    signer: $signer,
    assignmentCookie: new AssignmentCookie($signer),
);

// in a handler behind the middleware
$experiments = Experiments::of($request);
$assignment = $experiments->assign('checkout');
$experiments->expose($assignment);
```

## Cookies

| Cookie | Holds |
|---|---|
| `ab_id` | a random id of the visitor, signed |
| `ab_variants` | the variants of one subject, signed |

They appear with the first experiment a visitor meets. A page that asks for none sets no
cookie. An id that was not issued here is ignored.

## Consent

`ConsentPolicy` says whether this visitor allowed cookies. Without consent no cookie is
read or written, the ones set earlier are removed, a guest sees the fallback and nothing
is recorded. A signed-in user is known without cookies and still takes part.

## Signed-in users

With a `UserIdProvider` a signed-in user is one subject on every device. A guest who
signs in is then drawn again as the user. `transferOnSignIn` hands the variants over at
the first sign-in; it needs a store that all requests share, a cookie cannot do it.

What a sign-in keeps in each setup is described in
[the package](/packages/web#a-signed-in-user).

## One variant on every device

Before the sign-in nobody knows that a phone and a laptop belong to one person, so the
question is what happens until then.

| Setup | Before the sign-in | At the sign-in | After it | Good for |
|---|---|---|---|---|
| Only signed-in users take part: `UserIdProvider`, and an attribute of your `ContextProvider` such as `signed_in` in the targeting | the ordinary page | changes once, from the ordinary page to the variant | one variant everywhere | an account, an app, [tests that exclude each other](/guide/targeting#two-tests-that-must-not-meet) |
| `UserIdProvider`, `transferOnSignIn` and a shared store | a variant per browser | stays at the first sign-in, may change on the second device | one variant everywhere | a shop where the way starts as a guest |
| `UserIdProvider` alone | a variant per browser | may change | one variant everywhere while the weights stay | the least to set up |
| No `UserIdProvider` | a variant per browser | stays | a variant per browser | tests of pages for guests |

The first row also gives the cleanest report: one person is one participant.

```php
'targeting' => ['type' => 'attribute', 'attribute' => 'signed_in', 'value' => true],
```

`UserIdProvider` is one setting for the whole site, not for one test.

## HTTP caches

A page that asked about an experiment is different for different people. Keep it out of
shared caches with `Cache-Control: private` or `no-store`: the middleware adds no cache
headers.
