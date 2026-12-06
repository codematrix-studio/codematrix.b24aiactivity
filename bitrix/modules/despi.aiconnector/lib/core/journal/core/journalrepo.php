<?php


namespace Despi\Aiconnector\Core\Journal\Core;

use Bitrix\Main\Application;
use Bitrix\Main\SystemException;
use Bitrix\Main\Type\DateTime;

class JournalRepo
{
    


    public function add(array $data): int
    {
        $result = JournalTable::add($data);
        if (!$result->isSuccess()) {
            throw new SystemException('Failed to write journal entry: ' . implode(', ', $result->getErrorMessages()));
        }
        return (int)$result->getId();
    }

    



    public function getList(array $filter, int $limit = 50, int $offset = 0): array
    {
        $result = JournalTable::getList([
            'filter' => $filter,
            'order' => ['ID' => 'DESC'],
            'limit' => $limit,
            'offset' => $offset,
        ]);
        return $this->formatRows($result->fetchAll());
    }

    







    public function getListWithTotal(array $filter, int $limit = 50, int $offset = 0): array
    {
        $result = JournalTable::getList([
            'filter' => $filter,
            'order' => ['ID' => 'DESC'],
            'limit' => $limit,
            'offset' => $offset,
            'count_total' => true,
        ]);

        return [
            'items' => $this->formatRows($result->fetchAll()),
            'total' => $result->getCount(),
        ];
    }

    


    public function getCount(array $filter): int
    {
        $result = JournalTable::getList([
            'filter' => $filter,
            'count_total' => true,
            'limit' => 0,
        ]);
        return $result->getCount();
    }

    public function deleteByProfileId(int $profileId): bool
    {
        $items = JournalTable::getList([
            'filter' => ['=PROFILE_ID' => $profileId],
            'select' => ['ID'],
        ])->fetchAll();

        foreach ($items as $item) {
            $itemId = is_scalar($item['ID']) ? (int)$item['ID'] : 0;
            JournalTable::delete($itemId);
        }

        return true;
    }

    public function deleteByEntity(string $entityType, int $entityId): bool
    {
        $items = JournalTable::getList([
            'filter' => [
                '=ENTITY_TYPE' => $entityType,
                '=ENTITY_ID' => $entityId,
            ],
            'select' => ['ID'],
        ])->fetchAll();

        foreach ($items as $item) {
            $itemId = is_scalar($item['ID']) ? (int)$item['ID'] : 0;
            JournalTable::delete($itemId);
        }

        return true;
    }

    public function clearByProfileId(int $profileId): bool
    {
        $this->deleteByProfileId($profileId);
        $this->resetAutoIncrementIfEmpty();

        return true;
    }

    public function resetAutoIncrementIfEmpty(): void
    {
        $count = JournalTable::getList([
            'count_total' => true,
            'limit' => 0,
        ])->getCount();

        if ($count === 0) {
            $tableName = JournalTable::getTableName();
            
            $connection = Application::getConnection();
            $connection->queryExecute(
                "ALTER TABLE `{$tableName}` AUTO_INCREMENT = 1"
            );
        }
    }

    



    private function formatRows(array $rows): array
    {
        foreach ($rows as &$row) {
            if ($row['CREATED_AT'] instanceof DateTime) {
                $row['CREATED_AT'] = $row['CREATED_AT']->toString();
            }
        }
        return $rows;
    }
}
