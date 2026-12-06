<?php


namespace Despi\Aiconnector\Main\Storage;

use Despi\Aiconnector\Main\Enum\ModuleFileOwnerType;
use Despi\Aiconnector\Main\Storage\Orm\ModuleFileTable;

class ModuleFileBindingStorage
{
    





    public function bindToResult(array $fileIds, int $pipelineResultId): void
    {
        $ids = [];
        foreach ($fileIds as $id) {
            if ($id > 0) {
                $ids[$id] = $id;
            }
        }
        $ids = array_values($ids);
        if ($ids === [] || $pipelineResultId <= 0) {
            return;
        }

        $rows = ModuleFileTable::getList([
            'select' => ['ID'],
            'filter' => [
                '=OWNER_TYPE' => ModuleFileOwnerType::Result->value,
                '@FILE_ID' => $ids,
            ],
        ]);
        while ($row = $rows->fetch()) {
            ModuleFileTable::update((int)$row['ID'], ['OWNER_ID' => $pipelineResultId]);
        }
    }
}
