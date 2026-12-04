<?php

declare(strict_types=1);

namespace Portadesign\DataQualityBundle\Contract;

interface QualityScoreStateRepositoryInterface
{
    public const SCOPE_CHANNEL = 'channel';
    public const SCOPE_CATEGORY = 'category';
    public const SCOPE_PROFILE = 'profile';

    /**
     * @return array{mandatory_complete: bool, score: float}|null
     */
    public function getPreviousState(int $objectId, string $scopeType, int $scopeId): ?array;

    public function upsertState(int $objectId, string $scopeType, int $scopeId, bool $mandatoryComplete, float $score): void;

    /**
     * @return list<array{scope_type: string, scope_id: int, mandatory_complete: bool, score: float}>
     */
    public function findStates(int $objectId): array;

    /**
     * @param list<array{0: string, 1: int}> $keptScopes
     */
    public function deleteStatesExcept(int $objectId, array $keptScopes): int;

    /**
     * Deletes the rows of the object and the rows that use it as their scope.
     *
     * @return list<int> Ids of the other objects whose rows used it as their scope.
     */
    public function deleteStatesOfObject(int $objectId): array;

    /**
     * Counts only rows whose object and scope object still exist.
     *
     * @return list<array{scope_type: string, scope_id: int, ready: int, incomplete: int, ready_published: int}>
     */
    public function countByScope(?string $scopeType = null, ?int $scopeId = null): array;
}
