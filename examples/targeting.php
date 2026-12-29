<?php

declare(strict_types=1);

/*
 * An experiment for phones in two countries, and what everyone else gets.
 */

use Rasuvaeff\AbTesting\AbTesting;
use Rasuvaeff\AbTesting\AssignmentContext;
use Rasuvaeff\AbTesting\ConfigExperimentProvider;

require __DIR__ . '/../vendor/autoload.php';

$abTesting = new AbTesting(experiments: new ConfigExperimentProvider([
    'short-form' => [
        'variants' => ['long' => 0, 'short' => 100],
        'fallbackVariant' => 'long',
        'targeting' => ['type' => 'and', 'rules' => [
            ['type' => 'in', 'attribute' => 'country', 'values' => ['DE', 'AT']],
            ['type' => 'attribute', 'attribute' => 'device', 'value' => 'phone'],
            ['type' => 'not', 'rule' => ['type' => 'attribute', 'attribute' => 'page', 'value' => 'gift-card']],
        ]],
    ],
]));

$visitors = [
    'phone in Germany' => ['country' => 'DE', 'device' => 'phone', 'page' => 'cart'],
    'laptop in Germany' => ['country' => 'DE', 'device' => 'desktop', 'page' => 'cart'],
    'phone in Sweden' => ['country' => 'SE', 'device' => 'phone', 'page' => 'cart'],
    'phone in Austria, gift card' => ['country' => 'AT', 'device' => 'phone', 'page' => 'gift-card'],
    'country unknown' => ['device' => 'phone', 'page' => 'cart'],
];

foreach ($visitors as $who => $attributes) {
    $assignment = $abTesting->assign('short-form', 'user-1', new AssignmentContext(attributes: $attributes));
    printf("%-28s %-6s %s\n", $who, $assignment->variant, $assignment->reason->value);
}
