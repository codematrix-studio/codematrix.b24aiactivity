<?php



namespace Despi\Aiconnector\AdminApp\Actions;

use Bitrix\Main\Engine\CurrentUser;
use Despi\Aiconnector\Main\Enum\EntityType;
use Despi\Aiconnector\Main\Iblock\Element\ImageSnapshotRestorer;
use Despi\Aiconnector\Main\Image\ImageSettings;
use Despi\Aiconnector\Main\Image\ImageSnapshotService;
use Despi\Aiconnector\Main\Services\Module\LangMsg;

class ImageSnapshotActions
{
    public const ACTION_MAP = [
        'getImageSnapshots' => [
            'params' => [
                'profileId' => 'int',
                'entityType' => 'string',
                'entityTypeId' => 'int',
                'entityId' => 'int',
                'targetField' => 'string',
            ],
        ],
        'restoreImageSnapshot' => [
            'params' => [
                'profileId' => 'int',
                'id' => 'int',
            ],
        ],
    ];

    


















    public function getImageSnapshots(string $entityType, int $entityTypeId, int $entityId, string $targetField = ''): array
    {
        try {
            $limit = ImageSettings::getSnapshotLimit();
            if ($entityType !== EntityType::IblockElement->value) {
                return [
                    'success' => false,
                    'items' => [],
                    'limit' => $limit,
                    'error' => LangMsg::get('IMAGE_SNAPSHOT_ACTIONS_ENTITY_UNSUPPORTED'),
                ];
            }

            $items = (new ImageSnapshotService())->list(EntityType::IblockElement, $entityTypeId, $entityId, $targetField);

            return ['success' => true, 'items' => $items, 'limit' => $limit];
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'items' => [],
                'limit' => 0,
                'error' => LangMsg::get('IMAGE_SNAPSHOT_ACTIONS_FATAL_ERROR', ['#MESSAGE#' => $e->getMessage()]),
            ];
        }
    }

    





    public function restoreImageSnapshot(int $id): array
    {
        try {
            $result = (new ImageSnapshotRestorer())->restore($id, self::operator());
            if (!$result->success) {
                return ['success' => false, 'value' => '', 'error' => (string) $result->error];
            }

            return ['success' => true, 'value' => $result->writtenValue ?? ''];
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'value' => '',
                'error' => LangMsg::get('IMAGE_SNAPSHOT_ACTIONS_FATAL_ERROR', ['#MESSAGE#' => $e->getMessage()]),
            ];
        }
    }

    private static function operator(): string
    {
        $userId = CurrentUser::get()->getId();

        return 'operator:' . (is_numeric($userId) ? (int) $userId : 0);
    }
}
