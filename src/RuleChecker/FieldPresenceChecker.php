<?php

declare(strict_types=1);

namespace Portadesign\DataQualityBundle\RuleChecker;

// Higher priority than ClassificationStoreKeyPresenceChecker: core-field names and Classification
// Store key codes aren't expected to collide, but this is the deterministic tiebreak if they ever do.
#[\Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag('quality.rule_checker', ['priority' => 20])]
final class FieldPresenceChecker implements \Portadesign\DataQualityBundle\Contract\ExplainingRuleCheckerInterface
{
    use \Portadesign\DataQualityBundle\RuleChecker\PresenceCheckTrait;

    public function __construct(
        private readonly \Portadesign\DataQualityBundle\Contract\ValidLanguageProviderInterface $languageProvider,
        private readonly \Portadesign\DataQualityBundle\Service\RuleProblemTranslator $problems = new \Portadesign\DataQualityBundle\Service\RuleProblemTranslator(),
    ) {
    }

    public function supports(\Portadesign\DataQualityBundle\Contract\QualityConfigurationInterface $rule, \Pimcore\Model\DataObject\Concrete $object): bool
    {
        $targetKey = $rule->getTargetKey();

        return $targetKey !== null && $targetKey !== '' && \method_exists($object, 'get' . \ucfirst($targetKey));
    }

    public function check(\Pimcore\Model\DataObject\Concrete $object, \Portadesign\DataQualityBundle\Contract\QualityConfigurationInterface $rule): bool
    {
        $targetKey = $rule->getTargetKey();

        if ($targetKey === null || $targetKey === '') {
            throw new \Portadesign\DataQualityBundle\Exception\RuleConfigurationException(\sprintf(
                'Rule "%s" is of targetType "coreField" but has no targetKey configured.',
                (string) $rule->getDescription(),
            ));
        }

        $getter = 'get' . \ucfirst($targetKey);

        if (! \method_exists($object, $getter)) {
            throw new \Portadesign\DataQualityBundle\Exception\RuleConfigurationException(\sprintf(
                'Rule "%s" references core field "%s" (via %s::%s()), which does not exist on %s.',
                (string) $rule->getDescription(),
                $targetKey,
                $object::class,
                $getter,
                $object::class,
            ));
        }

        return $this->findProblem($object, $rule, $getter) === null;
    }

    public function explain(\Pimcore\Model\DataObject\Concrete $object, \Portadesign\DataQualityBundle\Contract\QualityConfigurationInterface $rule): ?string
    {
        return $this->findProblem($object, $rule, 'get' . \ucfirst((string) $rule->getTargetKey()));
    }

    /**
     * Null when the value is present (and within the rule's maximum length), else what's wrong.
     *
     * Localized field (e.g. Product.name/description live in localizedfields): a bare getter()
     * only reflects the current request/session locale, so a product's completeness would
     * silently depend on which admin locale happened to be active. Require it in every
     * configured language instead.
     */
    private function findProblem(\Pimcore\Model\DataObject\Concrete $object, \Portadesign\DataQualityBundle\Contract\QualityConfigurationInterface $rule, string $getter): ?string
    {
        $values = $this->isLocalizedField($object, $getter)
            ? \array_map(static fn (string $language): mixed => $object->{$getter}($language), \array_combine($this->languageProvider->getValidLanguages(), $this->languageProvider->getValidLanguages()))
            : ['' => $object->{$getter}()];
        $maxLength = \Portadesign\DataQualityBundle\Support\RuleConstraints::maxLength($rule);

        foreach ($values as $language => $value) {
            $languageCode = $language !== '' ? (string) $language : null;

            if (! $this->isPresent($value)) {
                return $this->problems->missing($languageCode);
            }

            if ($maxLength !== null && \is_string($value) && ($length = \Portadesign\DataQualityBundle\Support\RuleConstraints::textLength($value)) > $maxLength) {
                return $this->problems->tooLong($length, $maxLength, $languageCode);
            }
        }

        return null;
    }

    /**
     * True when $getter's return value depends on which locale is passed/active — Pimcore's
     * codegen gives every localizedfields-backed getter an optional `?string $language = null`
     * parameter, while plain core-field getters take none. Detected via reflection on the getter
     * itself rather than via getClass()->getFieldDefinition('localizedfields') (stock's approach)
     * because that needs a booted Pimcore kernel/DB — this bundle's test suite deliberately avoids
     * that (see Tests\Fixture\FakeProduct's docblock), and reflection gives the same answer for a
     * real generated Data Object class without the dependency.
     */
    private function isLocalizedField(\Pimcore\Model\DataObject\Concrete $object, string $getter): bool
    {
        return (new \ReflectionMethod($object, $getter))->getNumberOfParameters() > 0;
    }
}
