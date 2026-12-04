<?php

declare(strict_types=1);

namespace Portadesign\DataQualityBundle\RuleChecker;

#[\Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag('quality.rule_checker', ['priority' => 10])]
final class ClassificationStoreKeyPresenceChecker implements \Portadesign\DataQualityBundle\Contract\ExplainingRuleCheckerInterface
{
    use \Portadesign\DataQualityBundle\RuleChecker\PresenceCheckTrait;

    public function __construct(
        private readonly int $classificationStoreId,
        private readonly \Portadesign\DataQualityBundle\Contract\ClassificationStoreKeyResolverInterface $keyResolver,
        private readonly \Portadesign\DataQualityBundle\Contract\ValidLanguageProviderInterface $languageProvider,
        private readonly \Portadesign\DataQualityBundle\Service\RuleProblemTranslator $problems = new \Portadesign\DataQualityBundle\Service\RuleProblemTranslator(),
    ) {
    }

    public function supports(\Portadesign\DataQualityBundle\Contract\QualityConfigurationInterface $rule, \Pimcore\Model\DataObject\Concrete $object): bool
    {
        $targetKey = $rule->getTargetKey();

        if ($targetKey === null || $targetKey === '') {
            return false;
        }

        return $this->keyResolver->resolveKeyId($targetKey, $this->classificationStoreId) !== null;
    }

    public function check(\Pimcore\Model\DataObject\Concrete $object, \Portadesign\DataQualityBundle\Contract\QualityConfigurationInterface $rule): bool
    {
        return $this->findProblem($object, $rule) === null;
    }

    public function explain(\Pimcore\Model\DataObject\Concrete $object, \Portadesign\DataQualityBundle\Contract\QualityConfigurationInterface $rule): ?string
    {
        return $this->findProblem($object, $rule);
    }

    private function findProblem(\Pimcore\Model\DataObject\Concrete $object, \Portadesign\DataQualityBundle\Contract\QualityConfigurationInterface $rule): ?string
    {
        $targetKey = $rule->getTargetKey();

        if ($targetKey === null || $targetKey === '') {
            throw new \Portadesign\DataQualityBundle\Exception\RuleConfigurationException(\sprintf(
                'Rule "%s" is of targetType "classificationStoreKey" but has no targetKey configured.',
                (string) $rule->getDescription(),
            ));
        }

        $keyId = $this->keyResolver->resolveKeyId($targetKey, $this->classificationStoreId);

        if ($keyId === null) {
            throw new \Portadesign\DataQualityBundle\Exception\RuleConfigurationException(\sprintf(
                'Rule "%s" references Classification Store key "%s", which does not exist in store %d.',
                (string) $rule->getDescription(),
                $targetKey,
                $this->classificationStoreId,
            ));
        }

        if (! \method_exists($object, 'getAttributes')) {
            throw new \Portadesign\DataQualityBundle\Exception\RuleConfigurationException(\sprintf(
                'Rule "%s" is a classificationStoreKey rule but %s has no "attributes" Classification Store field.',
                (string) $rule->getDescription(),
                $object::class,
            ));
        }

        $store = $object->getAttributes();

        if (! $store instanceof \Pimcore\Model\DataObject\Classificationstore) {
            throw new \Portadesign\DataQualityBundle\Exception\RuleConfigurationException(\sprintf(
                'Rule "%s" is a classificationStoreKey rule but %s::getAttributes() did not return a Classificationstore.',
                (string) $rule->getDescription(),
                $object::class,
            ));
        }

        $maxLength = \Portadesign\DataQualityBundle\Support\RuleConstraints::maxLength($rule);

        // Classification Store values are always stored per-language internally (with a
        // "default" pseudo-language for keys nobody ever translates) — Classificationstore::
        // getLocalizedKeyValue() unconditionally falls back to the "default" bucket when a
        // given language has no value of its own (see Classificationstore::getLocalizedKeyValue()
        // lines handling $ignoreDefaultLanguage). That makes iterating every configured language
        // here a no-op for keys that only ever hold "default" data (this project's current
        // state), while correctly requiring presence in every language for keys that genuinely
        // do carry distinct per-language values.
        foreach ($this->languageProvider->getValidLanguages() as $language) {
            $value = $this->firstPresentValue($store, $keyId, $language);

            if ($value === null) {
                return $this->problems->missing($language);
            }

            if ($maxLength !== null && \is_string($value) && ($length = \Portadesign\DataQualityBundle\Support\RuleConstraints::textLength($value)) > $maxLength) {
                return $this->problems->tooLong($length, $maxLength, $language);
            }
        }

        return null;
    }

    /**
     * The key code alone doesn't encode which group it lives in within the object's active
     * groups — try every active group and take the first non-empty value for $language.
     */
    private function firstPresentValue(\Pimcore\Model\DataObject\Classificationstore $store, int $keyId, string $language): mixed
    {
        foreach (\array_keys($store->getActiveGroups()) as $groupId) {
            $value = $store->getLocalizedKeyValue((int) $groupId, $keyId, $language);

            if ($this->isPresent($value)) {
                return $value;
            }
        }

        return null;
    }
}
