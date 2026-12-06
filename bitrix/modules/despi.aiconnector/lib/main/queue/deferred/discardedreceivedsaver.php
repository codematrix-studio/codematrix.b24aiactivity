<?php


namespace Despi\Aiconnector\Main\Queue\Deferred;

use Bitrix\Main\Type\Date;
use Despi\Aiconnector\Main\Dto\PipelineResult;
use Despi\Aiconnector\Main\Dto\ProviderResponse;
use Despi\Aiconnector\Main\Enum\EntityType;
use Despi\Aiconnector\Main\Enum\StepType;
use Despi\Aiconnector\Main\Image\ModuleFileStore;
use Despi\Aiconnector\Main\Services\Module\LangMsg;
use Despi\Aiconnector\Main\Storage\PipelineStepConfigStorage;
use Despi\Aiconnector\Main\Storage\PipelineStepRunStorage;
use Despi\Aiconnector\Main\Storage\PipelineStorage;







final class DiscardedReceivedSaver
{
    private PipelineStorage $pipelineStorage;

    private PipelineStepConfigStorage $stepConfigStorage;

    
    private ?ModuleFileStore $files;

    
    private array $stepTypes = [];

    public function __construct(
        ?PipelineStorage $pipelineStorage = null,
        ?PipelineStepConfigStorage $stepConfigStorage = null,
        ?ModuleFileStore $files = null,
    ) {
        $this->pipelineStorage = $pipelineStorage ?? new PipelineStorage();
        $this->stepConfigStorage = $stepConfigStorage ?? new PipelineStepConfigStorage();
        $this->files = $files;
    }

    





    public function saveFromRow(array $row, string $reason): ?PipelineResult
    {
        $entityType = EntityType::tryFrom($row['ENTITY_TYPE']);
        if ($entityType === null) {
            return null;
        }

        return $this->saveReceived(
            $row,
            $reason,
            $this->snapshotStepType($row['PIPELINE_STEP_CONFIG_ID']),
            $row['PROFILE_ID'],
            $entityType,
            $row['ENTITY_TYPE_ID'],
            $row['ENTITY_ID'],
            $row['TASK_ID']
        );
    }

    






    public function saveReceived(
        array $row,
        string $reason,
        StepType $stepType,
        int $profileId,
        EntityType $entityType,
        int $entityTypeId,
        int $entityId,
        int $taskId
    ): ?PipelineResult {
        $responseData = $row['RESPONSE_DATA'] ?? null;
        $response = is_array($responseData) ? ProviderResponse::fromArray($responseData) : null;
        if ($response === null) {
            return null;
        }

        $order = self::intField($row, 'STEP_ORDER');
        $result = new PipelineResult($order, self::intField($row, 'ATTEMPT'));
        $result->stepType = $stepType;
        $result->rawResponse = $response->content;
        $result->generationId = $response->generationId;
        $result->costData = self::responseCostData($response, self::genTimeSeconds($row));
        $result->markFailed(LangMsg::get('PIPELINE_RECEIVED_DISCARDED', [
            '#STEP#' => $order,
            '#MODEL#' => $response->model,
            '#REASON#' => $reason,
        ]));

        $this->pipelineStorage->save(
            $profileId,
            $entityType,
            $entityTypeId,
            $entityId,
            self::intField($row, 'PIPELINE_STEP_CONFIG_ID'),
            $order,
            $result,
            self::stringField($row, 'PIPELINE_RUN_ID'),
            $taskId,
            self::stringField($row, 'CONFIG_HASH')
        );
        $this->releaseResponseFiles($response);

        return $result;
    }

    





    private function releaseResponseFiles(ProviderResponse $response): void
    {
        foreach ($response->outputMedia as $media) {
            $fileId = $media['file_id'] ?? null;
            if (!is_int($fileId) && !(is_string($fileId) && ctype_digit($fileId))) {
                continue;
            }
            try {
                $this->files()->release((int)$fileId);
            } catch (\Throwable $e) {
                unset($e);
            }
        }
    }

    private function files(): ModuleFileStore
    {
        if ($this->files === null) {
            $this->files = new ModuleFileStore();
        }

        return $this->files;
    }

    





    public static function genTimeSeconds(array $row): float
    {
        $sentAt = $row['SENT_AT'] ?? null;
        $updatedAt = $row['UPDATED_AT'] ?? null;
        if (!$sentAt instanceof Date || !$updatedAt instanceof Date) {
            return 0.0;
        }

        return (float)max(0, $updatedAt->getTimestamp() - $sentAt->getTimestamp());
    }

    




    public static function responseCostData(ProviderResponse $response, float $genTimeSeconds): array
    {
        $usage = $response->tokenUsage;
        $webUsage = [];
        if ($response->webSearchRequests > 0) {
            $webUsage['requests'] = $response->webSearchRequests;
        }
        if ($response->annotations !== []) {
            $webUsage['annotations'] = $response->annotations;
        }

        return [
            'input_tokens' => $usage->promptTokens,
            'output_tokens' => $usage->completionTokens,
            'total_tokens' => $usage->total,
            'cached_tokens' => $usage->cachedTokens,
            'reasoning_tokens' => $usage->reasoningTokens,
            'cost' => $response->cost,
            'currency' => $response->costCurrency,
            'cost_details' => $response->costDetails,
            'web_usage' => $webUsage,
            'gen_time_seconds' => $genTimeSeconds,
        ];
    }

    
    private function snapshotStepType(int $configId): StepType
    {
        if (isset($this->stepTypes[$configId])) {
            return $this->stepTypes[$configId];
        }

        $type = StepType::Text;
        $config = $configId > 0 ? $this->stepConfigStorage->getById($configId) : null;
        $data = $config !== null && is_string($config['DATA'] ?? null) ? json_decode($config['DATA'], true) : null;
        $source = is_array($data) && is_array($data['source'] ?? null) ? $data['source'] : [];
        $raw = $source['step_type'] ?? null;
        if (is_string($raw)) {
            $type = StepType::tryFrom($raw) ?? StepType::Text;
        }

        return $this->stepTypes[$configId] = $type;
    }

    
    private static function intField(array $row, string $key): int
    {
        $value = $row[$key] ?? null;

        return is_numeric($value) ? (int)$value : 0;
    }

    
    private static function stringField(array $row, string $key): string
    {
        $value = $row[$key] ?? null;

        return is_scalar($value) ? (string)$value : '';
    }
}
