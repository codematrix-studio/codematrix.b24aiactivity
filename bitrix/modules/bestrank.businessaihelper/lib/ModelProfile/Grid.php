<?php

namespace Bestrank\BusinessAiHelper\ModelProfile;

use Bestrank\BusinessAiHelper\Filter\DataProvider\ModelProfileDataProvider;
use Bestrank\BusinessAiHelper\Helpers;
use Bestrank\BusinessAiHelper\Model\ModelProfileTable;

class Grid extends Helpers\Grid
{
    public static function getPath(): string
    {
        return '/bitrix/admin/bestrank_businessaihelper_model_profile.php';
    }

    public function getDataProvider(): \Bitrix\Main\Filter\EntityDataProvider
    {
        return new ModelProfileDataProvider();
    }

    public function getTableClass(): string
    {
        return ModelProfileTable::class;
    }

    public function getGridColumns(): array
    {
        $result = [];
        foreach ($this->getTableFields() as $field) {
            $column = [
                'id' => $field->getName(),
                'name' => $field->getTitle(),
                'sort' => $field->getName(),
                'default' => true,
            ];
            switch ($column['id']) {
                case 'ID':
                    $column = array_merge($column, [
                        'type' => 'number',
                        'default' => false,
                    ]);
                    break;
                case 'TITLE':
                case 'MODEL':
                    $column = array_merge($column, [
                        'type' => 'text',
                    ]);
                    break;

                case 'SETTINGS':
                    continue 2;
            }
            $result[] = $column;
        }
        return $result;
    }

    public function getStingFields(): array
    {
        return ['TITLE', 'MODEL'];
    }
}