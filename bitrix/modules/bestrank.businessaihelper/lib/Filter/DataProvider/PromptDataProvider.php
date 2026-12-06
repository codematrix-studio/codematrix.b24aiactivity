<?php

namespace Bestrank\BusinessAiHelper\Filter\DataProvider;

use Bestrank\BusinessAiHelper\Model\PromptTable;
use Bitrix\Main\UI\Filter;

class PromptDataProvider extends \Bitrix\Main\Filter\EntityDataProvider
{
    public function getSettings()
    {
        // TODO: Implement getSettings() method.
    }

    public function prepareFields(): array
    {
        $fields = [];

        foreach (PromptTable::getMap() as $field) {
            $fieldData = [
                "name" => $field->getTitle(),
                "default" => true,
            ];

            if (in_array($field->getName(), ['SETTINGS', 'ADD_SETTINGS'])) {
                continue;
            }

            switch (get_class($field)) {
                case \Bitrix\Main\ORM\Fields\IntegerField::class:
                    $fieldData['type'] = match ($field->getName()) {
                        'MODEL_ID' => Filter\FieldAdapter::LIST,
                        default => Filter\FieldAdapter::NUMBER,
                    };
                    $fieldData['partial'] = $field->getName() === 'MODEL_ID';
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

    public function prepareFieldData($fieldID): array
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
        return [];
    }
}