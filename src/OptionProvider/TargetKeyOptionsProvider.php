<?php

declare(strict_types=1);

namespace Portadesign\DataQualityBundle\OptionProvider;

/**
 * Options for DataQualityRule.targetKey: the union of the owning DataQualityConfiguration's
 * targetClass's core fields and the Classification Store's active keys. There is no more stored
 * `targetType` to scope by — RuleChecker::supports() now infers coreField-vs-CS-key itself from
 * targetKey (membership test), so this provider always offers both groups. Each option's label
 * (not its value) is prefixed with its kind — "Field: " for core fields, "CS Key: " for
 * Classification Store keys — so the two groups stay visually distinguishable in one dropdown.
 */
final class TargetKeyOptionsProvider implements \Pimcore\Model\DataObject\ClassDefinition\DynamicOptionsProvider\SelectOptionsProviderInterface
{
    public function __construct(
        private readonly \Portadesign\DataQualityBundle\Contract\ClassificationStoreKeyResolverInterface $keyResolver,
        private readonly \Symfony\Contracts\Translation\TranslatorInterface $translator,
        private readonly \Pimcore\Security\User\TokenStorageUserResolver $userResolver,
        private readonly int $classificationStoreId,
        /** @var iterable<\Portadesign\DataQualityBundle\Contract\TargetKeyOptionsContributorInterface> */
        #[\Symfony\Component\DependencyInjection\Attribute\AutowireIterator('quality.target_key_options')]
        private readonly iterable $contributors = [],
    ) {
    }

    /**
     * @param array<string, mixed> $context
     *
     * @return list<array{key: string, value: string}>
     */
    public function getOptions(array $context, \Pimcore\Model\DataObject\ClassDefinition\Data $fieldDefinition): array
    {
        $configuration = $this->resolveConfiguration($context);

        if (! $configuration instanceof \Pimcore\Model\DataObject\DataQualityConfiguration) {
            return [];
        }

        $locale = $this->userResolver->getUser()?->getLanguage();

        return [
            ...$this->coreFieldOptions($configuration->getTargetClass(), $locale),
            ...$this->classificationStoreKeyOptions($locale),
            ...$this->contributedOptions((string) $configuration->getTargetClass(), $locale),
        ];
    }

    /**
     * @param array<string, mixed> $context
     */
    public function hasStaticOptions(array $context, \Pimcore\Model\DataObject\ClassDefinition\Data $fieldDefinition): bool
    {
        return false;
    }

    /**
     * @param array<string, mixed> $context
     */
    public function getDefaultValue(array $context, \Pimcore\Model\DataObject\ClassDefinition\Data $fieldDefinition): string|array|null
    {
        return null;
    }

    /**
     * @param array<string, mixed> $context
     */
    private function resolveConfiguration(array $context): ?\Pimcore\Model\DataObject\DataQualityConfiguration
    {
        $object = $context['object'] ?? null;

        if ($object instanceof \Pimcore\Model\DataObject\DataQualityConfiguration) {
            return $object;
        }

        if ($object instanceof \Pimcore\Model\DataObject\Fieldcollection\Data\AbstractData) {
            $owner = $object->getObject();

            return $owner instanceof \Pimcore\Model\DataObject\DataQualityConfiguration ? $owner : null;
        }

        return null;
    }

    /**
     * @return list<array{key: string, value: string}>
     */
    private function coreFieldOptions(?string $targetClassName, ?string $locale): array
    {
        if ($targetClassName === null || $targetClassName === '') {
            return [];
        }

        $class = \Pimcore\Model\DataObject\ClassDefinition::getByName($targetClassName);

        if (! $class instanceof \Pimcore\Model\DataObject\ClassDefinition) {
            return [];
        }

        $options = [];

        foreach ($class->getFieldDefinitions() as $fieldDefinition) {
            if ($fieldDefinition->isRelationType()) {
                continue;
            }

            $name = (string) $fieldDefinition->getName();
            $options[] = [
                'key' => $this->prefixedLabel('portadesign_data_quality.option.field', $fieldDefinition->getTitle() ?: $name, $locale),
                'value' => $name,
            ];
        }

        return $options;
    }

    /**
     * @return list<array{key: string, value: string}>
     */
    private function classificationStoreKeyOptions(?string $locale): array
    {
        return \array_map(
            fn (array $key): array => [
                'key' => $this->prefixedLabel('portadesign_data_quality.option.cs_key', $key['title'] ?: $key['code'], $locale),
                'value' => $key['code'],
            ],
            $this->keyResolver->listActiveKeys($this->classificationStoreId),
        );
    }

    /**
     * @return list<array{key: string, value: string}>
     */
    private function contributedOptions(string $targetClassName, ?string $locale): array
    {
        $options = [];

        foreach ($this->contributors as $contributor) {
            $options = [...$options, ...$contributor->getTargetKeyOptions($targetClassName, $locale)];
        }

        return $options;
    }

    private function prefixedLabel(string $key, string $label, ?string $locale): string
    {
        return $this->translator->trans($key, ['%label%' => $label], 'studio', $locale);
    }
}
