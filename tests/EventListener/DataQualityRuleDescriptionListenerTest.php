<?php

declare(strict_types=1);

namespace Portadesign\DataQualityBundle\Tests\EventListener;

/**
 * Pins DataQualityRuleDescriptionListener::onPreSave()'s generated description, in particular the
 * "Scope" segment resolveScopeLabel() produces from a rule's dependentObjects. Every rule here
 * uses targetKey: null (keyLabel always "(no target key)") so assertions isolate the scope
 * segment without also exercising ClassDefinition/Classification Store lookups.
 */
final class DataQualityRuleDescriptionListenerTest extends \PHPUnit\Framework\TestCase
{
    public function testRuleWithNoDependentObjectsDescribesGlobalScope(): void
    {
        $rule = new \Portadesign\DataQualityBundle\Tests\Fixture\FakeMutableQualityRule(dependentObjects: [], requirementLevel: 'mandatory', weight: 3.0);

        $this->runListener([$rule]);

        self::assertSame('Global / (no target key) / Mandatory / Weight 3', $rule->getDescription());
    }

    public function testRuleWithOneDependentObjectNamedResolvesToItsName(): void
    {
        $category = $this->makeNamedObject('Category', 'wc-kombi', 'wc-kombi-label');
        $rule = new \Portadesign\DataQualityBundle\Tests\Fixture\FakeMutableQualityRule(dependentObjects: [$category], requirementLevel: 'recommended', weight: 2.0);

        $this->runListener([$rule]);

        self::assertSame('Category: wc-kombi-label / (no target key) / Recommended / Weight 2', $rule->getDescription());
    }

    public function testRuleWithOneDependentObjectWithoutNameFallsBackToKey(): void
    {
        $channel = $this->makeNamedObject('Channel', 'siko-cz', name: null);
        $rule = new \Portadesign\DataQualityBundle\Tests\Fixture\FakeMutableQualityRule(dependentObjects: [$channel], requirementLevel: 'optional', weight: 1.0);

        $this->runListener([$rule]);

        self::assertSame('Channel: siko-cz / (no target key) / Optional / Weight 1', $rule->getDescription());
    }

    public function testRuleWithSeveralDependentObjectsNamesAllOfThemInOrder(): void
    {
        $category = $this->makeNamedObject('Category', 'wc-kombi', 'wc-kombi-label');
        $channel = $this->makeNamedObject('Channel', 'siko-cz', 'siko-cz-label');
        $secondCategory = $this->makeNamedObject('Category', 'sprchove-kouty', 'sprchove-kouty-label');

        $rule = new \Portadesign\DataQualityBundle\Tests\Fixture\FakeMutableQualityRule(
            dependentObjects: [$category, $channel, $secondCategory],
            requirementLevel: 'mandatory',
            weight: 1.0,
        );

        $this->runListener([$rule]);

        self::assertSame(
            'Category: wc-kombi-label + Channel: siko-cz-label + Category: sprchove-kouty-label / (no target key) / Mandatory / Weight 1',
            $rule->getDescription(),
        );
    }

    public function testRuleWithSeveralDependentObjectsAppliesPerObjectFallback(): void
    {
        $named = $this->makeNamedObject('Category', 'wc-kombi', 'wc-kombi-label');
        $unnamed = $this->makeNamedObject('Channel', 'siko-cz', name: null);

        $rule = new \Portadesign\DataQualityBundle\Tests\Fixture\FakeMutableQualityRule(dependentObjects: [$named, $unnamed], requirementLevel: 'mandatory', weight: 1.0);

        $this->runListener([$rule]);

        self::assertSame(
            'Category: wc-kombi-label + Channel: siko-cz / (no target key) / Mandatory / Weight 1',
            $rule->getDescription(),
        );
    }

    public function testRuleOfAScopedConfigurationNamesTheConfigurationsScopeObjects(): void
    {
        $category = $this->makeNamedObject('Category', 'sprchove-kouty', 'Sprchové kouty');
        $category->setId(10);
        $channel = $this->makeNamedObject('Channel', 'siko-cz', 'siko.cz');
        $channel->setId(20);
        $rule = new \Portadesign\DataQualityBundle\Tests\Fixture\FakeMutableQualityRule(dependentObjects: [], requirementLevel: 'mandatory', weight: 1.0);

        $this->runListener([$rule], [$category, $channel]);

        self::assertSame('Category: Sprchové kouty + Channel: siko.cz / (no target key) / Mandatory / Weight 1', $rule->getDescription());
    }

    public function testRuleWithMaxLengthAppendsItAfterTheWeight(): void
    {
        $rule = new \Portadesign\DataQualityBundle\Tests\Fixture\FakeMutableQualityRule(requirementLevel: 'mandatory', weight: 3.0, maxLength: 160);

        $this->runListener([$rule]);

        self::assertSame('Global / (no target key) / Mandatory / Weight 3 / max 160 chars', $rule->getDescription());
    }

    /**
     * @param list<\Portadesign\DataQualityBundle\Tests\Fixture\FakeMutableQualityRule>                $rules
     * @param list<\Pimcore\Model\DataObject\Concrete> $scopeObjects
     */
    private function runListener(array $rules, array $scopeObjects = []): void
    {
        $keyResolver = $this->createStub(\Portadesign\DataQualityBundle\Contract\ClassificationStoreKeyResolverInterface::class);
        $keyResolver->method('listActiveKeys')->willReturn([]);

        $translator = new \Symfony\Component\Translation\Translator('en');
        $translator->addLoader('yaml', new \Symfony\Component\Translation\Loader\YamlFileLoader());
        $translator->addResource('yaml', __DIR__ . '/../../Resources/translations/studio.en.yml', 'en', 'studio');

        $listener = new \Portadesign\DataQualityBundle\EventListener\DataQualityRuleDescriptionListener(
            $keyResolver,
            $translator,
            new \Pimcore\Security\User\TokenStorageUserResolver(new \Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage()),
            1,
        );

        $subject = new \Portadesign\DataQualityBundle\Tests\Fixture\FakeDataQualityConfiguration();
        $subject->setFakeRules(new \Pimcore\Model\DataObject\Fieldcollection($rules));
        $subject->setFakeScopeObjects($scopeObjects);

        $listener->onPreSave(new \Pimcore\Event\Model\DataObjectEvent($subject));
    }

    private function makeNamedObject(string $className, string $key, ?string $name): \Portadesign\DataQualityBundle\Tests\Fixture\FakeNamedScopeObject
    {
        $object = new \Portadesign\DataQualityBundle\Tests\Fixture\FakeNamedScopeObject();
        $object->setClassName($className);
        $object->setKey($key);
        $object->setName($name);

        return $object;
    }
}
