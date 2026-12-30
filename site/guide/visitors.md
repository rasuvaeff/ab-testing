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

## HTTP caches

A page that asked about an experiment is different for different people. Keep it out of
shared caches with `Cache-Control: private` or `no-store`: the middleware adds no cache
headers.
