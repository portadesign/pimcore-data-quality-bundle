<?php

declare(strict_types=1);

namespace Portadesign\DataQualityBundle\Tests\Support;

final class RuleConstraintsTest extends \PHPUnit\Framework\TestCase
{
    public function testTextLengthCountsPlainTextWithoutHtmlAndCollapsedWhitespace(): void
    {
        self::assertSame(13, \Portadesign\DataQualityBundle\Support\RuleConstraints::textLength("<p>Sprchov&yacute;</p>\n\n<p>  kout</p>"));
    }

    public function testTextLengthTreatsBlockAndLineBreakTagsAsWhitespaceButNotInlineTags(): void
    {
        self::assertSame(7, \Portadesign\DataQualityBundle\Support\RuleConstraints::textLength('<p>foo</p><p>bar</p>'));
        self::assertSame(7, \Portadesign\DataQualityBundle\Support\RuleConstraints::textLength('foo<br>bar'));
        self::assertSame(7, \Portadesign\DataQualityBundle\Support\RuleConstraints::textLength('<ul><li>foo</li><li>bar</li></ul>'));
        self::assertSame(6, \Portadesign\DataQualityBundle\Support\RuleConstraints::textLength('foo<strong>bar</strong>'));
    }

    public function testTextLengthKeepsBareLessThanSignsAndEntitySpaces(): void
    {
        self::assertSame(11, \Portadesign\DataQualityBundle\Support\RuleConstraints::textLength('ph<7 a více'));
        self::assertSame(5, \Portadesign\DataQualityBundle\Support\RuleConstraints::textLength('5 <10'));
        self::assertSame(14, \Portadesign\DataQualityBundle\Support\RuleConstraints::textLength('teplota <40 °C'));
        self::assertSame(0, \Portadesign\DataQualityBundle\Support\RuleConstraints::textLength('<p>&nbsp;</p>'));
        self::assertSame(3, \Portadesign\DataQualityBundle\Support\RuleConstraints::textLength('a&nbsp;&nbsp;b'));
        self::assertSame(3, \Portadesign\DataQualityBundle\Support\RuleConstraints::textLength('&lt;b&gt;'));
    }

    public function testMaxLengthIsNullForRulesWithoutTheConstraint(): void
    {
        self::assertNull(\Portadesign\DataQualityBundle\Support\RuleConstraints::maxLength(new \Portadesign\DataQualityBundle\Tests\Fixture\FakeQualityRule()));
        self::assertNull(\Portadesign\DataQualityBundle\Support\RuleConstraints::maxLength($this->ruleWithMaxLength(0)));
        self::assertSame(1000, \Portadesign\DataQualityBundle\Support\RuleConstraints::maxLength($this->ruleWithMaxLength(1000)));
    }

    public function testScopedRuleExposesTheWrappedRulesMaxLength(): void
    {
        self::assertSame(5, (new \Portadesign\DataQualityBundle\Resolver\ScopedQualityRule($this->ruleWithMaxLength(5), []))->getMaxLength());
    }

    public function testFieldPresenceCheckerFailsAndExplainsTextOverTheLimit(): void
    {
        $checker = new \Portadesign\DataQualityBundle\RuleChecker\FieldPresenceChecker(new \Portadesign\DataQualityBundle\Tests\Fixture\FakeValidLanguageProvider(['en']));
        $object = new \Portadesign\DataQualityBundle\Tests\Fixture\FakeCoreFieldObject();
        $object->setEan('1234567890123');
        $rule = $this->ruleWithMaxLength(5);

        self::assertFalse($checker->check($object, $rule));
        self::assertSame('13 / 5 characters', $checker->explain($object, $rule));

        $object->setEan('12345');
        self::assertTrue($checker->check($object, $rule));
    }

    public function testClassificationStoreCheckerFailsAndExplainsTextOverTheLimit(): void
    {
        $resolver = $this->createStub(\Portadesign\DataQualityBundle\Contract\ClassificationStoreKeyResolverInterface::class);
        $resolver->method('resolveKeyId')->willReturn(42);
        $checker = new \Portadesign\DataQualityBundle\RuleChecker\ClassificationStoreKeyPresenceChecker(1, $resolver, new \Portadesign\DataQualityBundle\Tests\Fixture\FakeValidLanguageProvider(['en']));

        $store = $this->createStub(\Pimcore\Model\DataObject\Classificationstore::class);
        $store->method('getActiveGroups')->willReturn([7 => true]);
        $store->method('getLocalizedKeyValue')->willReturn('<p>1234567890123</p>');
        $object = new \Portadesign\DataQualityBundle\Tests\Fixture\FakeObjectWithAttributes();
        $object->setAttributes($store);
        $rule = $this->ruleWithMaxLength(5);

        self::assertFalse($checker->check($object, $rule));
        self::assertSame('13 / 5 characters (en)', $checker->explain($object, $rule));
        self::assertTrue($checker->check($object, $this->ruleWithMaxLength(13)));
        self::assertTrue($checker->check($object, $this->ruleWithMaxLength(null)));
    }

    private function ruleWithMaxLength(?int $maxLength): \Portadesign\DataQualityBundle\Contract\QualityConfigurationInterface
    {
        return new class($maxLength) implements \Portadesign\DataQualityBundle\Contract\QualityConfigurationInterface {
            public function __construct(private readonly ?int $maxLength)
            {
            }

            public function getMaxLength(): ?int
            {
                return $this->maxLength;
            }

            public function getId(): ?string
            {
                return 'limited';
            }

            public function getDescription(): ?string
            {
                return 'Limited rule';
            }

            /**
             * @return list<\Pimcore\Model\Element\AbstractElement>
             */
            public function getDependentObjects(): array
            {
                return [];
            }

            public function getTargetKey(): ?string
            {
                return 'ean';
            }

            public function getRequirementLevel(): ?string
            {
                return 'mandatory';
            }

            public function getWeight(): ?float
            {
                return 1.0;
            }

            public function getActive(): ?bool
            {
                return true;
            }
        };
    }
}
