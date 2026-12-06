<?php



namespace Despi\Aiconnector\AdminApp\Actions;

use Despi\Aiconnector\Main\Services\Module\LangMsg;
use Despi\Aiconnector\Main\Enum\EntityRunState;
use Despi\Aiconnector\Main\Enum\EntityType;
use Despi\Aiconnector\Main\Enum\IblockFieldTypes;
use Despi\Aiconnector\Main\Enum\ProviderType;
use Despi\Aiconnector\Main\Enum\RetryStrategy;
use Despi\Aiconnector\Main\Enum\StepRunStatus;
use Despi\Aiconnector\Main\Enum\StepType;
use Despi\Aiconnector\Main\Enum\TaskStatus;
use Despi\Aiconnector\Main\Enum\ValidationFailAction;
use Despi\Aiconnector\Main\Enum\WriteMode;
use Despi\Aiconnector\Main\Postprocessor\PostprocessorFactory;

class EnumActions
{
    public const ACTION_MAP = [
        'getEntityTypes' => [
            'params' => []
        ],
        'getIblockFieldTypes' => [
            'params' => []
        ],
        'getProviderTypes' => [
            'params' => []
        ],
        'getRetryStrategies' => [
            'params' => []
        ],
        'getStepTypes' => [
            'params' => []
        ],
        'getTaskStatuses' => [
            'params' => []
        ],
        'getValidationFailActions' => [
            'params' => []
        ],
        'getWriteModes' => [
            'params' => []
        ],
        'getPostprocessorTypes' => [
            'params' => []
        ],
        'getEntityRunStates' => [
            'params' => []
        ],
        'getStepRunStatuses' => [
            'params' => []
        ],
    ];

    


    public function getEntityTypes(): array
    {
        return self::build(EntityType::class, 'ENTITY_TYPE', [EntityType::IblockElement->value, EntityType::IblockSection->value]);
    }

    


    public function getIblockFieldTypes(): array
    {
        return self::build(IblockFieldTypes::class, 'IBLOCK_FIELD_TYPES');
    }

    


    public function getProviderTypes(): array
    {
        return self::build(ProviderType::class, 'PROVIDER_TYPE');
    }

    


    public function getRetryStrategies(): array
    {
        return self::build(RetryStrategy::class, 'RETRY_STRATEGY');
    }

    


    public function getStepTypes(): array
    {
        return self::build(StepType::class, 'STEP_TYPE');
    }

    


    public function getTaskStatuses(): array
    {
        return self::build(TaskStatus::class, 'TASK_STATUS');
    }

    


    public function getValidationFailActions(): array
    {
        return self::build(ValidationFailAction::class, 'VALIDATION_FAIL_ACTION');
    }

    


    public function getWriteModes(): array
    {
        return self::build(WriteMode::class, 'WRITE_MODE');
    }

    




    public function getEntityRunStates(): array
    {
        return self::build(EntityRunState::class, 'ENTITY_RUN_STATE');
    }

    




    public function getStepRunStatuses(): array
    {
        return self::build(StepRunStatus::class, 'STEP_RUN_STATUS');
    }

    








    public function getPostprocessorTypes(): array
    {
        $enums = [];
        foreach (PostprocessorFactory::knownTypes() as $type) {
            $enums[] = [
                'id' => $type,
                'name' => LangMsg::get(
                    'POSTPROCESSOR_TYPE_' . strtoupper($type),
                    [],
                    $type,
                ),
            ];
        }
        return ['enums' => $enums];
    }

    




    private static function build(string $enumClass, string $langPrefix, array $filter = []): array
    {
        $enums = [];
        foreach ($enumClass::cases() as $case) {

            if (!empty($filter) && !in_array($case->value, $filter, true)) {
                continue;
            }

            $value = (string)$case->value;
            $enums[] = [
                'id' => $value,
                'name' => LangMsg::get(
                    $langPrefix . '_' . strtoupper($value),
                    [],
                    $case->name,
                ),
            ];
        }

        return ['enums' => $enums];
    }
}
