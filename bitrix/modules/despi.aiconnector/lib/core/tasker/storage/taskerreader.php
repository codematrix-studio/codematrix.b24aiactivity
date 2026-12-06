<?php


namespace Despi\Aiconnector\Core\Tasker\Storage;

use Bitrix\Main\ORM\Fields\ExpressionField;

use Despi\Aiconnector\Core\Tasker\Entity\TaskerItem;
use Despi\Aiconnector\Core\Tasker\Support\Cast;

final class TaskerReader
{
    
    private const TAG_CHUNK_SIZE = 500;

    public function __construct(private readonly string $lineId) {}

    public function getLineId(): string
    {
        return $this->lineId;
    }

    




    public function getList(array $filter = [], array $order = [], ?int $limit = null, ?int $offset = null): array
    {
        $filter['LINE_ID'] = $this->lineId;

        
        $parameters = [
            'filter' => $filter,
            'order' => $order ?: ['ID' => 'ASC'],
        ];

        if ($limit !== null) {
            $parameters['limit'] = $limit;
        }

        if ($offset !== null) {
            $parameters['offset'] = $offset;
        }

        $result = TaskerTable::getList($parameters);

        $tasks = [];
        while ($task = $result->fetch()) {
            $tasks[] = $task;
        }

        return $tasks;
    }

    






    public function getIds(array $filter = [], ?int $limit = null, array $order = []): array
    {
        $filter['LINE_ID'] = $this->lineId;

        
        $parameters = [
            'filter' => $filter,
            'select' => ['ID'],
            'order' => $order ?: ['ID' => 'ASC'],
        ];

        if ($limit !== null) {
            $parameters['limit'] = $limit;
        }

        $result = TaskerTable::getList($parameters);

        return $this->fetchIdColumn($result);
    }

    









    public function latestByTags(array $tags): array
    {
        $unique = [];
        foreach ($tags as $tag) {
            if ($tag !== '') {
                $unique[$tag] = true;
            }
        }

        $out = [];
        foreach (array_chunk(array_keys($unique), self::TAG_CHUNK_SIZE) as $chunk) {
            $maxIds = TaskerTable::getList([
                'select' => ['MAX_ID'],
                'filter' => ['=LINE_ID' => $this->lineId, '@TAG' => $chunk],
                'group' => ['TAG'],
                'runtime' => [new ExpressionField('MAX_ID', 'MAX(%s)', ['ID'])],
            ]);

            $ids = [];
            while ($row = $maxIds->fetch()) {
                $id = Cast::toInt($row['MAX_ID'] ?? null);
                if ($id > 0) {
                    $ids[] = $id;
                }
            }
            if ($ids === []) {
                continue;
            }

            $rows = TaskerTable::getList([
                'filter' => ['=LINE_ID' => $this->lineId, '@ID' => $ids],
            ]);
            while ($row = $rows->fetch()) {
                $tag = isset($row['TAG']) && is_string($row['TAG']) ? $row['TAG'] : '';
                if ($tag !== '') {
                    $out[$tag] = $row;
                }
            }
        }

        return $out;
    }

    







    public function countByStatus(array $filter = []): array
    {
        $filter['LINE_ID'] = $this->lineId;

        $result = TaskerTable::getList([
            'filter' => $filter,
            'select' => ['STATUS', 'CNT'],
            'runtime' => [
                new ExpressionField('CNT', 'COUNT(*)'),
            ],
        ]);

        $byStatus = [
            'PENDING' => 0,
            'PROCESSING' => 0,
            'COMPLETED' => 0,
            'FAILED' => 0,
            'CANCELLED' => 0,
        ];

        while ($row = $result->fetch()) {
            $status = isset($row['STATUS']) && is_string($row['STATUS']) ? $row['STATUS'] : '';
            if (array_key_exists($status, $byStatus)) {
                $byStatus[$status] = (int)($row['CNT'] ?? 0);
            }
        }

        return $byStatus;
    }

    



    public function countPending(): int
    {
        return $this->getCount(['=STATUS' => TaskerItem::STATUS_PENDING]);
    }

    
    public function getCount(array $filter = []): int
    {
        $filter['LINE_ID'] = $this->lineId;

        $result = TaskerTable::getList([
            'filter' => $filter,
            'select' => ['CNT'],
            'runtime' => [
                new ExpressionField('CNT', 'COUNT(*)')
            ]
        ]);

        $row = $result->fetch();

        return (int)($row['CNT'] ?? 0);
    }

    





    private function fetchIdColumn(\Bitrix\Main\ORM\Query\Result $rows): array
    {
        $ids = [];
        while ($row = $rows->fetch()) {
            $id = Cast::toInt($row['ID'] ?? null);
            if ($id > 0) {
                $ids[] = $id;
            }
        }

        return $ids;
    }
}
