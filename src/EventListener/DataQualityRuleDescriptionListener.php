<?php

declare(strict_types=1);

namespace Portadesign\DataQualityBundle\EventListener;

/**
 * Generates DataQualityRule.description (readonly in the Studio editor) from targetKey +
 * requirementLevel + weight + active. Runs on PRE_ADD/PRE_UPDATE, not POST_*, so the value lands
 * in the actual persisted row without a second ->save() call.
 */
final class DataQualityRuleDescriptionListener implements \Symfony\Component\EventDispatcher\EventSubscriberInterface
{
    public function __construct(
        private readonly \Portadesign\DataQualityBundle\Contract\ClassificationStoreKeyResolverInterface $keyResolver,
        private readonly \Symfony\Contracts\Translation\TranslatorInterface $translator,
        private readonly \Pimcore\Security\User\TokenStorageUserResolver $userResolver,
        private readonly int $classificationStoreId,
        /** @var iterable<\Portadesign\DataQualityBundle\Contract\TargetKeyOptionsContributorInterface> */
        #[\Symfony\Component\DependencyInjection\Attribute\AutowireIterator('quality.target_key_options')]
        private readonly iterable $targetKeyContributors = [],
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            \Pimcore\Event\DataObjectEvents::PRE_ADD => 'onPreSave',
            \Pimcore\Event\DataObjectEvents::PRE_UPDATE => 'onPreSave',
        ];
    }

    public function onPreSave(\Pimcore\Event\Model\DataObjectEvent $event): void
    {
        $subject = $event->getObject();

        if (! $subject instanceof \Pimcore\Model\DataObject\DataQualityConfiguration) {
            return;
        }

        $rules = $subject->getRules();

        if ($rules === null) {
            return;
        }

        // Fetched once per save, not once per rule - listActiveKeys() is a real DB query.
        $csKeyTitlesByCode = [];
        foreach ($this->keyResolver->listActiveKeys($this->classificationStoreId) as $key) {
            $csKeyTitlesByCode[$key['code']] = $key['title'] ?? '';
        }

        $targetClass = $subject->getTargetClass();
        $locale = $this->userResolver->getUser()?->getLanguage();
        $scopeObjects = \Portadesign\DataQualityBundle\Resolver\QualityProfileResolver::scopeObjectsOf($subject);

        foreach ($rules->getItems() as $rule) {
            /** @phpstan-ignore instanceof.alwaysTrue, function.alreadyNarrowedType */
            if (! $rule instanceof \Portadesign\DataQualityBundle\Contract\QualityConfigurationInterface || ! \method_exists($rule, 'setDescription')) {
                continue;
            }

            $effectiveRule = $scopeObjects === [] ? $rule : new \Portadesign\DataQualityBundle\Resolver\ScopedQualityRule($rule, $scopeObjects);
            $rule->setDescription($this->buildDescription($effectiveRule, $targetClass, $csKeyTitlesByCode, $locale));
        }
    }

    /**
     * @param array<string, string> $csKeyTitlesByCode
     */
    private function buildDescription(\Portadesign\DataQualityBundle\Contract\QualityConfigurationInterface $rule, ?string $targetClass, array $csKeyTitlesByCode, ?string $locale): string
    {
        $scope = $this->resolveScopeLabel($rule->getDependentObjects(), $locale);
        $keyLabel = $this->resolveKeyLabel($rule->getTargetKey(), $targetClass, $csKeyTitlesByCode, $locale);
        $requirementLevel = $rule->getRequirementLevel();
        $level = $requirementLevel !== null && $requirementLevel !== ''
            ? $this->trans('portadesign_data_quality.level.' . $requirementLevel, $locale)
            : '?';
        $weight = $rule->getWeight();
        $weightSuffix = $weight !== null
            ? ' / ' . $this->trans('portadesign_data_quality.description.weight', $locale, ['%weight%' => (int) $weight])
            : '';
        $maxLength = \Portadesign\DataQualityBundle\Support\RuleConstraints::maxLength($rule);
        $maxLengthSuffix = $maxLength !== null
            ? ' / ' . $this->trans('portadesign_data_quality.description.max_length', $locale, ['%length%' => $maxLength])
            : '';
        $inactiveSuffix = $rule->getActive() === false
            ? ' ' . $this->trans('portadesign_data_quality.description.inactive', $locale)
            : '';

        return \sprintf('%s / %s / %s%s%s%s', $scope, $keyLabel, $level, $weightSuffix, $maxLengthSuffix, $inactiveSuffix);
    }

    /**
     * @param list<\Pimcore\Model\Element\AbstractElement> $dependentObjects
     */
    private function resolveScopeLabel(array $dependentObjects, ?string $locale): string
    {
        $labels = [];

        foreach ($dependentObjects as $dependentObject) {
            if (! $dependentObject instanceof \Pimcore\Model\DataObject\Concrete) {
                continue;
            }

            $labels[] = $this->resolveDependentObjectLabel($dependentObject);
        }

        return $labels === [] ? $this->trans('portadesign_data_quality.description.global', $locale) : \implode(' + ', $labels);
    }

    private function resolveDependentObjectLabel(\Pimcore\Model\DataObject\Concrete $dependentObject): string
    {
        $name = \method_exists($dependentObject, 'getName') ? $dependentObject->getName() : null;

        return \sprintf(
            '%s: %s',
            $dependentObject->getClassName(),
            \is_string($name) && $name !== '' ? $name : $dependentObject->getKey(),
        );
    }

    /**
     * @param array<string, string> $csKeyTitlesByCode
     */
    private function resolveKeyLabel(?string $targetKey, ?string $targetClassName, array $csKeyTitlesByCode, ?string $locale): string
    {
        if ($targetKey === null || $targetKey === '') {
            return $this->trans('portadesign_data_quality.description.no_target_key', $locale);
        }

        if ($targetClassName !== null && $targetClassName !== '') {
            $class = \Pimcore\Model\DataObject\ClassDefinition::getByName($targetClassName);
            $fieldDefinition = $class?->getFieldDefinition($targetKey);

            if ($fieldDefinition !== null) {
                return $fieldDefinition->getTitle() ?: $targetKey;
            }
        }

        if (isset($csKeyTitlesByCode[$targetKey])) {
            $title = $csKeyTitlesByCode[$targetKey];

            return $title !== '' && $title !== $targetKey ? \sprintf('%s (%s)', $title, $targetKey) : $targetKey;
        }

        foreach ($this->targetKeyContributors as $contributor) {
            foreach ($contributor->getTargetKeyOptions((string) $targetClassName, $locale) as $option) {
                if ($option['value'] === $targetKey) {
                    return $option['key'];
                }
            }
        }

        // Localized fields (Product.name/description) are nested under "localizedfields", not
        // found by the lookup above - same gap TargetKeyOptionsProvider's dropdown has.
        return \ucfirst($targetKey);
    }

    /**
     * @param array<string, string|int> $parameters
     */
    private function trans(string $key, ?string $locale, array $parameters = []): string
    {
        return $this->translator->trans($key, $parameters, 'studio', $locale);
    }
}
