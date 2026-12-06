<?php



namespace Despi\Aiconnector\AdminApp\Actions;

use Despi\Aiconnector\Core\Profiles\ProfileManager;
use Despi\Aiconnector\Main\Enum\EntityType;
use Despi\Aiconnector\Main\Enum\IblockFieldTypes;
use Despi\Aiconnector\Main\Iblock\Element\ElementReader;
use Despi\Aiconnector\Main\Iblock\Element\PropertyRegistry;
use Despi\Aiconnector\Main\Iblock\Element\SeoFields as ElementSeoFields;
use Despi\Aiconnector\Main\Iblock\Element\StandardFields as ElementStandardFields;
use Despi\Aiconnector\Main\Iblock\FieldDescriptor;
use Despi\Aiconnector\Main\Iblock\Section\SectionReader;
use Despi\Aiconnector\Main\Iblock\Section\SeoFields as SectionSeoFields;
use Despi\Aiconnector\Main\Iblock\Section\StandardFields as SectionStandardFields;
use Despi\Aiconnector\Main\Iblock\Section\UserFieldRegistry;
use Despi\Aiconnector\Main\Iblock\ValueFormatter;
use Despi\Aiconnector\Main\Pipeline\PipelineStepsParser;
use Despi\Aiconnector\Main\Prompt\PromptPlaceholderRegistry;
use Despi\Aiconnector\Main\Prompt\PromptReconstructor;
use Despi\Aiconnector\Main\Iblock\DataSourceService;
use Despi\Aiconnector\Main\Services\Module\LangMsg;
use Despi\Aiconnector\Main\Storage\Orm\PipelineResultTable;
use Despi\Aiconnector\Main\Storage\PipelineStepConfigStorage;

class PromptActions
{
    public const ACTION_MAP = [
        'getProfilePlaceholders' => [
            'params' => [
                'profileId' => 'int',
            ],
        ],
        'reconstructResultPrompts' => [
            'params' => [
                'profileId' => 'int',
                'pipelineResultId' => 'int',
            ],
        ],
    ];

    private const SECTION_KEYS = ['ID', 'NAME', 'CODE'];


    




























    public function getProfilePlaceholders(): array
    {
        $profileId = ProfileManager::getInstance()->getProfileId();
        unset($profileId);

        $service = new DataSourceService();
        $entityType = $service->resolveEntityType();
        $iblockId = $service->resolveEntitySourceId();

        return [
            'schemas' => PromptPlaceholderRegistry::getSchemas(),
            'fields' => $this->collectFields($entityType),
            'seo' => $this->collectSeoFields($entityType),
            'properties' => $this->collectProperties($entityType, $iblockId),
            'userfields' => $this->collectUserFields($entityType, $iblockId),
            'sections' => $this->collectSections(),
            'steps' => $this->collectSteps(),
        ];
    }

    




















    public function reconstructResultPrompts(int $pipelineResultId): array
    {
        try {
            if ($pipelineResultId <= 0) {
                return [
                    'success' => false,
                    'error' => LangMsg::get('PROMPT_ACTIONS_RECONSTRUCT_RESULT_NOT_FOUND', ['#ID#' => $pipelineResultId]),
                ];
            }

            $profileId = ProfileManager::getInstance()->getProfileId();

            $resultRow = PipelineResultTable::getList([
                'filter' => [
                    '=ID' => $pipelineResultId,
                    '=PROFILE_ID' => $profileId,
                ],
                'select' => ['ID', 'STEP_INDEX', 'PIPELINE_STEP_CONFIG_ID', 'INPUT_TEMPLATE'],
                'limit' => 1,
            ])->fetch();

            if (!is_array($resultRow)) {
                return [
                    'success' => false,
                    'error' => LangMsg::get('PROMPT_ACTIONS_RECONSTRUCT_RESULT_NOT_FOUND', ['#ID#' => $pipelineResultId]),
                ];
            }

            $stepConfigId = isset($resultRow['PIPELINE_STEP_CONFIG_ID']) && is_numeric($resultRow['PIPELINE_STEP_CONFIG_ID'])
                ? (int) $resultRow['PIPELINE_STEP_CONFIG_ID']
                : 0;

            $configRow = (new PipelineStepConfigStorage())->getById($stepConfigId);
            if ($configRow === null) {
                return [
                    'success' => false,
                    'error' => LangMsg::get('PROMPT_ACTIONS_RECONSTRUCT_CONFIG_NOT_FOUND'),
                ];
            }

            $userTemplate = isset($configRow['USER_PROMPT']) && is_string($configRow['USER_PROMPT'])
                ? $configRow['USER_PROMPT']
                : '';
            $systemTemplate = isset($configRow['SYSTEM_PROMPT']) && is_string($configRow['SYSTEM_PROMPT'])
                ? $configRow['SYSTEM_PROMPT']
                : '';

            $rawMap = isset($resultRow['INPUT_TEMPLATE']) && is_string($resultRow['INPUT_TEMPLATE'])
                ? $resultRow['INPUT_TEMPLATE']
                : '';
            $map = $this->decodeMap($rawMap);

            $reconstructor = new PromptReconstructor();

            $stepIndex = isset($resultRow['STEP_INDEX']) && is_numeric($resultRow['STEP_INDEX'])
                ? (int) $resultRow['STEP_INDEX']
                : 0;

            return [
                'success' => true,
                'pipeline_result_id' => $pipelineResultId,
                'pipeline_step_config_id' => $stepConfigId,
                'step_index' => $stepIndex,
                'placeholders_map' => $map,
                'user' => [
                    'template' => $userTemplate,
                    'rendered' => $reconstructor->reconstruct($userTemplate, $map),
                ],
                'system' => [
                    'template' => $systemTemplate,
                    'rendered' => $reconstructor->reconstruct($systemTemplate, $map),
                ],
            ];
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'error' => LangMsg::get('PROMPT_ACTIONS_RECONSTRUCT_FATAL_ERROR', ['#MESSAGE#' => $e->getMessage()]),
            ];
        }
    }

    





    private function decodeMap(string $raw): array
    {
        if ($raw === '') {
            return [];
        }
        try {
            $decoded = json_decode($raw, true, 16, JSON_THROW_ON_ERROR);
        } catch (\Throwable) {
            return [];
        }
        if (!is_array($decoded)) {
            return [];
        }
        $result = [];
        foreach ($decoded as $key => $value) {
            if (!is_string($key)) {
                continue;
            }
            $result[$key] = is_scalar($value) ? (string) $value : '';
        }
        return $result;
    }

    


    private function collectFields(EntityType $entityType): array
    {
        $descriptors = $entityType === EntityType::IblockSection
            ? array_values(array_filter(
                SectionStandardFields::all(),
                static fn(FieldDescriptor $d): bool => $d->isFile === false,
            ))
            : ElementStandardFields::all();

        $result = [];
        foreach ($descriptors as $descriptor) {
            $key = $descriptor->id;
            $result[] = [
                'key' => $key,
                'name' => $descriptor->name,
                'type' => $descriptor->type->value,
                'syntax' => '{{field:' . $key . '}}',
            ];
        }
        return $result;
    }

    


    private function collectSeoFields(EntityType $entityType): array
    {
        $descriptors = match ($entityType) {
            EntityType::IblockElement => ElementSeoFields::all(),
            EntityType::IblockSection => SectionSeoFields::all(),
            default => [],
        };

        $result = [];
        foreach ($descriptors as $descriptor) {
            $key = $descriptor->id;
            $result[] = [
                'key' => $key,
                'name' => $descriptor->name,
                'type' => $descriptor->type->value,
                'syntax' => '{{seo:' . $key . '}}',
            ];
        }
        return $result;
    }

    






    private function collectProperties(EntityType $entityType, int $iblockId): array
    {
        if ($entityType !== EntityType::IblockElement) {
            return [];
        }
        if ($iblockId <= 0) {
            return [];
        }

        $reader = new ElementReader();
        $registry = new PropertyRegistry();
        $result = [];
        foreach ($registry->getProperties($iblockId) as $prop) {
            $id = ValueFormatter::asInt($prop['ID'] ?? null);
            if ($id <= 0) {
                continue;
            }
            $code = ValueFormatter::asString($prop['CODE'] ?? null);
            $type = $reader->resolvePropertyType($prop) ?? IblockFieldTypes::String;
            $multiple = ValueFormatter::asString($prop['MULTIPLE'] ?? null, 'N') === 'Y';
            $name = ValueFormatter::asString($prop['NAME'] ?? null);
            $result[] = [
                'id' => $id,
                'code' => $code,
                'name' => $name,
                'type' => $type->value,
                'multiple' => $multiple,
                'syntax' => '{{property:' . $id . '}}',
            ];
        }
        return $result;
    }

    







    private function collectUserFields(EntityType $entityType, int $iblockId): array
    {
        if ($entityType !== EntityType::IblockSection) {
            return [];
        }
        if ($iblockId <= 0) {
            return [];
        }

        $registry = new UserFieldRegistry();
        $reader = new SectionReader($registry);
        $result = [];
        foreach ($registry->getUserFields($iblockId) as $name => $field) {
            $type = $reader->resolveUserFieldType($field);
            if ($type === null) {
                continue;
            }
            if ($type === IblockFieldTypes::File || $type === IblockFieldTypes::FileMultiple) {
                continue;
            }
            $multiple = ValueFormatter::asString($field['MULTIPLE'] ?? null, 'N') === 'Y';
            $id = ValueFormatter::asInt($field['ID'] ?? null);
            $ident = ValueFormatter::asString($name);
            $title = $this->extractEditFormLabel($field) ?: $ident;
            $result[] = [
                'id' => $id > 0 ? $id : $ident,
                'code' => $ident,
                'name' => $title,
                'type' => $type->value,
                'multiple' => $multiple,
                'syntax' => '{{userfield:' . $ident . '}}',
            ];
        }
        return $result;
    }

    


    private function extractEditFormLabel(array $field): ?string
    {
        $label = $field['EDIT_FORM_LABEL'] ?? null;
        if (is_array($label)) {
            $ru = $label['ru'] ?? $label['en'] ?? null;
            if (is_string($ru) && $ru !== '') {
                return $ru;
            }
            foreach ($label as $value) {
                if (is_string($value) && $value !== '') {
                    return $value;
                }
            }
            return null;
        }
        return is_string($label) && $label !== '' ? $label : null;
    }

    


    private function collectSections(): array
    {
        $result = [];
        foreach (self::SECTION_KEYS as $key) {
            $result[] = [
                'key' => $key,
                'syntax' => '{{section:' . $key . '}}',
            ];
        }
        return $result;
    }

    


    private function collectSteps(): array
    {
        $result = [];
        foreach (PipelineStepsParser::parse() as $step) {
            $result[] = [
                'order' => $step->order,
                'name' => $step->name,
                'syntax' => '{{step:' . $step->order . '}}',
            ];
        }
        return $result;
    }
}
