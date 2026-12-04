<?php

declare(strict_types=1);

namespace Portadesign\DataQualityBundle\Tests\RuleChecker;

final class ClassificationStoreKeyPresenceCheckerTest extends \PHPUnit\Framework\TestCase
{
    private const int STORE_ID = 1;
    private const int KEY_ID = 42;
    private const int GROUP_ID = 7;

    public function testSupportsRulesWhoseTargetKeyResolvesInTheClassificationStore(): void
    {
        $object = new \Portadesign\DataQualityBundle\Tests\Fixture\FakeObjectWithAttributes();

        self::assertTrue($this->makeChecker(self::KEY_ID)->supports(new \Portadesign\DataQualityBundle\Tests\Fixture\FakeQualityRule(targetKey: 'AS136'), $object));
        self::assertFalse($this->makeChecker(null)->supports(new \Portadesign\DataQualityBundle\Tests\Fixture\FakeQualityRule(targetKey: 'UNKNOWN_CODE'), $object));
        self::assertFalse($this->makeChecker(self::KEY_ID)->supports(new \Portadesign\DataQualityBundle\Tests\Fixture\FakeQualityRule(targetKey: null), $object));
    }

    public function testPresentValueInActiveGroupSatisfiesTheRule(): void
    {
        $checker = $this->makeChecker(self::KEY_ID);
        $object = $this->makeObjectWithValue('some value');

        self::assertTrue($checker->check($object, new \Portadesign\DataQualityBundle\Tests\Fixture\FakeQualityRule(targetType: 'classificationStoreKey', targetKey: 'AS136')));
    }

    public function testAbsentNullValueDoesNotSatisfyTheRule(): void
    {
        $checker = $this->makeChecker(self::KEY_ID);
        $object = $this->makeObjectWithValue(null);

        self::assertFalse($checker->check($object, new \Portadesign\DataQualityBundle\Tests\Fixture\FakeQualityRule(targetType: 'classificationStoreKey', targetKey: 'AS136')));
    }

    public function testZeroValueSatisfiesTheRule(): void
    {
        $checker = $this->makeChecker(self::KEY_ID);
        $object = $this->makeObjectWithValue(0);

        self::assertTrue($checker->check($object, new \Portadesign\DataQualityBundle\Tests\Fixture\FakeQualityRule(targetType: 'classificationStoreKey', targetKey: 'AS136')));
    }

    public function testFalseValueSatisfiesTheRule(): void
    {
        $checker = $this->makeChecker(self::KEY_ID);
        $object = $this->makeObjectWithValue(false);

        self::assertTrue($checker->check($object, new \Portadesign\DataQualityBundle\Tests\Fixture\FakeQualityRule(targetType: 'classificationStoreKey', targetKey: 'AS136')));
    }

    public function testNoActiveGroupsDoesNotSatisfyTheRule(): void
    {
        $checker = $this->makeChecker(self::KEY_ID);

        $store = $this->createStub(\Pimcore\Model\DataObject\Classificationstore::class);
        $store->method('getActiveGroups')->willReturn([]);

        $object = new \Portadesign\DataQualityBundle\Tests\Fixture\FakeObjectWithAttributes();
        $object->setAttributes($store);

        self::assertFalse($checker->check($object, new \Portadesign\DataQualityBundle\Tests\Fixture\FakeQualityRule(targetType: 'classificationStoreKey', targetKey: 'AS136')));
    }

    public function testValuePresentInEveryConfiguredLanguageSatisfiesTheRule(): void
    {
        $checker = $this->makeChecker(self::KEY_ID);

        $store = $this->createStub(\Pimcore\Model\DataObject\Classificationstore::class);
        $store->method('getActiveGroups')->willReturn([self::GROUP_ID => true]);
        $store->method('getLocalizedKeyValue')->willReturnCallback(
            static fn (int $groupId, int $keyId, ?string $language = 'default'): ?string => match ($language) {
                'en' => 'English value',
                'cs' => 'Czech value',
                default => null,
            },
        );

        $object = new \Portadesign\DataQualityBundle\Tests\Fixture\FakeObjectWithAttributes();
        $object->setAttributes($store);

        self::assertTrue($checker->check($object, new \Portadesign\DataQualityBundle\Tests\Fixture\FakeQualityRule(targetType: 'classificationStoreKey', targetKey: 'AS136')));
    }

    public function testValueMissingInOneConfiguredLanguageDoesNotSatisfyTheRule(): void
    {
        $checker = $this->makeChecker(self::KEY_ID);

        $store = $this->createStub(\Pimcore\Model\DataObject\Classificationstore::class);
        $store->method('getActiveGroups')->willReturn([self::GROUP_ID => true]);
        // 'cs' deliberately has no value (and no "default" fallback either, simulated by the
        // stub returning null): this is the bug being fixed - only checking one language/
        // "default" used to let this incomplete key silently pass.
        $store->method('getLocalizedKeyValue')->willReturnCallback(
            static fn (int $groupId, int $keyId, ?string $language = 'default'): ?string => match ($language) {
                'en' => 'English value',
                default => null,
            },
        );

        $object = new \Portadesign\DataQualityBundle\Tests\Fixture\FakeObjectWithAttributes();
        $object->setAttributes($store);

        self::assertFalse($checker->check($object, new \Portadesign\DataQualityBundle\Tests\Fixture\FakeQualityRule(targetType: 'classificationStoreKey', targetKey: 'AS136')));
    }

    public function testDefaultOnlyValueSatisfiesTheRuleForEveryConfiguredLanguage(): void
    {
        // Simulates this project's actual current data shape: every value lives under Pimcore's
        // "default" pseudo-language bucket, never under a real per-language key.
        // Classificationstore::getLocalizedKeyValue() unconditionally falls back to "default"
        // when a language-specific value is absent, so this must stay a no-op - the same value
        // is returned regardless of which language is asked for.
        $checker = $this->makeChecker(self::KEY_ID);
        $object = $this->makeObjectWithValue('some value');

        self::assertTrue($checker->check($object, new \Portadesign\DataQualityBundle\Tests\Fixture\FakeQualityRule(targetType: 'classificationStoreKey', targetKey: 'AS136')));
    }

    public function testUnknownKeyCodeThrowsRuleConfigurationException(): void
    {
        $checker = $this->makeChecker(null);
        $object = new \Portadesign\DataQualityBundle\Tests\Fixture\FakeObjectWithAttributes();

        $this->expectException(\Portadesign\DataQualityBundle\Exception\RuleConfigurationException::class);

        $checker->check($object, new \Portadesign\DataQualityBundle\Tests\Fixture\FakeQualityRule(targetType: 'classificationStoreKey', targetKey: 'UNKNOWN_CODE'));
    }

    public function testObjectOfWrongClassWithoutAttributesFieldThrowsRuleConfigurationException(): void
    {
        $checker = $this->makeChecker(self::KEY_ID);
        $object = new \Portadesign\DataQualityBundle\Tests\Fixture\FakeObjectWithoutAttributes();

        $this->expectException(\Portadesign\DataQualityBundle\Exception\RuleConfigurationException::class);

        $checker->check($object, new \Portadesign\DataQualityBundle\Tests\Fixture\FakeQualityRule(targetType: 'classificationStoreKey', targetKey: 'AS136'));
    }

    public function testExplainNamesTheLanguageMissingTheValue(): void
    {
        $store = $this->createStub(\Pimcore\Model\DataObject\Classificationstore::class);
        $store->method('getActiveGroups')->willReturn([self::GROUP_ID => true]);
        $store->method('getLocalizedKeyValue')->willReturnCallback(
            static fn (int $groupId, int $keyId, ?string $language = 'default'): ?string => $language === 'en' ? 'English value' : null,
        );
        $object = new \Portadesign\DataQualityBundle\Tests\Fixture\FakeObjectWithAttributes();
        $object->setAttributes($store);

        self::assertSame('missing (cs)', $this->makeChecker(self::KEY_ID)->explain($object, new \Portadesign\DataQualityBundle\Tests\Fixture\FakeMaxLengthRule('AS136', 100)));
    }

    public function testLimitIsCheckedPerLanguageAndExplainNamesTheOffendingOne(): void
    {
        $store = $this->createStub(\Pimcore\Model\DataObject\Classificationstore::class);
        $store->method('getActiveGroups')->willReturn([self::GROUP_ID => true]);
        $store->method('getLocalizedKeyValue')->willReturnCallback(
            static fn (int $groupId, int $keyId, ?string $language = 'default'): string => $language === 'en' ? 'Short' : '<p>Příliš dlouhý text</p>',
        );
        $object = new \Portadesign\DataQualityBundle\Tests\Fixture\FakeObjectWithAttributes();
        $object->setAttributes($store);
        $checker = $this->makeChecker(self::KEY_ID);

        self::assertFalse($checker->check($object, new \Portadesign\DataQualityBundle\Tests\Fixture\FakeMaxLengthRule('AS136', 10)));
        self::assertSame('18 / 10 characters (cs)', $checker->explain($object, new \Portadesign\DataQualityBundle\Tests\Fixture\FakeMaxLengthRule('AS136', 10)));
        self::assertTrue($checker->check($object, new \Portadesign\DataQualityBundle\Tests\Fixture\FakeMaxLengthRule('AS136', 18)));
    }

    private function makeChecker(?int $resolvedKeyId): \Portadesign\DataQualityBundle\RuleChecker\ClassificationStoreKeyPresenceChecker
    {
        $resolver = $this->createStub(\Portadesign\DataQualityBundle\Contract\ClassificationStoreKeyResolverInterface::class);
        $resolver->method('resolveKeyId')->willReturn($resolvedKeyId);

        return new \Portadesign\DataQualityBundle\RuleChecker\ClassificationStoreKeyPresenceChecker(self::STORE_ID, $resolver, new \Portadesign\DataQualityBundle\Tests\Fixture\FakeValidLanguageProvider(['en', 'cs']));
    }

    private function makeObjectWithValue(mixed $value): \Portadesign\DataQualityBundle\Tests\Fixture\FakeObjectWithAttributes
    {
        $store = $this->createStub(\Pimcore\Model\DataObject\Classificationstore::class);
        $store->method('getActiveGroups')->willReturn([self::GROUP_ID => true]);
        $store->method('getLocalizedKeyValue')->willReturn($value);

        $object = new \Portadesign\DataQualityBundle\Tests\Fixture\FakeObjectWithAttributes();
        $object->setAttributes($store);

        return $object;
    }
}
