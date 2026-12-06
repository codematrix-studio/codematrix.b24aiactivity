<?php


namespace Despi\Aiconnector\Core\Settings\Core;

use Despi\Aiconnector\Core\Journal\Core\JournalAction;
use Despi\Aiconnector\Core\Journal\JournalManager;
use Despi\Aiconnector\Core\Services\Module\LangMsg;

class SettingsService
{
    private const ENTITY_TYPE_LANG_ID = 'ORM_TABLE_SETTINGS_LABEL';
    private const ENTITY_TYPE_FALLBACK = 'Settings';

    
    private const CACHE_TTL = 3600;

    
    private const CACHE_KEY_PREFIX = 'despi.aiconnector_settings_';

    








    private static array $profileValues = [];

    private SettingsTableRepo $repository;
    private Validators\SettingsValidator $validator;

    public function __construct(
        SettingsTableRepo $repository = null,
        Validators\SettingsValidator $validator = null
    ) {
        $this->repository = $repository ?? new SettingsTableRepo();
        $this->validator = $validator ?? new Validators\SettingsValidator();
    }

    public function setSettingValue(
        int $profileId,
        string $code,
        mixed $value,
        SettingsTypes $type,
        bool $sensitive = false
    ): bool {
        $this->validator->validateProfileId($profileId);
        $this->validator->validateCode($code);

        $validatedValue = $this->validator->validateValue($value, $type);
        $userId = $this->getCurrentUserId();

        
        
        $existing = $this->repository->findByProfileIdAndCode($profileId, $code);

        if ($existing === null) {
            $newId = $this->repository->add([
                'PROFILE_ID' => $profileId,
                'CODE' => $code,
                'VALUE' => $validatedValue,
                'UPDATED_AT' => new \Bitrix\Main\Type\DateTime(),
                'MODIFIED_BY_USER_ID' => $userId,
            ]);
            
            
            self::resetCache($profileId);

            $this->logChange(
                profileId: $profileId,
                entityId: $newId,
                action: JournalAction::CREATE,
                code: $code,
                oldValue: null,
                newValue: $validatedValue,
                sensitive: $sensitive,
            );

            return true;
        }

        $existingId = is_scalar($existing['ID']) ? (int)$existing['ID'] : 0;
        $oldValue = $existing['VALUE'] ?? null;

        $result = $this->repository->update($existingId, [
            'VALUE' => $validatedValue,
            'UPDATED_AT' => new \Bitrix\Main\Type\DateTime(),
            'MODIFIED_BY_USER_ID' => $userId,
        ]);
        self::resetCache($profileId);

        $this->logChange(
            profileId: $profileId,
            entityId: $existingId,
            action: JournalAction::UPDATE,
            code: $code,
            oldValue: $oldValue,
            newValue: $validatedValue,
            sensitive: $sensitive,
        );

        return $result;
    }

    public function getSettingValue(int $profileId, string $code, mixed $default = null): mixed
    {
        $this->validator->validateProfileId($profileId);
        $this->validator->validateCode($code);

        $values = $this->loadProfileValues($profileId);
        
        return array_key_exists($code, $values) ? $values[$code] : $default;
    }

    






    public static function resetCache(?int $profileId = null): void
    {
        if ($profileId === null) {
            self::$profileValues = [];
        } else {
            unset(self::$profileValues[$profileId]);
        }

        try {
            $managedCache = \Bitrix\Main\Application::getInstance()->getManagedCache();
            if ($profileId === null) {
                $managedCache->cleanDir(SettingsTable::getTableName());
            } else {
                $managedCache->clean(self::CACHE_KEY_PREFIX . $profileId, SettingsTable::getTableName());
            }
        } catch (\Throwable) {
            
        }
    }

    




    private function loadProfileValues(int $profileId): array
    {
        if (isset(self::$profileValues[$profileId])) {
            return self::$profileValues[$profileId];
        }

        $cacheKey = self::CACHE_KEY_PREFIX . $profileId;
        $managedCache = null;
        try {
            $managedCache = \Bitrix\Main\Application::getInstance()->getManagedCache();
            if ($managedCache->read(self::CACHE_TTL, $cacheKey, SettingsTable::getTableName())) {
                $cached = $managedCache->get($cacheKey);
                if (is_array($cached)) {
                    
                    self::$profileValues[$profileId] = $cached;
                    return $cached;
                }
            }
        } catch (\Throwable) {
            $managedCache = null;
        }

        $values = [];
        foreach ($this->repository->findAllByProfileId($profileId) as $row) {
            $code = isset($row['CODE']) && is_string($row['CODE']) ? $row['CODE'] : '';
            if ($code === '') {
                continue;
            }
            $values[$code] = $row['VALUE'] ?? null;
        }

        self::$profileValues[$profileId] = $values;
        if ($managedCache !== null) {
            try {
                $managedCache->set($cacheKey, $values);
            } catch (\Throwable) {
                
            }
        }

        return $values;
    }

    public function copyProfileSettings(int $fromProfileId, int $toProfileId): int
    {
        $this->validator->validateProfileId($fromProfileId);
        $this->validator->validateProfileId($toProfileId);

        if ($fromProfileId === $toProfileId) {
            return 0;
        }

        $sourceSettings = $this->repository->findAllByProfileId($fromProfileId);
        if ($sourceSettings === []) {
            return 0;
        }

        $userId = $this->getCurrentUserId();
        $copied = 0;

        foreach ($sourceSettings as $row) {
            $code = isset($row['CODE']) && is_string($row['CODE']) ? $row['CODE'] : '';
            if ($code === '') {
                continue;
            }
            $this->repository->upsert($toProfileId, $code, $row['VALUE'] ?? null, $userId);
            $copied++;
        }
        self::resetCache($toProfileId);

        if ($copied > 0) {
            JournalManager::getInstance()->log(
                profileId: $toProfileId,
                entityType: $this->resolveEntityType(),
                entityId: null,
                action: JournalAction::UPDATE,
                payload: [
                    'message' => LangMsg::get('SETTINGS_SERVICE_JOURNAL_COPY_MESSAGE', [
                        '#FROM_PROFILE_ID#' => (string)$fromProfileId,
                        '#COUNT#' => (string)$copied,
                    ]),
                    'from_profile_id' => $fromProfileId,
                    'to_profile_id' => $toProfileId,
                    'copied_count' => $copied,
                ],
            );
        }

        return $copied;
    }

    public function clearProfileSettings(int $profileId): bool
    {
        $this->validator->validateProfileId($profileId);
        $clearedCount = count($this->repository->findAll(['=PROFILE_ID' => $profileId]));
        $result = $this->repository->deleteByProfileId($profileId);
        self::resetCache($profileId);
        $this->repository->resetAutoIncrementIfEmpty();

        if ($clearedCount > 0) {
            JournalManager::getInstance()->log(
                profileId: $profileId,
                entityType: $this->resolveEntityType(),
                entityId: null,
                action: JournalAction::DELETE,
                payload: [
                    'message' => LangMsg::get('SETTINGS_SERVICE_JOURNAL_CLEAR_MESSAGE', [
                        '#PROFILE_ID#' => (string)$profileId,
                        '#COUNT#' => (string)$clearedCount,
                    ]),
                    'cleared_count' => $clearedCount,
                ],
            );
        }

        return $result;
    }

    private function logChange(
        int $profileId,
        int $entityId,
        JournalAction $action,
        string $code,
        mixed $oldValue,
        mixed $newValue,
        bool $sensitive,
    ): void {
        $payload = [
            'message' => LangMsg::get($this->messageId($action), ['#CODE#' => $code]),
            'code' => $code,
            'old' => $sensitive ? $this->maskSensitiveValue($oldValue) : $oldValue,
            'new' => $sensitive ? $this->maskSensitiveValue($newValue) : $newValue,
        ];
        if ($sensitive) {
            $payload['sensitive'] = true;
        }

        JournalManager::getInstance()->log(
            profileId: $profileId,
            entityType: $this->resolveEntityType(),
            entityId: $entityId,
            action: $action,
            payload: $payload,
        );
    }

    private function messageId(JournalAction $action): string
    {
        return match ($action) {
            JournalAction::CREATE => 'SETTINGS_SERVICE_JOURNAL_CREATE_MESSAGE',
            JournalAction::UPDATE => 'SETTINGS_SERVICE_JOURNAL_UPDATE_MESSAGE',
            JournalAction::DELETE => 'SETTINGS_SERVICE_JOURNAL_DELETE_MESSAGE',
            JournalAction::OTHER => 'SETTINGS_SERVICE_JOURNAL_UPDATE_MESSAGE',
        };
    }

    







    private function resolveEntityType(): string
    {
        $resolved = LangMsg::get(self::ENTITY_TYPE_LANG_ID);
        return $resolved !== '' ? $resolved : self::ENTITY_TYPE_FALLBACK;
    }

    





    private function maskSensitiveValue(mixed $value): ?string
    {
        if ($value === null || $value === '' || !is_scalar($value)) {
            return null;
        }
        $stringValue = (string)$value;
        $length = mb_strlen($stringValue);
        if ($length === 0) {
            return null;
        }
        if ($length <= 10) {
            return '***';
        }
        return '***' . mb_substr($stringValue, -3);
    }

    
    private function getCurrentUserId(): int
    {
        global $USER;
        if ($USER instanceof \CUser) {
            $userId = (int)$USER->GetID();
            if ($userId > 0) {
                return $userId;
            }
        }
        return 0;
    }
}
