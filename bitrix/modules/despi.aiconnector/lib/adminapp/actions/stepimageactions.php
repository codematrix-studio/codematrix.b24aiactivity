<?php



namespace Despi\Aiconnector\AdminApp\Actions;

use Despi\Aiconnector\Core\Profiles\ProfileManager;
use Despi\Aiconnector\Main\Enum\ModuleFileOwnerType;
use Despi\Aiconnector\Main\Image\ModuleFileOwner;
use Despi\Aiconnector\Main\Image\ModuleFileStore;
use Despi\Aiconnector\Main\Services\Module\LangMsg;
use Despi\Aiconnector\Main\Settings\Map\PipelineSettings;
use Despi\Aiconnector\Main\Storage\Orm\ModuleFileTable;

class StepImageActions
{
    public const ACTION_MAP = [
        'uploadStepImage' => [
            'params' => [
                'profileId' => 'int',
                'stepOrder' => 'int',
                'content' => 'string',
            ],
        ],
        'getStepImages' => [
            'params' => [
                'profileId' => 'int',
                'fileIds' => 'array',
            ],
        ],
        'deleteStepImage' => [
            'params' => [
                'profileId' => 'int',
                'fileId' => 'int',
            ],
        ],
    ];

    
    private const DATA_URL_PATTERN = '#^data:image/(jpeg|png|webp|gif);base64,#';

    
    private const STEP_ORDER_MAX = 1000;

    
    private const FILE_IDS_MAX = 100;

    private ?ModuleFileStore $files;

    public function __construct(?ModuleFileStore $files = null)
    {
        $this->files = $files;
    }

    




    public function uploadStepImage(int $stepOrder, string $content): array
    {
        try {
            if ($stepOrder < 1 || $stepOrder > self::STEP_ORDER_MAX) {
                return self::fail(LangMsg::get('STEP_IMAGE_ACTIONS_STEP_ORDER_INVALID'));
            }

            $payload = self::dataUrlPayload($content);
            if ($payload === null) {
                return self::fail(LangMsg::get('STEP_IMAGE_ACTIONS_CONTENT_INVALID'));
            }
            
            if (strlen($payload) > intdiv(ModuleFileStore::MAX_FILE_BYTES + 2, 3) * 4) {
                return self::tooLarge();
            }
            $bytes = self::decodeBase64($payload);
            if ($bytes === null) {
                return self::fail(LangMsg::get('STEP_IMAGE_ACTIONS_CONTENT_INVALID'));
            }
            if (strlen($bytes) > ModuleFileStore::MAX_FILE_BYTES) {
                return self::tooLarge();
            }

            $profileId = self::profileId();
            $fileId = $this->saveBytes($bytes, ModuleFileOwner::static($profileId, $stepOrder));
            unset($bytes);

            $file = self::describe($fileId);
            if ($file === null) {
                return self::fail(LangMsg::get('STEP_IMAGE_ACTIONS_SAVE_FAILED'));
            }

            return ['success' => true, 'file' => $file];
        } catch (\Throwable $e) {
            return self::fail($e->getMessage());
        }
    }

    






    public function getStepImages(array $fileIds = []): array
    {
        try {
            $ids = self::normalizeIds($fileIds);
            $own = self::ownStaticIds($ids, self::profileId());

            $files = [];
            foreach ($ids as $id) {
                if (!in_array($id, $own, true)) {
                    continue;
                }
                $file = self::describe($id);
                if ($file !== null) {
                    $files[] = $file;
                }
            }

            return ['success' => true, 'files' => $files];
        } catch (\Throwable $e) {
            return self::fail($e->getMessage());
        }
    }

    





    public function deleteStepImage(int $fileId): array
    {
        try {
            $profileId = self::profileId();
            if ($fileId <= 0 || self::ownStaticIds([$fileId], $profileId) === []) {
                return ['success' => true, 'deleted' => false];
            }

            $mentioned = ModuleFileStore::extractStaticFileIds(PipelineSettings::getPipelineSteps());
            if (in_array($fileId, $mentioned, true)) {
                return ['success' => true, 'deleted' => false];
            }

            $this->files()->release($fileId);

            return ['success' => true, 'deleted' => true];
        } catch (\Throwable $e) {
            return self::fail($e->getMessage());
        }
    }

    


    private static function dataUrlPayload(string $content): ?string
    {
        if (preg_match(self::DATA_URL_PATTERN, $content, $match) !== 1) {
            return null;
        }
        $payload = substr($content, strlen($match[0]));

        return $payload === '' ? null : $payload;
    }

    


    private static function decodeBase64(string $payload): ?string
    {
        if (preg_match('#^[A-Za-z0-9+/]+={0,2}$#', $payload) !== 1) {
            return null;
        }
        $bytes = base64_decode($payload, true);

        return $bytes === false || $bytes === '' ? null : $bytes;
    }

    




    private function saveBytes(string $bytes, ModuleFileOwner $owner): int
    {
        $tmpPath = \CTempFile::GetFileName('step_image_' . bin2hex(random_bytes(8)) . '.bin');
        try {
            $tmpDir = dirname($tmpPath);
            if ((!is_dir($tmpDir) && !\Bitrix\Main\IO\Directory::createDirectory($tmpDir)->isExists())
                || file_put_contents($tmpPath, $bytes) !== strlen($bytes)
            ) {
                throw new \RuntimeException(LangMsg::get('STEP_IMAGE_ACTIONS_TEMP_FAILED'));
            }

            return $this->files()->saveUploaded([
                'tmp_name' => $tmpPath,
                'error' => UPLOAD_ERR_OK,
                'size' => strlen($bytes),
            ], $owner);
        } finally {
            if (is_file($tmpPath)) {
                @unlink($tmpPath);
            }
        }
    }

    



    private static function ownStaticIds(array $ids, int $profileId): array
    {
        if ($ids === [] || $profileId <= 0) {
            return [];
        }

        $own = [];
        $rows = ModuleFileTable::getList([
            'select' => ['FILE_ID'],
            'filter' => [
                '@FILE_ID' => $ids,
                '=OWNER_TYPE' => ModuleFileOwnerType::Static->value,
                '=PROFILE_ID' => $profileId,
            ],
        ]);
        while ($row = $rows->fetch()) {
            $own[] = (int)$row['FILE_ID'];
        }

        return $own;
    }

    


    private static function describe(int $fileId): ?array
    {
        $file = \CFile::GetFileArray($fileId);
        if (!is_array($file)) {
            return null;
        }

        $src = \CFile::GetPath($fileId);

        return [
            'file_id' => $fileId,
            'src' => is_string($src) ? $src : '',
            'width' => is_numeric($file['WIDTH'] ?? null) ? (int)$file['WIDTH'] : 0,
            'height' => is_numeric($file['HEIGHT'] ?? null) ? (int)$file['HEIGHT'] : 0,
            'mime' => is_string($file['CONTENT_TYPE'] ?? null) ? $file['CONTENT_TYPE'] : '',
            'size' => is_numeric($file['FILE_SIZE'] ?? null) ? (int)$file['FILE_SIZE'] : 0,
        ];
    }

    



    private static function normalizeIds(array $fileIds): array
    {
        $ids = [];
        foreach ($fileIds as $value) {
            if (is_int($value) || (is_string($value) && ctype_digit($value))) {
                $id = (int)$value;
                if ($id > 0 && !in_array($id, $ids, true)) {
                    $ids[] = $id;
                }
            }
            if (count($ids) >= self::FILE_IDS_MAX) {
                break;
            }
        }

        return $ids;
    }

    private static function profileId(): int
    {
        return ProfileManager::getInstance()->getProfileId();
    }

    private function files(): ModuleFileStore
    {
        if ($this->files === null) {
            $this->files = new ModuleFileStore();
        }

        return $this->files;
    }

    


    private static function tooLarge(): array
    {
        return self::fail(LangMsg::get('STEP_IMAGE_ACTIONS_TOO_LARGE', [
            '#MAX_MB#' => (string)intdiv(ModuleFileStore::MAX_FILE_BYTES, 1048576),
        ]));
    }

    


    private static function fail(string $error): array
    {
        return ['success' => false, 'error' => $error];
    }
}
