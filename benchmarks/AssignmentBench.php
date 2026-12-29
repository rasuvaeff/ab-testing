<?php

declare(strict_types=1);

namespace Rasuvaeff\AbTesting\Benchmarks;

use Rasuvaeff\AbTesting\AbTesting;
use Rasuvaeff\AbTesting\Assignment;
use Rasuvaeff\AbTesting\ConfigExperimentProvider;
use Testo\Bench;

/**
 * What a page pays for one variant when the experiments are already loaded, and
 * for the first one, which reads and validates the config.
 */
final class AssignmentBench
{
    private const array EXPERIMENTS = [
        'checkout' => [
            'variants' => ['control' => 34, 'green' => 33, 'blue' => 33],
            'fallbackVariant' => 'control',
        ],
    ];

    #[Bench(callables: ['first' => [self::class, 'first']], calls: 1_000, iterations: 10)]
    public static function next(): Assignment
    {
        static $abTesting = null;
        $abTesting ??= new AbTesting(experiments: new ConfigExperimentProvider(self::EXPERIMENTS));

        return $abTesting->assign('checkout', 'user-42');
    }

    public static function first(): Assignment
    {
        return (new AbTesting(experiments: new ConfigExperimentProvider(self::EXPERIMENTS)))->assign('checkout', 'user-42');
    }
}
