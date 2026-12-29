<?php

declare(strict_types=1);

/*
 * The weights of a running experiment change from 50/50 to 90/10. How many
 * subjects see another variant than yesterday, with a store and without one.
 */

use Rasuvaeff\AbTesting\AbTesting;
use Rasuvaeff\AbTesting\AssignmentStore;
use Rasuvaeff\AbTesting\ConfigExperimentProvider;
use Rasuvaeff\AbTesting\InMemoryAssignmentStore;

require __DIR__ . '/../vendor/autoload.php';

$withWeights = static fn(int $control, int $green, ?AssignmentStore $store): AbTesting => new AbTesting(
    experiments: new ConfigExperimentProvider([
        'checkout' => ['variants' => ['control' => $control, 'green' => $green], 'fallbackVariant' => 'control'],
    ]),
    store: $store,
);

foreach (['without a store' => null, 'with a store' => new InMemoryAssignmentStore()] as $how => $store) {
    $yesterday = $withWeights(50, 50, $store);
    $today = $withWeights(90, 10, $store);
    $moved = 0;

    for ($n = 0; $n < 1000; ++$n) {
        $before = $yesterday->assign('checkout', 'user-' . $n);
        $moved += $today->assign('checkout', 'user-' . $n)->is($before->variant) ? 0 : 1;
    }

    printf("%-16s %3d of 1000 changed the variant\n", $how, $moved);
}

$source = $withWeights(90, 10, $store)->assign('checkout', 'user-1')->source;
printf("\nuser-1 is \"%s\": kept, but not counted in the comparison under the new weights\n", $source->value);
