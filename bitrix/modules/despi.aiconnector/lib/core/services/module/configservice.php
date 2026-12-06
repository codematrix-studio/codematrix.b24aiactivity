<?php



namespace Despi\Aiconnector\Core\Services\Module;

class ConfigService
{
	public static function getModuleId(): string
	{
		return 'despi.aiconnector';
	}

	public static function getOption(string $optionName = '', mixed $defaultValue = false, string $siteId = ''): string
	{
		$defaultStr = is_scalar($defaultValue) || $defaultValue === null ? (string)$defaultValue : '';
		return \Bitrix\Main\Config\Option::get(self::getModuleId(), $optionName, $defaultStr, $siteId);
	}

	


	public static function getOptionArray(string $optionName = '', mixed $defaultValue = false, string $siteId = ''): array
	{
		$fieldValue = self::getOption($optionName, $defaultValue, $siteId);
		if (empty($fieldValue)) {
			return [];
		}
		$parts = explode(',', $fieldValue);
		if (count($parts) > 1) {
			return $parts;
		}
		return [$fieldValue];
	}

	public static function setOption(string $optionName = '', mixed $value = '', string $siteId = ''): void
	{
		$valueStr = is_scalar($value) || $value === null ? (string)$value : '';
		\Bitrix\Main\Config\Option::set(self::getModuleId(), $optionName, $valueStr, $siteId);
	}

	




	public static function deleteOption(string $optionName, string $siteId = ''): void
	{
		if ($optionName === '') {
			return;
		}
		$filter = ['name' => $optionName];
		if ($siteId !== '') {
			$filter['site_id'] = $siteId;
		}
		\Bitrix\Main\Config\Option::delete(self::getModuleId(), $filter);
	}

	public static function checkFeature(string $featureName = '', string $featureExist = 'Y'): bool
	{
		return self::getOption($featureName, 'N') === $featureExist;
	}
}
