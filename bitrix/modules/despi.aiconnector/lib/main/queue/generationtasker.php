<?php


namespace Despi\Aiconnector\Main\Queue;

use Bitrix\Main\Result;
use Bitrix\Main\Error;
use Despi\Aiconnector\Core\Tasker\Entity\TaskerItem;
use Despi\Aiconnector\Core\Tasker\Storage\TaskEnqueuer;
use Despi\Aiconnector\Core\Tasker\Storage\TaskerAdminOps;
use Despi\Aiconnector\Core\Tasker\Storage\TaskerReader;
use Despi\Aiconnector\Main\Enum\EntityType;
use Despi\Aiconnector\Main\Services\Module\LangMsg;
use Despi\Aiconnector\Main\Storage\GenerationQueueFormat;

class GenerationTasker
{
    
    public const TAG_PREFIX = GenerationQueueFormat::TAG_PREFIX;

    
    public const ERROR_CODE_ALREADY_QUEUED = 'ALREADY_QUEUED';

    
    private const TASK_TIMEOUT_SECONDS = 300;

    
    private static array $instances = [];

    private string $lineId;
    private int $profileId;

    private function __construct(int $profileId)
    {
        $this->profileId = $profileId;
        $this->lineId = GenerationQueueFormat::lineIdFor($profileId);
    }

    public static function getInstance(int $profileId): self
    {
        if (!isset(self::$instances[$profileId])) {
            self::$instances[$profileId] = new self($profileId);
        }
        return self::$instances[$profileId];
    }

    
    public static function tagFor(int $entityId): string
    {
        return GenerationQueueFormat::tagFor($entityId);
    }

    
    public static function entityIdFromTag(string $tag): ?int
    {
        return GenerationQueueFormat::entityIdFromTag($tag);
    }

    


    public function addTask(EntityType $entityType, int $entityTypeId, int $entityId): Result
    {
        $result = new Result();

        
        
        
        
        $tag = self::tagFor($entityId);

        $data = [
            
            'profile_id' => $this->profileId,
            'entity_type' => $entityType->value,
            'entity_type_id' => $entityTypeId,
            'entity_id' => $entityId,
        ];

        try {
            
            
            $task = $this->hasProcessing($tag)
                ? null
                : (new TaskEnqueuer($this->lineId))->addTaskDeduped(
                    $data,
                    QueueConfig::getTaskMaxAttempts(),
                    self::TASK_TIMEOUT_SECONDS,
                    $tag
                );
        } catch (\Throwable $e) {
            $result->addError(new Error($e->getMessage()));
            return $result;
        }

        if ($task === null) {
            $result->addError(new Error(
                LangMsg::get('GENERATION_TASKER_TASK_ALREADY_QUEUED', [
                    '#ENTITY_TYPE#' => $entityType->value,
                    '#ENTITY_ID#' => $entityId,
                ]),
                self::ERROR_CODE_ALREADY_QUEUED
            ));
            return $result;
        }

        $result->setData(['task' => $task]);
        return $result;
    }

    







    public function cancelPendingForEntity(EntityType $entityType, int $entityTypeId, int $entityId): int
    {
        if ($entityId <= 0) {
            return 0;
        }

        $rows = (new TaskerReader($this->lineId))->getList([
            '=TAG' => self::tagFor($entityId),
            '=STATUS' => TaskerItem::STATUS_PENDING,
        ]);
        if ($rows === []) {
            return 0;
        }

        $ops = new TaskerAdminOps($this->lineId);
        $reason = LangMsg::get('GENERATION_TASKER_CANCEL_REASON_ENTITY_DELETED');
        $cancelled = 0;

        foreach ($rows as $row) {
            $taskId = isset($row['ID']) && is_numeric($row['ID']) ? (int)$row['ID'] : 0;
            $data = isset($row['DATA']) && is_array($row['DATA']) ? $row['DATA'] : [];
            $rowEntityType = isset($data['entity_type']) && is_string($data['entity_type']) ? $data['entity_type'] : '';
            $rowEntityTypeId = isset($data['entity_type_id']) && is_numeric($data['entity_type_id'])
                ? (int)$data['entity_type_id']
                : 0;

            if ($taskId <= 0 || $rowEntityType !== $entityType->value || $rowEntityTypeId !== $entityTypeId) {
                continue;
            }

            if ($ops->cancel($taskId, $reason)) {
                $cancelled++;
            }
        }

        return $cancelled;
    }

    public function getLineId(): string
    {
        return $this->lineId;
    }

    public function getProfileId(): int
    {
        return $this->profileId;
    }

    
    public static function isAlreadyQueued(Result $result): bool
    {
        foreach ($result->getErrors() as $error) {
            if ($error->getCode() === self::ERROR_CODE_ALREADY_QUEUED) {
                return true;
            }
        }
        return false;
    }

    private function hasProcessing(string $tag): bool
    {
        return (new TaskerReader($this->lineId))->getCount([
            '=TAG' => $tag,
            '=STATUS' => TaskerItem::STATUS_PROCESSING,
        ]) > 0;
    }
}
