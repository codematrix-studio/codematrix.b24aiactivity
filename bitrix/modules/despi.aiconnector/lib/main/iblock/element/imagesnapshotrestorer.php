<?php


namespace Despi\Aiconnector\Main\Iblock\Element;

use Despi\Aiconnector\Core\Profiles\ProfileManager;
use Despi\Aiconnector\Main\Enum\EntityType;
use Despi\Aiconnector\Main\Enum\WriteMode;
use Despi\Aiconnector\Main\Iblock\PreviousValue;
use Despi\Aiconnector\Main\Iblock\ValueFormatter;
use Despi\Aiconnector\Main\Iblock\WriteResult;
use Despi\Aiconnector\Main\Image\ImageSnapshotService;
use Despi\Aiconnector\Main\Image\ModuleFileStore;
use Despi\Aiconnector\Main\Services\Module\LangMsg;
use Despi\Aiconnector\Main\Storage\Orm\ImageSnapshotTable;

final class ImageSnapshotRestorer
{
    private const PICTURE_FIELDS = ['PREVIEW_PICTURE', 'DETAIL_PICTURE'];

    public function __construct(
        private readonly ?ModuleFileStore $files = null,
    ) {}

    




    public function restore(int $snapshotId, string $by): WriteResult
    {
        $row = $snapshotId > 0 ? ImageSnapshotTable::getRow([
            'select' => ['ID', 'ENTITY_TYPE', 'ENTITY_TYPE_ID', 'ENTITY_ID', 'TARGET_FIELD'],
            'filter' => ['=ID' => $snapshotId, '=PROFILE_ID' => ProfileManager::getInstance()->getProfileId()],
        ]) : null;
        if ($row === null) {
            return WriteResult::fail(null, LangMsg::get('IMAGE_SNAPSHOT_SERVICE_NOT_FOUND', ['#ID#' => $snapshotId]));
        }
        if (ValueFormatter::asString($row['ENTITY_TYPE'] ?? null) !== EntityType::IblockElement->value) {
            return WriteResult::fail(null, LangMsg::get('IMAGE_SNAPSHOT_SERVICE_ENTITY_UNSUPPORTED'));
        }

        $iblockId = ValueFormatter::asInt($row['ENTITY_TYPE_ID'] ?? null);
        $elementId = ValueFormatter::asInt($row['ENTITY_ID'] ?? null);
        $field = ValueFormatter::asString($row['TARGET_FIELD'] ?? null);
        $marker = PreviousValue::encodeImageWrite($snapshotId, []);
        $snapshotter = new ImageSnapshotService($by !== '' ? $by : ImageSnapshotService::CREATED_BY_AGENT, $this->files);
        $writer = new ImageWriter($snapshotter);

        if (in_array($field, self::PICTURE_FIELDS, true)) {
            return $writer->writeField($iblockId, $elementId, $field, $marker, WriteMode::Overwrite, true);
        }

        $meta = (new PropertyRegistry())->findByIdent($iblockId, $field);
        if ($meta === null || ValueFormatter::asString($meta['PROPERTY_TYPE'] ?? null) !== 'F') {
            return WriteResult::fail(null, LangMsg::get('IMAGE_SNAPSHOT_SERVICE_PROPERTY_NOT_FOUND', [
                '#FIELD#' => $field,
                '#IBLOCK_ID#' => $iblockId,
            ]));
        }

        return $writer->writeProperty($iblockId, $elementId, $meta, $marker, WriteMode::Overwrite, true);
    }
}
