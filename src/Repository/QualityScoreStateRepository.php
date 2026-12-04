<?php

declare(strict_types=1);

namespace Portadesign\DataQualityBundle\Repository;

final class QualityScoreStateRepository implements \Portadesign\DataQualityBundle\Contract\QualityScoreStateRepositoryInterface
{
    private const TABLE = \Portadesign\DataQualityBundle\Installer::SCORES_TABLE;

    /**
     * @return array{mandatory_complete: bool, score: float}|null
     */
    public function getPreviousState(int $objectId, string $scopeType, int $scopeId): ?array
    {
        $row = \Pimcore\Db::get()->fetchAssociative(
            'SELECT mandatory_complete, score FROM `' . self::TABLE . '`
             WHERE object_id = ? AND scope_type = ? AND scope_id = ?',
            [$objectId, $scopeType, $scopeId],
        );

        if ($row === false) {
            return null;
        }

        return [
            'mandatory_complete' => (bool) $row['mandatory_complete'],
            'score' => self::toFloat($row['score']),
        ];
    }

    public function upsertState(int $objectId, string $scopeType, int $scopeId, bool $mandatoryComplete, float $score): void
    {
        \Pimcore\Db::get()->executeStatement(
            'INSERT INTO `' . self::TABLE . '`
                (object_id, scope_type, scope_id, mandatory_complete, score, updated_at)
             VALUES (?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE
                mandatory_complete = VALUES(mandatory_complete),
                score = VALUES(score),
                updated_at = VALUES(updated_at)',
            [
                $objectId,
                $scopeType,
                $scopeId,
                $mandatoryComplete ? 1 : 0,
                $score,
                (new \DateTimeImmutable())->format('Y-m-d H:i:s'),
            ],
        );
    }

    public function findStates(int $objectId): array
    {
        $rows = \Pimcore\Db::get()->fetchAllAssociative(
            'SELECT scope_type, scope_id, mandatory_complete, score FROM `' . self::TABLE . '`
             WHERE object_id = ? ORDER BY scope_type, scope_id',
            [$objectId],
        );

        return \array_map(static fn (array $row): array => [
            'scope_type' => self::toString($row['scope_type']),
            'scope_id' => self::toInt($row['scope_id']),
            'mandatory_complete' => self::toInt($row['mandatory_complete']) === 1,
            'score' => self::toFloat($row['score']),
        ], $rows);
    }

    public function deleteStatesExcept(int $objectId, array $keptScopes): int
    {
        $kept = [];

        foreach ($keptScopes as [$scopeType, $scopeId]) {
            $kept[$scopeType . ':' . $scopeId] = true;
        }

        $staleIds = [];

        foreach (\Pimcore\Db::get()->fetchAllAssociative(
            'SELECT id, scope_type, scope_id FROM `' . self::TABLE . '` WHERE object_id = ?',
            [$objectId],
        ) as $row) {
            if (! isset($kept[self::toString($row['scope_type']) . ':' . self::toInt($row['scope_id'])])) {
                $staleIds[] = self::toInt($row['id']);
            }
        }

        if ($staleIds === []) {
            return 0;
        }

        return (int) \Pimcore\Db::get()->executeStatement(
            'DELETE FROM `' . self::TABLE . '` WHERE id IN (?)',
            [$staleIds],
            [\Doctrine\DBAL\ArrayParameterType::INTEGER],
        );
    }

    public function deleteStatesOfObject(int $objectId): array
    {
        $db = \Pimcore\Db::get();
        $affectedObjectIds = \array_values(\array_unique(\array_map(
            self::toInt(...),
            $db->fetchFirstColumn('SELECT object_id FROM `' . self::TABLE . '` WHERE scope_id = ?', [$objectId]),
        )));

        $db->executeStatement('DELETE FROM `' . self::TABLE . '` WHERE object_id = ?', [$objectId]);
        $db->executeStatement('DELETE FROM `' . self::TABLE . '` WHERE scope_id = ?', [$objectId]);

        return \array_values(\array_filter($affectedObjectIds, static fn (int $id): bool => $id !== $objectId));
    }

    public function countByScope(?string $scopeType = null, ?int $scopeId = null): array
    {
        $conditions = [];
        $parameters = [];

        if ($scopeType !== null) {
            $conditions[] = 's.scope_type = ?';
            $parameters[] = $scopeType;
        }

        if ($scopeId !== null) {
            $conditions[] = 's.scope_id = ?';
            $parameters[] = $scopeId;
        }

        $rows = \Pimcore\Db::get()->fetchAllAssociative(
            'SELECT s.scope_type, s.scope_id,
                    SUM(s.mandatory_complete = 1) AS ready,
                    SUM(s.mandatory_complete = 0) AS incomplete,
                    SUM(s.mandatory_complete = 1 AND o.published = 1) AS ready_published
             FROM `' . self::TABLE . '` s
             INNER JOIN objects o ON o.id = s.object_id
             INNER JOIN objects scope ON scope.id = s.scope_id'
            . ($conditions === [] ? '' : ' WHERE ' . \implode(' AND ', $conditions))
            . ' GROUP BY s.scope_type, s.scope_id ORDER BY s.scope_type, s.scope_id',
            $parameters,
        );

        return \array_map(static fn (array $row): array => [
            'scope_type' => self::toString($row['scope_type']),
            'scope_id' => self::toInt($row['scope_id']),
            'ready' => self::toInt($row['ready']),
            'incomplete' => self::toInt($row['incomplete']),
            'ready_published' => self::toInt($row['ready_published']),
        ], $rows);
    }

    private static function toInt(mixed $value): int
    {
        return \is_numeric($value) ? (int) $value : 0;
    }

    private static function toFloat(mixed $value): float
    {
        return \is_numeric($value) ? (float) $value : 0.0;
    }

    private static function toString(mixed $value): string
    {
        return \is_scalar($value) ? (string) $value : '';
    }
}
