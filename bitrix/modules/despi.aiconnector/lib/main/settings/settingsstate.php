<?php



namespace Despi\Aiconnector\Main\Settings;

use Bitrix\Main\ArgumentException;
use Despi\Aiconnector\Core\Debug\Loger;
use Despi\Aiconnector\Core\Profiles\ProfileManager;
use Despi\Aiconnector\Core\Settings\SettingsManager;
use Despi\Aiconnector\Core\Settings\Core\SettingsTypes;
use Despi\Aiconnector\Main\Enum\ModuleFileOwnerType;
use Despi\Aiconnector\Main\Image\ModuleFileOwner;
use Despi\Aiconnector\Main\Image\ModuleFileStore;
use Despi\Aiconnector\Main\Services\Module\LangMsg;
use Despi\Aiconnector\Main\Settings\Map\SettingsBounds;
use Despi\Aiconnector\Main\Storage\Orm\ModuleFileTable;

class SettingsState
{
    private static ?SettingsState $instance = null;

    private function __construct(){}

    private function __clone() {}
    public function __wakeup() {}

    public static function getInstance(): SettingsState
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    
    private const PIPELINE_STEPS_CODE = 'PIPELINE_PIPELINE_STEPS';

    




    public function setValue(string $code, mixed $value, string $type, bool $sensitive = false): void
    {
        
        
        SettingsBounds::assertInRange($code, $value);
        $isSteps = $code === self::PIPELINE_STEPS_CODE && is_array($value);
        $profileId = 0;
        $previousStaticIds = [];
        $newStaticIds = [];
        if ($isSteps) {
            
            
            $invalidPattern = PipelineStepRows::findInvalidPattern($value);
            if ($invalidPattern !== null) {
                throw new ArgumentException($invalidPattern);
            }

            
            
            $profileId = ProfileManager::getInstance()->getProfileId();
            $newStaticIds = ModuleFileStore::extractStaticFileIds($value);
            $this->assertOwnStaticImages($newStaticIds, $profileId);
            $previousStaticIds = $this->readStaticIds(SettingsManager::getInstance()->getValue($code, []));
        }
        $type = self::getSettingsType($type);
        SettingsManager::getInstance()->setValue($code, $value, $type, $sensitive);

        if ($isSteps) {
            $this->releaseOwnStatic(array_values(array_diff($previousStaticIds, $newStaticIds)), $profileId);
        }
    }

    public function getValue(string $code, mixed $default = null): mixed
    {
        return SettingsManager::getInstance()->getValue($code, $default);
    }

    public function clearAll(): bool
    {
        return SettingsManager::getInstance()->clearAll();
    }

    






    public function copyFromProfile(int $sourceProfileId): int
    {
        $targetProfileId = ProfileManager::getInstance()->getProfileId();
        $previousStaticIds = $this->readStaticIds(SettingsManager::getInstance()->getValue(self::PIPELINE_STEPS_CODE, []));

        $copied = SettingsManager::getInstance()->copyFromProfile($sourceProfileId);

        if ($sourceProfileId !== $targetProfileId) {
            $newStaticIds = $this->copyStaticImages($sourceProfileId, $targetProfileId);
            $this->releaseOwnStatic(array_values(array_diff($previousStaticIds, $newStaticIds)), $targetProfileId);
        }

        return $copied;
    }

    public static function getSettingsType(string $type): SettingsTypes
    {
        switch ($type) {
            case 'integer':
                return SettingsTypes::INTEGER;
            case 'double':
                return SettingsTypes::DOUBLE;
            case 'boolean':
                return SettingsTypes::BOOLEAN;
            case 'associative_array':
            case 'integer_array':
            case 'string_array':
            case 'json_array':
                return SettingsTypes::ARRAY;
            case 'object':
            case 'datamodel':
                return SettingsTypes::OBJECT;
            default:
                return SettingsTypes::STRING;
        }
    }

    



    private function assertOwnStaticImages(array $fileIds, int $profileId): void
    {
        if ($fileIds === []) {
            return;
        }

        $own = $this->filterOwnStatic($fileIds, $profileId);
        foreach ($fileIds as $fileId) {
            if (!in_array($fileId, $own, true)) {
                throw new ArgumentException(LangMsg::get('SETTINGS_STATE_STATIC_IMAGE_FOREIGN', [
                    '#FILE_ID#' => $fileId,
                ]));
            }
        }
    }

    





    private function filterOwnStatic(array $fileIds, int $profileId): array
    {
        if ($fileIds === [] || $profileId <= 0) {
            return [];
        }

        $own = [];
        $rows = ModuleFileTable::getList([
            'select' => ['FILE_ID'],
            'filter' => [
                '@FILE_ID' => $fileIds,
                '=OWNER_TYPE' => ModuleFileOwnerType::Static->value,
                '=PROFILE_ID' => $profileId,
            ],
        ]);
        while ($row = $rows->fetch()) {
            $own[] = (int)$row['FILE_ID'];
        }

        return $own;
    }

    




    private function releaseOwnStatic(array $fileIds, int $profileId): void
    {
        $own = $this->filterOwnStatic($fileIds, $profileId);
        if ($own === []) {
            return;
        }

        $store = new ModuleFileStore();
        foreach ($own as $fileId) {
            try {
                $store->release($fileId);
            } catch (\Throwable $e) {
                
                $this->logError($profileId, LangMsg::get('SETTINGS_STATE_STATIC_RELEASE_FAILED', [
                    '#FILE_ID#' => $fileId,
                    '#ERROR#' => $e->getMessage(),
                ]));
            }
        }
    }

    







    private function copyStaticImages(int $sourceProfileId, int $targetProfileId): array
    {
        $raw = SettingsManager::getInstance()->getValue(self::PIPELINE_STEPS_CODE, []);
        if (!is_array($raw)) {
            return [];
        }
        
        $allIds = ModuleFileStore::extractStaticFileIds($raw);
        if ($allIds === []) {
            return [];
        }
        
        $own = $this->filterOwnStatic($allIds, $targetProfileId);
        if (count($own) === count($allIds)) {
            return $allIds;
        }

        $sourceOwn = $this->filterOwnStatic($allIds, $sourceProfileId);

        $store = new ModuleFileStore();
        $rewritten = self::mapStepRows($raw, function (array $row, int $order) use ($store, $targetProfileId, $sourceProfileId, $own, $sourceOwn): array {
            if (!array_key_exists(PipelineStepRows::STATIC_IMAGES_KEY, $row)) {
                return $row;
            }
            $value = $row[PipelineStepRows::STATIC_IMAGES_KEY];
            $wasString = is_string($value);
            if (is_string($value)) {
                $value = trim($value) === '' ? [] : json_decode($value, true);
            }
            if (!is_array($value) || $value === []) {
                return $row;
            }

            $items = [];
            foreach ($value as $item) {
                if (!is_array($item)) {
                    continue;
                }
                $rawId = $item['file_id'] ?? null;
                $fileId = is_int($rawId) || (is_string($rawId) && ctype_digit($rawId)) ? (int)$rawId : 0;
                if ($fileId <= 0) {
                    continue;
                }
                if (in_array($fileId, $own, true)) {
                    $items[] = $item;
                    continue;
                }
                
                
                if (!in_array($fileId, $sourceOwn, true)) {
                    $this->logError($targetProfileId, LangMsg::get('SETTINGS_STATE_STATIC_COPY_FAILED', [
                        '#FILE_ID#' => $fileId,
                        '#STEP#' => $order,
                        '#ERROR#' => LangMsg::get('SETTINGS_STATE_STATIC_NOT_SOURCE', ['#PROFILE_ID#' => $sourceProfileId]),
                    ]));
                    continue;
                }
                try {
                    $item['file_id'] = $store->copyFile($fileId, ModuleFileOwner::static($targetProfileId, $order));
                    $items[] = $item;
                } catch (\Throwable $e) {
                    $this->logError($targetProfileId, LangMsg::get('SETTINGS_STATE_STATIC_COPY_FAILED', [
                        '#FILE_ID#' => $fileId,
                        '#STEP#' => $order,
                        '#ERROR#' => $e->getMessage(),
                    ]));
                }
            }

            $row[PipelineStepRows::STATIC_IMAGES_KEY] = $wasString
                ? (string)json_encode($items, JSON_UNESCAPED_UNICODE)
                : $items;

            return $row;
        });

        SettingsManager::getInstance()->setValue(self::PIPELINE_STEPS_CODE, $rewritten, SettingsTypes::ARRAY);

        
        return ModuleFileStore::extractStaticFileIds($rewritten);
    }

    







    private static function mapStepRows(array $raw, \Closure $map): array
    {
        $isComplex = is_array($raw['complex_value'] ?? null);
        
        $container = $isComplex ? $raw['complex_value'] : $raw;

        $order = 0;
        foreach ($container as $key => $item) {
            if (!is_array($item)) {
                continue;
            }
            $hasValue = array_key_exists('value', $item);
            $value = $item['value'] ?? $item;
            if (!is_array($value)) {
                continue;
            }
            $order++;
            
            $mapped = $map($value, $order);
            if ($hasValue) {
                $item['value'] = $mapped;
                $container[$key] = $item;
            } else {
                $container[$key] = $mapped;
            }
        }

        if ($isComplex) {
            $raw['complex_value'] = $container;
            return $raw;
        }

        return $container;
    }

    


    private function readStaticIds(mixed $raw): array
    {
        if (!is_array($raw)) {
            return [];
        }
        
        return ModuleFileStore::extractStaticFileIds($raw);
    }

    private function logError(int $profileId, string $message): void
    {
        try {
            $logger = new Loger();
            $logger->addErrorMessage($message);
            $logger->exportLog(LangMsg::get('SETTINGS_STATE_LOG_HEAD', ['#PROFILE_ID#' => $profileId]));
        } catch (\Throwable $e) {
            
            unset($e);
        }
    }
}
