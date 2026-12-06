<?php


namespace Despi\Aiconnector\Main\Provider\Catalog;

use Bitrix\Main\Data\Cache;
use Despi\Aiconnector\Main\Dto\ModelInfo;
use Despi\Aiconnector\Main\Provider\Image\ImageParamDescriptor;

class ModelCatalogCache
{
    private const CACHE_DIR = '/despi.aiconnector/model_catalog';

    
    public const TTL = 21600;

    
    public const FAILURE_TTL = 300;

    
    private static array $sharedModels = [];

    
    private array $localModels = [];

    
    private static array $sharedModelsFailures = [];

    
    private array $localModelsFailures = [];

    




    private static int $incompleteReports = 0;

    
    private const MODELS_FAILURE_PREFIX = 'models_failed_v1_';

    










    private const MODELS_CACHE_PREFIX = 'models_v7_';

    


    public function __construct(private readonly bool $persistent = true)
    {
    }

    




    public static function buildModelsKey(string $providerType, string $endpoint, string $apiKey): string
    {
        return hash('sha256', "models\0" . $providerType . "\n" . $endpoint . "\n" . hash('sha256', $apiKey));
    }

    




    public static function reportIncompleteLoad(): void
    {
        self::$incompleteReports++;
    }

    







    public function models(string $key, callable $loader): array
    {
        return $this->cachedModels($key) ?? $this->loadModels($key, $loader);
    }

    







    public function modelsOrNull(string $key, callable $loader): ?array
    {
        $cached = $this->cachedModels($key);
        if ($cached !== null) {
            return $cached;
        }
        if ($this->modelsFailureRemembered($key)) {
            return null;
        }

        try {
            return $this->loadModels($key, $loader);
        } catch (\Throwable) {
            $this->rememberModelsFailure($key);
            return null;
        }
    }

    




    public function isComplete(string $key): bool
    {
        $entry = $this->readModelsMemory($key) ?? $this->readModelsPersistent($key);

        return $entry !== null && ($entry['incomplete'] ?? false) !== true;
    }

    


    protected function now(): int
    {
        return time();
    }

    


    private function cachedModels(string $key): ?array
    {
        $entry = $this->readModelsMemory($key) ?? $this->readModelsPersistent($key);
        if ($entry === null) {
            return null;
        }
        $this->writeModelsMemory($key, $entry);

        return $entry['models'];
    }

    



    private function loadModels(string $key, callable $loader): array
    {
        $reportsBefore = self::$incompleteReports;
        $models = $loader();
        $incomplete = self::$incompleteReports > $reportsBefore;
        $ttl = $incomplete ? self::FAILURE_TTL : self::TTL;

        $entry = ['expiresAt' => $this->now() + $ttl, 'models' => $models, 'incomplete' => $incomplete];
        $this->writeModelsMemory($key, $entry);
        $this->writeModelsPersistent($key, $entry, $ttl);

        return $models;
    }

    


    public function forget(string $key): void
    {
        unset($this->localModels[$key], $this->localModelsFailures[$key]);
        if ($this->persistent) {
            unset(self::$sharedModels[$key], self::$sharedModelsFailures[$key]);
            $cache = Cache::createInstance();
            $cache->clean(self::MODELS_CACHE_PREFIX . $key, self::CACHE_DIR);
            $cache->clean(self::MODELS_FAILURE_PREFIX . $key, self::CACHE_DIR);
        }
    }

    


    private function modelsFailureRemembered(string $key): bool
    {
        $expiresAt = $this->persistent
            ? (self::$sharedModelsFailures[$key] ?? null)
            : ($this->localModelsFailures[$key] ?? null);
        if ($expiresAt !== null && $expiresAt > $this->now()) {
            return true;
        }
        if (!$this->persistent) {
            return false;
        }

        $cache = Cache::createInstance();
        if (!$cache->initCache(self::FAILURE_TTL, self::MODELS_FAILURE_PREFIX . $key, self::CACHE_DIR)) {
            return false;
        }
        $vars = $cache->getVars();
        $expiresAt = is_array($vars) ? ($vars['expiresAt'] ?? null) : null;
        if (!is_int($expiresAt) || $expiresAt <= $this->now()) {
            return false;
        }
        self::$sharedModelsFailures[$key] = $expiresAt;

        return true;
    }

    


    private function rememberModelsFailure(string $key): void
    {
        $expiresAt = $this->now() + self::FAILURE_TTL;
        if (!$this->persistent) {
            $this->localModelsFailures[$key] = $expiresAt;
            return;
        }

        self::$sharedModelsFailures[$key] = $expiresAt;
        $cacheId = self::MODELS_FAILURE_PREFIX . $key;
        $cache = Cache::createInstance();
        $cache->noOutput();
        $cache->clean($cacheId, self::CACHE_DIR);
        if ($cache->startDataCache(self::FAILURE_TTL, $cacheId, self::CACHE_DIR)) {
            $cache->endDataCache(['expiresAt' => $expiresAt]);
        }
    }

    


    private function readModelsMemory(string $key): ?array
    {
        $entry = $this->persistent ? (self::$sharedModels[$key] ?? null) : ($this->localModels[$key] ?? null);

        return $entry !== null && $entry['expiresAt'] > $this->now() ? $entry : null;
    }

    


    private function writeModelsMemory(string $key, array $entry): void
    {
        if ($this->persistent) {
            self::$sharedModels[$key] = $entry;
        } else {
            $this->localModels[$key] = $entry;
        }
    }

    





    private function readModelsPersistent(string $key): ?array
    {
        if (!$this->persistent) {
            return null;
        }

        $cache = Cache::createInstance();
        if (!$cache->initCache(self::TTL, self::MODELS_CACHE_PREFIX . $key, self::CACHE_DIR)) {
            return null;
        }

        $vars = $cache->getVars();
        if (!is_array($vars) || !is_int($vars['expiresAt'] ?? null) || !is_array($vars['models'] ?? null)) {
            return null;
        }
        if ($vars['expiresAt'] <= $this->now()) {
            return null;
        }

        $models = [];
        foreach ($vars['models'] as $row) {
            $model = is_array($row) ? self::hydrateModel($row) : null;
            if ($model === null) {
                return null;
            }
            $models[] = $model;
        }

        return ['expiresAt' => $vars['expiresAt'], 'models' => $models, 'incomplete' => ($vars['incomplete'] ?? false) === true];
    }

    


    private function writeModelsPersistent(string $key, array $entry, int $ttl): void
    {
        if (!$this->persistent) {
            return;
        }

        $rows = array_map(static fn(ModelInfo $model): array => $model->toArray(), $entry['models']);

        $cacheId = self::MODELS_CACHE_PREFIX . $key;
        $cache = Cache::createInstance();
        $cache->noOutput();
        $cache->clean($cacheId, self::CACHE_DIR);
        if ($cache->startDataCache($ttl, $cacheId, self::CACHE_DIR)) {
            $cache->endDataCache(['expiresAt' => $entry['expiresAt'], 'models' => $rows, 'incomplete' => $entry['incomplete'] ?? false]);
        }
    }

    





    private static function hydrateModel(array $row): ?ModelInfo
    {
        $id = $row['id'] ?? null;
        $name = $row['name'] ?? null;
        $ownedBy = $row['ownedBy'] ?? null;
        $promptPrice = $row['promptPrice'] ?? null;
        $completionPrice = $row['completionPrice'] ?? null;
        $currency = $row['currency'] ?? null;
        $supportsReasoning = $row['supportsReasoning'] ?? null;
        $supportedParameters = self::stringList($row['supportedParameters'] ?? null);
        $reasoningControls = self::stringList($row['reasoningControls'] ?? null);
        $inputModalities = self::stringList($row['inputModalities'] ?? []);
        $outputModalities = self::stringList($row['outputModalities'] ?? []);
        $imagePrice = $row['imagePrice'] ?? '';
        $imageParams = self::imageParamList($row['imageParams'] ?? []);

        if (
            !is_string($id) || !is_string($name) || !is_string($ownedBy)
            || !is_string($promptPrice) || !is_string($completionPrice) || !is_string($currency)
            || !is_bool($supportsReasoning)
            || $supportedParameters === null || $reasoningControls === null
            || $inputModalities === null || $outputModalities === null
            || !is_string($imagePrice) || $imageParams === null
        ) {
            return null;
        }

        return new ModelInfo(
            id: $id,
            name: $name,
            ownedBy: $ownedBy,
            promptPrice: $promptPrice,
            completionPrice: $completionPrice,
            currency: $currency,
            supportedParameters: $supportedParameters,
            supportsReasoning: $supportsReasoning,
            reasoningControls: $reasoningControls,
            inputModalities: $inputModalities,
            outputModalities: $outputModalities,
            imagePrice: $imagePrice,
            imageParams: $imageParams,
        );
    }

    





    private static function imageParamList(mixed $value): ?array
    {
        if (!is_array($value) || !array_is_list($value)) {
            return null;
        }

        $list = [];
        foreach ($value as $item) {
            $descriptor = is_array($item) ? ImageParamDescriptor::fromArray($item) : null;
            if ($descriptor === null) {
                return null;
            }
            $list[] = $descriptor->toArray();
        }

        return $list;
    }

    


    private static function stringList(mixed $value): ?array
    {
        if (!is_array($value) || !array_is_list($value)) {
            return null;
        }

        $list = [];
        foreach ($value as $item) {
            if (!is_string($item)) {
                return null;
            }
            $list[] = $item;
        }

        return $list;
    }
}
