<?php

declare(strict_types=1);

namespace Portadesign\DataQualityBundle\Tests\RuleChecker;

final class FieldPresenceCheckerTest extends \PHPUnit\Framework\TestCase
{
    private \Portadesign\DataQualityBundle\RuleChecker\FieldPresenceChecker $checker;

    protected function setUp(): void
    {
        $this->checker = new \Portadesign\DataQualityBundle\RuleChecker\FieldPresenceChecker(new \Portadesign\DataQualityBundle\Tests\Fixture\FakeValidLanguageProvider(['en', 'cs']));
    }

    public function testSupportsRulesWhoseTargetKeyIsARealGetterOnTheObject(): void
    {
        $object = new \Portadesign\DataQualityBundle\Tests\Fixture\FakeCoreFieldObject();

        self::assertTrue($this->checker->supports(new \Portadesign\DataQualityBundle\Tests\Fixture\FakeQualityRule(targetKey: 'ean'), $object));
        self::assertFalse($this->checker->supports(new \Portadesign\DataQualityBundle\Tests\Fixture\FakeQualityRule(targetKey: 'thisFieldDoesNotExist'), $object));
        self::assertFalse($this->checker->supports(new \Portadesign\DataQualityBundle\Tests\Fixture\FakeQualityRule(targetKey: null), $object));
    }

    public function testPresentStringValueSatisfiesTheRule(): void
    {
        $object = new \Portadesign\DataQualityBundle\Tests\Fixture\FakeCoreFieldObject();
        $object->setEan('1234567890123');

        self::assertTrue($this->checker->check($object, new \Portadesign\DataQualityBundle\Tests\Fixture\FakeQualityRule(targetKey: 'ean')));
    }

    public function testAbsentNullValueDoesNotSatisfyTheRule(): void
    {
        $object = new \Portadesign\DataQualityBundle\Tests\Fixture\FakeCoreFieldObject();
        $object->setEan(null);

        self::assertFalse($this->checker->check($object, new \Portadesign\DataQualityBundle\Tests\Fixture\FakeQualityRule(targetKey: 'ean')));
    }

    public function testAbsentEmptyStringDoesNotSatisfyTheRule(): void
    {
        $object = new \Portadesign\DataQualityBundle\Tests\Fixture\FakeCoreFieldObject();
        $object->setEan('');

        self::assertFalse($this->checker->check($object, new \Portadesign\DataQualityBundle\Tests\Fixture\FakeQualityRule(targetKey: 'ean')));
    }

    public function testAbsentEmptyArrayDoesNotSatisfyTheRule(): void
    {
        $object = new \Portadesign\DataQualityBundle\Tests\Fixture\FakeCoreFieldObject();
        $object->setTags([]);

        self::assertFalse($this->checker->check($object, new \Portadesign\DataQualityBundle\Tests\Fixture\FakeQualityRule(targetKey: 'tags')));
    }

    public function testEmptyImageGalleryDoesNotSatisfyTheRule(): void
    {
        $object = new \Portadesign\DataQualityBundle\Tests\Fixture\FakeCoreFieldObject();
        $object->setGallery(new \Pimcore\Model\DataObject\Data\ImageGallery([]));

        self::assertFalse($this->checker->check($object, new \Portadesign\DataQualityBundle\Tests\Fixture\FakeQualityRule(targetKey: 'gallery')));
    }

    public function testImageGalleryWithOnlyImagelessItemsDoesNotSatisfyTheRule(): void
    {
        $object = new \Portadesign\DataQualityBundle\Tests\Fixture\FakeCoreFieldObject();
        $object->setGallery(new \Pimcore\Model\DataObject\Data\ImageGallery([new \Pimcore\Model\DataObject\Data\Hotspotimage()]));

        self::assertFalse($this->checker->check($object, new \Portadesign\DataQualityBundle\Tests\Fixture\FakeQualityRule(targetKey: 'gallery')));
    }

    public function testImageGalleryWithAnImageSatisfiesTheRule(): void
    {
        $object = new \Portadesign\DataQualityBundle\Tests\Fixture\FakeCoreFieldObject();
        $object->setGallery(new \Pimcore\Model\DataObject\Data\ImageGallery([new \Pimcore\Model\DataObject\Data\Hotspotimage(), new \Pimcore\Model\DataObject\Data\Hotspotimage(new \Pimcore\Model\Asset\Image())]));

        self::assertTrue($this->checker->check($object, new \Portadesign\DataQualityBundle\Tests\Fixture\FakeQualityRule(targetKey: 'gallery')));
    }

    public function testHotspotImageWithoutAnImageDoesNotSatisfyTheRule(): void
    {
        $object = new \Portadesign\DataQualityBundle\Tests\Fixture\FakeCoreFieldObject();
        $object->setGallery(new \Pimcore\Model\DataObject\Data\Hotspotimage());

        self::assertFalse($this->checker->check($object, new \Portadesign\DataQualityBundle\Tests\Fixture\FakeQualityRule(targetKey: 'gallery')));
    }

    public function testZeroValueSatisfiesTheRule(): void
    {
        $object = new \Portadesign\DataQualityBundle\Tests\Fixture\FakeCoreFieldObject();
        $object->setStock(0);

        self::assertTrue($this->checker->check($object, new \Portadesign\DataQualityBundle\Tests\Fixture\FakeQualityRule(targetKey: 'stock')));
    }

    public function testFalseValueSatisfiesTheRule(): void
    {
        $object = new \Portadesign\DataQualityBundle\Tests\Fixture\FakeCoreFieldObject();
        $object->setActive(false);

        self::assertTrue($this->checker->check($object, new \Portadesign\DataQualityBundle\Tests\Fixture\FakeQualityRule(targetKey: 'active')));
    }

    public function testUnknownFieldThrowsRuleConfigurationException(): void
    {
        $object = new \Portadesign\DataQualityBundle\Tests\Fixture\FakeCoreFieldObject();

        $this->expectException(\Portadesign\DataQualityBundle\Exception\RuleConfigurationException::class);

        $this->checker->check($object, new \Portadesign\DataQualityBundle\Tests\Fixture\FakeQualityRule(targetKey: 'thisFieldDoesNotExist'));
    }

    public function testMissingTargetKeyThrowsRuleConfigurationException(): void
    {
        $object = new \Portadesign\DataQualityBundle\Tests\Fixture\FakeCoreFieldObject();

        $this->expectException(\Portadesign\DataQualityBundle\Exception\RuleConfigurationException::class);

        $this->checker->check($object, new \Portadesign\DataQualityBundle\Tests\Fixture\FakeQualityRule(targetKey: null));
    }

    public function testLocalizedFieldPresentInEveryConfiguredLanguageSatisfiesTheRule(): void
    {
        $object = new \Portadesign\DataQualityBundle\Tests\Fixture\FakeCoreFieldObject();
        $object->setTitle(['en' => 'Hello', 'cs' => 'Ahoj']);

        self::assertTrue($this->checker->check($object, new \Portadesign\DataQualityBundle\Tests\Fixture\FakeQualityRule(targetKey: 'title')));
    }

    public function testLocalizedFieldMissingInOneConfiguredLanguageDoesNotSatisfyTheRule(): void
    {
        $object = new \Portadesign\DataQualityBundle\Tests\Fixture\FakeCoreFieldObject();
        // 'cs' deliberately left unset - this is exactly the bug being fixed: a plain getter()
        // (no $language arg) would only ever see the current request/session locale, so
        // whether this rule passes used to depend on which locale happened to be active.
        $object->setTitle(['en' => 'Hello']);

        self::assertFalse($this->checker->check($object, new \Portadesign\DataQualityBundle\Tests\Fixture\FakeQualityRule(targetKey: 'title')));
    }

    public function testLocalizedFieldEmptyInEveryConfiguredLanguageDoesNotSatisfyTheRule(): void
    {
        $object = new \Portadesign\DataQualityBundle\Tests\Fixture\FakeCoreFieldObject();

        self::assertFalse($this->checker->check($object, new \Portadesign\DataQualityBundle\Tests\Fixture\FakeQualityRule(targetKey: 'title')));
    }

    public function testNonLocalizedFieldIsUnaffectedByConfiguredLanguages(): void
    {
        $checker = new \Portadesign\DataQualityBundle\RuleChecker\FieldPresenceChecker(new \Portadesign\DataQualityBundle\Tests\Fixture\FakeValidLanguageProvider(['en', 'cs', 'de']));
        $object = new \Portadesign\DataQualityBundle\Tests\Fixture\FakeCoreFieldObject();
        $object->setEan('1234567890123');

        // A plain (non-localized) getter must be called exactly once, with no arguments -
        // iterating $languages for it would be both wrong (it doesn't vary by language) and
        // wasteful.
        self::assertTrue($checker->check($object, new \Portadesign\DataQualityBundle\Tests\Fixture\FakeQualityRule(targetKey: 'ean')));
    }

    public function testLocalizedFieldOverTheLimitInOneLanguageFailsAndNamesThatLanguage(): void
    {
        $object = new \Portadesign\DataQualityBundle\Tests\Fixture\FakeCoreFieldObject();
        $object->setTitle(['en' => 'Short', 'cs' => '<p>Tohle je příliš dlouhý text</p>']);
        $rule = new \Portadesign\DataQualityBundle\Tests\Fixture\FakeMaxLengthRule('title', 10);

        self::assertFalse($this->checker->check($object, $rule));
        self::assertSame('27 / 10 characters (cs)', $this->checker->explain($object, $rule));
    }

    public function testLocalizedFieldWithinTheLimitInEveryLanguageSatisfiesTheRule(): void
    {
        $object = new \Portadesign\DataQualityBundle\Tests\Fixture\FakeCoreFieldObject();
        $object->setTitle(['en' => '1234567890', 'cs' => '<b>12345</b>']);
        $rule = new \Portadesign\DataQualityBundle\Tests\Fixture\FakeMaxLengthRule('title', 10);

        self::assertTrue($this->checker->check($object, $rule));
        self::assertNull($this->checker->explain($object, $rule));
    }

    public function testExplainNamesTheLanguageMissingTheValue(): void
    {
        $object = new \Portadesign\DataQualityBundle\Tests\Fixture\FakeCoreFieldObject();
        $object->setTitle(['cs' => 'Ahoj']);

        self::assertSame('missing (en)', $this->checker->explain($object, new \Portadesign\DataQualityBundle\Tests\Fixture\FakeQualityRule(targetKey: 'title')));
    }

    public function testLimitIsNotAppliedToNonTextValues(): void
    {
        $object = new \Portadesign\DataQualityBundle\Tests\Fixture\FakeCoreFieldObject();
        $object->setStock(123456789);

        self::assertTrue($this->checker->check($object, new \Portadesign\DataQualityBundle\Tests\Fixture\FakeMaxLengthRule('stock', 3)));
    }
}
