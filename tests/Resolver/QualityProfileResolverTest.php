<?php

declare(strict_types=1);

namespace Portadesign\DataQualityBundle\Tests\Resolver;

final class QualityProfileResolverTest extends \PHPUnit\Framework\TestCase
{
    public function testMandatoryRuleIdsOnlyCoverActiveMandatoryRulesWithPositiveWeight(): void
    {
        $rules = [
            new \Portadesign\DataQualityBundle\Tests\Fixture\FakeQualityRule(id: 'mandatory'),
            new \Portadesign\DataQualityBundle\Tests\Fixture\FakeQualityRule(id: 'recommended', requirementLevel: 'recommended'),
            new \Portadesign\DataQualityBundle\Tests\Fixture\FakeQualityRule(id: 'inactive', active: false),
            new \Portadesign\DataQualityBundle\Tests\Fixture\FakeQualityRule(id: 'zeroWeight', weight: 0.0),
        ];

        self::assertSame(['mandatory'], \Portadesign\DataQualityBundle\Resolver\QualityProfileResolver::mandatoryRuleIdsOf($rules));
    }

    public function testApplicableProfilesKeepsOnlyProfilesWhoseWholeScopeIsLinked(): void
    {
        $category = $this->scopeObject(10);
        $siko = $this->scopeObject(20);
        $leroyMerlin = $this->scopeObject(21);

        $categoryAndSiko = new \Portadesign\DataQualityBundle\Dto\QualityProfile(1, 'category x siko', [$category, $siko], []);
        $categoryAndLeroyMerlin = new \Portadesign\DataQualityBundle\Dto\QualityProfile(2, 'category x leroy merlin', [$category, $leroyMerlin], []);
        $sikoOnly = new \Portadesign\DataQualityBundle\Dto\QualityProfile(3, 'siko', [$siko], []);

        $applicable = (new \Portadesign\DataQualityBundle\Resolver\QualityProfileResolver())->applicableProfiles(
            [$categoryAndSiko, $categoryAndLeroyMerlin, $sikoOnly],
            [$category, $siko],
        );

        self::assertSame([1, 3], \array_map(static fn (\Portadesign\DataQualityBundle\Dto\QualityProfile $profile): int => $profile->configurationId, $applicable));
    }

    public function testApplicableProfilesIsEmptyWhenObjectHasNoScope(): void
    {
        $profile = new \Portadesign\DataQualityBundle\Dto\QualityProfile(1, 'siko', [$this->scopeObject(20)], []);

        self::assertSame([], (new \Portadesign\DataQualityBundle\Resolver\QualityProfileResolver())->applicableProfiles([$profile], []));
    }

    public function testScopeObjectsOfDropsEntriesThatAreNotDataObjects(): void
    {
        $configuration = new class extends \Pimcore\Model\DataObject\DataQualityConfiguration {
            public function getScopeObjects(): array
            {
                $first = new \Portadesign\DataQualityBundle\Tests\Fixture\FakeNamedScopeObject();
                $first->setId(10);
                $second = new \Portadesign\DataQualityBundle\Tests\Fixture\FakeNamedScopeObject();
                $second->setId(20);

                return [3 => $first, 5 => 'broken', 6 => null, 9 => $second];
            }
        };

        $scopeObjects = \Portadesign\DataQualityBundle\Resolver\QualityProfileResolver::scopeObjectsOf($configuration);

        self::assertSame([10, 20], \array_map(static fn (\Pimcore\Model\DataObject\Concrete $object): ?int => $object->getId(), $scopeObjects));
        self::assertSame([0, 1], \array_keys($scopeObjects));
    }

    private function scopeObject(int $id): \Portadesign\DataQualityBundle\Tests\Fixture\FakeNamedScopeObject
    {
        $object = new \Portadesign\DataQualityBundle\Tests\Fixture\FakeNamedScopeObject();
        $object->setId($id);

        return $object;
    }
}
