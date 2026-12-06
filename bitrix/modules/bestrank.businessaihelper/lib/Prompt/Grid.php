<?php

namespace Bestrank\BusinessAiHelper\Prompt;

use Bestrank\BusinessAiHelper\Helpers;
use Bestrank\BusinessAiHelper\Model\PromptTable;

class Grid extends Helpers\Grid
{
    public function getDataProvider(): \Bitrix\Main\Filter\EntityDataProvider
    {
        return new \Bestrank\BusinessAiHelper\Filter\DataProvider\PromptDataProvider();
    }

    public function getTableClass(): string
    {
        return PromptTable::class;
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

                case 'SETTINGS':
                case 'ADD_SETTINGS':
                case 'RESULT_SETTINGS':
                    continue 2;
            }
            $result[] = $column;
        }
        return $result;
    }
}