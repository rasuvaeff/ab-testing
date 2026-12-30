---
title: Keeping the variant
description: What happens to people who are already in a test when its weights change, and how a cookie or a table keeps them in place.
---

# Keeping the variant

While the weights stay, a subject has the same variant everywhere without any storage.
When 50/50 becomes 90/10, some of those who are already in move. A store keeps them.

| What changes | A subject in the store |
|---|---|
| The weights | stays |
| The variant is removed, or its weight becomes 0 | is drawn again |
| The salt | is drawn again |
| The test is switched off, targeting stops matching | sees the fallback; the variant is back when the test is |

## The stores

| Store | Where | For whom |
|---|---|---|
| `AssignmentCookie` | [ab-testing-web](/packages/web) | one browser |
| `DbAssignmentStore` | [yii3-ab-testing-db](/packages/yii3-db) | a user on all devices |
| `InMemoryAssignmentStore` | the core | tests and scripts |
| your own | implement `AssignmentStore` | |

## The report starts anew

A report covers one allocation: the salt, the variants, the weights and the targeting. A
change of any of them starts a new one. People kept from the earlier one have the source
`carried_over` and are left out: they were drawn under other weights.

Putting the old values back goes on with the old allocation. For a real restart take a
new salt.
