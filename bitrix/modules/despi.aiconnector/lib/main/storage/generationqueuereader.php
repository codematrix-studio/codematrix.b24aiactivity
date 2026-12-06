<?php


namespace Despi\Aiconnector\Main\Storage;

use Bitrix\Main\ORM\Fields\ExpressionField;
use Bitrix\Main\Type\Date;
use Bitrix\Main\Type\DateTime;
use Despi\Aiconnector\Core\Tasker\Entity\TaskerItem;
use Despi\Aiconnector\Core\Tasker\Storage\TaskerTable;













final class GenerationQueueReader
{
    
    private const CHUNK_SIZE = 500;

    private string $lineId;

    private function __construct(string $lineId)
    {
        $this->lineId = $lineId;
    }

    
    public static function forProfile(int $profileId): self
    {
        return new self(GenerationQueueFormat::lineIdFor($profileId));
    }

    public function getLineId(): string
    {
        return $this->lineId;
    }

    














    public function latestByEntities(array $entityIds): array
    {
        $out = [];
        foreach (array_chunk($this->normalizeIds($entityIds), self::CHUNK_SIZE) as $chunk) {
            $latestIds = $this->latestTaskIds($chunk);
            if ($latestIds === []) {
                continue;
            }

            $rows = TaskerTable::getList([
                
                'select' => ['ID', 'TAG', 'STATUS', 'ATTEMPT', 'IS_LOCKED', 'LAST_ERROR', 'CREATED_AT', 'UPDATED_AT'],
                'filter' => ['@ID' => $latestIds],
            ]);

            while ($row = $rows->fetch()) {
                $entityId = GenerationQueueFormat::entityIdFromTag(is_string($row['TAG'] ?? null) ? $row['TAG'] : '');
                if ($entityId === null) {
                    continue;
                }
                $out[$entityId] = [
                    'id' => is_numeric($row['ID'] ?? null) ? (int)$row['ID'] : 0,
                    'status' => is_string($row['STATUS'] ?? null) ? $row['STATUS'] : '',
                    'attempt' => is_numeric($row['ATTEMPT'] ?? null) ? (int)$row['ATTEMPT'] : 0,
                    
                    'isLocked' => TaskerItem::isLockedValue($row['IS_LOCKED'] ?? null),
                    'lastError' => is_string($row['LAST_ERROR'] ?? null) ? $row['LAST_ERROR'] : '',
                    'createdAt' => self::stringifyDate($row['CREATED_AT'] ?? null),
                    'updatedAt' => self::stringifyDate($row['UPDATED_AT'] ?? null),
                ];
            }
        }

        return $out;
    }

    












    public function latestForEntity(int $entityId): ?array
    {
        return $this->latestByEntities([$entityId])[$entityId] ?? null;
    }

    







    public function taskStatsByEntities(array $entityIds): array
    {
        $out = [];
        foreach (array_chunk($this->normalizeIds($entityIds), self::CHUNK_SIZE) as $chunk) {
            $rows = TaskerTable::getList([
                'select' => ['TAG', 'CNT', 'ACTIVE_CNT', 'LAST_AT'],
                'filter' => ['=LINE_ID' => $this->lineId, '@TAG' => $this->tagsFor($chunk)],
                'group' => ['TAG'],
                'runtime' => [
                    new ExpressionField('CNT', 'COUNT(*)'),
                    new ExpressionField(
                        'ACTIVE_CNT',
                        "SUM(CASE WHEN %s IN ('" . TaskerItem::STATUS_PENDING . "', '"
                            . TaskerItem::STATUS_PROCESSING . "') THEN 1 ELSE 0 END)",
                        ['STATUS']
                    ),
                    new ExpressionField('LAST_AT', 'MAX(%s)', ['CREATED_AT']),
                ],
            ]);

            while ($row = $rows->fetch()) {
                $entityId = GenerationQueueFormat::entityIdFromTag(is_string($row['TAG'] ?? null) ? $row['TAG'] : '');
                if ($entityId === null) {
                    continue;
                }
                $out[$entityId] = [
                    'taskCount' => is_numeric($row['CNT'] ?? null) ? (int)$row['CNT'] : 0,
                    'activeCount' => is_numeric($row['ACTIVE_CNT'] ?? null) ? (int)$row['ACTIVE_CNT'] : 0,
                    'lastCreatedAt' => self::stringifyDate($row['LAST_AT'] ?? null),
                ];
            }
        }

        return $out;
    }

    


















    public function latestTerminalByLine(): array
    {
        $counts = [];
        $rows = TaskerTable::getList([
            'select' => ['TAG', 'MAX_ID', 'CNT'],
            'filter' => [
                '=LINE_ID' => $this->lineId,
                '@STATUS' => [TaskerItem::STATUS_COMPLETED, TaskerItem::STATUS_FAILED],
                '%=TAG' => GenerationQueueFormat::TAG_PREFIX . '%',
            ],
            'group' => ['TAG'],
            'runtime' => [
                new ExpressionField('MAX_ID', 'MAX(%s)', ['ID']),
                new ExpressionField('CNT', 'COUNT(*)'),
            ],
        ]);
        while ($row = $rows->fetch()) {
            $id = is_numeric($row['MAX_ID'] ?? null) ? (int)$row['MAX_ID'] : 0;
            if ($id > 0) {
                $counts[$id] = is_numeric($row['CNT'] ?? null) ? (int)$row['CNT'] : 0;
            }
        }

        $out = [];
        foreach (array_chunk(array_keys($counts), self::CHUNK_SIZE) as $chunk) {
            $rows = TaskerTable::getList([
                
                'select' => ['ID', 'TAG', 'STATUS', 'ATTEMPT', 'LAST_ERROR', 'DATA', 'RESULT', 'FINISHED_AT', 'UPDATED_AT'],
                'filter' => ['@ID' => $chunk],
            ]);

            while ($row = $rows->fetch()) {
                $entityId = GenerationQueueFormat::entityIdFromTag(is_string($row['TAG'] ?? null) ? $row['TAG'] : '');
                $id = is_numeric($row['ID'] ?? null) ? (int)$row['ID'] : 0;
                if ($entityId === null || $id <= 0) {
                    continue;
                }
                $data = is_array($row['DATA'] ?? null) ? $row['DATA'] : [];
                $result = is_array($row['RESULT'] ?? null) ? $row['RESULT'] : [];
                $finishedAt = $row['FINISHED_AT'] ?? null;
                if (!$finishedAt instanceof DateTime) {
                    $finishedAt = ($row['UPDATED_AT'] ?? null) instanceof DateTime ? $row['UPDATED_AT'] : null;
                }

                $out[$entityId] = [
                    'id' => $id,
                    'status' => is_string($row['STATUS'] ?? null) ? $row['STATUS'] : '',
                    'attempt' => is_numeric($row['ATTEMPT'] ?? null) ? (int)$row['ATTEMPT'] : 0,
                    'lastError' => is_string($row['LAST_ERROR'] ?? null) ? $row['LAST_ERROR'] : '',
                    'finishedAt' => $finishedAt,
                    'entityType' => is_string($data['entity_type'] ?? null) ? $data['entity_type'] : '',
                    'entityTypeId' => is_numeric($data['entity_type_id'] ?? null) ? (int)$data['entity_type_id'] : 0,
                    'entityMissing' => ($result[GenerationQueueFormat::RESULT_KEY_ENTITY_MISSING] ?? false) === true,
                    'terminalCount' => $counts[$id] ?? 0,
                ];
            }
        }

        return $out;
    }

    






    private function latestTaskIds(array $entityIds): array
    {
        $rows = TaskerTable::getList([
            'select' => ['MAX_ID'],
            'filter' => ['=LINE_ID' => $this->lineId, '@TAG' => $this->tagsFor($entityIds)],
            'group' => ['TAG'],
            'runtime' => [new ExpressionField('MAX_ID', 'MAX(%s)', ['ID'])],
        ]);

        $ids = [];
        while ($row = $rows->fetch()) {
            $id = is_numeric($row['MAX_ID'] ?? null) ? (int)$row['MAX_ID'] : 0;
            if ($id > 0) {
                $ids[] = $id;
            }
        }

        return $ids;
    }

    



    private function tagsFor(array $entityIds): array
    {
        return array_map(static fn (int $id): string => GenerationQueueFormat::tagFor($id), $entityIds);
    }

    



    private function normalizeIds(array $entityIds): array
    {
        $out = [];
        foreach ($entityIds as $id) {
            if (is_numeric($id) && (int)$id > 0) {
                $out[(int)$id] = (int)$id;
            }
        }
        return array_values($out);
    }

    private static function stringifyDate(mixed $value): string
    {
        if ($value instanceof Date) {
            return $value->format('Y-m-d H:i:s');
        }
        return is_string($value) ? $value : '';
    }
}
