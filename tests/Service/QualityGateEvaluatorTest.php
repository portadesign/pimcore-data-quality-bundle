<?php

declare(strict_types=1);

namespace Portadesign\DataQualityBundle\Tests\Service;

final class QualityGateEvaluatorTest extends \PHPUnit\Framework\TestCase
{
    use \Portadesign\DataQualityBundle\Tests\Fixture\CreatesQualityGateEvaluator;

    public function testReturnsNullWhenTransitionHasNoGate(): void
    {
        $evaluator = $this->createGateEvaluator([new \Portadesign\DataQualityBundle\Tests\Fixture\FakeQualityGate('product:publish')], [], []);

        self::assertNull($evaluator->evaluate(new \Portadesign\DataQualityBundle\Tests\Fixture\FakeProduct(), 'product', 'revertToDraft'));
    }

    public function testGateEvaluatesUnscopedAndCategoryRulesButNotChannelRules(): void
    {
        $channel = $this->scopeObject(470);
        $category = $this->scopeObject(477);
        $product = new \Portadesign\DataQualityBundle\Tests\Fixture\FakeProduct();
        $product->setFakeChannels([$channel]);
        $product->setFakeCategories([$category]);

        $rules = [
            new \Portadesign\DataQualityBundle\Tests\Fixture\FakeQualityRule(id: 1, targetKey: null),
            new \Portadesign\DataQualityBundle\Tests\Fixture\FakeQualityRule(id: 2, dependentObjects: [$category], targetKey: null),
            new \Portadesign\DataQualityBundle\Tests\Fixture\FakeQualityRule(id: 3, dependentObjects: [$channel], targetKey: null),
        ];

        $evaluator = $this->createGateEvaluator([new \Portadesign\DataQualityBundle\Tests\Fixture\FakeQualityGate('product:publish')], $rules, ['1' => false, '2' => false, '3' => false]);
        $result = $evaluator->evaluate($product, 'product', 'publish');

        self::assertInstanceOf(\Portadesign\DataQualityBundle\Dto\GateResult::class, $result);
        self::assertFalse($result->passed());
        self::assertSame(['1', '2'], $this->ruleIds($result->failedChecks()));
        self::assertSame('Publish', $result->label);
    }

    public function testMandatoryGateIgnoresRecommendedRules(): void
    {
        $rules = [
            new \Portadesign\DataQualityBundle\Tests\Fixture\FakeQualityRule(id: 1, targetKey: null, requirementLevel: 'mandatory'),
            new \Portadesign\DataQualityBundle\Tests\Fixture\FakeQualityRule(id: 2, targetKey: null, requirementLevel: 'recommended'),
        ];

        $result = $this->createGateEvaluator([new \Portadesign\DataQualityBundle\Tests\Fixture\FakeQualityGate('product:publish', 'mandatory')], $rules, ['1' => true, '2' => false])
            ->evaluate(new \Portadesign\DataQualityBundle\Tests\Fixture\FakeProduct(), 'product', 'publish');

        self::assertTrue($result?->passed());
        self::assertSame(['1'], $this->ruleIds($result->checks));
    }

    public function testMandatoryRecommendedGateBlocksOnRecommendedRules(): void
    {
        $rules = [
            new \Portadesign\DataQualityBundle\Tests\Fixture\FakeQualityRule(id: 1, targetKey: null, requirementLevel: 'mandatory'),
            new \Portadesign\DataQualityBundle\Tests\Fixture\FakeQualityRule(id: 2, targetKey: null, requirementLevel: 'recommended'),
            new \Portadesign\DataQualityBundle\Tests\Fixture\FakeQualityRule(id: 3, targetKey: null, requirementLevel: 'optional'),
        ];

        $result = $this->createGateEvaluator([new \Portadesign\DataQualityBundle\Tests\Fixture\FakeQualityGate('product:publish', 'mandatory_recommended')], $rules, ['1' => true, '2' => false, '3' => false])
            ->evaluate(new \Portadesign\DataQualityBundle\Tests\Fixture\FakeProduct(), 'product', 'publish');

        self::assertFalse($result?->passed());
        self::assertSame(['2'], $this->ruleIds($result->failedChecks()));
    }

    public function testEvaluateAllReturnsOneResultPerGate(): void
    {
        $gates = [new \Portadesign\DataQualityBundle\Tests\Fixture\FakeQualityGate('product:markReady'), new \Portadesign\DataQualityBundle\Tests\Fixture\FakeQualityGate('product:publish')];
        $rules = [new \Portadesign\DataQualityBundle\Tests\Fixture\FakeQualityRule(id: 1, targetKey: null)];

        $results = $this->createGateEvaluator($gates, $rules, ['1' => true])->evaluateAll(new \Portadesign\DataQualityBundle\Tests\Fixture\FakeProduct());

        self::assertSame(['markReady', 'publish'], \array_map(static fn (\Portadesign\DataQualityBundle\Dto\GateResult $result): string => $result->transition, $results));
        self::assertSame('Mark Ready', $results[0]->label);
    }

    public function testIgnoresGatesWithMalformedTransition(): void
    {
        $results = $this->createGateEvaluator([new \Portadesign\DataQualityBundle\Tests\Fixture\FakeQualityGate('publish'), new \Portadesign\DataQualityBundle\Tests\Fixture\FakeQualityGate(null)], [], [])
            ->evaluateAll(new \Portadesign\DataQualityBundle\Tests\Fixture\FakeProduct());

        self::assertSame([], $results);
    }

    private function scopeObject(int $id): \Portadesign\DataQualityBundle\Tests\Fixture\FakeCoreFieldObject
    {
        $object = new \Portadesign\DataQualityBundle\Tests\Fixture\FakeCoreFieldObject();
        $object->setId($id);

        return $object;
    }

    /**
     * @param list<\Portadesign\DataQualityBundle\Dto\QualityCheck> $checks
     *
     * @return list<string>
     */
    private function ruleIds(array $checks): array
    {
        return \array_map(static fn (\Portadesign\DataQualityBundle\Dto\QualityCheck $check): string => $check->ruleId, $checks);
    }
}
