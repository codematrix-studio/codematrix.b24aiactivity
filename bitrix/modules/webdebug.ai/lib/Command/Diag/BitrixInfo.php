<?php

declare(strict_types=1);

namespace WD\AI\Command\Diag;

use Bitrix\Main\Config\Configuration as BxConfiguration;
use Bitrix\Main\Composite\Helper as BxComposite;
use Bitrix\Main\Config\Option as BxOption;
use Bitrix\Main\Type\DateTime as BxDateTime;
use Bitrix\Main\Loader as BxLoader;
use Bitrix\Main\Application as BxApplication;
use CModule as BxModule;
use CUser as BxUser;

use WD\AI\Bitrix\Module as ModuleHelper;
use WD\AI\Bitrix\User as UserHelper;
use WD\AI\Command\AbstractCommand;
use WD\AI\Command\CommandAccessDeniedException;
use WD\AI\Command\CommandException;
use WD\AI\Command\ReadCommand;
use WD\AI\Command\File\FileData;
use WD\AI\Support\File;
use WD\AI\Support\SecretMask;

#[ReadCommand(id: 'diag:bitrix.info')]
final class BitrixInfo extends AbstractCommand
{
	private const DB_PATHS = [
		'/bitrix/php_interface/dbconn.php',
		'/local/php_interface/dbconn.php',
	];

	public function getTitle(): string
	{
		return $this->loc('TITLE');
	}

	public function getDescription(): string
	{
		return $this->loc('DESCRIPTION');
	}

	public function getParameters(): array
	{
		return [
			'additionalProperties' => false,
			'type' => 'object',
		];
	}

	public function getResult(): array
	{
		return [
			'properties' => [
				'bitrix' => [
					'additionalProperties' => true,
					'type' => 'object',
				],
			],
			'type' => 'object',
		];
	}

	/**
	 * @return list<string>
	 */
	public function getHints(): array
	{
		return [
			$this->loc('HINT_CONFIG'),
			$this->loc('HINT_MODULES'),
			$this->loc('HINT_UPDATES'),
			$this->loc('HINT_BACKUP'),
			$this->loc('HINT_DB'),
		];
	}

	protected function doExecute(array $params): array
	{
		unset($params);

		if (!UserHelper::isAdmin()) {
			throw new CommandAccessDeniedException($this->loc('ERROR_ACCESS'));
		}

		$backups = $this->backups();

		return [
			'bitrix' => [
				'AUTO' => (int)BxOption::get('main', 'dump_auto_enable', '0') > 0,
				'BACKUP_COUNT' => count($backups),
				'BACKUP_LAST' => $backups[0]['DATE'] ?? null,
				'BITRIX_VERSION' => ModuleHelper::getModuleVersion('main'),
				'BITRIX_VERSION_DATE' => defined('SM_VERSION_DATE') ? (string)SM_VERSION_DATE : null,
				'BX_UTF' => defined('BX_UTF') ? (bool)constant('BX_UTF') : null,
				'CACHE' => [
					'COMPONENT_CACHE' => BxOption::get('main', 'component_cache_on', 'Y') === 'Y',
					'MANAGED_CACHE' => BxOption::get('main', 'component_managed_cache_on', 'Y') !== 'N'
						|| defined('BX_COMP_MANAGED_CACHE'),
					'COMPOSITE_CACHE' => $this->compositeCache(),
					'COMPOSITE_OPTIONS' => $this->composite(),
				],
				'CONFIG' => $this->config(),
				'DB' => $this->dbconn(),
				'LAST_DB_OPTIMIZATION_TIME' => $this->lastDbOptimization(),
				'LAST_UPDATE_CHECK' => $this->lastUpdateCheck(),
				'LAST_UPDATE_INSTALL' => $this->lastUpdateInstall(),
				'LICENSE_HASH' => $this->licenseHash(),
				'MODULES' => $this->modules(),
				...$this->availableUpdates(),
				'USERS' => $this->users(),
			],
		];
	}

	/**
	 * Read dbconn.php files with masked secrets.
	 *
	 * @throws CommandException
	 * @return list<array{PATH: string, CONTENT: string}>
	 */
	private function dbconn(): array
	{
		$root = File::documentRoot();
		$files = [];

		foreach (self::DB_PATHS as $path) {
			$absolute = $root . $path;

			if (!is_file($absolute) || !is_readable($absolute)) {
				continue;
			}

			$content = file_get_contents($absolute);

			if (!is_string($content)) {
				throw new CommandException($this->loc('ERROR_DB_READ'));
			}

			$files[] = [
				'PATH' => $path,
				'CONTENT' => SecretMask::maskPhp($content),
			];
		}

		return $files;
	}

	/**
	 * Get user counters: total, active and active administrators.
	 *
	 * @return array{TOTAL: int, ACTIVE: int, ADMINS: int}
	 */
	private function users(): array
	{
		$total = 0;
		$active = 0;
		$result = BxUser::GetList('ID', 'ASC', [], ['FIELDS' => ['ID', 'ACTIVE']]);

		while ($row = $result->Fetch()) {
			$total++;

			if (($row['ACTIVE'] ?? 'N') === 'Y') {
				$active++;
			}
		}

		$admins = 0;
		$result = BxUser::GetList('ID', 'ASC', [
			'ACTIVE' => 'Y',
			'GROUPS_ID' => 1,
		], ['FIELDS' => ['ID']]);

		while ($result->Fetch()) {
			$admins++;
		}

		return [
			'TOTAL' => $total,
			'ACTIVE' => $active,
			'ADMINS' => $admins,
		];
	}

	/**
	 * Get the last database optimization time in the site date format.
	 *
	 * @return string|null
	 */
	private function lastDbOptimization(): ?string
	{
		$timestamp = (int)BxOption::get('main', 'LAST_DB_OPTIMIZATION_TIME', '0');

		if ($timestamp <= 0) {
			return null;
		}

		return BxDateTime::createFromTimestamp($timestamp)->toString();
	}

	/**
	 * Get local backup archives from the Bitrix backup directory.
	 *
	 * Multi-part archives are grouped by their base file name, matching the
	 * backup list in the admin panel.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function backups(): array
	{
		$root = File::documentRoot()
			. (defined('BX_ROOT') ? (string)BX_ROOT : '/bitrix')
			. '/backup';

		if (!is_dir($root)) {
			return [];
		}

		$entries = scandir($root);

		if ($entries === false) {
			return [];
		}

		$result = [];

		foreach ($entries as $name) {
			$path = $root . '/' . $name;

			if (
				!is_file($path)
				|| preg_match('#^(.*\.(?:enc|tar|gz|sql))(?:\.([0-9]+))?$#', $name, $matches) !== 1
			) {
				continue;
			}

			$key = $matches[1];
			$size = filesize($path);
			$mtime = filemtime($path);

			if (!isset($result[$key])) {
				$result[$key] = [
					'DATE' => null,
					'MTIME' => 0,
					'NAME' => $key,
					'PARTS' => 0,
					'SIZE' => 0,
				];
			}

			$result[$key]['PARTS']++;
			$result[$key]['SIZE'] += $size === false ? 0 : $size;

			if ($mtime !== false && $mtime > $result[$key]['MTIME']) {
				$result[$key]['MTIME'] = $mtime;
				$result[$key]['DATE'] = BxDateTime::createFromTimestamp($mtime)->toString();
			}
		}

		$result = array_values($result);
		usort(
			$result,
			static fn(array $left, array $right): int => $right['MTIME'] <=> $left['MTIME']
		);

		foreach ($result as &$item) {
			unset($item['MTIME']);
		}

		return $result;
	}

	/**
	 * Get the composite cache mode.
	 *
	 * @return bool|string true for standard composite, false for disabled, or "auto".
	 */
	private function compositeCache(): bool|string
	{
		if (!BxComposite::isOn()) {
			return false;
		}

		$options = BxComposite::getOptions();

		return ($options['AUTO_COMPOSITE'] ?? 'N') === 'Y' ? 'auto' : true;
	}

	/**
	 * Get composite mode flags and options.
	 *
	 * @return array<string, mixed>
	 */
	private function composite(): array
	{
		$options = BxComposite::getOptions();
		$isOn = BxComposite::isOn();
		$isAuto = $isOn && ($options['AUTO_COMPOSITE'] ?? 'N') === 'Y';
		$result = [];

		foreach ($options as $name => $value) {
			if (!str_starts_with((string)$name, '~')) {
				$result[(string)$name] = $value;
			}
		}

		return [
			...$result,
			'AUTO_COMPOSITE' => $isAuto,
			'COMPOSITE' => $isOn && !$isAuto,
			'ON' => $isOn,
		];
	}

	/**
	 * Get the last update check time.
	 *
	 * @return string|null
	 */
	private function lastUpdateCheck(): ?string
	{
		return $this->lastUpdateTime(
			'update_system_check_time',
			'update_system_check'
		);
	}

	/**
	 * Get the last successful update installation time.
	 *
	 * @return string|null
	 */
	private function lastUpdateInstall(): ?string
	{
		return $this->lastUpdateTime(
			'update_system_update_time',
			'update_system_update'
		);
	}

	/**
	 * Resolve a timestamp or a legacy formatted date from options.
	 *
	 * @param string $timeOption
	 * @param string $dateOption
	 * @return string|null
	 */
	private function lastUpdateTime(string $timeOption, string $dateOption): ?string
	{
		$timestamp = (int)BxOption::get('main', $timeOption, '0');

		if ($timestamp > 0) {
			return BxDateTime::createFromTimestamp($timestamp)->toString();
		}

		$value = trim((string)BxOption::get('main', $dateOption, '-'));

		return $value === '' || $value === '-' ? null : $value;
	}

	/**
	 * Get the public license hash.
	 *
	 * @return string|null
	 */
	private function licenseHash(): ?string
	{
		$licenseClass = 'Bitrix\\Main\\License';

		if (class_exists($licenseClass)) {
			$reflection = new \ReflectionClass($licenseClass);

			if ($reflection->hasMethod('getPublicHashKey')) {
				try {
					$license = BxApplication::getInstance()->getLicense();
					$hash = $license->getPublicHashKey();

					if ($hash !== '') {
						return $hash;
					}
				} catch (\Throwable) {
					// Fall back to the legacy update client below.
				}
			}
		}

		return $this->legacyLicenseHash();
	}

	/**
	 * Calculate the public license hash for older Bitrix versions.
	 *
	 * @return string|null
	 */
	private function legacyLicenseHash(): ?string
	{
		$path = File::documentRoot()
			. '/bitrix/modules/main/classes/general/update_client_partner.php';

		if (!is_file($path)) {
			return null;
		}

		try {
			require_once $path;
		} catch (\Throwable) {
			return null;
		}

		if (!class_exists('CUpdateClientPartner', false)) {
			return null;
		}

		$reflection = new \ReflectionClass('CUpdateClientPartner');

		if (!$reflection->hasMethod('GetLicenseKey')) {
			return null;
		}

		try {
			$key = (string)\CUpdateClientPartner::GetLicenseKey();
		} catch (\Throwable) {
			return null;
		}

		return $key === '' ? null : md5('BITRIX' . $key . 'LICENCE');
	}

	/**
	 * Get available standard and partner module updates.
	 *
	 * @return array<string, mixed>
	 */
	private function availableUpdates(): array
	{
		$stableOnly = BxOption::get('main', 'stable_versions_only', 'Y') === 'Y';
		$standard = $this->standardUpdates($stableOnly);
		$partner = $this->partnerUpdates($stableOnly);

		return [
			'LICENSE_DATE_TO' => $standard['LICENSE_DATE_TO'],
			'LICENSE_DAYS_LEFT' => $standard['LICENSE_DAYS_LEFT'],
			'LICENSE_EDITION' => $standard['LICENSE_EDITION'],
			'PARTNER_UPDATES' => $partner['MODULES'],
			'PARTNER_UPDATES_ERROR' => $partner['ERROR'],
			'SITE_UPDATE_REQUIRED' => $standard['SITE_UPDATE_REQUIRED'],
			'STABLE_ONLY' => $stableOnly,
			'UPDATES' => $standard['MODULES'],
			'UPDATES_ERROR' => $standard['ERROR'],
		];
	}

	/**
	 * Get updates of standard modules.
	 *
	 * @return array{
	 *     ERROR: string|null,
	 *     LICENSE_DATE_TO: string|null,
	 *     LICENSE_DAYS_LEFT: int|null,
	 *     LICENSE_EDITION: string|null,
	 *     MODULES: array<string, string>,
	 *     SITE_UPDATE_REQUIRED: bool
	 * }
	 */
	private function standardUpdates(bool $stableOnly): array
	{
		$result = [
			'ERROR' => null,
			'LICENSE_DATE_TO' => null,
			'LICENSE_DAYS_LEFT' => null,
			'LICENSE_EDITION' => null,
			'MODULES' => [],
			'SITE_UPDATE_REQUIRED' => false,
		];
		$path = File::documentRoot()
			. '/bitrix/modules/main/classes/general/update_client.php';

		if (!$this->loadUpdateClient($path, 'CUpdateClient')) {
			$result['ERROR'] = $this->loc('ERROR_UPDATES_CLIENT');

			return $result;
		}

		$error = '';
		$locked = false;

		try {
			$locked = \CUpdateClient::Lock();

			if (!$locked) {
				$result['ERROR'] = $this->loc('ERROR_UPDATES_LOCK');

				return $result;
			}

			$list = \CUpdateClient::GetUpdatesList(
				$error,
				$this->languageId(),
				$stableOnly ? 'Y' : 'N'
			);
		} catch (\Throwable) {
			$result['ERROR'] = $this->loc('ERROR_UPDATES_REQUEST');

			return $result;
		} finally {
			if ($locked) {
				\CUpdateClient::UnLock();
			}
		}

		if (!is_array($list)) {
			$result['ERROR'] = $this->updateError(
				$error,
				$this->loc('ERROR_UPDATES_REQUEST')
			);

			return $result;
		}

		$result['SITE_UPDATE_REQUIRED'] = $this->isSiteUpdateRequired($list);
		$client = $list['CLIENT'][0]['@'] ?? [];
		$client = is_array($client) ? $client : [];
		$edition = trim((string)($client['LICENSE'] ?? ''));
		$dateTo = trim((string)($client['DATE_TO_SOURCE'] ?? $client['DATE_TO'] ?? ''));
		$result['LICENSE_EDITION'] = $edition === '' ? null : $edition;
		$result['LICENSE_DATE_TO'] = $dateTo === '' ? null : $dateTo;
		$expiresAt = $dateTo === '' ? false : strtotime($dateTo);
		$result['LICENSE_DAYS_LEFT'] = $expiresAt === false
			? null
			: (int)floor(($expiresAt - time()) / 86400);

		if (!$result['SITE_UPDATE_REQUIRED']) {
			$result['MODULES'] = $this->updateVersionMap(
				$list['MODULES'][0]['#']['MODULE'] ?? []
			);
		}

		return $result;
	}

	/**
	 * Get updates of partner and marketplace modules.
	 *
	 * @return array{
	 *     ERROR: string|null,
	 *     MODULES: array<string, string>
	 * }
	 */
	private function partnerUpdates(bool $stableOnly): array
	{
		$result = [
			'ERROR' => null,
			'MODULES' => [],
		];
		$path = File::documentRoot()
			. '/bitrix/modules/main/classes/general/update_client_partner.php';

		if (!$this->loadUpdateClient($path, 'CUpdateClientPartner')) {
			$result['ERROR'] = $this->loc('ERROR_PARTNER_UPDATES_CLIENT');

			return $result;
		}

		$error = '';

		try {
			$requested = \CUpdateClientPartner::GetRequestedModules('');
			$list = \CUpdateClientPartner::GetUpdatesList(
				$error,
				$this->languageId(),
				$stableOnly ? 'Y' : 'N',
				$requested
			);
		} catch (\Throwable) {
			$result['ERROR'] = $this->loc('ERROR_PARTNER_UPDATES_REQUEST');

			return $result;
		}

		if (!is_array($list)) {
			$result['ERROR'] = $this->updateError(
				$error,
				$this->loc('ERROR_PARTNER_UPDATES_REQUEST')
			);

			return $result;
		}

		$result['MODULES'] = $this->updateVersionMap($list['MODULE'] ?? []);

		return $result;
	}

	/**
	 * Build a module-code keyed map of latest available versions.
	 *
	 * @param mixed $items
	 * @return array<string, string>
	 */
	private function updateVersionMap(mixed $items): array
	{
		$map = [];

		if (!is_array($items)) {
			return $map;
		}

		foreach ($items as $item) {
			if (!is_array($item)) {
				continue;
			}

			$meta = is_array($item['@'] ?? null) ? $item['@'] : [];
			$moduleId = (string)($meta['ID'] ?? '');

			if ($moduleId === '') {
				continue;
			}

			$latest = '';
			$rawVersions = $item['#']['VERSION'] ?? [];

			if (is_array($rawVersions)) {
				foreach ($rawVersions as $rawVersion) {
					if (!is_array($rawVersion)) {
						continue;
					}

					$versionMeta = is_array($rawVersion['@'] ?? null)
						? $rawVersion['@']
						: [];
					$version = (string)($versionMeta['ID'] ?? '');

					if ($version !== '') {
						$latest = $version;
					}
				}
			}

			if ($latest !== '') {
				$map[$moduleId] = $latest;
			}
		}

		ksort($map);

		return $map;
	}

	/**
	 * Load a legacy update client class.
	 *
	 * @param string $path
	 * @param string $class
	 * @return bool
	 */
	private function loadUpdateClient(string $path, string $class): bool
	{
		if (!is_file($path)) {
			return false;
		}

		try {
			require_once $path;
		} catch (\Throwable) {
			return false;
		}

		return class_exists($class, false);
	}

	/**
	 * @param array<string, mixed> $list
	 * @return bool
	 */
	private function isSiteUpdateRequired(array $list): bool
	{
		if (isset($list['UPDATE_SYSTEM'])) {
			return true;
		}

		$errors = $list['ERROR'] ?? [];

		if (!is_array($errors)) {
			return false;
		}

		foreach ($errors as $error) {
			if (!is_array($error)) {
				continue;
			}

			$meta = is_array($error['@'] ?? null) ? $error['@'] : [];
			$type = (string)($meta['TYPE'] ?? '');

			if ($type === 'NEW_UPDATE_SYSTEM' || $type === 'UPDATE_SYSTEM') {
				return true;
			}
		}

		return false;
	}

	/**
	 * @param string $error
	 * @param string $fallback
	 * @return string
	 */
	private function updateError(string $error, string $fallback): string
	{
		$message = trim(strip_tags($error));

		return $message === '' ? $fallback : mb_substr($message, 0, 500);
	}

	/**
	 * @return string
	 */
	private function languageId(): string
	{
		return defined('LANGUAGE_ID') ? (string)LANGUAGE_ID : 'ru';
	}

	/**
	 * @return array<string, mixed>
	 */
	private function config(): array
	{
		$config = [];

		foreach (BxConfiguration::getInstance() as $name => $value) {
			$config[(string)$name] = $value;
		}

		return [
			'DATA' => SecretMask::maskArray($config),
			'EXTRA_PATH' => $this->configPath('.settings_extra.php'),
			'SETTINGS_PATH' => $this->configPath('.settings.php'),
			'SOURCES' => $this->configSources(array_keys($config)),
		];
	}

	/**
	 * @param list<string|int> $names
	 * @return array<string, string|null>
	 */
	private function configSources(array $names): array
	{
		$settingsPath = BxLoader::getLocal('.settings.php');
		$extraPath = BxLoader::getLocal('.settings_extra.php');
		$settings = $this->readConfig($settingsPath);
		$extra = $this->readConfig($extraPath);
		$result = [];

		foreach ($names as $name) {
			$name = (string)$name;
			$path = array_key_exists($name, $extra) ? $extraPath : $settingsPath;

			if (!is_string($path)) {
				$result[$name] = null;
				continue;
			}

			try {
				$result[$name] = FileData::relative($path);
			} catch (\Throwable) {
				$result[$name] = $path;
			}
		}

		return $result;
	}

	/**
	 * @return array<string, mixed>
	 */
	private function readConfig(string|bool $path): array
	{
		if (!is_string($path) || !is_file($path)) {
			return [];
		}

		$data = include $path;

		return is_array($data) ? $data : [];
	}

	private function configPath(string $file): ?string
	{
		$path = BxLoader::getLocal($file);

		if (!is_string($path) || $path === '') {
			return null;
		}

		try {
			return FileData::relative($path);
		} catch (\Throwable) {
			return $path;
		}
	}

	/**
	 * @return array<string, string>
	 */
	private function modules(): array
	{
		$modules = [];
		$result = BxModule::GetList();

		while ($row = $result->Fetch()) {
			$moduleId = (string)($row['ID'] ?? '');

			if ($moduleId === '') {
				continue;
			}

			$modules[$moduleId] = ModuleHelper::getModuleVersion($moduleId) ?? '';
		}

		ksort($modules);

		return $modules;
	}
}
