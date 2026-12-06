<?php



namespace Despi\Aiconnector\Main\Prompt\StepAssistant;

use Despi\Aiconnector\Main\Dto\ModelInfo;
use Despi\Aiconnector\Main\Provider\Image\ImageParamDescriptor;
use Despi\Aiconnector\Main\Services\Module\LangMsg;





final class StepImagePatchSanitizer
{
    
    public const KEYS = ['model_override', 'image_count', 'image_params_json'];

    private const STRING_MAX_LENGTH = 200;

    






    public static function split(array $rawPatch, bool $imageStep): array
    {
        if (!$imageStep) {
            return [[], $rawPatch];
        }

        $image = [];
        $rest = [];
        foreach ($rawPatch as $rawKey => $value) {
            $key = trim((string) $rawKey);
            if (in_array($key, self::KEYS, true)) {
                $image[$key] = $value;
            } else {
                $rest[$rawKey] = $value;
            }
        }

        return [$image, $rest];
    }

    





    public function clean(array $raw, ?StepAssistantImageCatalog $catalog, array $currentStep): array
    {
        $catalog ??= new StepAssistantImageCatalog();
        $result = ['patch' => [], 'rejected' => []];
        $override = is_string($currentStep['model_override'] ?? null) ? trim($currentStep['model_override']) : '';

        if (array_key_exists('model_override', $raw)) {
            $error = null;
            $model = $this->model($raw['model_override'], $catalog, $error);
            if ($model === null) {
                $result['rejected']['model_override'] = $error ?? self::invalid($raw['model_override']);
            } else {
                $result['patch']['model_override'] = $model;
                $override = $model;
            }
        }

        $modelId = $catalog->effectiveModel($override);
        $info = $catalog->find($modelId);
        if (array_key_exists('image_count', $raw)) {
            $this->count($raw['image_count'], $info, $modelId, $result);
        }
        if (array_key_exists('image_params_json', $raw)) {
            $this->params($raw['image_params_json'], $info, $modelId, $result);
        }

        return $result;
    }

    


    private function model(mixed $value, StepAssistantImageCatalog $catalog, ?string &$error): ?string
    {
        $id = is_string($value) ? trim($value) : null;
        if ($id === null || $id === '') {
            return $id;
        }

        $error = match (true) {
            !$catalog->supported => LangMsg::get('STEP_ASSISTANT_REJECT_IMAGE_UNSUPPORTED'),
            $catalog->models === null => LangMsg::get('STEP_ASSISTANT_REJECT_IMAGE_CATALOG_UNAVAILABLE'),
            default => LangMsg::get('STEP_ASSISTANT_REJECT_IMAGE_MODEL_UNKNOWN', ['#VALUE#' => StepPatchSanitizer::preview($id)]),
        };

        return $catalog->find($id)?->id;
    }

    





    private function count(mixed $value, ?ModelInfo $info, string $modelId, array &$result): void
    {
        $count = self::toInt($value);
        if ($count === null) {
            $result['rejected']['image_count'] = self::invalid($value);
            return;
        }

        $count = max(1, $count);
        $max = $info !== null ? StepAssistantImageCatalog::outputLimit($info) : 1;
        if ($max !== null && $count > $max) {
            $result['rejected']['image_count'] = LangMsg::get('STEP_ASSISTANT_REJECT_IMAGE_COUNT_LIMIT', [
                '#VALUE#' => (string) $count,
                '#MAX#' => (string) $max,
                '#MODEL#' => $modelId !== '' ? $modelId : '-',
            ]);
            return;
        }

        $result['patch']['image_count'] = $count;
    }

    




    private function params(mixed $value, ?ModelInfo $info, string $modelId, array &$result): void
    {
        $params = self::decodeObject($value);
        if ($params === null) {
            $result['rejected']['image_params_json'] = self::invalid($value);
            return;
        }

        $dropped = [];
        $clean = $info !== null ? $this->byModel($params, $info, $dropped) : $this->scalars($params, $dropped);
        $result['patch']['image_params_json'] = $clean === []
            ? '{}'
            : json_encode($clean, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        if ($dropped !== []) {
            $result['rejected']['image_params_json'] = LangMsg::get('STEP_ASSISTANT_REJECT_IMAGE_PARAMS_DROPPED', [
                '#PARAMS#' => StepPatchSanitizer::preview(implode(', ', $dropped)),
                '#MODEL#' => $modelId !== '' ? $modelId : '-',
            ]);
        }
    }

    






    private function byModel(array $params, ModelInfo $info, array &$dropped): array
    {
        $descriptors = array_column(StepAssistantImageCatalog::stepParams($info), null, 'key');

        $clean = [];
        foreach ($params as $key => $value) {
            if ($value === null || $value === '') {
                continue;
            }
            if (!isset($descriptors[$key])) {
                $dropped[] = $key;
                continue;
            }
            $normalized = $this->value($value, $descriptors[$key]);
            if ($normalized === null) {
                $dropped[] = $key . '=' . self::scalarText($value);
                continue;
            }
            $clean[$key] = $normalized;
        }

        return $clean;
    }

    




    private function value(mixed $value, array $descriptor): string|int|bool|null
    {
        return match ($descriptor['type']) {
            ImageParamDescriptor::TYPE_ENUM => self::enumValue($value, $descriptor['values']),
            ImageParamDescriptor::TYPE_INT => self::intValue($value, $descriptor['min'], $descriptor['max']),
            ImageParamDescriptor::TYPE_BOOL => self::boolValue($value),
            default => self::stringValue($value),
        };
    }

    






    private function scalars(array $params, array &$dropped): array
    {
        $clean = [];
        foreach ($params as $key => $value) {
            if ($value === null || $value === '') {
                continue;
            }
            if (!is_scalar($value)) {
                $dropped[] = $key;
                continue;
            }
            $clean[$key] = is_string($value) ? self::stringValue($value) : $value;
        }

        return $clean;
    }

    


    private static function enumValue(mixed $value, array $values): ?string
    {
        if (!is_string($value) && !is_int($value) && !is_float($value)) {
            return null;
        }
        $text = trim((string) $value);
        foreach ($values as $allowed) {
            if (strcasecmp($allowed, $text) === 0) {
                return $allowed;
            }
        }

        return null;
    }

    private static function intValue(mixed $value, ?int $min, ?int $max): ?int
    {
        $int = self::toInt($value);
        if ($int === null || ($min !== null && $int < $min) || ($max !== null && $int > $max)) {
            return null;
        }

        return $int;
    }

    private static function boolValue(mixed $value): ?bool
    {
        if (is_bool($value)) {
            return $value;
        }
        $text = is_scalar($value) ? strtolower(trim((string) $value)) : '';

        return match ($text) {
            '1', 'true', 'y', 'yes' => true,
            '0', 'false', 'n', 'no' => false,
            default => null,
        };
    }

    private static function stringValue(mixed $value): ?string
    {
        return is_scalar($value) && !is_bool($value) ? mb_substr(trim((string) $value), 0, self::STRING_MAX_LENGTH) : null;
    }

    


    private static function toInt(mixed $value): ?int
    {
        if (is_float($value) && is_finite($value) && floor($value) === $value) {
            return (int) $value;
        }
        if (is_string($value) && preg_match('/^\s*-?\d+\s*$/', $value)) {
            return (int) trim($value);
        }

        return is_int($value) ? $value : null;
    }

    




    private static function decodeObject(mixed $value): ?array
    {
        if (is_string($value)) {
            $value = trim($value) === '' ? [] : json_decode($value, true);
        }
        if (!is_array($value) || ($value !== [] && array_is_list($value))) {
            return null;
        }

        return array_filter($value, static fn (mixed $key): bool => is_string($key), ARRAY_FILTER_USE_KEY);
    }

    private static function scalarText(mixed $value): string
    {
        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }

        return is_scalar($value) ? (string) $value : '…';
    }

    private static function invalid(mixed $value): string
    {
        return LangMsg::get('STEP_ASSISTANT_REJECT_INVALID_VALUE', ['#VALUE#' => StepPatchSanitizer::preview($value)]);
    }
}
