<?php


namespace Despi\Aiconnector\Main\Image;

use Bitrix\Main\File\Internal\FileDuplicateTable;
use Bitrix\Main\FileTable;
use Bitrix\Main\ORM\Fields\Relations\Reference;
use Bitrix\Main\ORM\Query\Join;
use Bitrix\Main\Type\DateTime;
use Despi\Aiconnector\Core\Profiles\ProfileManager;
use Despi\Aiconnector\Main\Dto\ProviderResponse;
use Despi\Aiconnector\Main\Enum\ModuleFileOwnerType;
use Despi\Aiconnector\Main\Services\Module\LangMsg;
use Despi\Aiconnector\Main\Settings\Map\PipelineSettings;
use Despi\Aiconnector\Main\Settings\PipelineStepRows;
use Despi\Aiconnector\Main\Storage\ModuleFileBindingStorage;
use Despi\Aiconnector\Main\Storage\Orm\ModuleFileTable;
use Despi\Aiconnector\Main\Storage\Orm\PipelineResultTable;

class ModuleFileStore
{
    
    public const ALLOWED_MIME = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];

    
    public const MAX_FILE_BYTES = 20971520;

    
    public const FETCH_TIMEOUT_SECONDS = 60;

    
    public const MODULE_ID = 'despi.aiconnector';

    
    public const TTL_SECONDS = 86400;

    
    public const STATIC_IMAGES_KEY = PipelineStepRows::STATIC_IMAGES_KEY;

    private const EXTENSIONS = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'image/gif' => 'gif',
    ];

    
    private const RAW_SCRUB_MIN_LENGTH = 64;

    private readonly ImageFetcherInterface $fetcher;

    public function __construct(?ImageFetcherInterface $fetcher = null)
    {
        $this->fetcher = $fetcher ?? new HttpImageFetcher();
    }

    











    public function saveFromMedia(array $media, ModuleFileOwner $owner, string $baseName = ''): int
    {
        return $this->storeMedia($media, $owner, $baseName)['file_id'];
    }

    






    public function detachInlineMedia(ProviderResponse $response): ProviderResponse
    {
        $media = [];
        
        $detached = [];
        foreach ($response->outputMedia as $item) {
            $base64 = $item['base64'] ?? null;
            if (($item['kind'] ?? '') !== 'image' || !is_string($base64) || $base64 === '') {
                $media[] = $item;
                continue;
            }

            $stored = $this->storeMedia(['base64' => $base64], ModuleFileOwner::pending(), '');
            unset($item['base64'], $item['url']);
            $item['file_id'] = $stored['file_id'];
            $item['mime'] = $stored['mime'];
            $item['width'] = $stored['width'];
            $item['height'] = $stored['height'];
            $media[] = $item;
            $detached[self::stripDataUri($base64)] = $stored['file_id'];
        }

        if ($detached === []) {
            return $response;
        }

        
        $raw = self::scrubBase64($response->raw, $detached);

        return new ProviderResponse(
            content: $response->content,
            tokenUsage: $response->tokenUsage,
            model: $response->model,
            annotations: $response->annotations,
            webSearchRequests: $response->webSearchRequests,
            raw: $raw,
            generationId: $response->generationId,
            cost: $response->cost,
            costCurrency: $response->costCurrency,
            costDetails: $response->costDetails,
            outputMedia: $media,
            jsonModeApplied: $response->jsonModeApplied,
            finishReason: $response->finishReason,
        );
    }

    






    public function saveUploaded(array $fileArray, ModuleFileOwner $owner): int
    {
        $error = $fileArray['error'] ?? UPLOAD_ERR_OK;
        if ((int)(is_scalar($error) ? $error : UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            throw ModuleFileException::fatal(LangMsg::get('MODULE_FILE_STORE_UPLOAD_INVALID'));
        }

        $tmpName = $fileArray['tmp_name'] ?? null;
        if (!is_string($tmpName) || $tmpName === '') {
            throw ModuleFileException::fatal(LangMsg::get('MODULE_FILE_STORE_UPLOAD_INVALID'));
        }

        $body = $this->readLocalFile($tmpName);
        if ($body === null) {
            throw ModuleFileException::fatal(LangMsg::get('MODULE_FILE_STORE_UPLOAD_INVALID'));
        }

        return $this->storeBytes($body, $owner, '')['file_id'];
    }

    




    public function copyFile(int $fileId, ModuleFileOwner $owner): int
    {
        $array = $fileId > 0 ? \CFile::MakeFileArray($fileId) : false;
        $tmpName = is_array($array) ? ($array['tmp_name'] ?? null) : null;
        $body = is_string($tmpName) && $tmpName !== '' ? $this->readLocalFile($tmpName) : null;
        if ($body === null) {
            throw ModuleFileException::fatal(LangMsg::get('MODULE_FILE_STORE_SOURCE_NOT_FOUND', [
                '#FILE_ID#' => $fileId,
            ]));
        }

        return $this->storeBytes($body, $owner, '')['file_id'];
    }

    





    public function bindToResult(array $fileIds, int $pipelineResultId): void
    {
        (new ModuleFileBindingStorage())->bindToResult($fileIds, $pipelineResultId);
    }

    



    public function release(int $fileId): void
    {
        if ($fileId <= 0) {
            return;
        }

        $row = ModuleFileTable::getRow([
            'select' => ['ID'],
            'filter' => ['=FILE_ID' => $fileId],
        ]);
        if ($row !== null) {
            $this->deleteAccounted((int)$row['ID'], $fileId);
            return;
        }

        if (self::isModuleFile($fileId)) {
            \CFile::Delete($fileId);
        }
    }

    





    public function deleteByOwner(ModuleFileOwnerType $type, int $ownerId): int
    {
        if ($ownerId <= 0) {
            return 0;
        }

        return $this->deleteRows([
            '=OWNER_TYPE' => $type->value,
            '=OWNER_ID' => $ownerId,
        ], PHP_INT_MAX);
    }

    







    public function sweep(int $profileId, int $limit = 50): int
    {
        return $this->sweepProfile($profileId, $limit) + $this->sweepGlobal($limit);
    }

    







    public function sweepProfile(int $profileId, int $limit = 50): int
    {
        $limit = max(1, $limit);
        $dayAgo = DateTime::createFromTimestamp(time() - self::TTL_SECONDS);

        $deleted = 0;
        $deleted += $this->sweepOrphanResults($profileId, $limit);
        $deleted += $this->sweepUnboundResults($profileId, $dayAgo, $limit);
        $deleted += $this->sweepUnusedStatic($profileId, $dayAgo, $limit);

        return $deleted;
    }

    








    public function sweepGlobal(int $limit = 50): int
    {
        $limit = max(1, $limit);
        $now = DateTime::createFromTimestamp(time());
        $dayAgo = DateTime::createFromTimestamp(time() - self::TTL_SECONDS);

        return $this->sweepExpired($now, $limit) + $this->sweepOrphanFiles($dayAgo, $limit);
    }

    
    protected function sweepExpired(DateTime $now, int $limit): int
    {
        return $this->deleteRows(['<EXPIRES_AT' => $now], $limit);
    }

    
    protected function sweepOrphanResults(int $profileId, int $limit): int
    {
        return $this->deleteRows([
            '=PROFILE_ID' => $profileId,
            '=OWNER_TYPE' => ModuleFileOwnerType::Result->value,
            '>OWNER_ID' => 0,
            '=RESULT.ID' => null,
        ], $limit, [
            (new Reference('RESULT', PipelineResultTable::class, Join::on('this.OWNER_ID', 'ref.ID')))
                ->configureJoinType(Join::TYPE_LEFT),
        ]);
    }

    
    protected function sweepUnboundResults(int $profileId, DateTime $olderThan, int $limit): int
    {
        return $this->deleteRows([
            '=PROFILE_ID' => $profileId,
            '=OWNER_TYPE' => ModuleFileOwnerType::Result->value,
            '=OWNER_ID' => 0,
            '<CREATED_AT' => $olderThan,
        ], $limit);
    }

    



    protected function sweepUnusedStatic(int $profileId, DateTime $olderThan, int $limit): int
    {
        $used = $this->readStaticFileIds($profileId);
        if ($used === null) {
            return 0;
        }

        $filter = [
            '=PROFILE_ID' => $profileId,
            '=OWNER_TYPE' => ModuleFileOwnerType::Static->value,
            '<CREATED_AT' => $olderThan,
        ];
        if ($used !== []) {
            $filter['!@FILE_ID'] = $used;
        }

        return $this->deleteRows($filter, $limit);
    }

    




    protected function sweepOrphanFiles(DateTime $olderThan, int $limit): int
    {
        $filter = [
            '=MODULE_ID' => self::MODULE_ID,
            '<TIMESTAMP_X' => $olderThan,
            '=ACCOUNT.ID' => null,
        ];
        $runtime = [
            (new Reference('ACCOUNT', ModuleFileTable::class, Join::on('this.ID', 'ref.FILE_ID')))
                ->configureJoinType(Join::TYPE_LEFT),
        ];
        if (class_exists(FileDuplicateTable::class)) {
            
            
            
            $runtime[] = (new Reference('DUPLICATE', FileDuplicateTable::class, Join::on('this.ID', 'ref.ORIGINAL_ID')))
                ->configureJoinType(Join::TYPE_LEFT);
            $filter[] = [
                'LOGIC' => 'OR',
                '=DUPLICATE.ORIGINAL_ID' => null,
                '=DUPLICATE.ORIGINAL_DELETED' => false,
            ];
        }

        $rows = FileTable::getList([
            'select' => ['ID'],
            'filter' => $filter,
            'runtime' => $runtime,
            'order' => ['ID' => 'ASC'],
            'limit' => $limit,
        ]);

        $ids = [];
        while ($row = $rows->fetch()) {
            $ids[(int)$row['ID']] = (int)$row['ID'];
        }

        $deleted = 0;
        foreach ($ids as $fileId) {
            try {
                \CFile::Delete($fileId);
                $deleted++;
            } catch (\Throwable $e) {
                unset($e);
            }
        }

        return $deleted;
    }

    






    protected function readStaticFileIds(int $profileId): ?array
    {
        if ($profileId <= 0) {
            return null;
        }

        $manager = ProfileManager::getInstance();
        $switched = false;
        $previous = 0;
        try {
            $previous = $manager->getProfileId();
            if ($previous !== $profileId) {
                $manager->setProfileId($profileId);
                $switched = true;
            }
            $raw = PipelineSettings::getPipelineSteps();
        } catch (\Throwable $e) {
            unset($e);
            return null;
        } finally {
            if ($switched) {
                try {
                    $manager->setProfileId($previous);
                } catch (\Throwable $e) {
                    unset($e);
                }
            }
        }

        return self::extractStaticFileIds($raw);
    }

    





    public static function extractStaticFileIds(array $rawSteps): array
    {
        $ids = [];
        foreach (PipelineStepRows::describeAllRows($rawSteps) as $described) {
            $value = $described['row'][self::STATIC_IMAGES_KEY] ?? null;
            if (is_string($value)) {
                $value = trim($value) === '' ? [] : json_decode($value, true);
            }
            if (!is_array($value)) {
                continue;
            }
            foreach ($value as $item) {
                $id = is_array($item) ? ($item['file_id'] ?? null) : $item;
                if (is_int($id) || (is_string($id) && ctype_digit($id))) {
                    $ids[] = (int)$id;
                }
            }
        }

        return self::positiveIds($ids);
    }

    




    private function storeMedia(array $media, ModuleFileOwner $owner, string $baseName): array
    {
        $url = $media['url'] ?? null;
        $base64 = $media['base64'] ?? null;
        $fileId = $media['file_id'] ?? null;

        $hasUrl = is_string($url) && trim($url) !== '';
        $hasBase64 = is_string($base64) && trim($base64) !== '';
        $hasFile = (is_int($fileId) || (is_string($fileId) && ctype_digit($fileId))) && (int)$fileId > 0;

        if ((int)$hasUrl + (int)$hasBase64 + (int)$hasFile !== 1) {
            throw ModuleFileException::fatal(LangMsg::get('MODULE_FILE_STORE_MEDIA_SOURCE_INVALID'));
        }

        if ($hasFile) {
            return $this->rebind((int)$fileId, $owner);
        }

        if ($hasUrl) {
            
            $body = $this->fetcher->fetch(trim($url), self::MAX_FILE_BYTES, self::FETCH_TIMEOUT_SECONDS)['body'];
        } else {
            
            $body = self::decodeBase64($base64);
        }

        return $this->storeBytes($body, $owner, $baseName);
    }

    





    private function rebind(int $fileId, ModuleFileOwner $owner): array
    {
        $row = ModuleFileTable::getRow([
            'select' => ['ID'],
            'filter' => ['=FILE_ID' => $fileId],
        ]);
        if ($row === null) {
            throw ModuleFileException::fatal(LangMsg::get('MODULE_FILE_STORE_FILE_NOT_MODULE', [
                '#FILE_ID#' => $fileId,
            ]));
        }

        $file = \CFile::GetFileArray($fileId);
        if (!is_array($file)) {
            throw ModuleFileException::fatal(LangMsg::get('MODULE_FILE_STORE_SOURCE_NOT_FOUND', [
                '#FILE_ID#' => $fileId,
            ]));
        }

        
        
        $fields = self::ownerFields($owner);
        try {
            $result = ModuleFileTable::update((int)$row['ID'], $fields);
            $error = $result->isSuccess() ? '' : implode('; ', $result->getErrorMessages());
        } catch (\Throwable $e) {
            $error = $e->getMessage();
        }
        if ($error !== '') {
            throw ModuleFileException::retryable(LangMsg::get('MODULE_FILE_STORE_REBIND_FAILED', [
                '#FILE_ID#' => $fileId,
                '#ERROR#' => $error,
            ]));
        }

        return [
            'file_id' => $fileId,
            'mime' => is_string($file['CONTENT_TYPE'] ?? null) ? $file['CONTENT_TYPE'] : '',
            'width' => is_numeric($file['WIDTH'] ?? null) ? (int)$file['WIDTH'] : 0,
            'height' => is_numeric($file['HEIGHT'] ?? null) ? (int)$file['HEIGHT'] : 0,
        ];
    }

    






    private function storeBytes(string $body, ModuleFileOwner $owner, string $baseName): array
    {
        $image = self::inspect($body);

        $fileId = \CFile::SaveFile([
            'name' => self::fileName($owner, $baseName, self::EXTENSIONS[$image['mime']]),
            'type' => $image['mime'],
            'content' => $body,
            'MODULE_ID' => self::MODULE_ID,
        ], self::MODULE_ID . '/' . $owner->type->value);
        $fileId = is_numeric($fileId) ? (int)$fileId : 0;
        if ($fileId <= 0) {
            throw ModuleFileException::retryable(LangMsg::get('MODULE_FILE_STORE_SAVE_FAILED'));
        }

        $fields = self::ownerFields($owner);
        $fields['FILE_ID'] = $fileId;
        try {
            $result = ModuleFileTable::add($fields);
            $error = $result->isSuccess() ? '' : implode('; ', $result->getErrorMessages());
        } catch (\Throwable $e) {
            $error = $e->getMessage();
        }
        if ($error !== '') {
            \CFile::Delete($fileId);
            throw ModuleFileException::retryable(LangMsg::get('MODULE_FILE_STORE_ACCOUNT_FAILED', [
                '#FILE_ID#' => $fileId,
                '#ERROR#' => $error,
            ]));
        }

        return [
            'file_id' => $fileId,
            'mime' => $image['mime'],
            'width' => $image['width'],
            'height' => $image['height'],
        ];
    }

    



    private static function inspect(string $body): array
    {
        if ($body === '') {
            throw ModuleFileException::fatal(LangMsg::get('MODULE_FILE_STORE_EMPTY'));
        }
        if (strlen($body) > self::MAX_FILE_BYTES) {
            throw ModuleFileException::fatal(LangMsg::get('MODULE_FILE_STORE_TOO_LARGE', [
                '#MAX#' => self::MAX_FILE_BYTES,
            ]));
        }

        $info = @getimagesizefromstring($body);
        if ($info === false) {
            throw ModuleFileException::fatal(LangMsg::get('MODULE_FILE_STORE_NOT_IMAGE'));
        }

        $mime = strtolower($info['mime']);
        if (!in_array($mime, self::ALLOWED_MIME, true)) {
            throw ModuleFileException::fatal(LangMsg::get('MODULE_FILE_STORE_MIME_NOT_ALLOWED', [
                '#MIME#' => $mime,
            ]));
        }

        return ['mime' => $mime, 'width' => (int)$info[0], 'height' => (int)$info[1]];
    }

    


    private static function decodeBase64(string $base64): string
    {
        $clean = preg_replace('/\s+/', '', self::stripDataUri($base64));
        $body = is_string($clean) && $clean !== '' ? base64_decode($clean, true) : false;
        if ($body === false || $body === '') {
            throw ModuleFileException::fatal(LangMsg::get('MODULE_FILE_STORE_BASE64_INVALID'));
        }

        return $body;
    }

    
    private static function stripDataUri(string $base64): string
    {
        $value = trim($base64);
        if (str_starts_with($value, 'data:')) {
            $comma = strpos($value, ',');
            $value = $comma === false ? '' : substr($value, $comma + 1);
        }

        return $value;
    }

    







    private static function scrubBase64(array $raw, array $detached): array
    {
        foreach ($raw as $key => $value) {
            if (is_array($value)) {
                $raw[$key] = self::scrubBase64($value, $detached);
            } elseif (is_string($value) && strlen($value) >= self::RAW_SCRUB_MIN_LENGTH) {
                $candidate = self::stripDataUri($value);
                if (isset($detached[$candidate])) {
                    $raw[$key] = 'file_id:' . $detached[$candidate];
                }
            }
        }

        return $raw;
    }

    




    private function readLocalFile(string $path): ?string
    {
        if (!is_file($path) || !is_readable($path)) {
            return null;
        }

        $size = filesize($path);
        if ($size !== false && $size > self::MAX_FILE_BYTES) {
            throw ModuleFileException::fatal(LangMsg::get('MODULE_FILE_STORE_TOO_LARGE', [
                '#MAX#' => self::MAX_FILE_BYTES,
            ]));
        }

        $body = file_get_contents($path);

        return $body === false ? null : $body;
    }

    


    private static function fileName(ModuleFileOwner $owner, string $baseName, string $extension): string
    {
        $base = (string)preg_replace('/[^a-z0-9_-]+/', '', strtolower($baseName));
        $base = substr($base, 0, 64);
        if ($base === '') {
            $base = $owner->entityId . '_s' . $owner->stepOrder . '_' . $owner->index;
        }

        return $base . '.' . $extension;
    }

    


    private static function ownerFields(ModuleFileOwner $owner): array
    {
        return [
            'PROFILE_ID' => $owner->profileId,
            'OWNER_TYPE' => $owner->type->value,
            'OWNER_ID' => $owner->ownerId,
            'ENTITY_TYPE' => $owner->entityType !== null ? $owner->entityType->value : '',
            'ENTITY_TYPE_ID' => $owner->entityTypeId,
            'ENTITY_ID' => $owner->entityId,
            'PIPELINE_RUN_ID' => $owner->runId,
            'STEP_ORDER' => $owner->stepOrder,
            'EXPIRES_AT' => $owner->expiresAt,
            'CREATED_AT' => DateTime::createFromTimestamp(time()),
        ];
    }

    






    private function deleteRows(array $filter, int $limit, array $runtime = []): int
    {
        $query = [
            'select' => ['ID', 'FILE_ID'],
            'filter' => $filter,
            'order' => ['ID' => 'ASC'],
        ];
        if ($runtime !== []) {
            $query['runtime'] = $runtime;
        }
        if ($limit < PHP_INT_MAX) {
            $query['limit'] = $limit;
        }

        $deleted = 0;
        $rows = ModuleFileTable::getList($query);
        while ($row = $rows->fetch()) {
            if ($this->deleteAccounted((int)$row['ID'], (int)$row['FILE_ID'])) {
                $deleted++;
            }
        }

        return $deleted;
    }

    



    private function deleteAccounted(int $rowId, int $fileId): bool
    {
        try {
            $result = ModuleFileTable::delete($rowId);
            if (!$result->isSuccess()) {
                return false;
            }
            \CFile::Delete($fileId);
            return true;
        } catch (\Throwable $e) {
            unset($e);
            return false;
        }
    }

    



    public static function isModuleFile(int $fileId): bool
    {
        if ($fileId <= 0) {
            return false;
        }

        $exists = FileTable::getRow([
            'select' => ['ID'],
            'filter' => ['=ID' => $fileId, '=MODULE_ID' => self::MODULE_ID],
        ]) !== null;
        if (!$exists || !class_exists(FileDuplicateTable::class)) {
            return $exists;
        }

        return FileDuplicateTable::getRow([
            'select' => ['DUPLICATE_ID'],
            'filter' => ['=ORIGINAL_ID' => $fileId, '=ORIGINAL_DELETED' => true],
        ]) === null;
    }

    



    private static function positiveIds(array $ids): array
    {
        $result = [];
        foreach ($ids as $id) {
            if (is_int($id) && $id > 0) {
                $result[$id] = $id;
            }
        }

        return array_values($result);
    }
}
