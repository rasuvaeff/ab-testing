<?php

declare(strict_types=1);

/*
 * Delivery without a queue: one JSON line per event, picked up by a collector
 * and loaded into ClickHouse. `vector.toml` next to this file reads this very
 * output:
 *
 *     php examples/log-shipping.php >> /var/log/app/ab.log
 */

use Psr\Log\AbstractLogger;
use Rasuvaeff\AbTesting\AbTesting;
use Rasuvaeff\AbTesting\AssignmentContext;
use Rasuvaeff\AbTesting\ConfigExperimentProvider;
use Rasuvaeff\AbTesting\DimensionAllowList;
use Rasuvaeff\AbTesting\Event\ConversionValue;
use Rasuvaeff\AbTesting\Tracking\LoggerTracker;

require __DIR__ . '/../vendor/autoload.php';

// stands for any PSR-3 logger with a JSON formatter
$logger = new class extends AbstractLogger {
    #[\Override]
    public function log($level, string|\Stringable $message, array $context = []): void
    {
        echo json_encode(
            ['level' => $level, 'message' => (string) $message, ...$context],
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
        ), "\n";
    }
};

$abTesting = new AbTesting(
    experiments: new ConfigExperimentProvider([
        'checkout' => ['variants' => ['control' => 50, 'green' => 50], 'fallbackVariant' => 'control'],
    ]),
    tracker: new LoggerTracker($logger),
    dimensions: new DimensionAllowList('country'),
);

$context = new AssignmentContext(environment: 'production', attributes: ['country' => 'DE', 'email' => 'not listed, not stored']);

foreach (['user-1', 'user-2', 'user-3'] as $n => $subject) {
    $exposure = $abTesting->expose($abTesting->assign('checkout', $subject, $context));

    if ($exposure !== null) {
        $abTesting->convert($exposure, 'purchase', key: 'order-' . $n, value: new ConversionValue(1000 * ($n + 1), 'EUR'));
    }
}

$abTesting->refund('order-2', 'refund-1', new ConversionValue(minor: 500, currency: 'EUR'));
