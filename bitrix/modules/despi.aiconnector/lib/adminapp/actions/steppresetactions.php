<?php



namespace Despi\Aiconnector\AdminApp\Actions;

use Despi\Aiconnector\Core\Debug\Loger;
use Despi\Aiconnector\Main\Services\Module\LangMsg;
use Despi\Aiconnector\Main\StepPreset\StepPreset;
use Despi\Aiconnector\Main\StepPreset\StepPresetCustom;
use Despi\Aiconnector\Main\StepPreset\StepPresetCustomRepo;
use Despi\Aiconnector\Main\StepPreset\StepPresetException;
use Despi\Aiconnector\Main\StepPreset\StepPresetRegistry;




class StepPresetActions
{
    public const ACTION_MAP = [
        'getStepPresets' => [
            'params' => [],
        ],
        'saveStepPreset' => [
            'params' => [
                'name' => 'string',
                'description' => 'string',
                'step' => 'array',
            ],
        ],
        'deleteStepPreset' => [
            'params' => [
                'id' => 'int',
            ],
        ],
    ];

    


    public function getStepPresets(): array
    {
        $presets = [];
        foreach (StepPresetRegistry::allWithCustom() as $preset) {
            $presets[] = $preset->toArray();
        }
        return ['presets' => $presets];
    }

    



    public function saveStepPreset(string $name = '', string $description = '', array $step = []): array
    {
        try {
            $preset = (new StepPresetCustomRepo())->create($name, $description, $step);
        } catch (StepPresetException $e) {
            return ['success' => false, 'error' => $this->reasonMessage($e, 'STEP_PRESET_ACTIONS_SAVE_FAILED')];
        } catch (\Throwable $e) {
            $this->logException('STEP_PRESET_ACTIONS_LOG_HEAD_SAVE', $e);
            return ['success' => false, 'error' => LangMsg::get('STEP_PRESET_ACTIONS_SAVE_FAILED')];
        }

        return ['success' => true, 'preset' => $preset->toArray()];
    }

    


    public function deleteStepPreset(int $id = 0): array
    {
        try {
            (new StepPresetCustomRepo())->delete($id);
        } catch (StepPresetException $e) {
            return ['success' => false, 'error' => $this->reasonMessage($e, 'STEP_PRESET_ACTIONS_DELETE_FAILED')];
        } catch (\Throwable $e) {
            $this->logException('STEP_PRESET_ACTIONS_LOG_HEAD_DELETE', $e);
            return ['success' => false, 'error' => LangMsg::get('STEP_PRESET_ACTIONS_DELETE_FAILED')];
        }

        return ['success' => true];
    }

    


    private function reasonMessage(StepPresetException $e, string $fallbackKey): string
    {
        return match ($e->reason) {
            StepPresetException::TYPE_UNSUPPORTED => LangMsg::get('STEP_PRESET_ACTIONS_TYPE_UNSUPPORTED'),
            StepPresetException::NAME_EMPTY => LangMsg::get('STEP_PRESET_ACTIONS_NAME_EMPTY'),
            StepPresetException::LIMIT => LangMsg::get(
                'STEP_PRESET_ACTIONS_LIMIT',
                ['#LIMIT#' => (string)StepPresetCustom::LIMIT],
            ),
            StepPresetException::NOT_FOUND => LangMsg::get('STEP_PRESET_ACTIONS_NOT_FOUND'),
            default => LangMsg::get($fallbackKey),
        };
    }

    



    private function logException(string $headKey, \Throwable $e): void
    {
        try {
            $logger = new Loger();
            $logger->addErrorMessage(LangMsg::get('STEP_PRESET_ACTIONS_LOG_EXCEPTION', [
                '#CLASS#' => $e::class,
                '#MESSAGE#' => $e->getMessage(),
                '#FILE#' => $e->getFile(),
                '#LINE#' => (string)$e->getLine(),
            ]));
            $logger->addErrorMessage($e->getTraceAsString());
            $logger->exportLog(LangMsg::get($headKey));
        } catch (\Throwable) {
            
        }
    }
}
