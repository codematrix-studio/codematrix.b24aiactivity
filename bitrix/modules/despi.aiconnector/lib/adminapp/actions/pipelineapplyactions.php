<?php



namespace Despi\Aiconnector\AdminApp\Actions;

use Despi\Aiconnector\Core\Profiles\ProfileManager;
use Despi\Aiconnector\Main\Dto\ApplyOutcome;
use Despi\Aiconnector\Main\Dto\BatchApplyOutcome;
use Despi\Aiconnector\Main\Enum\EntityType;
use Despi\Aiconnector\Main\Enum\ModuleFileOwnerType;
use Despi\Aiconnector\Main\Enum\StepType;
use Despi\Aiconnector\Main\Iblock\Element\ElementGateway;
use Despi\Aiconnector\Main\Iblock\PreviousValue;
use Despi\Aiconnector\Main\Image\ImageSnapshotService;
use Despi\Aiconnector\Main\Image\ImageSnapshotterInterface;
use Despi\Aiconnector\Main\Image\ImageStepValue;
use Despi\Aiconnector\Main\Image\ModuleFileStore;
use Despi\Aiconnector\Main\Pipeline\PipelineResultApplier;
use Despi\Aiconnector\Main\Services\Module\LangMsg;
use Despi\Aiconnector\Main\Storage\Orm\ModuleFileTable;
use Despi\Aiconnector\Main\Storage\Orm\PipelineResultTable;
use Despi\Aiconnector\Main\Storage\PipelineWriteStorage;

class PipelineApplyActions
{
    public const ACTION_MAP = [
        'applyPipelineWrite' => [
            'params' => [
                'profileId' => 'int',
                'id' => 'int',
                'useOverride' => 'int',
                'overrideValue' => 'string',
                'appliedBy' => 'string',
            ],
        ],
        'reapplyPipelineWrite' => [
            'params' => [
                'profileId' => 'int',
                'id' => 'int',
                'useOverride' => 'int',
                'overrideValue' => 'string',
                'appliedBy' => 'string',
            ],
        ],
        'applyPipelineWritesBatch' => [
            'params' => [
                'profileId' => 'int',
                'ids' => 'array',
                'valuesOverride' => 'array',
                'appliedBy' => 'string',
            ],
        ],
        'rejectPipelineWrite' => [
            'params' => [
                'profileId' => 'int',
                'id' => 'int',
                'reason' => 'string',
                'rejectedBy' => 'string',
            ],
        ],
        'rejectPipelineWritesBatch' => [
            'params' => [
                'profileId' => 'int',
                'ids' => 'array',
                'reason' => 'string',
                'rejectedBy' => 'string',
            ],
        ],
        'getPipelineWriteImagePreviews' => [
            'params' => [
                'profileId' => 'int',
                'ids' => 'array',
            ],
        ],
        'getPipelineResultImages' => [
            'params' => [
                'profileId' => 'int',
                'ids' => 'array',
            ],
        ],
    ];

    
    public const IMAGE_PREVIEW_LIMIT = 200;

    




    public function applyPipelineWrite(
        int $id,
        int $useOverride = 0,
        string $overrideValue = '',
        string $appliedBy = 'operator',
    ): array {
        try {
            $applier = new PipelineResultApplier();
            $override = $useOverride === 1 ? $overrideValue : null;
            $by = $appliedBy !== '' ? $appliedBy : 'operator';

            $outcome = $applier->applyOne($id, $override, $by);

            return [
                'success' => $outcome->success,
                'outcome' => $this->serializeOutcome($outcome),
            ];
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'outcome' => [
                    'success' => false,
                    'pipelineWriteId' => $id,
                    'appliedValue' => '',
                    'error' => LangMsg::get('PIPELINE_APPLY_ACTIONS_FATAL_ERROR', [
                        '#MESSAGE#' => $e->getMessage(),
                    ]),
                ],
            ];
        }
    }

    






    public function reapplyPipelineWrite(
        int $id,
        int $useOverride = 0,
        string $overrideValue = '',
        string $appliedBy = 'operator',
    ): array {
        try {
            $applier = new PipelineResultApplier();
            $override = $useOverride === 1 ? $overrideValue : null;
            $by = $appliedBy !== '' ? $appliedBy : 'operator';

            $outcome = $applier->reapply($id, $override, $by);

            return [
                'success' => $outcome->success,
                'outcome' => $this->serializeOutcome($outcome),
            ];
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'outcome' => [
                    'success' => false,
                    'pipelineWriteId' => $id,
                    'appliedValue' => '',
                    'error' => LangMsg::get('PIPELINE_APPLY_ACTIONS_FATAL_ERROR', [
                        '#MESSAGE#' => $e->getMessage(),
                    ]),
                ],
            ];
        }
    }

    












    public function applyPipelineWritesBatch(
        array $ids,
        array $valuesOverride = [],
        string $appliedBy = 'operator',
    ): array {
        try {
            $normalizedIds = $this->normalizeIds($ids);
            $normalizedOverrides = $this->normalizeOverrides($valuesOverride);
            $by = $appliedBy !== '' ? $appliedBy : 'operator';

            $applier = new PipelineResultApplier();
            $batch = $applier->applyBatch($normalizedIds, $normalizedOverrides, $by);

            return $this->serializeBatch($batch);
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'successes' => [],
                'failures' => [],
                'total' => 0,
                'error' => LangMsg::get('PIPELINE_APPLY_ACTIONS_FATAL_ERROR', [
                    '#MESSAGE#' => $e->getMessage(),
                ]),
            ];
        }
    }

    




    public function rejectPipelineWrite(
        int $id,
        string $reason = '',
        string $rejectedBy = 'operator',
    ): array {
        try {
            $applier = new PipelineResultApplier();
            $by = $rejectedBy !== '' ? $rejectedBy : 'operator';

            $outcome = $applier->reject($id, $reason, $by);

            return [
                'success' => $outcome->success,
                'outcome' => $this->serializeOutcome($outcome),
            ];
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'outcome' => [
                    'success' => false,
                    'pipelineWriteId' => $id,
                    'appliedValue' => '',
                    'error' => LangMsg::get('PIPELINE_APPLY_ACTIONS_FATAL_ERROR', [
                        '#MESSAGE#' => $e->getMessage(),
                    ]),
                ],
            ];
        }
    }

    











    public function rejectPipelineWritesBatch(
        array $ids,
        string $reason = '',
        string $rejectedBy = 'operator',
    ): array {
        try {
            $normalizedIds = $this->normalizeIds($ids);
            $by = $rejectedBy !== '' ? $rejectedBy : 'operator';

            $applier = new PipelineResultApplier();
            $batch = $applier->rejectBatch($normalizedIds, $reason, $by);

            return $this->serializeBatch($batch);
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'successes' => [],
                'failures' => [],
                'total' => 0,
                'error' => LangMsg::get('PIPELINE_APPLY_ACTIONS_FATAL_ERROR', [
                    '#MESSAGE#' => $e->getMessage(),
                ]),
            ];
        }
    }

    

















    public function getPipelineWriteImagePreviews(array $ids): array
    {
        try {
            $normalized = array_slice(array_values(array_unique($this->normalizeIds($ids))), 0, self::IMAGE_PREVIEW_LIMIT);
            if ($normalized === []) {
                return ['success' => true, 'items' => []];
            }

            $rows = (new PipelineWriteStorage())->getList(
                ['@ID' => $normalized, '=PROFILE_ID' => ProfileManager::getInstance()->getProfileId()],
                count($normalized),
            );

            $snapshotter = $this->imageSnapshotter();
            $gateway = new ElementGateway();
            $items = [];
            foreach ($rows as $row) {
                $proposedValue = is_string($row['PROPOSED_VALUE'] ?? null) ? $row['PROPOSED_VALUE'] : '';
                $proposedIds = ImageStepValue::decode($proposedValue);
                if ($proposedIds === null) {
                    continue;
                }
                $id = is_numeric($row['ID'] ?? null) ? (int) $row['ID'] : 0;
                $items[$id] = $this->imagePreview($row, $proposedIds, $snapshotter, $gateway);
            }

            return ['success' => true, 'items' => $items];
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'items' => [],
                'error' => LangMsg::get('PIPELINE_APPLY_ACTIONS_FATAL_ERROR', [
                    '#MESSAGE#' => $e->getMessage(),
                ]),
            ];
        }
    }

    













    public function getPipelineResultImages(array $ids): array
    {
        try {
            $normalized = array_slice(array_values(array_unique($this->normalizeIds($ids))), 0, self::IMAGE_PREVIEW_LIMIT);
            if ($normalized === []) {
                return ['success' => true, 'items' => []];
            }

            $rows = PipelineResultTable::getList([
                'select' => ['ID', 'OUTPUT_TEXT'],
                'filter' => [
                    '@ID' => $normalized,
                    '=PROFILE_ID' => ProfileManager::getInstance()->getProfileId(),
                    '=STEP_TYPE' => StepType::Image->value,
                ],
            ]);
            
            $ordered = [];
            while ($row = $rows->fetch()) {
                $resultId = is_numeric($row['ID'] ?? null) ? (int) $row['ID'] : 0;
                $fileIds = ImageStepValue::decode(is_string($row['OUTPUT_TEXT'] ?? null) ? $row['OUTPUT_TEXT'] : '');
                if ($resultId > 0 && $fileIds !== null && $fileIds !== []) {
                    $ordered[$resultId] = $fileIds;
                }
            }
            if ($ordered === []) {
                return ['success' => true, 'items' => []];
            }

            $accounted = $this->resultOwnedFiles($ordered);
            $items = [];
            foreach ($ordered as $resultId => $fileIds) {
                $files = [];
                foreach ($fileIds as $fileId) {
                    if (!isset($accounted[$resultId][$fileId])) {
                        continue;
                    }
                    $file = $this->describeImageFile($fileId);
                    if ($file !== null) {
                        $files[] = $file;
                    }
                }
                if ($files !== []) {
                    $items[$resultId] = $files;
                }
            }

            return ['success' => true, 'items' => $items];
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'items' => [],
                'error' => LangMsg::get('PIPELINE_APPLY_ACTIONS_FATAL_ERROR', [
                    '#MESSAGE#' => $e->getMessage(),
                ]),
            ];
        }
    }

    





    private function resultOwnedFiles(array $ordered): array
    {
        $allFileIds = array_values(array_unique(array_merge(...array_values($ordered))));
        $rows = ModuleFileTable::getList([
            'select' => ['FILE_ID', 'OWNER_ID'],
            'filter' => [
                '=OWNER_TYPE' => ModuleFileOwnerType::Result->value,
                '@OWNER_ID' => array_keys($ordered),
                '@FILE_ID' => $allFileIds,
            ],
        ]);
        $out = [];
        while ($row = $rows->fetch()) {
            $ownerId = is_numeric($row['OWNER_ID'] ?? null) ? (int) $row['OWNER_ID'] : 0;
            $fileId = is_numeric($row['FILE_ID'] ?? null) ? (int) $row['FILE_ID'] : 0;
            if ($ownerId > 0 && $fileId > 0) {
                $out[$ownerId][$fileId] = true;
            }
        }

        return $out;
    }

    


    private function describeImageFile(int $fileId): ?array
    {
        $file = $fileId > 0 ? \CFile::GetFileArray($fileId) : false;
        if (!is_array($file)) {
            return null;
        }
        $src = \CFile::GetPath($fileId);

        return [
            'fileId' => $fileId,
            'src' => is_string($src) ? $src : '',
            'width' => is_numeric($file['WIDTH'] ?? null) ? (int) $file['WIDTH'] : 0,
            'height' => is_numeric($file['HEIGHT'] ?? null) ? (int) $file['HEIGHT'] : 0,
        ];
    }

    




    private function imagePreview(array $row, array $proposedIds, ImageSnapshotterInterface $snapshotter, ElementGateway $gateway): array
    {
        $proposed = [];
        $available = true;
        foreach ($proposedIds as $fileId) {
            $file = ModuleFileStore::isModuleFile($fileId) ? $this->describeFile($fileId) : null;
            if ($file === null) {
                $available = false;
                continue;
            }
            $proposed[] = $file;
        }

        $marker = PreviousValue::decodeImageWrite(is_string($row['PREVIOUS_VALUE'] ?? null) ? $row['PREVIOUS_VALUE'] : '');
        if ($marker !== null) {
            $previousIds = $marker['snapshotId'] > 0 ? ($snapshotter->filesOf($marker['snapshotId']) ?? []) : [];
        } elseif (($row['ENTITY_TYPE'] ?? '') === EntityType::IblockElement->value) {
            $previousIds = $gateway->getImageFileIds(
                is_numeric($row['ENTITY_TYPE_ID'] ?? null) ? (int) $row['ENTITY_TYPE_ID'] : 0,
                is_numeric($row['ENTITY_ID'] ?? null) ? (int) $row['ENTITY_ID'] : 0,
                is_string($row['TARGET_FIELD'] ?? null) ? $row['TARGET_FIELD'] : '',
            );
        } else {
            $previousIds = [];
        }

        $previous = [];
        foreach ($previousIds as $fileId) {
            $file = $this->describeFile($fileId);
            if ($file !== null) {
                $previous[] = $file;
            }
        }

        return ['proposed' => $proposed, 'previous' => $previous, 'filesAvailable' => $available];
    }

    


    private function describeFile(int $fileId): ?array
    {
        if ($fileId <= 0 || !is_array(\CFile::GetFileArray($fileId))) {
            return null;
        }
        $src = \CFile::GetPath($fileId);

        return ['fileId' => $fileId, 'src' => is_string($src) ? $src : ''];
    }

    


    private function imageSnapshotter(): ImageSnapshotterInterface
    {
        return new ImageSnapshotService();
    }

    


    private function serializeOutcome(ApplyOutcome $outcome): array
    {
        return [
            'success' => $outcome->success,
            'pipelineWriteId' => $outcome->pipelineWriteId,
            'appliedValue' => $outcome->appliedValue,
            'error' => $outcome->error,
        ];
    }

    







    private function serializeBatch(BatchApplyOutcome $batch): array
    {
        $successes = [];
        foreach ($batch->successes as $outcome) {
            $successes[] = $this->serializeOutcome($outcome);
        }
        $failures = [];
        foreach ($batch->failures as $outcome) {
            $failures[] = $this->serializeOutcome($outcome);
        }

        return [
            'success' => $batch->failureCount() === 0,
            'successes' => $successes,
            'failures' => $failures,
            'total' => $batch->totalRequested(),
        ];
    }

    



    private function normalizeIds(array $ids): array
    {
        $out = [];
        foreach ($ids as $id) {
            if (is_numeric($id) && (int)$id > 0) {
                $out[] = (int)$id;
            }
        }
        return $out;
    }

    





    private function normalizeOverrides(array $overrides): array
    {
        $out = [];
        foreach ($overrides as $key => $value) {
            if (!is_numeric($key) || (int)$key <= 0) {
                continue;
            }
            if (!is_string($value)) {
                continue;
            }
            $out[(int)$key] = $value;
        }
        return $out;
    }
}
