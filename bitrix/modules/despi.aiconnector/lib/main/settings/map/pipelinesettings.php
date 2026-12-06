<?php



namespace Despi\Aiconnector\Main\Settings\Map;

use Despi\Aiconnector\Main\Settings\SettingsState;

class PipelineSettings
{
    




    public static function getPipelineSteps(): array
    {
        $val = SettingsState::getInstance()->getValue('PIPELINE_PIPELINE_STEPS', []);
        return is_array($val) ? $val : [];
    }
}
