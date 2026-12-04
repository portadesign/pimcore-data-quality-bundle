<?php

declare(strict_types=1);

namespace Portadesign\DataQualityBundle\Tests\Controller;

/**
 * Exercises QualityReportController::buildReport() — the response-shape assembly logic (relation
 * traversal, name fallback, overall/byChannel/byCategory assembly) — without a booted Pimcore
 * kernel/DB, matching this bundle's established fixture-based unit-test style. The thin
 * Concrete::getById()/404 guard in report() itself is intentionally left untested here: it's a
 * two-line static lookup with no branching logic of its own to regress.
 */
final class QualityReportControllerTest extends \PHPUnit\Framework\TestCase
{
    use \Portadesign\DataQualityBundle\Tests\Fixture\CreatesQualityGateEvaluator;

    public function testBuildReportAssemblesOverallByChannelAndByCategory(): void
    {
        $channel = new \Portadesign\DataQualityBundle\Tests\Fixture\FakeCoreFieldObject();
        $channel->setId(470);
        $channel->setKey('siko-cz');

        $category = new \Portadesign\DataQualityBundle\Tests\Fixture\FakeCoreFieldObject();
        $category->setId(477);
        $category->setKey('sprchove-kouty');

        $product = new \Portadesign\DataQualityBundle\Tests\Fixture\FakeProduct();
        $product->setFakeChannels([$channel]);
        $product->setFakeCategories([$category]);

        // One global (unscoped) rule feeds "overall"; one channel-scoped and one category-scoped
        // rule feed their respective per-axis entries. All satisfied, so every score is 100.
        $rules = [
            new \Portadesign\DataQualityBundle\Tests\Fixture\FakeQualityRule(id: 1, targetKey: null, requirementLevel: 'mandatory', weight: 1.0),
            new \Portadesign\DataQualityBundle\Tests\Fixture\FakeQualityRule(id: 2, dependentObjects: [$channel], targetKey: null, requirementLevel: 'mandatory', weight: 1.0),
            new \Portadesign\DataQualityBundle\Tests\Fixture\FakeQualityRule(id: 3, dependentObjects: [$category], targetKey: null, requirementLevel: 'mandatory', weight: 1.0),
        ];

        $controller = $this->makeController($rules, [$channel, $category]);
        $report = $controller->buildReport($product);

        self::assertSame(100.0, $report['overall']['score']);
        self::assertTrue($report['overall']['mandatoryComplete']);

        self::assertCount(1, $report['byChannel']);
        self::assertSame(470, $report['byChannel'][0]['channelId']);
        self::assertSame('siko-cz', $report['byChannel'][0]['channelName']);
        self::assertSame(100.0, $report['byChannel'][0]['score']);

        self::assertCount(1, $report['byCategory']);
        self::assertSame(477, $report['byCategory'][0]['categoryId']);
        self::assertSame('sprchove-kouty', $report['byCategory'][0]['categoryName']);
        self::assertSame(100.0, $report['byCategory'][0]['score']);
    }

    public function testBuildReportOnProductWithNoRelationsReturnsEmptyAxesAndFullOverall(): void
    {
        $product = new \Portadesign\DataQualityBundle\Tests\Fixture\FakeProduct();
        $product->setFakeChannels([]);
        $product->setFakeCategories([]);

        $controller = $this->makeController([], []);
        $report = $controller->buildReport($product);

        self::assertSame(100.0, $report['overall']['score']);
        self::assertSame([], $report['byChannel']);
        self::assertSame([], $report['byCategory']);
    }

    public function testBuildReportFallsBackToKeyWhenRelationHasNoName(): void
    {
        // FakeCoreFieldObject deliberately has no getName() — getRelationName() must fall back to
        // getKey() rather than fatal or return an empty label.
        $channel = new \Portadesign\DataQualityBundle\Tests\Fixture\FakeCoreFieldObject();
        $channel->setId(999);
        $channel->setKey('unnamed-channel');

        $product = new \Portadesign\DataQualityBundle\Tests\Fixture\FakeProduct();
        $product->setFakeChannels([$channel]);
        $product->setFakeCategories([]);

        $controller = $this->makeController([], [$channel]);
        $report = $controller->buildReport($product);

        self::assertSame('unnamed-channel', $report['byChannel'][0]['channelName']);
    }

    public function testBuildReportListsGatesAndAnnotatesGatedChecks(): void
    {
        $product = new \Portadesign\DataQualityBundle\Tests\Fixture\FakeProduct();
        $rules = [
            new \Portadesign\DataQualityBundle\Tests\Fixture\FakeQualityRule(id: 1, targetKey: null, requirementLevel: 'mandatory'),
            new \Portadesign\DataQualityBundle\Tests\Fixture\FakeQualityRule(id: 2, targetKey: null, requirementLevel: 'recommended'),
        ];
        $gateEvaluator = $this->createGateEvaluator([new \Portadesign\DataQualityBundle\Tests\Fixture\FakeQualityGate('product:publish')], $rules, ['1' => false, '2' => false]);

        $report = $this->makeController($rules, [], $gateEvaluator)->buildReport($product);

        self::assertSame('publish', $report['gates'][0]['transition']);
        self::assertFalse($report['gates'][0]['passed']);
        $checksByRule = \array_column($report['overall']['checks'], null, 'ruleId');
        self::assertSame([['workflow' => 'product', 'transition' => 'publish', 'label' => 'Publish', 'blocking' => true]], $checksByRule['1']['gates']);
        self::assertSame([], $checksByRule['2']['gates']);
    }

    /**
     * @param list<\Portadesign\DataQualityBundle\Tests\Fixture\FakeQualityRule> $rules
     * @param list<\Portadesign\DataQualityBundle\Tests\Fixture\FakeCoreFieldObject> $knownScopes channel/category objects referenced by $rules,
     *                                                needed so the stubbed resolver's filter() can
     *                                                do real id-based scope matching
     */
    private function makeController(array $rules, array $knownScopes, ?\Portadesign\DataQualityBundle\Service\QualityGateEvaluator $gateEvaluator = null): \Portadesign\DataQualityBundle\Controller\QualityReportController
    {
        $resolver = $this->createStub(\Portadesign\DataQualityBundle\Resolver\QualityConfigurationResolver::class);
        $resolver->method('loadActiveRules')->willReturn($rules);
        $resolver->method('filter')->willReturnCallback(
            static function (array $rules, array $scopeObjects) {
                $scopeIds = array_map(static fn (\Portadesign\DataQualityBundle\Tests\Fixture\FakeCoreFieldObject $scopeObject): ?int => $scopeObject->getId(), $scopeObjects);

                return array_values(array_filter(
                    $rules,
                    static function (\Portadesign\DataQualityBundle\Tests\Fixture\FakeQualityRule $rule) use ($scopeIds): bool {
                        $dependentObjects = $rule->getDependentObjects();

                        if ($dependentObjects === []) {
                            return true;
                        }

                        $dependentIds = array_map(static fn (\Portadesign\DataQualityBundle\Tests\Fixture\FakeCoreFieldObject $dependentObject): ?int => $dependentObject->getId(), $dependentObjects);

                        return array_intersect($dependentIds, $scopeIds) !== [];
                    }
                ));
            }
        );

        $checker = new \Portadesign\DataQualityBundle\Tests\Fixture\FakeRuleChecker(static fn (): bool => true, array_fill_keys(
            array_map(static fn (\Portadesign\DataQualityBundle\Tests\Fixture\FakeQualityRule $rule): string => (string) $rule->getId(), $rules),
            true
        ));

        $keyResolver = $this->createStub(\Portadesign\DataQualityBundle\Contract\ClassificationStoreKeyResolverInterface::class);
        $keyResolver->method('listActiveKeys')->willReturn([]);

        $evaluationService = new \Portadesign\DataQualityBundle\Service\QualityEvaluationService([$checker], $resolver, $keyResolver, 1);

        return new \Portadesign\DataQualityBundle\Controller\QualityReportController(
            $evaluationService,
            $resolver,
            new \Psr\Log\NullLogger(),
            'channels',
            'categories',
            $gateEvaluator ?? $this->createGateEvaluator([], [], []),
            $this->createStub(\Portadesign\DataQualityBundle\Resolver\QualityProfileResolver::class),
            new \Portadesign\DataQualityBundle\Service\ProfileReadinessService($evaluationService, new \Psr\Log\NullLogger()),
        );
    }
}
