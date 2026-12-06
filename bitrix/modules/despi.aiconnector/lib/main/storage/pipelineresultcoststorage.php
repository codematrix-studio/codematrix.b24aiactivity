<?php


namespace Despi\Aiconnector\Main\Storage;

use Bitrix\Main\ORM\Fields\ExpressionField;
use Bitrix\Main\Type\DateTime;
use Despi\Aiconnector\Main\Storage\Orm\PipelineResultCostTable;
use Despi\Aiconnector\Main\Storage\Orm\PipelineResultTable;

class PipelineResultCostStorage
{
    











    public function save(int $profileId, int $pipelineResultId, array $costData): int
    {
        if ($profileId <= 0) {
            throw new \InvalidArgumentException('profileId must be > 0');
        }
        if ($pipelineResultId <= 0) {
            throw new \InvalidArgumentException('pipelineResultId must be > 0');
        }

        $row = $this->buildRow($profileId, $pipelineResultId, $costData);

        $existing = PipelineResultCostTable::getList([
            'filter' => ['=PIPELINE_RESULT_ID' => $pipelineResultId],
            'select' => ['ID'],
            'limit' => 1,
        ])->fetch();

        if (is_array($existing) && isset($existing['ID']) && is_numeric($existing['ID'])) {
            $id = (int)$existing['ID'];
            $updateRow = $row;
            unset($updateRow['PIPELINE_RESULT_ID'], $updateRow['CREATED_AT']);
            $updateResult = PipelineResultCostTable::update($id, $updateRow);
            if (!$updateResult->isSuccess()) {
                throw new \RuntimeException(
                    'Failed to update pipeline result cost: ' . implode(', ', $updateResult->getErrorMessages())
                );
            }
            return $id;
        }

        $row['CREATED_AT'] = new DateTime();
        $addResult = PipelineResultCostTable::add($row);
        if (!$addResult->isSuccess()) {
            throw new \RuntimeException(
                'Failed to insert pipeline result cost: ' . implode(', ', $addResult->getErrorMessages())
            );
        }
        return (int)$addResult->getId();
    }

    







    public function getTotals(array $resultsFilter): array
    {
        $resultIds = $this->fetchResultIds($resultsFilter);

        $empty = [
            'input_tokens' => 0,
            'output_tokens' => 0,
            'total_tokens' => 0,
            'cached_tokens' => 0,
            'reasoning_tokens' => 0,
            'cost' => [],
            'requests_count' => 0,
        ];

        if ($resultIds === []) {
            return $empty;
        }

        $tokenRow = PipelineResultCostTable::getList([
            'filter' => ['=PIPELINE_RESULT_ID' => $resultIds],
            'select' => [
                'INPUT_SUM',
                'OUTPUT_SUM',
                'TOTAL_SUM',
                'CACHED_SUM',
                'REASONING_SUM',
                'REQUESTS_COUNT',
            ],
            'runtime' => [
                new ExpressionField('INPUT_SUM', 'COALESCE(SUM(%s), 0)', 'INPUT_TOKENS'),
                new ExpressionField('OUTPUT_SUM', 'COALESCE(SUM(%s), 0)', 'OUTPUT_TOKENS'),
                new ExpressionField('TOTAL_SUM', 'COALESCE(SUM(%s), 0)', 'TOTAL_TOKENS'),
                new ExpressionField('CACHED_SUM', 'COALESCE(SUM(%s), 0)', 'CACHED_TOKENS'),
                new ExpressionField('REASONING_SUM', 'COALESCE(SUM(%s), 0)', 'REASONING_TOKENS'),
                new ExpressionField('REQUESTS_COUNT', 'COALESCE(SUM(CASE WHEN %s > 0 THEN 1 ELSE 0 END), 0)', 'TOTAL_TOKENS'),
            ],
        ])->fetch();

        $costByCurrency = $this->aggregateCostByCurrency($resultIds);

        return [
            'input_tokens' => $this->intFromRow($tokenRow, 'INPUT_SUM'),
            'output_tokens' => $this->intFromRow($tokenRow, 'OUTPUT_SUM'),
            'total_tokens' => $this->intFromRow($tokenRow, 'TOTAL_SUM'),
            'cached_tokens' => $this->intFromRow($tokenRow, 'CACHED_SUM'),
            'reasoning_tokens' => $this->intFromRow($tokenRow, 'REASONING_SUM'),
            'cost' => $costByCurrency,
            'requests_count' => $this->intFromRow($tokenRow, 'REQUESTS_COUNT'),
        ];
    }

    




    public function deleteByResultIds(array $pipelineResultIds): int
    {
        if ($pipelineResultIds === []) {
            return 0;
        }
        $rows = PipelineResultCostTable::getList([
            'filter' => ['=PIPELINE_RESULT_ID' => $pipelineResultIds],
            'select' => ['ID'],
        ])->fetchAll();

        $deleted = 0;
        foreach ($rows as $row) {
            $id = isset($row['ID']) && is_numeric($row['ID']) ? (int)$row['ID'] : 0;
            if ($id <= 0) {
                continue;
            }
            $result = PipelineResultCostTable::delete($id);
            if ($result->isSuccess()) {
                $deleted++;
            }
        }
        return $deleted;
    }

    



    private function buildRow(int $profileId, int $pipelineResultId, array $costData): array
    {
        return [
            'PROFILE_ID' => $profileId,
            'PIPELINE_RESULT_ID' => $pipelineResultId,
            'INPUT_TOKENS' => $this->intValue($costData, 'input_tokens'),
            'OUTPUT_TOKENS' => $this->intValue($costData, 'output_tokens'),
            'TOTAL_TOKENS' => $this->intValue($costData, 'total_tokens'),
            'CACHED_TOKENS' => $this->intValue($costData, 'cached_tokens'),
            'REASONING_TOKENS' => $this->intValue($costData, 'reasoning_tokens'),
            'COST' => $this->stringValue($costData, 'cost'),
            'CURRENCY' => $this->stringValue($costData, 'currency'),
            'COST_DETAILS' => $this->jsonValue($costData['cost_details'] ?? null),
            'WEB_USAGE' => $this->jsonValue($costData['web_usage'] ?? null),
            'GEN_TIME_SECONDS' => $this->floatValue($costData, 'gen_time_seconds'),
        ];
    }

    



    private function fetchResultIds(array $filter): array
    {
        $rows = PipelineResultTable::getList([
            'filter' => $filter,
            'select' => ['ID'],
        ])->fetchAll();

        $ids = [];
        foreach ($rows as $row) {
            if (isset($row['ID']) && is_numeric($row['ID'])) {
                $ids[] = (int)$row['ID'];
            }
        }
        return $ids;
    }

    



    private function aggregateCostByCurrency(array $resultIds): array
    {
        if ($resultIds === []) {
            return [];
        }

        $rows = PipelineResultCostTable::getList([
            'filter' => ['=PIPELINE_RESULT_ID' => $resultIds],
            'select' => ['CURRENCY', 'COST'],
        ])->fetchAll();

        $totals = [];
        foreach ($rows as $row) {
            $currency = isset($row['CURRENCY']) && is_string($row['CURRENCY']) ? $row['CURRENCY'] : '';
            $cost = isset($row['COST']) && is_string($row['COST']) ? $row['COST'] : '';
            if ($currency === '' || $cost === '' || !is_numeric($cost)) {
                continue;
            }
            $totals[$currency] = isset($totals[$currency])
                ? bcadd($totals[$currency], $cost, 12)
                : $cost;
        }

        $cleaned = [];
        foreach ($totals as $currency => $value) {
            $cleaned[$currency] = self::trimZeros((string)$value);
        }
        return $cleaned;
    }

    


    private function intValue(array $row, string $key): int
    {
        $value = $row[$key] ?? 0;
        if (is_int($value)) {
            return $value;
        }
        if (is_numeric($value)) {
            return (int)$value;
        }
        return 0;
    }

    


    private function stringValue(array $row, string $key): string
    {
        $value = $row[$key] ?? '';
        return is_string($value) ? $value : '';
    }

    


    private function floatValue(array $row, string $key): float
    {
        $value = $row[$key] ?? 0;
        if (is_float($value)) {
            return $value;
        }
        if (is_numeric($value)) {
            return (float)$value;
        }
        return 0.0;
    }

    private function jsonValue(mixed $value): string
    {
        if (!is_array($value) || $value === []) {
            return '';
        }
        return (string) json_encode($value, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    


    private function intFromRow(mixed $row, string $key): int
    {
        if (!is_array($row)) {
            return 0;
        }
        $raw = $row[$key] ?? 0;
        return is_numeric($raw) ? (int)$raw : 0;
    }

    private static function trimZeros(string $value): string
    {
        if (!str_contains($value, '.')) {
            return $value;
        }
        $trimmed = rtrim(rtrim($value, '0'), '.');
        return $trimmed === '' ? '0' : $trimmed;
    }
}
