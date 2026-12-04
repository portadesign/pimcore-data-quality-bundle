<?php

declare(strict_types=1);

namespace Portadesign\DataQualityBundle\Resolver;

/**
 * Loads quality profiles: DataQualityConfiguration objects with a non-empty `scopeObjects`
 * relation. A profile adds requirements (and optionally Classification Store groups) on top of the
 * unscoped configuration for objects linked to all of its scope objects.
 */
class QualityProfileResolver
{
    /**
     * @return list<\Portadesign\DataQualityBundle\Dto\QualityProfile>
     */
    public function loadProfiles(string $targetClassName): array
    {
        $listing = new \Pimcore\Model\DataObject\DataQualityConfiguration\Listing();
        $listing->setCondition('targetClass = ?', [$targetClassName]);

        $profiles = [];

        foreach ($listing->getObjects() as $configuration) {
            $scopeObjects = self::scopeObjectsOf($configuration);

            if ($scopeObjects === []) {
                continue;
            }

            $profiles[] = new \Portadesign\DataQualityBundle\Dto\QualityProfile(
                configurationId: (int) $configuration->getId(),
                name: (string) $configuration->getKey(),
                scopeObjects: $scopeObjects,
                classificationStoreGroupIds: self::groupIdsOf($configuration),
                mandatoryRuleIds: self::mandatoryRuleIdsOf($configuration->getRules() ?? []),
            );
        }

        return $profiles;
    }

    /**
     * @param list<\Portadesign\DataQualityBundle\Dto\QualityProfile> $profiles
     * @param list<\Pimcore\Model\DataObject\Concrete>       $objectScope Every scope object (channels, categories) the evaluated object is linked to.
     *
     * @return list<\Portadesign\DataQualityBundle\Dto\QualityProfile>
     */
    public function applicableProfiles(array $profiles, array $objectScope): array
    {
        $scopeIds = \array_map(static fn (\Pimcore\Model\DataObject\Concrete $object): int => (int) $object->getId(), $objectScope);

        return \array_values(\array_filter(
            $profiles,
            static fn (\Portadesign\DataQualityBundle\Dto\QualityProfile $profile): bool => $profile->appliesTo($scopeIds),
        ));
    }

    /**
     * Tolerates a DataQualityConfiguration class generated before the `scopeObjects` field existed.
     *
     * @return list<\Pimcore\Model\DataObject\Concrete>
     */
    public static function scopeObjectsOf(\Pimcore\Model\DataObject\DataQualityConfiguration $configuration): array
    {
        // @phpstan-ignore function.alreadyNarrowedType (generated class may predate the field)
        if (! \method_exists($configuration, 'getScopeObjects')) {
            return [];
        }

        return \array_values(\array_filter(
            (array) $configuration->getScopeObjects(),
            static fn (mixed $object): bool => $object instanceof \Pimcore\Model\DataObject\Concrete,
        ));
    }

    /**
     * @return list<int>
     */
    private static function groupIdsOf(\Pimcore\Model\DataObject\DataQualityConfiguration $configuration): array
    {
        // @phpstan-ignore function.alreadyNarrowedType (generated class may predate the field)
        if (! \method_exists($configuration, 'getClassificationStoreGroups')) {
            return [];
        }

        $groupIds = [];

        foreach ((array) $configuration->getClassificationStoreGroups() as $groupId) {
            if (\is_numeric($groupId)) {
                $groupIds[] = (int) $groupId;
            }
        }

        return $groupIds;
    }

    /**
     * @param iterable<mixed> $rules
     *
     * @return list<string>
     */
    public static function mandatoryRuleIdsOf(iterable $rules): array
    {
        $ids = [];

        foreach ($rules as $rule) {
            if ($rule instanceof \Portadesign\DataQualityBundle\Contract\QualityConfigurationInterface && $rule->getActive() === true && $rule->getRequirementLevel() === 'mandatory' && (float) $rule->getWeight() > 0.0) {
                $ids[] = (string) $rule->getId();
            }
        }

        return $ids;
    }
}
