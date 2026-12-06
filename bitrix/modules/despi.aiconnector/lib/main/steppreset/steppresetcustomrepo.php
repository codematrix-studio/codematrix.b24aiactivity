<?php



namespace Despi\Aiconnector\Main\StepPreset;

use Bitrix\Main\SystemException;
use Bitrix\Main\Type\DateTime;
use Despi\Aiconnector\Main\Services\Module\LangMsg;

final class StepPresetCustomRepo
{
    




    public function listPresets(): array
    {
        $rows = StepPresetTable::getList([
            'select' => ['ID', 'NAME', 'DESCRIPTION', 'TEMPLATE', 'TARGET_FIELD'],
            'order' => ['ID' => 'ASC'],
        ])->fetchAll();

        $presets = [];
        foreach ($rows as $row) {
            $preset = StepPresetCustom::fromRow($row);
            if ($preset !== null) {
                $presets[] = $preset;
            }
        }
        return $presets;
    }

    public function findPreset(int $recordId): ?StepPreset
    {
        if ($recordId <= 0) {
            return null;
        }
        $row = StepPresetTable::getById($recordId)->fetch();
        return is_array($row) ? StepPresetCustom::fromRow($row) : null;
    }

    public function count(): int
    {
        return (int)StepPresetTable::getCount();
    }

    






    public function create(string $name, string $description, array $step): StepPreset
    {
        $name = StepPresetCustom::normalizeName($name);
        $description = StepPresetCustom::normalizeDescription($description);
        $template = StepPresetCustom::normalizeTemplate($step);
        $targetField = StepPresetCustom::targetField($step);

        if ($this->count() >= StepPresetCustom::LIMIT) {
            throw new StepPresetException(StepPresetException::LIMIT);
        }

        $now = new DateTime();
        $result = StepPresetTable::add([
            'NAME' => $name,
            'DESCRIPTION' => $description,
            'TEMPLATE' => json_encode($template, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            'TARGET_FIELD' => $targetField,
            'CREATED_AT' => $now,
            'UPDATED_AT' => $now,
        ]);
        if (!$result->isSuccess()) {
            throw new SystemException(LangMsg::get(
                'STEP_PRESET_CUSTOM_REPO_ADD_ERROR',
                ['#MESSAGE#' => implode(', ', $result->getErrorMessages())],
            ));
        }

        $newId = $result->getId();
        $newId = is_numeric($newId) ? (int)$newId : 0;
        $preset = $this->findPreset($newId);
        if ($preset === null) {
            throw new SystemException(LangMsg::get(
                'STEP_PRESET_CUSTOM_REPO_ADD_ERROR',
                ['#MESSAGE#' => (string)$newId],
            ));
        }
        return $preset;
    }

    



    public function delete(int $recordId): void
    {
        $row = $recordId > 0 ? StepPresetTable::getById($recordId)->fetch() : false;
        if (!is_array($row)) {
            throw new StepPresetException(StepPresetException::NOT_FOUND);
        }

        $result = StepPresetTable::delete($recordId);
        if (!$result->isSuccess()) {
            throw new SystemException(LangMsg::get(
                'STEP_PRESET_CUSTOM_REPO_DELETE_ERROR',
                ['#MESSAGE#' => implode(', ', $result->getErrorMessages())],
            ));
        }
    }
}
