<?php

declare(strict_types=1);

namespace Portadesign\DataQualityBundle\Tests\Resolver;

final class QualityConfigurationResolverTest extends \PHPUnit\Framework\TestCase
{
    public function testScopedRuleAppliesOnlyWhenItsDependentObjectIsInScope(): void
    {
        $channelA = $this->makeElement(10);
        $channelB = $this->makeElement(20);

        $rule = new \Portadesign\DataQualityBundle\Tests\Fixture\FakeQualityRule(id: 1, dependentObjects: [$channelA]);

        $resolver = new \Portadesign\DataQualityBundle\Resolver\QualityConfigurationResolver();

        self::assertSame([$rule], $resolver->filter([$rule], [$channelA]));
        self::assertSame([], $resolver->filter([$rule], [$channelB]));
        self::assertSame([], $resolver->filter([$rule], []));
    }

    public function testRuleWithMultipleDependentObjectsRequiresAllOfThemInScope(): void
    {
        $channel = $this->makeElement(10);
        $category = $this->makeElement(30);

        $rule = new \Portadesign\DataQualityBundle\Tests\Fixture\FakeQualityRule(id: 1, dependentObjects: [$channel, $category]);

        $resolver = new \Portadesign\DataQualityBundle\Resolver\QualityConfigurationResolver();

        self::assertSame([], $resolver->filter([$rule], [$channel]));
        self::assertSame([], $resolver->filter([$rule], [$category]));
        self::assertSame([$rule], $resolver->filter([$rule], [$channel, $category]));
    }

    public function testRuleAppliesWhenScopeIsSupersetOfDependentObjects(): void
    {
        $channel = $this->makeElement(10);
        $category = $this->makeElement(30);
        $otherCategory = $this->makeElement(40);

        $rule = new \Portadesign\DataQualityBundle\Tests\Fixture\FakeQualityRule(id: 1, dependentObjects: [$channel, $category]);

        $resolver = new \Portadesign\DataQualityBundle\Resolver\QualityConfigurationResolver();

        self::assertSame([$rule], $resolver->filter([$rule], [$channel, $category, $otherCategory]));
    }

    public function testRuleWithTwoDependentObjectsOfSameKindRequiresBothInScope(): void
    {
        $channelA = $this->makeElement(10);
        $channelB = $this->makeElement(20);

        $rule = new \Portadesign\DataQualityBundle\Tests\Fixture\FakeQualityRule(id: 1, dependentObjects: [$channelA, $channelB]);

        $resolver = new \Portadesign\DataQualityBundle\Resolver\QualityConfigurationResolver();

        self::assertSame([], $resolver->filter([$rule], [$channelA]));
        self::assertSame([], $resolver->filter([$rule], [$channelB]));
        self::assertSame([$rule], $resolver->filter([$rule], [$channelA, $channelB]));
    }

    public function testGlobalRuleWithNoDependentObjectsIsAlwaysIncluded(): void
    {
        $channel = $this->makeElement(10);
        $category = $this->makeElement(30);

        $rule = new \Portadesign\DataQualityBundle\Tests\Fixture\FakeQualityRule(id: 1, dependentObjects: []);

        $resolver = new \Portadesign\DataQualityBundle\Resolver\QualityConfigurationResolver();

        self::assertSame([$rule], $resolver->filter([$rule], [$channel]));
        self::assertSame([$rule], $resolver->filter([$rule], [$category]));
        self::assertSame([$rule], $resolver->filter([$rule], []));
    }

    public function testInactiveRuleIsExcludedEvenWhenScopeMatches(): void
    {
        $channel = $this->makeElement(10);

        $rule = new \Portadesign\DataQualityBundle\Tests\Fixture\FakeQualityRule(id: 1, dependentObjects: [$channel], active: false);

        $resolver = new \Portadesign\DataQualityBundle\Resolver\QualityConfigurationResolver();

        self::assertSame([], $resolver->filter([$rule], [$channel]));
    }

    private function makeElement(int $id): \Portadesign\DataQualityBundle\Tests\Fixture\FakeCoreFieldObject
    {
        $element = new \Portadesign\DataQualityBundle\Tests\Fixture\FakeCoreFieldObject();
        $element->setId($id);

        return $element;
    }
}
