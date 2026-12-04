<?php

declare(strict_types=1);

namespace Portadesign\DataQualityBundle\Tests\Controller;

final class QualityReportControllerByProfileTest extends \PHPUnit\Framework\TestCase
{
    use \Portadesign\DataQualityBundle\Tests\Fixture\CreatesQualityGateEvaluator;

    public function testReportListsReadinessPerCategoryAndChannelAndAnnotatesGatedChecks(): void
    {
        $category = $this->scopeObject(477, 'Shower enclosures');
        $siko = $this->scopeObject(470, 'siko.cz');
        $leroyMerlin = $this->scopeObject(471, 'Leroy Merlin');
        $product = new \Portadesign\DataQualityBundle\Tests\Fixture\FakeProduct();
        $product->setFakeCategories([$category]);
        $product->setFakeChannels([$siko, $leroyMerlin]);

        $categoryWide = new \Portadesign\DataQualityBundle\Dto\QualityProfile(8, 'Shower enclosures', [$category], [], ['categoryRule']);
        $sikoProfile = new \Portadesign\DataQualityBundle\Dto\QualityProfile(9, 'Shower enclosures x siko.cz', [$category, $siko], [], ['sikoRule']);
        $rules = [
            new \Portadesign\DataQualityBundle\Resolver\ScopedQualityRule(new \Portadesign\DataQualityBundle\Tests\Fixture\FakeQualityRule(id: 'categoryRule', targetKey: null), $categoryWide->scopeObjects),
            new \Portadesign\DataQualityBundle\Resolver\ScopedQualityRule(new \Portadesign\DataQualityBundle\Tests\Fixture\FakeQualityRule(id: 'sikoRule', targetKey: null), $sikoProfile->scopeObjects),
        ];

        $report = $this->controller($rules, [$categoryWide, $sikoProfile], ['categoryRule' => false, 'sikoRule' => true], new \Portadesign\DataQualityBundle\Tests\Fixture\FakeQualityGate('product:publish'))->buildReport($product);

        self::assertSame(
            [
                ['categoryId' => 477, 'channelId' => 470, 'status' => \Portadesign\DataQualityBundle\Dto\ProfileReadiness::STATUS_INCOMPLETE, 'profileId' => 9, 'profileName' => 'Shower enclosures x siko.cz + Shower enclosures'],
                ['categoryId' => 477, 'channelId' => 471, 'status' => \Portadesign\DataQualityBundle\Dto\ProfileReadiness::STATUS_INCOMPLETE, 'profileId' => 8, 'profileName' => 'Shower enclosures'],
            ],
            \array_map(
                static fn (array $entry): array => \array_intersect_key($entry, \array_flip(['categoryId', 'channelId', 'status', 'profileId', 'profileName'])),
                $report['byProfile'],
            ),
        );
        self::assertSame(
            [['workflow' => 'product', 'transition' => 'publish', 'label' => 'Publish', 'blocking' => true]],
            \array_column($report['byProfile'][1]['checks'], 'gates', 'ruleId')['categoryRule'],
        );
    }

    public function testReportOfProductWithoutChannelsHasNoProfileReadiness(): void
    {
        $product = new \Portadesign\DataQualityBundle\Tests\Fixture\FakeProduct();
        $product->setFakeCategories([$this->scopeObject(477, 'Shower enclosures')]);
        $product->setFakeChannels([]);

        self::assertSame([], $this->controller([], [], [], null)->buildReport($product)['byProfile']);
    }

    /**
     * @param list<\Portadesign\DataQualityBundle\Resolver\ScopedQualityRule> $rules
     * @param list<\Portadesign\DataQualityBundle\Dto\QualityProfile>    $profiles
     * @param array<string, bool>     $results
     */
    private function controller(array $rules, array $profiles, array $results, ?\Portadesign\DataQualityBundle\Tests\Fixture\FakeQualityGate $gate): \Portadesign\DataQualityBundle\Controller\QualityReportController
    {
        $resolver = new class($rules) extends \Portadesign\DataQualityBundle\Resolver\QualityConfigurationResolver {
            /**
             * @param list<\Portadesign\DataQualityBundle\Resolver\ScopedQualityRule> $rules
             */
            public function __construct(private readonly array $rules)
            {
            }

            public function loadActiveRules(string $targetClassName): array
            {
                return $this->rules;
            }
        };

        $keyResolver = $this->createStub(\Portadesign\DataQualityBundle\Contract\ClassificationStoreKeyResolverInterface::class);
        $keyResolver->method('listActiveKeys')->willReturn([]);

        $evaluationService = new \Portadesign\DataQualityBundle\Service\QualityEvaluationService([new \Portadesign\DataQualityBundle\Tests\Fixture\FakeRuleChecker(static fn (): bool => true, $results)], $resolver, $keyResolver, 1);

        $profileResolver = $this->createStub(\Portadesign\DataQualityBundle\Resolver\QualityProfileResolver::class);
        $profileResolver->method('loadProfiles')->willReturnCallback(
            static fn (string $targetClassName): array => $targetClassName === 'Product' ? $profiles : [],
        );

        return new \Portadesign\DataQualityBundle\Controller\QualityReportController(
            $evaluationService,
            $resolver,
            new \Psr\Log\NullLogger(),
            'channels',
            'categories',
            $this->createGateEvaluator($gate !== null ? [$gate] : [], $rules, $results),
            $profileResolver,
            new \Portadesign\DataQualityBundle\Service\ProfileReadinessService($evaluationService, new \Psr\Log\NullLogger()),
        );
    }

    private function scopeObject(int $id, string $name): \Portadesign\DataQualityBundle\Tests\Fixture\FakeNamedScopeObject
    {
        $object = new \Portadesign\DataQualityBundle\Tests\Fixture\FakeNamedScopeObject();
        $object->setId($id);
        $object->setName($name);

        return $object;
    }
}
