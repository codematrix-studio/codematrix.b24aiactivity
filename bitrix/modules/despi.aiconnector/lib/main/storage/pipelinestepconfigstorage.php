<?php


namespace Despi\Aiconnector\Main\Storage;

use Bitrix\Main\Type\DateTime;
use Despi\Aiconnector\Main\Dto\StepConfig;
use Despi\Aiconnector\Main\Enum\ImageInputOverflow;
use Despi\Aiconnector\Main\Storage\Orm\PipelineStepConfigTable;

class PipelineStepConfigStorage
{
    
    private const STATIC_IMAGES_KEY = StepConfig::STATIC_IMAGES_ROW_KEY;

    
    private const CONVERT_IMAGES_KEY = 'convert_images';

    








    public function upsertByHash(int $profileId, array $rawRow, string $provider, string $model): int
    {
        $hash = self::computeHash($rawRow, $provider, $model);

        $existing = PipelineStepConfigTable::getList([
            'filter' => ['=PROFILE_ID' => $profileId, '=HASH' => $hash],
            'select' => ['ID'],
            'limit' => 1,
        ])->fetch();

        $row = $this->buildRow($profileId, $hash, $rawRow, $provider, $model);

        if (is_array($existing) && isset($existing['ID']) && is_numeric($existing['ID'])) {
            $id = (int)$existing['ID'];
            $updateRow = $row;
            unset($updateRow['PROFILE_ID'], $updateRow['HASH']);
            $updateResult = PipelineStepConfigTable::update($id, $updateRow);
            if (!$updateResult->isSuccess()) {
                throw new \RuntimeException(
                    'Failed to update pipeline step config: ' . implode(', ', $updateResult->getErrorMessages())
                );
            }
            return $id;
        }

        $row['CREATED_AT'] = new DateTime();
        $row['UPDATED_AT'] = new DateTime();

        $addResult = PipelineStepConfigTable::add($row);
        if (!$addResult->isSuccess()) {
            throw new \RuntimeException(
                'Failed to insert pipeline step config: ' . implode(', ', $addResult->getErrorMessages())
            );
        }
        return (int)$addResult->getId();
    }

    
    public function getById(int $id): ?array
    {
        if ($id <= 0) {
            return null;
        }
        $row = PipelineStepConfigTable::getById($id)->fetch();
        if (!is_array($row)) {
            return null;
        }
        if (isset($row['CREATED_AT']) && $row['CREATED_AT'] instanceof DateTime) {
            $row['CREATED_AT'] = $row['CREATED_AT']->toString();
        }
        if (isset($row['UPDATED_AT']) && $row['UPDATED_AT'] instanceof DateTime) {
            $row['UPDATED_AT'] = $row['UPDATED_AT']->toString();
        }
        return $row;
    }

    


    public function deleteByProfile(int $profileId): int
    {
        if ($profileId <= 0) {
            return 0;
        }

        $rows = PipelineStepConfigTable::getList([
            'filter' => ['=PROFILE_ID' => $profileId],
            'select' => ['ID'],
        ])->fetchAll();

        $deleted = 0;
        foreach ($rows as $row) {
            $id = isset($row['ID']) && is_numeric($row['ID']) ? (int)$row['ID'] : 0;
            if ($id <= 0) {
                continue;
            }
            $result = PipelineStepConfigTable::delete($id);
            if ($result->isSuccess()) {
                $deleted++;
            }
        }

        return $deleted;
    }

    



    private function buildRow(int $profileId, string $hash, array $rawRow, string $provider, string $model): array
    {
        $name = is_string($rawRow['name'] ?? null) ? (string)$rawRow['name'] : '';
        $systemPrompt = is_string($rawRow['system_prompt'] ?? null) ? (string)$rawRow['system_prompt'] : '';
        $userPrompt = is_string($rawRow['user_prompt'] ?? null) ? (string)$rawRow['user_prompt'] : '';
        $webSearchPrompt = self::extractWebSearchPrompt($rawRow);

        $data = json_encode(
            [
                'source' => $rawRow,
                'resolved' => ['provider' => $provider, 'model' => $model],
            ],
            JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR,
        );

        return [
            'PROFILE_ID' => $profileId,
            'HASH' => $hash,
            'NAME' => $name,
            'SYSTEM_PROMPT' => $systemPrompt,
            'USER_PROMPT' => $userPrompt,
            'WEB_SEARCH_PROMPT' => $webSearchPrompt,
            'PROVIDER' => $provider,
            'MODEL' => $model,
            'DATA' => $data,
            'UPDATED_AT' => new DateTime(),
        ];
    }

    





    private static function extractWebSearchPrompt(array $rawRow): string
    {
        $config = self::decodeJsonObject($rawRow['web_search_config'] ?? null);
        $value = $config['searchPrompt'] ?? null;
        return is_string($value) ? $value : '';
    }

    









    public static function computeHash(array $rawRow, string $provider, string $model): string
    {
        $payload = $rawRow;
        unset($payload['color'], $payload['active'], $payload['name']);

        foreach (['validators_json', 'postprocessors_json', 'web_search_config'] as $jsonKey) {
            $payload[$jsonKey] = self::normalizeJsonField($payload[$jsonKey] ?? null);
        }

        
        
        $staticRaw = $payload[self::STATIC_IMAGES_KEY] ?? null;
        $staticImages = is_array($staticRaw)
            ? json_encode(self::canonicalize($staticRaw), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)
            : self::normalizeJsonField($staticRaw);
        if ($staticImages === '[]') {
            unset($payload[self::STATIC_IMAGES_KEY]);
        } else {
            $payload[self::STATIC_IMAGES_KEY] = $staticImages;
        }

        
        
        if (array_key_exists(self::CONVERT_IMAGES_KEY, $payload) && self::isOffFlag($payload[self::CONVERT_IMAGES_KEY])) {
            unset($payload[self::CONVERT_IMAGES_KEY]);
        }

        
        
        if (array_key_exists(ImageInputOverflow::ROW_KEY, $payload)) {
            $overflow = ImageInputOverflow::fromMixed($payload[ImageInputOverflow::ROW_KEY]);
            if ($overflow === ImageInputOverflow::Skip) {
                unset($payload[ImageInputOverflow::ROW_KEY]);
            } else {
                $payload[ImageInputOverflow::ROW_KEY] = $overflow->value;
            }
        }

        $payload['__provider'] = $provider;
        $payload['__model'] = $model;

        $canonical = self::canonicalize($payload);
        $json = json_encode($canonical, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

        return hash('sha256', $json);
    }

    




    private static function isOffFlag(mixed $value): bool
    {
        if ($value === null || is_bool($value)) {
            return $value !== true;
        }
        if (is_int($value)) {
            return $value === 0;
        }

        return is_string($value) && in_array(strtolower(trim($value)), ['false', '0', 'no', 'off', ''], true);
    }

    



    private static function normalizeJsonField(mixed $value): string
    {
        if (!is_string($value) || $value === '') {
            return '[]';
        }
        try {
            $decoded = json_decode($value, true, 32, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return '[]';
        }
        if (!is_array($decoded)) {
            return '[]';
        }
        $sorted = self::canonicalize($decoded);
        return json_encode($sorted, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    



    private static function canonicalize(mixed $value): mixed
    {
        if (!is_array($value)) {
            return $value;
        }
        $isList = array_is_list($value);
        $out = [];
        foreach ($value as $k => $v) {
            $out[$k] = self::canonicalize($v);
        }
        if (!$isList) {
            ksort($out);
        }
        return $out;
    }

    


    private static function decodeJsonObject(mixed $value): array
    {
        if (!is_string($value) || $value === '') {
            return [];
        }
        try {
            $decoded = json_decode($value, true, 16, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return [];
        }
        if (!is_array($decoded)) {
            return [];
        }
        $result = [];
        foreach ($decoded as $key => $val) {
            if (is_string($key)) {
                $result[$key] = $val;
            }
        }
        return $result;
    }
}
