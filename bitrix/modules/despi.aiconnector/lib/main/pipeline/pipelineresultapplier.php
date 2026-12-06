<?php


namespace Despi\Aiconnector\Main\Pipeline;

use Despi\Aiconnector\Core\Debug\Logging;
use Despi\Aiconnector\Core\Profiles\ProfileManager;
use Despi\Aiconnector\Main\Dto\ApplyOutcome;
use Despi\Aiconnector\Main\Dto\BatchApplyOutcome;
use Despi\Aiconnector\Main\Enum\EntityType;
use Despi\Aiconnector\Main\Enum\PipelineWriteStatus;
use Despi\Aiconnector\Main\Enum\TargetTextType;
use Despi\Aiconnector\Main\Enum\WriteMode;
use Despi\Aiconnector\Main\Iblock\Element\HtmlPropertyValue;
use Despi\Aiconnector\Main\Iblock\EntityGatewayFactory;
use Despi\Aiconnector\Main\Iblock\PreviousValue;
use Despi\Aiconnector\Main\Iblock\ValueFormatter;
use Despi\Aiconnector\Main\Iblock\WriteResult;
use Despi\Aiconnector\Main\Image\ImageSettings;
use Despi\Aiconnector\Main\Image\ImageStepValue;
use Despi\Aiconnector\Main\Image\ModuleFileStore;
use Despi\Aiconnector\Main\Services\HtmlSanitizer;
use Despi\Aiconnector\Main\Services\Module\LangMsg;
use Despi\Aiconnector\Main\Storage\PipelineWriteStorage;

class PipelineResultApplier
{
    use Logging;

    private PipelineWriteStorage $writes;
    private EntityGatewayFactory $entityGatewayFactory;
    private HtmlSanitizer $sanitizer;
    private ?ModuleFileStore $files;
    
    private \Closure $snapshotLimit;

    




    public function __construct(
        ?PipelineWriteStorage $writes = null,
        ?EntityGatewayFactory $entityGatewayFactory = null,
        ?HtmlSanitizer $sanitizer = null,
        ?ModuleFileStore $files = null,
        ?\Closure $snapshotLimit = null,
    ) {
        $this->writes = $writes ?? new PipelineWriteStorage();
        $this->entityGatewayFactory = $entityGatewayFactory ?? new EntityGatewayFactory();
        $this->sanitizer = $sanitizer ?? new HtmlSanitizer();
        $this->files = $files;
        $this->snapshotLimit = $snapshotLimit ?? static fn(int $profileId): int => self::profileSnapshotLimit($profileId);
    }

    




    public function applyOne(int $pipelineWriteId, ?string $overrideValue = null, string $appliedBy = 'agent'): ApplyOutcome
    {
        $row = $this->writes->getById($pipelineWriteId);
        if ($row === null) {
            return ApplyOutcome::fail($pipelineWriteId, LangMsg::get('PIPELINE_RESULT_APPLIER_WRITE_NOT_FOUND'));
        }

        $currentStatus = $this->readString($row, 'STATUS');
        if ($currentStatus !== PipelineWriteStatus::PendingReview->value) {
            return ApplyOutcome::fail($pipelineWriteId, LangMsg::get('PIPELINE_RESULT_APPLIER_NOT_PENDING_REVIEW'));
        }

        if ($overrideValue !== null && ($this->isImageWrite($row) || $this->isImagePayload($overrideValue))) {
            return ApplyOutcome::fail($pipelineWriteId, LangMsg::get('PIPELINE_RESULT_APPLIER_IMAGE_OVERRIDE_UNSUPPORTED'));
        }

        $valueToWrite = $overrideValue ?? $this->readString($row, 'PROPOSED_VALUE');

        try {
            $entityType = EntityType::from($this->readString($row, 'ENTITY_TYPE'));
            $entityTypeId = $this->readInt($row, 'ENTITY_TYPE_ID');
            $entityId = $this->readInt($row, 'ENTITY_ID');
            $targetField = $this->readString($row, 'TARGET_FIELD');

            $effectiveMode = $this->resolveEffectiveMode($this->readString($row, 'EFFECTIVE_WRITE_MODE'));
            $effectiveTextType = TargetTextType::fromMixed($this->readString($row, 'EFFECTIVE_TEXT_TYPE'));

            $writeResult = $this->writeFieldValue(
                $entityType,
                $entityTypeId,
                $entityId,
                $targetField,
                $valueToWrite,
                $effectiveMode,
                $effectiveTextType,
            );

            if (!$writeResult->success) {
                return ApplyOutcome::fail($pipelineWriteId, $writeResult->error ?? LangMsg::get('PIPELINE_RESULT_APPLIER_UNKNOWN_WRITE_ERROR'));
            }

            $previousValue = PreviousValue::encode($writeResult->previousValue);

            $acquired = $this->writes->markAcceptedCas(
                $pipelineWriteId,
                $valueToWrite,
                $previousValue,
                $appliedBy !== '' ? $appliedBy : 'agent',
                $overrideValue !== null,
                $writeResult->previousTextType,
            );
            if (!$acquired) {
                return ApplyOutcome::fail($pipelineWriteId, LangMsg::get('PIPELINE_RESULT_APPLIER_ALREADY_RESOLVED'));
            }

            return ApplyOutcome::ok($pipelineWriteId, $valueToWrite);
        } catch (\Throwable $e) {
            return ApplyOutcome::fail($pipelineWriteId, $e->getMessage());
        }
    }

    




    private function writeFieldValue(
        EntityType $entityType,
        int $entityTypeId,
        int $entityId,
        string $targetField,
        string|array $value,
        WriteMode $mode,
        TargetTextType $textType = TargetTextType::Auto,
        bool $sanitizeHtml = true,
    ): WriteResult {
        $gateway = $this->entityGatewayFactory->create($entityType);
        return $gateway->setEntityValue($entityTypeId, $entityId, $targetField, $value, $mode, $textType, $sanitizeHtml);
    }

    





    public function applyBatch(array $pipelineWriteIds, array $valuesOverride = [], string $appliedBy = 'agent'): BatchApplyOutcome
    {
        
        $successes = [];
        
        $failures = [];

        foreach ($pipelineWriteIds as $id) {
            $override = array_key_exists($id, $valuesOverride) ? $valuesOverride[$id] : null;
            $outcome = $this->applyOne($id, $override, $appliedBy);

            if ($outcome->success) {
                $successes[] = $outcome;
            } else {
                $failures[] = $outcome;
            }
        }

        return new BatchApplyOutcome($successes, $failures);
    }

    






    public function reject(int $pipelineWriteId, string $reason = '', string $rejectedBy = 'agent'): ApplyOutcome
    {
        $row = $this->writes->getById($pipelineWriteId);
        if ($row === null) {
            return ApplyOutcome::fail($pipelineWriteId, LangMsg::get('PIPELINE_RESULT_APPLIER_WRITE_NOT_FOUND'));
        }

        $currentStatus = isset($row['STATUS']) && is_string($row['STATUS']) ? $row['STATUS'] : '';
        if ($currentStatus !== PipelineWriteStatus::PendingReview->value) {
            return ApplyOutcome::fail($pipelineWriteId, LangMsg::get('PIPELINE_RESULT_APPLIER_NOT_PENDING_REVIEW'));
        }

        $acquired = $this->writes->markRejectedCas($pipelineWriteId, $reason, $rejectedBy);
        if (!$acquired) {
            return ApplyOutcome::fail($pipelineWriteId, LangMsg::get('PIPELINE_RESULT_APPLIER_ALREADY_RESOLVED'));
        }

        if ($this->isImageWrite($row)) {
            $this->rotateRejectedImages($row);
        }

        return ApplyOutcome::ok($pipelineWriteId, '');
    }

    




    public function rejectBatch(array $pipelineWriteIds, string $reason = '', string $rejectedBy = 'agent'): BatchApplyOutcome
    {
        
        $successes = [];
        
        $failures = [];

        foreach ($pipelineWriteIds as $id) {
            $outcome = $this->reject($id, $reason, $rejectedBy);
            if ($outcome->success) {
                $successes[] = $outcome;
            } else {
                $failures[] = $outcome;
            }
        }

        return new BatchApplyOutcome($successes, $failures);
    }

    











    public function reapply(int $pipelineWriteId, ?string $overrideValue = null, string $appliedBy = 'operator'): ApplyOutcome
    {
        $row = $this->writes->getById($pipelineWriteId);
        if ($row === null) {
            return ApplyOutcome::fail($pipelineWriteId, LangMsg::get('PIPELINE_RESULT_APPLIER_WRITE_NOT_FOUND'));
        }

        $isImage = $this->isImageWrite($row);
        $currentStatus = $this->readString($row, 'STATUS');
        if ($isImage && $currentStatus === PipelineWriteStatus::Rejected->value) {
            return $this->reapplyRejectedImage($pipelineWriteId, $row, $overrideValue, $appliedBy);
        }
        if ($currentStatus !== PipelineWriteStatus::RolledBack->value) {
            return ApplyOutcome::fail($pipelineWriteId, LangMsg::get('PIPELINE_RESULT_APPLIER_NOT_ROLLED_BACK'));
        }
        if ($overrideValue !== null && ($isImage || $this->isImagePayload($overrideValue))) {
            return ApplyOutcome::fail($pipelineWriteId, LangMsg::get('PIPELINE_RESULT_APPLIER_IMAGE_OVERRIDE_UNSUPPORTED'));
        }

        $appliedValue = $this->readString($row, 'APPLIED_VALUE');
        $proposedValue = $this->readString($row, 'PROPOSED_VALUE');
        $defaultValue = $appliedValue !== '' ? $appliedValue : $proposedValue;
        $valueToWrite = $overrideValue ?? $defaultValue;

        try {
            $entityType = EntityType::from($this->readString($row, 'ENTITY_TYPE'));
            $entityTypeId = $this->readInt($row, 'ENTITY_TYPE_ID');
            $entityId = $this->readInt($row, 'ENTITY_ID');
            $targetField = $this->readString($row, 'TARGET_FIELD');

            $effectiveMode = $this->resolveEffectiveMode($this->readString($row, 'EFFECTIVE_WRITE_MODE'));
            $effectiveTextType = TargetTextType::fromMixed($this->readString($row, 'EFFECTIVE_TEXT_TYPE'));

            $writeResult = $this->writeFieldValue(
                $entityType,
                $entityTypeId,
                $entityId,
                $targetField,
                $valueToWrite,
                $effectiveMode,
                $effectiveTextType,
            );
            if (!$writeResult->success) {
                return ApplyOutcome::fail($pipelineWriteId, $writeResult->error ?? LangMsg::get('PIPELINE_RESULT_APPLIER_UNKNOWN_WRITE_ERROR'));
            }

            $acquired = $this->writes->markReappliedCas(
                $pipelineWriteId,
                $valueToWrite,
                $appliedBy !== '' ? $appliedBy : 'operator',
                $overrideValue !== null,
                $isImage ? PreviousValue::encode($writeResult->previousValue) : null,
            );
            if (!$acquired) {
                return ApplyOutcome::fail($pipelineWriteId, LangMsg::get('PIPELINE_RESULT_APPLIER_ALREADY_RESOLVED'));
            }

            return ApplyOutcome::ok($pipelineWriteId, $valueToWrite);
        } catch (\Throwable $e) {
            return ApplyOutcome::fail($pipelineWriteId, $e->getMessage());
        }
    }

    










    public function rollback(int $pipelineWriteId, string $rolledBackBy = 'operator'): ApplyOutcome
    {
        $row = $this->writes->getById($pipelineWriteId);
        if ($row === null) {
            return ApplyOutcome::fail($pipelineWriteId, LangMsg::get('PIPELINE_RESULT_APPLIER_WRITE_NOT_FOUND'));
        }

        $currentStatus = $this->readString($row, 'STATUS');
        if ($currentStatus !== PipelineWriteStatus::Applied->value) {
            return ApplyOutcome::fail($pipelineWriteId, LangMsg::get('PIPELINE_RESULT_APPLIER_NOT_APPLIED'));
        }

        try {
            $entityType = EntityType::from($this->readString($row, 'ENTITY_TYPE'));
            $entityTypeId = $this->readInt($row, 'ENTITY_TYPE_ID');
            $entityId = $this->readInt($row, 'ENTITY_ID');
            $targetField = $this->readString($row, 'TARGET_FIELD');
            $storedPrevious = $this->readString($row, 'PREVIOUS_VALUE');
            if (PreviousValue::decodeImageWrite($storedPrevious) !== null) {
                
                
                $writeResult = $this->writeFieldValue(
                    $entityType,
                    $entityTypeId,
                    $entityId,
                    $targetField,
                    $storedPrevious,
                    WriteMode::Overwrite,
                    TargetTextType::Auto,
                    false,
                );

                return $this->finishRollback($pipelineWriteId, $writeResult, $rolledBackBy, $writeResult->writtenValue ?? '');
            }

            $previousDecoded = PreviousValue::decode($storedPrevious);
            if (is_array($previousDecoded)) {
                
                $previousValue = $previousDecoded;
                $restoreTextType = TargetTextType::Auto;
            } else {
                $previousValue = $previousDecoded;
                $snapshotRaw = $row['PREVIOUS_TEXT_TYPE'] ?? null;
                $snapshot = is_string($snapshotRaw) ? $snapshotRaw : null;
                $restoreTextType = $this->resolveRestoreTextType($snapshot);
                if ($snapshot !== '') {
                    
                    
                    $legacyHtml = HtmlPropertyValue::fromSerialized($previousValue);
                    if ($legacyHtml !== null) {
                        $previousValue = $legacyHtml['text'];
                        $restoreTextType ??= $legacyHtml['type'] === 'html' ? TargetTextType::Html : TargetTextType::Text;
                    }
                }
                if ($restoreTextType === null) {
                    $restoreTextType = TargetTextType::Auto;
                    if ($this->sanitizer->containsMarkup($previousValue)) {
                        $previousValue = $this->sanitizer->sanitize($previousValue);
                    }
                }
            }

            $writeResult = $this->writeFieldValue(
                $entityType,
                $entityTypeId,
                $entityId,
                $targetField,
                $previousValue,
                WriteMode::Overwrite,
                $restoreTextType,
                
                
                
                false,
            );

            return $this->finishRollback($pipelineWriteId, $writeResult, $rolledBackBy, $this->restoredValueText($previousValue));
        } catch (\Throwable $e) {
            return ApplyOutcome::fail($pipelineWriteId, $e->getMessage());
        }
    }

    


    private function finishRollback(int $pipelineWriteId, WriteResult $writeResult, string $rolledBackBy, string $restoredValue): ApplyOutcome
    {
        if (!$writeResult->success) {
            return ApplyOutcome::fail($pipelineWriteId, $writeResult->error ?? LangMsg::get('PIPELINE_RESULT_APPLIER_UNKNOWN_WRITE_ERROR'));
        }

        $acquired = $this->writes->markRolledBack(
            $pipelineWriteId,
            $rolledBackBy !== '' ? $rolledBackBy : 'operator',
        );
        if (!$acquired) {
            return ApplyOutcome::fail($pipelineWriteId, LangMsg::get('PIPELINE_RESULT_APPLIER_ALREADY_RESOLVED'));
        }

        return ApplyOutcome::ok($pipelineWriteId, $restoredValue);
    }

    




    private function reapplyRejectedImage(int $pipelineWriteId, array $row, ?string $overrideValue, string $appliedBy): ApplyOutcome
    {
        if ($overrideValue !== null) {
            return ApplyOutcome::fail($pipelineWriteId, LangMsg::get('PIPELINE_RESULT_APPLIER_IMAGE_OVERRIDE_UNSUPPORTED'));
        }

        $proposedValue = $this->readString($row, 'PROPOSED_VALUE');
        $fileIds = ImageStepValue::decode($proposedValue) ?? [];
        $alive = $fileIds !== [];
        foreach ($fileIds as $fileId) {
            if (!ModuleFileStore::isModuleFile($fileId)) {
                $alive = false;
                break;
            }
        }
        if (!$alive) {
            return ApplyOutcome::fail($pipelineWriteId, LangMsg::get('PIPELINE_RESULT_APPLIER_IMAGE_FILES_RELEASED'));
        }

        try {
            $writeResult = $this->writeFieldValue(
                EntityType::from($this->readString($row, 'ENTITY_TYPE')),
                $this->readInt($row, 'ENTITY_TYPE_ID'),
                $this->readInt($row, 'ENTITY_ID'),
                $this->readString($row, 'TARGET_FIELD'),
                $proposedValue,
                $this->resolveEffectiveMode($this->readString($row, 'EFFECTIVE_WRITE_MODE')),
            );
            if (!$writeResult->success) {
                return ApplyOutcome::fail($pipelineWriteId, $writeResult->error ?? LangMsg::get('PIPELINE_RESULT_APPLIER_UNKNOWN_WRITE_ERROR'));
            }

            $acquired = $this->writes->markAppliedFromRejectedCas(
                $pipelineWriteId,
                $proposedValue,
                PreviousValue::encode($writeResult->previousValue),
                $appliedBy !== '' ? $appliedBy : 'operator',
            );
            if (!$acquired) {
                return ApplyOutcome::fail($pipelineWriteId, LangMsg::get('PIPELINE_RESULT_APPLIER_ALREADY_RESOLVED'));
            }

            return ApplyOutcome::ok($pipelineWriteId, $proposedValue);
        } catch (\Throwable $e) {
            return ApplyOutcome::fail($pipelineWriteId, $e->getMessage());
        }
    }

    






    private function rotateRejectedImages(array $row): void
    {
        try {
            $profileId = $this->readInt($row, 'PROFILE_ID');
            $limit = max(1, ($this->snapshotLimit)($profileId));
            $rejected = $this->writes->getRejectedForField(
                $profileId,
                EntityType::from($this->readString($row, 'ENTITY_TYPE')),
                $this->readInt($row, 'ENTITY_TYPE_ID'),
                $this->readInt($row, 'ENTITY_ID'),
                $this->readString($row, 'TARGET_FIELD'),
            );

            
            $kept = [];
            
            $released = [];
            $count = 0;
            foreach ($rejected as $item) {
                $fileIds = ImageStepValue::decode($item['PROPOSED_VALUE']);
                if ($fileIds === null) {
                    continue;
                }
                $count++;
                foreach ($fileIds as $fileId) {
                    if ($count <= $limit) {
                        $kept[$fileId] = true;
                    } else {
                        $released[] = $fileId;
                    }
                }
            }

            $files = $this->files ?? new ModuleFileStore();
            foreach (array_unique($released) as $fileId) {
                if (!isset($kept[$fileId])) {
                    $files->release($fileId);
                }
            }
        } catch (\Throwable $e) {
            $this->addWarningMessage(LangMsg::get('PIPELINE_RESULT_APPLIER_IMAGE_ROTATION_FAILED', ['#MESSAGE#' => $e->getMessage()]));
        }
    }

    



    private static function profileSnapshotLimit(int $profileId): int
    {
        $manager = ProfileManager::getInstance();
        $previous = $manager->getProfileId();
        if ($profileId <= 0 || $profileId === $previous || !$manager->profileExists($profileId)) {
            return ImageSettings::getSnapshotLimit();
        }

        $manager->setProfileId($profileId);
        try {
            return ImageSettings::getSnapshotLimit();
        } finally {
            $manager->setProfileId($previous);
        }
    }

    



    private function isImagePayload(string $value): bool
    {
        return ImageStepValue::isImageValue($value) || PreviousValue::decodeImageWrite($value) !== null;
    }

    




    private function isImageWrite(array $row): bool
    {
        return ImageStepValue::isImageValue($this->readString($row, 'PROPOSED_VALUE'));
    }

    




    public function rollbackBatch(array $pipelineWriteIds, string $rolledBackBy = 'operator'): BatchApplyOutcome
    {
        
        $successes = [];
        
        $failures = [];

        foreach ($pipelineWriteIds as $id) {
            $outcome = $this->rollback($id, $rolledBackBy);
            if ($outcome->success) {
                $successes[] = $outcome;
            } else {
                $failures[] = $outcome;
            }
        }

        return new BatchApplyOutcome($successes, $failures);
    }

    




    private function resolveRestoreTextType(?string $snapshot): ?TargetTextType
    {
        if ($snapshot === null) {
            return null;
        }
        $normalized = strtolower(trim($snapshot));
        return match ($normalized) {
            'text' => TargetTextType::Text,
            'html' => TargetTextType::Html,
            '' => TargetTextType::Auto,
            default => null,
        };
    }

    





    private function restoredValueText(string|array $value): string
    {
        if (is_string($value)) {
            return $value;
        }

        $texts = array_map(static fn(string|array $item): string => is_array($item) ? $item['TEXT'] : $item, $value);
        return ValueFormatter::toString($texts);
    }

    private function resolveEffectiveMode(string $stored): WriteMode
    {        
        return WriteMode::tryFrom($stored) ?? WriteMode::Overwrite;
    }

    


    private function readString(array $row, string $key): string
    {
        $value = $row[$key] ?? null;
        return is_string($value) ? $value : '';
    }

    


    private function readInt(array $row, string $key): int
    {
        $value = $row[$key] ?? 0;
        if (is_int($value)) {
            return $value;
        }
        if (is_string($value) && is_numeric($value)) {
            return (int) $value;
        }
        return 0;
    }
}
