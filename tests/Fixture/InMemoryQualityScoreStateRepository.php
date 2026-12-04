<?php

declare(strict_types=1);

namespace Portadesign\DataQualityBundle\Tests\Fixture;

final class InMemoryQualityScoreStateRepository implements \Portadesign\DataQualityBundle\Contract\QualityScoreStateRepositoryInterface
{
    /**
     * @var array<string, array{object_id: int, scope_type: string, scope_id: int, mandatory_complete: bool, score: float}>
     */
    private array $rows = [];

    public function seed(int $objectId, string $scopeType, int $scopeId, bool $mandatoryComplete, float $score = 0.0): void
    {
        $this->upsertState($objectId, $scopeType, $scopeId, $mandatoryComplete, $score);
    }

    public function getPreviousState(int $objectId, string $scopeType, int $scopeId): ?array
    {
        $row = $this->rows[$objectId . ':' . $scopeType . ':' . $scopeId] ?? null;

        return $row === null ? null : ['mandatory_complete' => $row['mandatory_complete'], 'score' => $row['score']];
    }

    public function upsertState(int $objectId, string $scopeType, int $scopeId, bool $mandatoryComplete, float $score): void
    {
        $this->rows[$objectId . ':' . $scopeType . ':' . $scopeId] = [
            'object_id' => $objectId,
            'scope_type' => $scopeType,
            'scope_id' => $scopeId,
            'mandatory_complete' => $mandatoryComplete,
            'score' => $score,
        ];
    }

    public function findStates(int $objectId): array
    {
        $states = [];

        foreach ($this->rows as $row) {
            if ($row['object_id'] === $objectId) {
                $states[] = [
                    'scope_type' => $row['scope_type'],
                    'scope_id' => $row['scope_id'],
                    'mandatory_complete' => $row['mandatory_complete'],
                    'score' => $row['score'],
                ];
            }
        }

        return $states;
    }

    public function deleteStatesExcept(int $objectId, array $keptScopes): int
    {
        $kept = [];

        foreach ($keptScopes as [$scopeType, $scopeId]) {
            $kept[$objectId . ':' . $scopeType . ':' . $scopeId] = true;
        }

        $deleted = 0;

        foreach ($this->rows as $key => $row) {
            if ($row['object_id'] === $objectId && ! isset($kept[$key])) {
                unset($this->rows[$key]);
                ++$deleted;
            }
        }

        return $deleted;
    }

    public function deleteStatesOfObject(int $objectId): array
    {
        $affected = [];

        foreach ($this->rows as $key => $row) {
            if ($row['scope_id'] === $objectId && $row['object_id'] !== $objectId) {
                $affected[$row['object_id']] = $row['object_id'];
            }

            if ($row['object_id'] === $objectId || $row['scope_id'] === $objectId) {
                unset($this->rows[$key]);
            }
        }

        return array_values($affected);
    }

    public function countByScope(?string $scopeType = null, ?int $scopeId = null): array
    {
        return [];
    }

    /**
     * @return array<string, bool>
     */
    public function completeness(int $objectId): array
    {
        $result = [];

        foreach ($this->findStates($objectId) as $state) {
            $result[$state['scope_type'] . ':' . $state['scope_id']] = $state['mandatory_complete'];
        }

        ksort($result);

        return $result;
    }
}
