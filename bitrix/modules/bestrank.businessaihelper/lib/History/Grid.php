<?php

namespace Bestrank\BusinessAiHelper\History;

use Bestrank\BusinessAiHelper\Helpers;
use Bestrank\BusinessAiHelper\Model\HistoryTable;
use Bestrank\BusinessAiHelper\Model\PromptTable;

class Grid extends Helpers\Grid
{
    public function getDataProvider(): \Bitrix\Main\Filter\EntityDataProvider
    {
        return new \Bestrank\BusinessAiHelper\Filter\DataProvider\HistoryDataProvider();
    }

    public function getTableClass(): string
    {
        return HistoryTable::class;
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
                case 'DATE_CREATE':
                    $column = array_merge($column, [
                        'type' => 'datatime',
                    ]);
                    break;
                case 'REQUEST_TEXT':
                case 'RESULT_TEXT':
                    $column = array_merge($column, [
                        'type' => 'text',
                    ]);
                    break;
                case 'CREATED_BY_USER':
                case 'MODEL_PROFILE':
                case 'PROMPT':
                    continue 2;
            }
            $result[] = $column;
        }
        return $result;
    }

    public function getRuntimeFields(): array
    {
        return [
            new \Bitrix\Main\Entity\ReferenceField(
                'PROMPT',
                PromptTable::class,
                ['=this.PROMPT_ID' => 'ref.ID']
            ),
        ];
    }

    public function getSelect(): array
    {
        $userReferenceNames = ['CREATED_BY_USER'];
        $result = ['*'];
        $fieldsToSelect = ['LOGIN', 'NAME', 'SECOND_NAME', 'LAST_NAME'];

        foreach ($userReferenceNames as $userReferenceName)
        {
            foreach ($fieldsToSelect as $field)
            {
                $result[$userReferenceName . '_' . $field] = $userReferenceName . '.' . $field;
            }
        }

        $result['MODEL_PROFILE_TITLE'] = 'MODEL_PROFILE.TITLE';
        $result['PROMPT_TITLE'] = 'PROMPT.TITLE';

        return $result;
    }

    public static function getPath(): string
    {
        return '/bitrix/admin/bestrank_businessaihelper_history.php';
    }
}