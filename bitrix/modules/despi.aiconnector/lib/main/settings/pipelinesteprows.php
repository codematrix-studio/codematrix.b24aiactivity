<?php



namespace Despi\Aiconnector\Main\Settings;

use Despi\Aiconnector\Main\Dto\StepConfig;
use Despi\Aiconnector\Main\Services\Module\LangMsg;
use Despi\Aiconnector\Main\Validator\ValidatorFactory;

class PipelineStepRows
{
    
    public const STATIC_IMAGES_KEY = StepConfig::STATIC_IMAGES_ROW_KEY;

    








    public static function describeAllRows(array $raw): array
    {
        $described = [];
        $order = 0;
        foreach (self::extractRows($raw) as $row) {
            $order++;
            $active = !(array_key_exists('active', $row) && !self::isActive($row['active']));
            $described[] = [
                'order' => $order,
                'active' => $active,
                'row' => $row,
            ];
        }

        return $described;
    }

    







    public static function findInvalidPattern(array $raw): ?string
    {
        foreach (self::describeAllRows($raw) as $described) {
            $row = $described['row'];
            $problem = ValidatorFactory::findInvalidPattern(self::parseStepRules($row['validators_json'] ?? null));
            if ($problem === null) {
                continue;
            }

            $name = is_string($row['name'] ?? null) ? trim((string)$row['name']) : '';
            if ($name === '') {
                $name = LangMsg::get('PIPELINE_STEPS_PARSER_DEFAULT_NAME', ['#ORDER#' => (string)$described['order']]);
            }

            return LangMsg::get('PIPELINE_STEPS_PARSER_INVALID_PATTERN', [
                '#STEP#' => (string)$described['order'],
                '#NAME#' => $name,
                '#ERROR#' => $problem,
            ]);
        }

        return null;
    }

    





    public static function extractRows(array $raw): array
    {
        $complex = $raw['complex_value'] ?? null;
        if (is_array($complex)) {
            $rows = [];
            foreach ($complex as $item) {
                if (!is_array($item)) {
                    continue;
                }
                $value = $item['value'] ?? $item;
                if (is_array($value)) {
                    
                    $rows[] = $value;
                }
            }
            return $rows;
        }

        $rows = [];
        foreach ($raw as $item) {
            if (is_array($item)) {
                $value = $item['value'] ?? $item;
                if (is_array($value)) {
                    
                    $rows[] = $value;
                }
            }
        }
        return $rows;
    }

    



    public static function isActive(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }
        if (is_int($value)) {
            return $value !== 0;
        }
        if (is_string($value)) {
            $normalized = strtolower(trim($value));
            return !in_array($normalized, ['false', '0', 'no', 'off', ''], true);
        }
        return true;
    }

    




    public static function parseStepRules(mixed $json): array
    {
        if (!is_string($json) || $json === '') {
            return [];
        }

        try {
            $decoded = json_decode($json, true, 16, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return [];
        }

        if (!is_array($decoded)) {
            return [];
        }

        $result = [];
        foreach ($decoded as $item) {
            if (!is_array($item)) {
                continue;
            }
            $type = $item['type'] ?? null;
            if (!is_string($type) || $type === '') {
                continue;
            }
            $params = $item['params'] ?? [];
            if (!is_array($params)) {
                $params = [];
            }
            
            $result[] = ['type' => $type, 'params' => $params];
        }

        return $result;
    }
}
