<?php


namespace Despi\Aiconnector\Main\Image;

use Bitrix\Main\Type\DateTime;
use Despi\Aiconnector\Core\Profiles\ProfileManager;
use Despi\Aiconnector\Main\Enum\EntityType;
use Despi\Aiconnector\Main\Enum\ModuleFileOwnerType;
use Despi\Aiconnector\Main\Enum\ProviderErrorScope;
use Despi\Aiconnector\Main\Enum\WriteMode;
use Despi\Aiconnector\Main\Iblock\ValueFormatter;
use Despi\Aiconnector\Main\Services\Module\LangMsg;
use Despi\Aiconnector\Main\Storage\Orm\ImageSnapshotTable;

final class ImageSnapshotService implements ImageSnapshotterInterface
{
    
    public const KIND_ORIGINAL = 'original';
    
    public const KIND_GENERATION = 'generation';
    
    public const KIND_REPLACE = 'replace';

    
    public const CREATED_BY_AGENT = 'agent';

    private const PICTURE_FIELDS = ['PREVIEW_PICTURE', 'DETAIL_PICTURE'];

    private ?ModuleFileStore $store;

    





    private array $inUse = [];

    


    public function __construct(
        private readonly string $createdBy = self::CREATED_BY_AGENT,
        ?ModuleFileStore $files = null,
    ) {
        $this->store = $files;
    }

    





    public function captureBefore(
        EntityType $entityType,
        int $entityTypeId,
        int $entityId,
        string $targetField,
        WriteMode $mode,
        array $currentFileIds,
    ): int {
        $profileId = ProfileManager::getInstance()->getProfileId();
        $current = self::positiveIds($currentFileIds);
        $kind = $this->decideKind($profileId, $entityType, $entityId, $targetField, $mode, $current);
        if ($kind === null) {
            return 0;
        }

        $snapshotId = $this->addRow($profileId, $entityType, $entityTypeId, $entityId, $targetField, $kind);

        try {
            $owner = ModuleFileOwner::snapshot($profileId, $snapshotId, $entityType, $entityTypeId, $entityId);
            $copies = [];
            foreach ($current as $fileId) {
                
                if (!self::isReadable($fileId)) {
                    continue;
                }
                $copies[] = $this->files()->copyFile($fileId, $owner);
            }

            if ($kind !== self::KIND_ORIGINAL && $copies === []) {
                
                $this->deleteSnapshot($snapshotId);
                return 0;
            }

            if ($copies !== []) {
                $result = ImageSnapshotTable::update($snapshotId, ['FILE_IDS' => self::encodeIds($copies)]);
                if (!$result->isSuccess()) {
                    throw new \RuntimeException(implode('; ', $result->getErrorMessages()));
                }
            }
        } catch (\Throwable $e) {
            $this->deleteSnapshot($snapshotId);
            throw $this->saveFailed($targetField, $e);
        }

        if ($kind !== self::KIND_ORIGINAL) {
            $this->rotate($profileId, $entityType, $entityId, $targetField, $kind);
        }

        return $snapshotId;
    }

    public function filesOf(int $snapshotId): ?array
    {
        if ($snapshotId <= 0) {
            return null;
        }

        $row = ImageSnapshotTable::getRow([
            'select' => ['ID', 'FILE_IDS'],
            'filter' => ['=ID' => $snapshotId],
        ]);
        if ($row === null) {
            return null;
        }

        $this->inUse[$snapshotId] = true;

        return self::decodeIds($row['FILE_IDS'] ?? null);
    }

    public function discard(int $snapshotId): void
    {
        if ($snapshotId <= 0) {
            return;
        }

        $this->deleteSnapshot($snapshotId);
    }

    













    public function list(EntityType $entityType, int $entityTypeId, int $entityId, ?string $targetField = null): array
    {
        $filter = [
            '=PROFILE_ID' => ProfileManager::getInstance()->getProfileId(),
            '=ENTITY_TYPE' => $entityType->value,
            '=ENTITY_ID' => $entityId,
        ];
        if ($entityTypeId > 0) {
            $filter['=ENTITY_TYPE_ID'] = $entityTypeId;
        }
        if ($targetField !== null && $targetField !== '') {
            $filter['=TARGET_FIELD'] = $targetField;
        }

        $rows = ImageSnapshotTable::getList([
            'select' => ['ID', 'TARGET_FIELD', 'KIND', 'FILE_IDS', 'CREATED_AT', 'CREATED_BY'],
            'filter' => $filter,
            'order' => ['TARGET_FIELD' => 'ASC', 'CREATED_AT' => 'DESC', 'ID' => 'DESC'],
        ]);

        $items = [];
        while ($row = $rows->fetch()) {
            $files = [];
            foreach (self::decodeIds($row['FILE_IDS'] ?? null) as $fileId) {
                $file = self::describeFile($fileId);
                if ($file !== null) {
                    $files[] = $file;
                }
            }
            $createdAt = $row['CREATED_AT'] ?? null;

            $items[] = [
                'id' => ValueFormatter::asInt($row['ID'] ?? null),
                'field' => ValueFormatter::asString($row['TARGET_FIELD'] ?? null),
                'kind' => ValueFormatter::asString($row['KIND'] ?? null),
                'files' => $files,
                'createdAt' => $createdAt instanceof DateTime ? $createdAt->format('Y-m-d H:i:s') : '',
                'createdBy' => ValueFormatter::asString($row['CREATED_BY'] ?? null),
            ];
        }

        return $items;
    }

    




    public function deleteForEntity(EntityType $entityType, int $entityId): int
    {
        if ($entityId <= 0) {
            return 0;
        }

        $rows = ImageSnapshotTable::getList([
            'select' => ['ID'],
            'filter' => ['=ENTITY_TYPE' => $entityType->value, '=ENTITY_ID' => $entityId],
            'order' => ['ID' => 'ASC'],
        ]);
        $ids = [];
        while ($row = $rows->fetch()) {
            $ids[] = ValueFormatter::asInt($row['ID'] ?? null);
        }

        $deleted = 0;
        foreach ($ids as $id) {
            if ($id > 0 && $this->deleteSnapshot($id)) {
                $deleted++;
            }
        }

        return $deleted;
    }

    




    private function decideKind(
        int $profileId,
        EntityType $entityType,
        int $entityId,
        string $targetField,
        WriteMode $mode,
        array $current,
    ): ?string {
        if (in_array($targetField, self::PICTURE_FIELDS, true)) {
            if (!$this->hasOriginal($profileId, $entityType, $entityId, $targetField)) {
                return self::KIND_ORIGINAL;
            }

            return $current !== [] ? self::KIND_GENERATION : null;
        }

        return $mode === WriteMode::Overwrite && $current !== [] ? self::KIND_REPLACE : null;
    }

    private function hasOriginal(int $profileId, EntityType $entityType, int $entityId, string $targetField): bool
    {
        return ImageSnapshotTable::getRow([
            'select' => ['ID'],
            'filter' => [
                '=PROFILE_ID' => $profileId,
                '=ENTITY_TYPE' => $entityType->value,
                '=ENTITY_ID' => $entityId,
                '=TARGET_FIELD' => $targetField,
                '=KIND' => self::KIND_ORIGINAL,
            ],
        ]) !== null;
    }

    




    private function addRow(
        int $profileId,
        EntityType $entityType,
        int $entityTypeId,
        int $entityId,
        string $targetField,
        string $kind,
    ): int {
        try {
            $result = ImageSnapshotTable::add([
                'PROFILE_ID' => $profileId,
                'ENTITY_TYPE' => $entityType->value,
                'ENTITY_TYPE_ID' => $entityTypeId,
                'ENTITY_ID' => $entityId,
                'TARGET_FIELD' => $targetField,
                'KIND' => $kind,
                'FILE_IDS' => self::encodeIds([]),
                'CREATED_AT' => DateTime::createFromTimestamp(time()),
                'CREATED_BY' => $this->createdBy,
            ]);
            if (!$result->isSuccess()) {
                throw new \RuntimeException(implode('; ', $result->getErrorMessages()));
            }
            $id = ValueFormatter::asInt($result->getId());
            if ($id <= 0) {
                throw new \RuntimeException(LangMsg::get('IMAGE_SNAPSHOT_SERVICE_ROW_ID_EMPTY'));
            }
        } catch (\Throwable $e) {
            throw $this->saveFailed($targetField, $e);
        }

        return $id;
    }

    



    private function rotate(int $profileId, EntityType $entityType, int $entityId, string $targetField, string $kind): void
    {
        $limit = ImageSettings::getSnapshotLimit();

        $rows = ImageSnapshotTable::getList([
            'select' => ['ID'],
            'filter' => [
                '=PROFILE_ID' => $profileId,
                '=ENTITY_TYPE' => $entityType->value,
                '=ENTITY_ID' => $entityId,
                '=TARGET_FIELD' => $targetField,
                '=KIND' => $kind,
            ],
            'order' => ['CREATED_AT' => 'DESC', 'ID' => 'DESC'],
        ]);

        $position = 0;
        $surplus = [];
        while ($row = $rows->fetch()) {
            $position++;
            $id = ValueFormatter::asInt($row['ID'] ?? null);
            if ($position > $limit && $id > 0 && !isset($this->inUse[$id])) {
                $surplus[] = $id;
            }
        }

        foreach ($surplus as $id) {
            $this->deleteSnapshot($id);
        }
    }

    



    private function deleteSnapshot(int $snapshotId): bool
    {
        unset($this->inUse[$snapshotId]);

        try {
            $this->files()->deleteByOwner(ModuleFileOwnerType::Snapshot, $snapshotId);
            return ImageSnapshotTable::delete($snapshotId)->isSuccess();
        } catch (\Throwable $e) {
            unset($e);
            return false;
        }
    }

    private function saveFailed(string $targetField, \Throwable $e): ModuleFileException
    {
        return new ModuleFileException(
            LangMsg::get('IMAGE_SNAPSHOT_SERVICE_SAVE_FAILED', [
                '#FIELD#' => $targetField,
                '#ERROR#' => $e->getMessage(),
            ]),
            $e instanceof ModuleFileException ? $e->scope : ProviderErrorScope::Retryable,
            $e,
        );
    }

    private function files(): ModuleFileStore
    {
        return $this->store ??= new ModuleFileStore();
    }

    
    private static function isReadable(int $fileId): bool
    {
        if (!is_array(\CFile::GetFileArray($fileId))) {
            return false;
        }
        $array = \CFile::MakeFileArray($fileId);
        $path = is_array($array) ? ($array['tmp_name'] ?? null) : null;

        return is_string($path) && $path !== '' && is_file($path) && is_readable($path);
    }

    


    private static function describeFile(int $fileId): ?array
    {
        $file = \CFile::GetFileArray($fileId);
        if (!is_array($file)) {
            return null;
        }
        $src = \CFile::GetPath($fileId);

        return [
            'fileId' => $fileId,
            'src' => is_string($src) ? $src : '',
            'width' => ValueFormatter::asInt($file['WIDTH'] ?? null),
            'height' => ValueFormatter::asInt($file['HEIGHT'] ?? null),
        ];
    }

    


    private static function encodeIds(array $ids): string
    {
        return (string) json_encode($ids);
    }

    


    private static function decodeIds(mixed $stored): array
    {
        $decoded = is_string($stored) && $stored !== '' ? json_decode($stored, true) : null;

        return is_array($decoded) ? self::positiveIds($decoded) : [];
    }

    



    private static function positiveIds(array $ids): array
    {
        $result = [];
        foreach ($ids as $id) {
            $value = ValueFormatter::asInt($id);
            if ($value > 0 && !in_array($value, $result, true)) {
                $result[] = $value;
            }
        }

        return $result;
    }
}
