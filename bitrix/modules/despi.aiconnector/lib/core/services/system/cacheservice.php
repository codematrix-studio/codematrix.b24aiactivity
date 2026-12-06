<?php



namespace Despi\Aiconnector\Core\Services\System;

use Bitrix\Main\Data\Cache as BxCache;
use Despi\Aiconnector\Core\Services\Module\ConfigService;

class CacheService
{
	public static function getCachePath(string $path = ''): string
	{
		return '/' . ConfigService::getModuleId() . '/' . $path . '/';
	}

	public static function getApiCacheId(): string
	{
		$currentCache = ConfigService::getOption('cache_api_id');
		if (empty($currentCache)) {
			$currentCache = self::refreshApiCacheId();
		}
		return $currentCache;
	}

	public static function refreshApiCacheId(): string
	{
		$currentCache = (string) time();
		ConfigService::setOption('cache_api_id', $currentCache);
		return $currentCache;
	}

	public static function getCacheData(string $cacheId = '', int $cacheTime = 0, string $path = ''): mixed
	{
		$obCache = BxCache::createInstance();
		if ($obCache->initCache($cacheTime, $cacheId . '_' . $cacheTime, self::getCachePath($path))) {
			$vars = $obCache->GetVars();
			return $vars['result'];
		}
		return null;
	}

	public static function setCacheData(mixed $data = null, string $cacheId = '', int $cacheTime = 0, string $path = ''): void
	{
		$obCache = BxCache::createInstance();
		if (!$obCache->initCache($cacheTime, $cacheId . '_' . $cacheTime, self::getCachePath($path))) {
			if ($obCache->startDataCache()) {
				if ((is_object($data) && property_exists($data, 'rows') && is_array($data->rows) && count($data->rows) <= 0) || (is_array($data) && count($data) <= 0)) {
					$obCache->abortDataCache();
				} else {
					$obCache->endDataCache(array('result' => $data));
				}
			}
		}
	}

	public static function clearCache(string $cacheId = '', string $path = ''): void
	{
		$obCache = BxCache::createInstance();
		$obCache->clean($cacheId, self::getCachePath($path));
	}
}
