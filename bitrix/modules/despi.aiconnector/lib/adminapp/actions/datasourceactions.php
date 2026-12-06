<?php



namespace Despi\Aiconnector\AdminApp\Actions;

use Bitrix\Main\Loader;

class DataSourceActions
{
    public const ACTION_MAP = [
        'getIblockList' => [
            'params' => []
        ],
    ];

    


    public function getIblockList(): array
    {
        Loader::includeModule('iblock');

        $items = [];
        $rs = \CIBlockType::GetList();

        
        $type = $rs->Fetch();
        while ($type !== false) {
            $type = $rs->Fetch();
        }

        $rs = \CIBlock::GetList(
            ['SORT' => 'ASC', 'NAME' => 'ASC'],
            [],
            false
        );

        
        $row = $rs->Fetch();
        while ($row !== false) {
            $items[] = [
                'id' => (int)$row['ID'],
                'name' => (string)$row['NAME'],
                'code' => (string)($row['CODE'] ?? ''),
            ];
            $row = $rs->Fetch();
        }

        return ['items' => $items];
    }
}
