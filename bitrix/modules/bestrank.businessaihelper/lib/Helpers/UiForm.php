<?php

namespace Bestrank\BusinessAiHelper\Helpers;

use Bitrix\Main;
use Bitrix\Main\Page\Asset;

abstract class UiForm
{
    protected ?array $documentData = null;

    public function __construct(
            protected int $elementId = 0,
            protected array $params = [],
    ) {}

    abstract public function getTableClass(): string;
    abstract public function getDefaultTitle(): string;

    public function getDefaultResult():array {
        return [
            'ID' => $this->elementId,
            'TITLE' => $this->getTitle(),
            'ENTITY_ID' => $this->elementId,
            'ENTITY_FIELDS' => [],
            'ENTITY_CONFIG' => [],
            'ENTITY_DATA' => [],
            'ENTITY_CONTROLLERS' => [],
            'INITIAL_MODE' => 'view',
            'ERROR_MESSAGES' => [],
        ];
    }

    public function getTitle(): string
    {
        $documentData = $this->getDocumentData();
        if (!empty($documentData['TITLE'])) {
            return $documentData['TITLE'];
        }
        return $this->getDefaultTitle();
    }

    public function getPreparedFormData(): array
    {
        return [
            'ENTITY_FIELDS' => $this->getEntityFields(),
            'ENTITY_CONFIG' => $this->getEntityConfig(),
            'ENTITY_DATA' => $this->convertEntityDataToForm($this->getEntityData()),
            'ENTITY_CONTROLLERS' => $this->getEntityControllers(),
            'INITIAL_MODE' => $this->getInitialMode(),
        ];
    }

    abstract public function getEntityFields(): array;

    abstract public function getEntityConfig(): array;

    abstract public function getEntityData(bool $reload = false): array;

    public function getEntityControllers(): array
    {
        return [];
    }

    public function getInitialMode(): string
    {
        return $this->elementId > 0 ? 'view' : 'edit';
    }

    public function getFields(): array
    {
        $fields = [];
        foreach ($this->getTableClass()::getMap() as $field) {
            $fields[$field->getName()] = $field->getTitle();
        }
        return $fields;
    }

    public function getDocumentData(bool $reload = false): array
    {
        if (is_null($this->documentData) || $reload) {
            $this->documentData = [];
            if ($this->elementId > 0) {
                $this->documentData = $this->getTableClass()::query()
                    ->where('ID', $this->elementId)
                    ->setSelect(['*'])
                    ->fetch();
            }
        }
        return $this->documentData;
    }

    public static function bindAnchors(): void
    {
        $sidePanelOptions = static::getSidePanelOptions();
        ob_start();
        ?>
        <script>
            BX.ready(function () {
                BX.SidePanel.Instance.bindAnchors({
                    rules: [
                        {
                            condition: [new RegExp("<?=static::getPath()?>" + "\\?ID=([0-9]+)")],
                            options: <?=Main\Web\Json::encode($sidePanelOptions);?>
                        },
                    ]
                });
            })
        </script>
        <?php
        Asset::getInstance()->addString(ob_get_clean());
    }

    abstract public static function getPath(): string;

    abstract public static function getSidePanelOptions(): array;

    public function convertEntityDataToForm(array $entityData = []): array
    {
        foreach ($entityData as &$datum) {
            if (is_bool($datum)) {
                $datum = $datum ? 'Y' : 'N';
            }
        }
        return $entityData;
    }


    public static function getInputName(array $params): string
    {
        TrimArr($params);
        return implode('___', $params);
    }

    public static function parseFormData(array $inputData = []): array
    {
        $result = [];
        foreach ($inputData as $key => $value) {
            if ($value === 'Y') {
                $value = true;
            } elseif ($value === 'N') {
                $value = false;
            }
            if (strpos($key, '___') !== false) {
                $keyParts = explode('___', $key);
                $current = &$result;
                foreach ($keyParts as $i => $part) {
                    if ($i === count($keyParts) - 1) {
                        $current[$part] = $value;
                    } else {
                        if (!isset($current[$part]) || !is_array($current[$part])) {
                            $current[$part] = [];
                        }
                        $current = &$current[$part];
                    }
                }
                unset($current);
            } else {
                $result[$key] = $value;
            }
        }
        return $result;
    }

    public static function flattenArray($array, $prefix = '')
    {
        $result = [];

        foreach ($array as $key => $value) {
            $newKey = $prefix ? $prefix . "___" . $key : $key;
            if (is_array($value)) {
                $result = array_merge($result, self::flattenArray($value, $newKey));
            } else {
                $result[$newKey] = $value;
            }
        }
        return $result;
    }

    public static function filterEmptyElements($input){
        foreach ($input as &$value){
            if (is_array($value)){
                $value = self::filterEmptyElements($value);
            }
        }
        return array_filter($input, function ($value){return $value!=="";});
    }
}