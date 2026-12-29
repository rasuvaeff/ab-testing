<?php

declare(strict_types=1);

namespace Rasuvaeff\AbTesting\Tests;

use Rasuvaeff\AbTesting\InMemoryAssignmentStore;
use Rasuvaeff\AbTesting\StoredAssignment;
use Testo\Assert;
use Testo\Codecov\Covers;
use Testo\Test;

#[Test]
#[Covers(InMemoryAssignmentStore::class)]
#[Covers(StoredAssignment::class)]
final class InMemoryAssignmentStoreTest
{
    public function keepsAnAssignmentPerExperimentAndSubject(): void
    {
        $store = new InMemoryAssignmentStore();
        $first = new StoredAssignment(variant: 'a', saltFingerprint: 's', allocationId: '1');
        $second = new StoredAssignment(variant: 'b', saltFingerprint: 's', allocationId: '2');

        $store->put('checkout', 'user-1', $first);
        $store->put('checkout', 'user-2', $second);

        Assert::same($store->get('checkout', 'user-1'), $first);
        Assert::same($store->get('checkout', 'user-2'), $second);
        Assert::null($store->get('checkout', 'user-3'));
        Assert::null($store->get('pricing', 'user-1'));

        $store->put('checkout', 'user-1', $second);

        Assert::same($store->get('checkout', 'user-1'), $second);
    }

    public function handsOverOnlyWhatTheOtherSubjectDoesNotHave(): void
    {
        $store = new InMemoryAssignmentStore();
        $visitor = new StoredAssignment(variant: 'a', saltFingerprint: 's', allocationId: '1');
        $user = new StoredAssignment(variant: 'b', saltFingerprint: 's', allocationId: '2');
        $store->put('checkout', 'visitor', $visitor);
        $store->put('pricing', 'visitor', $visitor);
        $store->put('pricing', 'user-1', $user);
        $store->put('banner', 'stranger', $user);

        $store->transfer('visitor', 'user-1');

        Assert::same($store->get('checkout', 'user-1'), $visitor);
        Assert::same($store->get('pricing', 'user-1'), $user);
        Assert::null($store->get('banner', 'user-1'));
    }
}
