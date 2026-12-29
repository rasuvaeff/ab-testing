<?php

declare(strict_types=1);

namespace Rasuvaeff\AbTesting\Tests;

use Rasuvaeff\AbTesting\Exception\InvalidExperimentException;
use Rasuvaeff\AbTesting\Exception\UnknownExperimentException;
use Rasuvaeff\AbTesting\Experiment;
use Rasuvaeff\AbTesting\ExperimentRegistry;
use Rasuvaeff\AbTesting\Tests\Support\MutableProvider;
use Testo\Assert;
use Testo\Codecov\Covers;
use Testo\Expect;
use Testo\Test;

#[Test]
#[Covers(ExperimentRegistry::class)]
final class ExperimentRegistryTest
{
    public function findsByNameWhateverTheKeysOfTheProvider(): void
    {
        $checkout = $this->experiment('checkout');
        $pricing = $this->experiment('pricing');
        $registry = new ExperimentRegistry(new MutableProvider([$checkout, 'other' => $pricing]));

        Assert::same($registry->get('checkout'), $checkout);
        Assert::true($registry->has('pricing'));
        Assert::false($registry->has('other'));
        Assert::same($registry->getExperiments(), ['checkout' => $checkout, 'pricing' => $pricing]);
    }

    public function throwsOnAnUnknownName(): void
    {
        Expect::exception(UnknownExperimentException::class)->withMessage('Unknown experiment "gone"');

        (new ExperimentRegistry(new MutableProvider([])))->get('gone');
    }

    public function rejectsADuplicate(): void
    {
        Expect::exception(InvalidExperimentException::class)->withMessage('Experiment "checkout" is defined twice');

        (new ExperimentRegistry(new MutableProvider([$this->experiment('checkout'), $this->experiment('checkout')])))
            ->getExperiments();
    }

    public function readsTheProviderOnceUntilReset(): void
    {
        $provider = new MutableProvider([]);
        $registry = new ExperimentRegistry($provider);

        Assert::same($provider->reads, 0);
        Assert::false($registry->has('checkout'));

        $provider->experiments = [$this->experiment('checkout')];

        Assert::false($registry->has('checkout'));
        Assert::same($provider->reads, 1);

        $registry->reset();

        Assert::true($registry->has('checkout'));
        Assert::same($provider->reads, 2);
    }

    private function experiment(string $name): Experiment
    {
        return new Experiment(name: $name, variants: ['a' => 1], fallbackVariant: 'a');
    }
}
