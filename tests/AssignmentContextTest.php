<?php

declare(strict_types=1);

namespace Rasuvaeff\AbTesting\Tests;

use InvalidArgumentException;
use Rasuvaeff\AbTesting\AssignmentContext;
use Testo\Assert;
use Testo\Codecov\Covers;
use Testo\Data\DataProvider;
use Testo\Expect;
use Testo\Test;

#[Test]
#[Covers(AssignmentContext::class)]
final class AssignmentContextTest
{
    public function isEmptyByDefault(): void
    {
        $context = new AssignmentContext();

        Assert::null($context->getEnvironment());
        Assert::same($context->getAttributes(), []);
        Assert::null($context->getAttribute('country'));
    }

    public function keepsWhatItWasGiven(): void
    {
        $context = new AssignmentContext(environment: 'production', attributes: ['country' => 'DE', 'returning' => false]);

        Assert::same($context->getEnvironment(), 'production');
        Assert::same($context->getAttributes(), ['country' => 'DE', 'returning' => false]);
        Assert::same($context->getAttribute('returning'), expected: false);
    }

    /**
     * PHP turns such a name into an integer key.
     */
    public function withAttributeKeepsANameOfDigits(): void
    {
        $context = (new AssignmentContext(attributes: ['2026' => true]))->withAttribute('country', 'DE')->withAttribute('2027', value: false);

        Assert::same($context->getAttributes(), ['2026' => true, 'country' => 'DE', '2027' => false]);
        Assert::same($context->withAttribute('2026', value: false)->getAttribute('2026'), expected: false);
    }

    public function withAttributeLeavesTheOriginalAlone(): void
    {
        $context = new AssignmentContext(environment: 'production', attributes: ['country' => 'DE', 'device' => 'phone']);
        $changed = $context->withAttribute('country', 'AT')->withAttribute('page', 'cart');

        Assert::same($context->getAttributes(), ['country' => 'DE', 'device' => 'phone']);
        Assert::same($changed->getAttributes(), ['country' => 'AT', 'device' => 'phone', 'page' => 'cart']);
        Assert::same($changed->getEnvironment(), 'production');
    }

    #[DataProvider('notFiniteProvider')]
    public function rejectsANumberThatIsNotFinite(float $value): void
    {
        Expect::exception(InvalidArgumentException::class)->withMessage('Context attribute "score" must be a finite number');

        new AssignmentContext(attributes: ['score' => $value]);
    }

    public static function notFiniteProvider(): iterable
    {
        yield 'NaN' => [NAN];
        yield 'infinity' => [INF];
    }
}
