<?php
namespace Mitup\Ai\Service\TaskProcessor;

use Mitup\Ai\Service\ModalGenerations;
use Mitup\Ai\Helper\LogHelper;
use Mitup\Ai\Orm\ModalTasksElementTable;
use Bitrix\Main\Localization\Loc;

Loc::loadMessages(__FILE__);

class GenerationStarter
{
    /**
     * Starts generation via API
     * @param string $model Model for generation
     * @param string $prompt Prompt (template)
     * @param array $sourceResults Source results for substitution
     * @param string $resultType Result type ('text' or 'image')
     * @param int $taskId Task ID in ModalTasksElementTable
     * @param int $elementId Element/section ID
     * @param string $type Type (E or S)
     * @return array ['success' => bool, 'apiTaskId' => string|null, 'error' => string|null]
     */
    public static function startGeneration(
        string $model,
        string $prompt,
        array $sourceResults,
        string $resultType,
        int $taskId,
        int $elementId,
        string $type,
        array $aiUserOptions = []
    ): array {
        $label = $prompt;
        
        foreach ($sourceResults as $sourceField => $sourceValue) {
            if (is_array($sourceValue)) {
                $sourceValueStr = !empty($sourceValue) ? implode(', ', array_map('trim', array_filter($sourceValue))) : '';
            } else {
                $sourceValueStr = (string)$sourceValue;
            }
            $label = str_replace('{{' . $sourceField . '}}', $sourceValueStr, $label);
        }
        
        $respFmt = ($resultType === 'image') ? 'b64_json' : 'out_text';
        $genType = ($resultType === 'image') ? 'out_image' : 'out_text';
        
        $apiTaskId = ModalGenerations::startGenerationTask($model, $label, $genType, $respFmt, $aiUserOptions);

        $currentRow = ModalTasksElementTable::getById($taskId)->fetch();
        if (!$currentRow || (int)($currentRow['STATUS_ID'] ?? -1) !== 0) {
            return ['success' => false, 'apiTaskId' => null, 'error' => null];
        }
        
        if ($apiTaskId) {
            ModalTasksElementTable::update($taskId, [
                "STATUS_ID" => 1,
                "API_TASK_ID" => $apiTaskId
            ]);
            return ['success' => true, 'apiTaskId' => $apiTaskId, 'error' => null];
        } else {
            $errors = ModalGenerations::getErrors();
            $errorText = !empty($errors) ? (is_array($errors) ? reset($errors) : (string)$errors) : Loc::getMessage('MITUP_AI_MODAL_ERROR_API_ERROR');
            LogHelper::writeLog("[MitupAI.GenerationStarter] Failed to create API_TASK_ID for task ID={$taskId}, model={$model}, error: " . $errorText);
            ModalTasksElementTable::update($taskId, [
                "STATUS_ID" => 3,
                "ERROR" => $errorText
            ]);
            return ['success' => false, 'apiTaskId' => null, 'error' => $errorText];
        }
    }
}
