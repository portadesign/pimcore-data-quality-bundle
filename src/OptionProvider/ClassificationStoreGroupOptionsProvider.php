<?php

declare(strict_types=1);

namespace Portadesign\DataQualityBundle\OptionProvider;

/**
 * Options for DataQualityConfiguration.classificationStoreGroups: every group of the configured
 * Classification Store, fetched live so a newly added group shows up without a class change.
 */
final class ClassificationStoreGroupOptionsProvider implements \Pimcore\Model\DataObject\ClassDefinition\DynamicOptionsProvider\SelectOptionsProviderInterface
{
    public function __construct(
        private readonly int $classificationStoreId,
    ) {
    }

    /**
     * @param array<string, mixed> $context
     *
     * @return list<array{key: string, value: string}>
     */
    public function getOptions(array $context, \Pimcore\Model\DataObject\ClassDefinition\Data $fieldDefinition): array
    {
        $listing = new \Pimcore\Model\DataObject\Classificationstore\GroupConfig\Listing();
        $listing->setCondition('storeId = ?', [$this->classificationStoreId]);
        $listing->setOrderKey('name');
        $listing->setOrder('ASC');

        return \array_values(\array_map(
            static fn (\Pimcore\Model\DataObject\Classificationstore\GroupConfig $group): array => ['key' => (string) $group->getName(), 'value' => (string) $group->getId()],
            $listing->getList(),
        ));
    }

    /**
     * @param array<string, mixed> $context
     */
    public function hasStaticOptions(array $context, \Pimcore\Model\DataObject\ClassDefinition\Data $fieldDefinition): bool
    {
        return true;
    }

    /**
     * @param array<string, mixed> $context
     */
    public function getDefaultValue(array $context, \Pimcore\Model\DataObject\ClassDefinition\Data $fieldDefinition): string|array|null
    {
        return null;
    }
}
