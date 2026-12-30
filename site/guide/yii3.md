---
title: Wiring in Yii3
description: DI definitions and params for Yii3 — what is bound, what the application binds, and the signing key.
---

# Wiring in Yii3

```bash
composer require rasuvaeff/yii3-ab-testing
```

```php
// config/common/params.php
return [
    'rasuvaeff/yii3-ab-testing' => [
        'experiments' => [
            'checkout' => [
                'variants' => ['control' => 50, 'green' => 50],
                'fallbackVariant' => 'control',
            ],
        ],
        'signingKey' => $_ENV['AB_SIGNING_KEY'], // 32 bytes or more
    ],
];
```

```php
// config/common/di/ab-testing.php
use Rasuvaeff\AbTesting\ConfigExperimentProvider;
use Rasuvaeff\AbTesting\ExperimentProvider;
use Rasuvaeff\AbTesting\Tracking\EventTracker;
use Rasuvaeff\AbTesting\Tracking\LoggerTracker;

return [
    ExperimentProvider::class => ConfigExperimentProvider::class,
    EventTracker::class => LoggerTracker::class,
];
```

Put `AbTestingMiddleware` on the routes that show experiments, after authentication.

## One source for each

| Service | Bound by |
|---|---|
| `ExperimentProvider` | you, or `yii3-ab-testing-db` |
| `EventTracker` | you, or `yii3-ab-testing-outbox` |
| `AssignmentStore` | you, when a user must have one variant on all devices |
| `ContextProvider`, `UserIdProvider`, `ConsentPolicy` | you, when needed |

Two packages that bind one key are an error of `yiisoft/config`, and so is an unknown
param.

## The signing key

It signs the cookies and the receipts. It is a string on purpose: `yiisoft/config` appends
lists of two layers to each other, and a key from the repository would go on signing in
production. While you change the key, put the old one into `previousSigningKeys`.

All params: [yii3-ab-testing](/packages/yii3#params).
