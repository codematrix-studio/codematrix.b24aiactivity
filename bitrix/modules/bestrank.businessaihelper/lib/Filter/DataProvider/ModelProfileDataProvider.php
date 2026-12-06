<?php

namespace Bestrank\BusinessAiHelper\Filter\DataProvider;

use Bestrank\BusinessAiHelper\Connector\Connector;
use Bestrank\BusinessAiHelper\Model\ModelProfileTable;
use Bitrix\Main\UI\Filter;

class ModelProfileDataProvider extends \Bitrix\Main\Filter\EntityDataProvider
{
    public function getSettings()
    {
        // TODO: Implement getSettings() method.
    }

    public function prepareFields()
    {
        $fields = [];

        foreach (ModelProfileTable::getMap() as $field) {
            $fieldData = [
                "name" => $field->getTitle(),
                "default" => true,
            ];

            if ($field->getName() === 'SETTINGS') {
                continue;
            }

            switch (get_class($field)) {
                case \Bitrix\Main\ORM\Fields\IntegerField::class:
                    $fieldData['type'] = Filter\FieldAdapter::NUMBER;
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
        if ($fieldID === 'PROVIDER') {
            return [
                'params' => ['multiple' => true],
                'items' => Connector::getAvailableProviders(),
            ];
        }
    }
}