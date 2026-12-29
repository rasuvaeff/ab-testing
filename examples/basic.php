<?php

declare(strict_types=1);

/*
 * From the choice of a variant to the refund. Events go to a logger that prints
 * them, so you see exactly what a report is built from.
 */

use Psr\Log\AbstractLogger;
use Rasuvaeff\AbTesting\AbTesting;
use Rasuvaeff\AbTesting\ConfigExperimentProvider;
use Rasuvaeff\AbTesting\Event\AssignmentReceipt;
use Rasuvaeff\AbTesting\Event\ConversionValue;
use Rasuvaeff\AbTesting\Tracking\LoggerTracker;

require __DIR__ . '/../vendor/autoload.php';

$logger = new class extends AbstractLogger {
    #[\Override]
    public function log($level, string|\Stringable $message, array $context = []): void
    {
        printf("%s\n  %s\n", $message, json_encode($context['event'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
    }
};

$abTesting = new AbTesting(
    experiments: new ConfigExperimentProvider([
        'checkout' => ['variants' => ['control' => 50, 'green' => 50], 'fallbackVariant' => 'control'],
    ]),
    tracker: new LoggerTracker($logger),
);

// the page: choose, show, record that it was shown
$assignment = $abTesting->assign('checkout', 'user-1');
printf("user-1 gets \"%s\"\n\n", $assignment->variant);
$exposure = $abTesting->expose($assignment) ?? throw new LogicException('LoggerTracker records every exposure');

// kept with the order: the payment comes in another request
$receipt = json_encode($exposure->receipt()->toArray(), JSON_THROW_ON_ERROR);

// the payment, delivered twice by the payment system: one event id, one order
$paidAt = new DateTimeImmutable('2026-12-29 10:20:30 UTC');
$first = null;

foreach (['payment webhook', 'the same webhook again'] as $delivery) {
    $conversion = $abTesting->convert(
        source: AssignmentReceipt::fromArray((array) json_decode($receipt, associative: true, flags: JSON_THROW_ON_ERROR)),
        goal: 'purchase',
        key: 'order-1',
        value: new ConversionValue(minor: 129_900, currency: 'RUB'),
        occurredAt: $paidAt,
    ) ?? throw new LogicException('A receipt always has a subject');
    $first ??= $conversion->eventId;
    printf("  %s: %s\n\n", $delivery, $conversion->eventId === $first ? 'the same event' : 'another event');
}

// two weeks later, from the back office: no visitor and no receipt here
$abTesting->refund(
    conversionKey: 'order-1',
    refundKey: 'refund-1',
    value: new ConversionValue(minor: 29_900, currency: 'RUB'),
    occurredAt: new DateTimeImmutable('2027-01-12 09:00:00 UTC'),
);
