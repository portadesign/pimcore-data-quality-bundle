<?php

declare(strict_types=1);

namespace Portadesign\DataQualityBundle\Tests\Service;

final class QualityEvaluationServiceTest extends \PHPUnit\Framework\TestCase
{
    public function testScoreIsWeightedRatioOfSatisfiedMandatoryRules(): void
    {
        $rules = [
            new \Portadesign\DataQualityBundle\Tests\Fixture\FakeQualityRule(id: 1, targetType: 'coreField', requirementLevel: 'mandatory', weight: 3.0),
            new \Portadesign\DataQualityBundle\Tests\Fixture\FakeQualityRule(id: 2, targetType: 'coreField', requirementLevel: 'mandatory', weight: 1.0),
            // recommended rule: reported, but excluded from the score
            new \Portadesign\DataQualityBundle\Tests\Fixture\FakeQualityRule(id: 3, targetType: 'coreField', requirementLevel: 'recommended', weight: 5.0),
        ];

        $checker = new \Portadesign\DataQualityBundle\Tests\Fixture\FakeRuleChecker(static fn (): bool => true, [
            '1' => true,  // satisfied, weight 3
            '2' => false, // unsatisfied, weight 1
            '3' => false, // recommended, irrelevant to score
        ]);

        $service = $this->makeService($rules, [$checker]);
        $result = $service->evaluate(new \Portadesign\DataQualityBundle\Tests\Fixture\FakeCoreFieldObject());

        // 3 / (3 + 1) * 100 = 75.0
        self::assertSame(75.0, $result->score);
        self::assertFalse($result->mandatoryComplete);
        self::assertCount(3, $result->checks);
    }

    public function testAllMandatoryRulesSatisfiedScoresOneHundred(): void
    {
        $rules = [
            new \Portadesign\DataQualityBundle\Tests\Fixture\FakeQualityRule(id: 1, targetType: 'coreField', requirementLevel: 'mandatory', weight: 2.0),
            new \Portadesign\DataQualityBundle\Tests\Fixture\FakeQualityRule(id: 2, targetType: 'coreField', requirementLevel: 'mandatory', weight: 2.0),
        ];

        $checker = new \Portadesign\DataQualityBundle\Tests\Fixture\FakeRuleChecker(static fn (): bool => true, ['1' => true, '2' => true]);

        $service = $this->makeService($rules, [$checker]);
        $result = $service->evaluate(new \Portadesign\DataQualityBundle\Tests\Fixture\FakeCoreFieldObject());

        self::assertSame(100.0, $result->score);
        self::assertTrue($result->mandatoryComplete);
    }

    public function testNoMandatoryRulesResolvedScoresOneHundred(): void
    {
        $rules = [
            new \Portadesign\DataQualityBundle\Tests\Fixture\FakeQualityRule(id: 1, targetType: 'coreField', requirementLevel: 'recommended', weight: 1.0),
            new \Portadesign\DataQualityBundle\Tests\Fixture\FakeQualityRule(id: 2, targetType: 'coreField', requirementLevel: 'optional', weight: 1.0),
        ];

        $checker = new \Portadesign\DataQualityBundle\Tests\Fixture\FakeRuleChecker(static fn (): bool => true, ['1' => false, '2' => false]);

        $service = $this->makeService($rules, [$checker]);
        $result = $service->evaluate(new \Portadesign\DataQualityBundle\Tests\Fixture\FakeCoreFieldObject());

        self::assertSame(100.0, $result->score);
        self::assertTrue($result->mandatoryComplete);
        self::assertCount(2, $result->checks);
    }

    public function testNoRulesResolvedAtAllScoresOneHundred(): void
    {
        $service = $this->makeService([], []);
        $result = $service->evaluate(new \Portadesign\DataQualityBundle\Tests\Fixture\FakeCoreFieldObject());

        self::assertSame(100.0, $result->score);
        self::assertTrue($result->mandatoryComplete);
        self::assertSame([], $result->checks);
    }

    public function testWeightSkewRoundsScoreToOneHundredButMandatoryCompleteStaysFalse(): void
    {
        // Total mandatory weight 20001, satisfied 20000: the ratio rounds to "100.00" at two
        // decimals, but one mandatory rule is still genuinely unmet. mandatoryComplete must reflect
        // the exact (pre-rounding) comparison, not the rounded score.
        $rules = [
            new \Portadesign\DataQualityBundle\Tests\Fixture\FakeQualityRule(id: 1, targetType: 'coreField', requirementLevel: 'mandatory', weight: 20000.0),
            new \Portadesign\DataQualityBundle\Tests\Fixture\FakeQualityRule(id: 2, targetType: 'coreField', requirementLevel: 'mandatory', weight: 1.0),
        ];

        $checker = new \Portadesign\DataQualityBundle\Tests\Fixture\FakeRuleChecker(static fn (): bool => true, ['1' => true, '2' => false]);

        $service = $this->makeService($rules, [$checker]);
        $result = $service->evaluate(new \Portadesign\DataQualityBundle\Tests\Fixture\FakeCoreFieldObject());

        self::assertSame(100.0, $result->score);
        self::assertFalse($result->mandatoryComplete);
    }

    public function testScoreRoundsToTwoDecimals(): void
    {
        $rules = [
            new \Portadesign\DataQualityBundle\Tests\Fixture\FakeQualityRule(id: 1, targetType: 'coreField', requirementLevel: 'mandatory', weight: 1.0),
            new \Portadesign\DataQualityBundle\Tests\Fixture\FakeQualityRule(id: 2, targetType: 'coreField', requirementLevel: 'mandatory', weight: 1.0),
            new \Portadesign\DataQualityBundle\Tests\Fixture\FakeQualityRule(id: 3, targetType: 'coreField', requirementLevel: 'mandatory', weight: 1.0),
        ];

        $checker = new \Portadesign\DataQualityBundle\Tests\Fixture\FakeRuleChecker(static fn (): bool => true, ['1' => true, '2' => false, '3' => false]);

        $service = $this->makeService($rules, [$checker]);
        $result = $service->evaluate(new \Portadesign\DataQualityBundle\Tests\Fixture\FakeCoreFieldObject());

        // 1 / 3 * 100 = 33.333... -> 33.33
        self::assertSame(33.33, $result->score);
    }

    public function testResultIsConfiguredOnlyWhenAMandatoryRuleCarriesWeight(): void
    {
        $checker = new \Portadesign\DataQualityBundle\Tests\Fixture\FakeRuleChecker(static fn (): bool => true, ['1' => true, '2' => true, '3' => true]);

        $withMandatory = $this->makeService([
            new \Portadesign\DataQualityBundle\Tests\Fixture\FakeQualityRule(id: 1, requirementLevel: 'mandatory', weight: 1.0),
        ], [$checker])->evaluate(new \Portadesign\DataQualityBundle\Tests\Fixture\FakeCoreFieldObject());
        $recommendedOnly = $this->makeService([
            new \Portadesign\DataQualityBundle\Tests\Fixture\FakeQualityRule(id: 2, requirementLevel: 'recommended', weight: 1.0),
        ], [$checker])->evaluate(new \Portadesign\DataQualityBundle\Tests\Fixture\FakeCoreFieldObject());
        $zeroWeightMandatory = $this->makeService([
            new \Portadesign\DataQualityBundle\Tests\Fixture\FakeQualityRule(id: 3, requirementLevel: 'mandatory', weight: 0.0),
        ], [$checker])->evaluate(new \Portadesign\DataQualityBundle\Tests\Fixture\FakeCoreFieldObject());

        self::assertTrue($withMandatory->configured);
        self::assertFalse($recommendedOnly->configured);
        self::assertFalse($zeroWeightMandatory->configured);
    }

    public function testFailedCheckCarriesTheExplainingCheckersDetailOnly(): void
    {
        $explaining = new class implements \Portadesign\DataQualityBundle\Contract\ExplainingRuleCheckerInterface {
            public function supports(\Portadesign\DataQualityBundle\Contract\QualityConfigurationInterface $rule, \Pimcore\Model\DataObject\Concrete $object): bool
            {
                return $rule->getTargetKey() === 'explained';
            }

            public function check(\Pimcore\Model\DataObject\Concrete $object, \Portadesign\DataQualityBundle\Contract\QualityConfigurationInterface $rule): bool
            {
                return $rule->getId() === 'passes';
            }

            public function explain(\Pimcore\Model\DataObject\Concrete $object, \Portadesign\DataQualityBundle\Contract\QualityConfigurationInterface $rule): ?string
            {
                return 'explanation of ' . $rule->getId();
            }
        };
        $plain = new \Portadesign\DataQualityBundle\Tests\Fixture\FakeRuleChecker(static fn (\Portadesign\DataQualityBundle\Contract\QualityConfigurationInterface $rule): bool => $rule->getTargetKey() === 'plain', ['plainFails' => false]);
        $rules = [
            new \Portadesign\DataQualityBundle\Tests\Fixture\FakeQualityRule(id: 'fails', targetKey: 'explained'),
            new \Portadesign\DataQualityBundle\Tests\Fixture\FakeQualityRule(id: 'passes', targetKey: 'explained'),
            new \Portadesign\DataQualityBundle\Tests\Fixture\FakeQualityRule(id: 'plainFails', targetKey: 'plain'),
        ];

        $checks = $this->makeService($rules, [$explaining, $plain])->evaluate(new \Portadesign\DataQualityBundle\Tests\Fixture\FakeCoreFieldObject())->toArray()['checks'];

        self::assertSame(
            ['fails' => 'explanation of fails', 'passes' => null, 'plainFails' => null],
            \array_column($checks, 'detail', 'ruleId'),
        );
    }

    public function testUnsupportedRuleThrowsRuleConfigurationException(): void
    {
        $rules = [
            new \Portadesign\DataQualityBundle\Tests\Fixture\FakeQualityRule(id: 1, requirementLevel: 'mandatory'),
        ];

        // The only registered checker declines to support this rule.
        $checker = new \Portadesign\DataQualityBundle\Tests\Fixture\FakeRuleChecker(static fn (): bool => false, ['1' => true]);

        $service = $this->makeService($rules, [$checker]);

        $this->expectException(\Portadesign\DataQualityBundle\Exception\RuleConfigurationException::class);

        $service->evaluate(new \Portadesign\DataQualityBundle\Tests\Fixture\FakeCoreFieldObject());
    }

    /**
     * @param list<\Portadesign\DataQualityBundle\Tests\Fixture\FakeQualityRule> $rules
     * @param list<\Portadesign\DataQualityBundle\Contract\RuleCheckerInterface> $checkers
     */
    private function makeService(array $rules, array $checkers): \Portadesign\DataQualityBundle\Service\QualityEvaluationService
    {
        $resolver = $this->createStub(\Portadesign\DataQualityBundle\Resolver\QualityConfigurationResolver::class);
        $resolver->method('resolve')->willReturn($rules);

        $keyResolver = $this->createStub(\Portadesign\DataQualityBundle\Contract\ClassificationStoreKeyResolverInterface::class);
        $keyResolver->method('listActiveKeys')->willReturn([]);

        return new \Portadesign\DataQualityBundle\Service\QualityEvaluationService($checkers, $resolver, $keyResolver, 1);
    }
}
