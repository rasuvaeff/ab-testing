<?php

declare(strict_types=1);

/*
 * Two tests on one page that never share a visitor, and a test for 10% of them.
 */

use Rasuvaeff\AbTesting\AbTesting;
use Rasuvaeff\AbTesting\ConfigExperimentProvider;
use Rasuvaeff\AbTesting\DecisionReason;

require __DIR__ . '/../vendor/autoload.php';

$halves = ['variants' => ['control' => 50, 'new' => 50], 'fallbackVariant' => 'control'];

$abTesting = new AbTesting(experiments: new ConfigExperimentProvider([
    'price' => $halves + ['targeting' => ['type' => 'share', 'salt' => 'checkout-page', 'from' => 0, 'to' => 5_000]],
    'button' => $halves + ['targeting' => ['type' => 'share', 'salt' => 'checkout-page', 'from' => 5_000, 'to' => 10_000]],
    // a salt of its own: independent of the two above
    'search' => $halves + ['targeting' => ['type' => 'share', 'salt' => 'search', 'from' => 0, 'to' => 1_000]],
]));

$in = ['price' => 0, 'button' => 0, 'both' => 0, 'search' => 0];

for ($number = 0; $number < 10_000; ++$number) {
    $takesPart = static fn(string $test): bool => $abTesting->assign($test, 'user-' . $number)->reason === DecisionReason::Assigned;
    $price = $takesPart('price');
    $button = $takesPart('button');

    $in['price'] += (int) $price;
    $in['button'] += (int) $button;
    $in['both'] += (int) ($price && $button);
    $in['search'] += (int) $takesPart('search');
}

foreach ($in as $test => $visitors) {
    printf("%-7s %5d of 10000\n", $test, $visitors);
}
