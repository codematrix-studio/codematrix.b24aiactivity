<?php

declare(strict_types=1);

namespace WD\AI\Bitrix;

use Bitrix\Main\Config\Option as BxOption;

/**
 * Module options wrapper (`b_option`).
 *
 * `moduleId` is optional and defaults to the current module, so own options are
 * read as `Option::get('name')`. For other modules pass `moduleId` explicitly:
 * `Option::get('cookie_name', moduleId: 'main')`.
 */
class Option
{
	/**
	 * Get option value.
	 *
	 * @param string      $name         Option name
	 * @param mixed       $defaultValue Default value
	 * @param string|null $moduleId     Module ID (current module by default)
	 * @return mixed
	 */
	public static function get(string $name, mixed $defaultValue = null, ?string $moduleId = null): mixed
	{
		$moduleId ??= WD_AI;

		return BxOption::get($moduleId, $name, $defaultValue);
	}

	/**
	 * Set option value.
	 *
	 * @param string      $name     Option name
	 * @param mixed       $value    Option value
	 * @param string|null $moduleId Module ID (current module by default)
	 * @return void
	 */
	public static function set(string $name, mixed $value, ?string $moduleId = null): void
	{
		$moduleId ??= WD_AI;

		BxOption::set($moduleId, $name, $value);
	}

	/**
	 * Delete option value.
	 *
	 * @param string      $name     Option name
	 * @param string|null $moduleId Module ID (current module by default)
	 * @return void
	 */
	public static function delete(string $name, ?string $moduleId = null): void
	{
		$moduleId ??= WD_AI;

		BxOption::delete($moduleId, ['name' => $name]);
	}

	/**
	 * Delete all options matching the filter.
	 *
	 * @param array<string,string> $filter   Filter (e.g. `['name' => 'foo']`)
	 * @param string|null          $moduleId Module ID (current module by default)
	 * @return void
	 */
	public static function deleteAll(array $filter = [], ?string $moduleId = null): void
	{
		$moduleId ??= WD_AI;

		BxOption::delete($moduleId, $filter);
	}
}
