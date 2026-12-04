<?php

declare(strict_types=1);

namespace Portadesign\DataQualityBundle\Support;

final class QualityScopeLists
{
    public const FIELDS_BY_SCOPE = [
        \Portadesign\DataQualityBundle\Contract\QualityScoreStateRepositoryInterface::SCOPE_CHANNEL => ['readyChannelIds', 'incompleteChannelIds'],
        \Portadesign\DataQualityBundle\Contract\QualityScoreStateRepositoryInterface::SCOPE_CATEGORY => ['readyCategoryIds', 'incompleteCategoryIds'],
        \Portadesign\DataQualityBundle\Contract\QualityScoreStateRepositoryInterface::SCOPE_PROFILE => ['readyProfileIds', 'incompleteProfileIds'],
    ];

    /**
     * @param list<array{scope_type: string, scope_id: int, mandatory_complete: bool, score: float}> $states
     *
     * @return array<string, list<int>> Every field present, empty when the product has no row for it.
     */
    public static function fromStates(array $states): array
    {
        $lists = [];

        foreach (self::fieldNames() as $fieldName) {
            $lists[$fieldName] = [];
        }

        foreach ($states as $state) {
            $fieldNames = self::FIELDS_BY_SCOPE[$state['scope_type']] ?? null;

            if ($fieldNames === null) {
                continue;
            }

            $lists[$fieldNames[$state['mandatory_complete'] ? 0 : 1]][] = $state['scope_id'];
        }

        return \array_map(static fn (array $ids): array => \array_values(\array_unique($ids)), $lists);
    }

    /**
     * @return list<string>
     */
    public static function fieldNames(): array
    {
        return \array_merge(...\array_values(self::FIELDS_BY_SCOPE));
    }
}
