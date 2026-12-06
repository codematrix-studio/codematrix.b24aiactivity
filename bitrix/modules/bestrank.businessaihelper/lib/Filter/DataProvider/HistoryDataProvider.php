<?php

namespace Bestrank\BusinessAiHelper\Filter\DataProvider;

use Bestrank\BusinessAiHelper\Model\HistoryTable;
use Bitrix\Main\UI\Filter;

class HistoryDataProvider extends \Bitrix\Main\Filter\EntityDataProvider
{
    public function getSettings()
    {
        // TODO: Implement getSettings() method.
    }

    public function prepareFields(): array
    {
        $fields = [];

        foreach (HistoryTable::getMap() as $field) {
            $fieldData = [
                "name" => $field->getTitle(),
                "default" => true,
            ];

            if (in_array($field->getName(), ['REQUEST_TEXT', 'RESULT_TEXT', 'CREATED_BY_USER', 'MODEL_PROFILE', 'PROMPT'])) {
                continue;
            }

            switch (get_class($field)) {
                case \Bitrix\Main\ORM\Fields\IntegerField::class:
                    $fieldData['type'] = match ($field->getName()) {
                        'MODEL_ID' => Filter\FieldAdapter::LIST,
                        'CREATED_BY_ID' => Filter\FieldAdapter::ENTITY_SELECTOR,
                        default => Filter\FieldAdapter::NUMBER,
                    };
                    $fieldData['partial'] = in_array($field->getName(), ['MODEL_ID', 'CREATED_BY_ID'], true);
                    break;
                case \Bitrix\Main\ORM\Fields\BooleanField::class:
                    $fieldData['type'] = Filter\FieldAdapter::CHECKBOX;
                    break;
                case \Bitrix\Main\ORM\Fields\EnumField::class:
                    $fieldData = array_merge($fieldData, [
                        'type' => Filter\FieldAdapter::LIST,
                        'partial' => true,
                    ]);
                    break;
                default:
                    $fieldData['type'] = Filter\FieldAdapter::STRING;
                    $fieldData['filterable'] = "%";
            }

            $fields[] = $this->createField($field->getName(), $fieldData);
        }
        return $fields;
    }

    public function prepareFieldData($fieldID)
    {
        if ($fieldID === 'MODEL_ID') {
            $items = [];
            $query = \Bestrank\BusinessAiHelper\Model\ModelProfileTable::query()
                ->setSelect(['ID', 'TITLE'])
                ->exec();

            while ($row = $query->fetch()) {
                $items[$row['ID']] = $row['TITLE'];
            }

            return [
                'params' => ['multiple' => true],
                'items' => $items,
            ];
        }

        $userFields = ['CREATED_BY_ID'];
        if (in_array($fieldID, $userFields, true))
        {
            return $this->getUserEntitySelectorParams($fieldID . '_filter', ['fieldName' => $fieldID]);
        }

        return [];
    }
}