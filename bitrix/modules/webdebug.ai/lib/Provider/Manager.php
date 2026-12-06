<?php

declare(strict_types=1);

namespace WD\AI\Provider;

use InvalidArgumentException;
use RuntimeException;

use Bitrix\Main\Type\DateTime as BxDateTime;

use WD\AI\Support\Json;

/**
 * CRUD and lookup of configured AI integrations.
 */
final class Manager
{
	private const SETTINGS_KEYS = [
		'capabilities',
		'context_window',
		'extra_body',
		'max_tokens',
		'mode_message_role',
		'proxy_enabled',
		'proxy_host',
		'proxy_mode',
		'proxy_port',
		'proxy_type',
		'proxy_user',
		'requires_key',
		'retries',
		'temperature',
		'timeout',
	];

	public function __construct(
		private readonly Settings $settings,
		private readonly Registry $adapters,
	) {
	}

	/**
	 * Get the default integration ID.
	 * @return string
	 */
	public function getDefaultId(): string
	{
		$row = IntegrationTable::query()
			->setSelect(['ID'])
			->setFilter([
				'=IS_DEFAULT' => 'Y',
				'=IS_ACTIVE' => 'Y',
			])
			->setOrder(['SORT' => 'ASC', 'ID' => 'ASC'])
			->setLimit(1)
			->fetch();

		if (is_array($row)) {
			return (string)(int)$row['ID'];
		}

		$row = IntegrationTable::query()
			->setSelect(['ID'])
			->setFilter(['=IS_ACTIVE' => 'Y'])
			->setOrder(['SORT' => 'ASC', 'ID' => 'ASC'])
			->setLimit(1)
			->fetch();

		return is_array($row) ? (string)(int)$row['ID'] : '';
	}

	/**
	 * Get all integrations with normalized settings.
	 *
	 * @param bool $activeOnly
	 * @return list<array{id: string, settings: array<string, mixed>, sort: int, error: string|null}>
	 */
	public function getInstances(bool $activeOnly = false): array
	{
		$query = IntegrationTable::query()
			->setSelect([
				'ID',
				'TITLE',
				'ADAPTER',
				'BASE_URL',
				'MODEL',
				'SETTINGS',
				'HEADERS',
				'IS_DEFAULT',
				'IS_ACTIVE',
				'SORT',
			])
			->setOrder(['SORT' => 'ASC', 'ID' => 'ASC']);

		if ($activeOnly) {
			$query->setFilter(['=IS_ACTIVE' => 'Y']);
		}

		$result = [];

		foreach ($query->fetchAll() as $row) {
			$data = $this->settingsFromRow($row);

			try {
				$result[] = [
					'error' => null,
					'id' => (string)(int)$row['ID'],
					'settings' => $this->settings->normalize($data),
					'sort' => (int)($row['SORT'] ?? 0),
				];
			} catch (InvalidArgumentException $error) {
				$result[] = [
					'error' => $error->getMessage(),
					'id' => (string)(int)$row['ID'],
					'settings' => $data,
					'sort' => (int)($row['SORT'] ?? 0),
				];
			}
		}

		return $result;
	}

	/**
	 * Get one integration with normalized settings.
	 *
	 * @throws InvalidArgumentException
	 * @return array<string, mixed>|null
	 */
	public function getInstance(string $id): ?array
	{
		$row = $this->fetchRow($id);

		return $row === null ? null : $this->settings->normalize($this->settingsFromRow($row));
	}

	/**
	 * Check that the submitted settings point to the stored integration.
	 *
	 * Stored keys and headers must never be sent to a different adapter or
	 * base URL.
	 *
	 * @param array<string, mixed> $settings
	 * @return bool
	 */
	public function isSameEndpoint(string $id, array $settings): bool
	{
		$adapter = is_string($settings['adapter'] ?? null) ? $settings['adapter'] : '';
		$baseUrl = is_string($settings['base_url'] ?? null) ? $settings['base_url'] : '';

		if ($id === '' || $adapter === '' || $baseUrl === '') {
			return false;
		}

		try {
			$stored = $this->getInstance($id);
		} catch (InvalidArgumentException) {
			return false;
		}

		if ($stored === null || $adapter !== (string)($stored['adapter'] ?? '')) {
			return false;
		}

		return rtrim($baseUrl, '/') === rtrim((string)($stored['base_url'] ?? ''), '/');
	}

	/**
	 * Check the integration has a usable key.
	 *
	 * @return bool
	 */
	public function hasSecret(string $id): bool
	{
		return $this->getKey($id) !== null;
	}

	/**
	 * Fill blank header values from the stored integration and keep the rest.
	 *
	 * The API never returns header values, so the form submits names with empty
	 * values for saved headers.
	 *
	 * @param array<string, mixed> $data
	 * @return array<string, mixed>
	 */
	public function resolveHeaders(string $id, array $data): array
	{
		$current = $id === '' ? [] : $this->headerValues($id);

		if (!array_key_exists('headers', $data)) {
			if ($current !== []) {
				$data['headers'] = $current;
			}

			return $data;
		}

		if (!is_array($data['headers'])) {
			return $data;
		}

		$data['headers'] = self::mergeHeaderValues($current, $data['headers']);

		return $data;
	}

	/**
	 * Resolve the integration API key.
	 *
	 * @return string|null
	 */
	public function getKey(string $id): ?string
	{
		$row = IntegrationTable::query()
			->setSelect(['API_KEY'])
			->setFilter(['=ID' => (int)$id])
			->setLimit(1)
			->fetch();

		$value = is_array($row) ? ($row['API_KEY'] ?? null) : null;

		return is_string($value) && $value !== '' ? $value : null;
	}

	/**
	 * Save the integration API key.
	 *
	 * @throws InvalidArgumentException
	 * @throws RuntimeException
	 * @return void
	 */
	public function saveKey(string $id, string $key): void
	{
		$key = trim($key);

		if (!Secrets::isValidKey($key)) {
			throw new InvalidArgumentException(
				'Provider key: the key must be one line without spaces or control characters.'
			);
		}

		$result = IntegrationTable::update((int)$id, [
			'API_KEY' => $key,
			'UPDATED_AT' => new BxDateTime(),
		]);

		if (!$result->isSuccess()) {
			throw new RuntimeException(
				'Failed to save the integration key: ' . implode('; ', $result->getErrorMessages())
			);
		}
	}

	/**
	 * Delete the integration API key.
	 * @return void
	 */
	public function deleteKey(string $id): void
	{
		IntegrationTable::update((int)$id, [
			'API_KEY' => '',
			'UPDATED_AT' => new BxDateTime(),
		]);
	}

	/**
	 * Build the proxy config of an integration.
	 *
	 * @param array<string, mixed> $settings
	 * @return ProxyConfig
	 */
	public function getProxyConfig(string $id, array $settings): ProxyConfig
	{
		$mode = is_string($settings['proxy_mode'] ?? null)
			? $settings['proxy_mode']
			: 'global';

		if ($mode === 'none') {
			return ProxyConfig::fromSettings(['proxy_enabled' => false], '');
		}

		if ($mode === 'global') {
			return (new Proxy())->createConfig();
		}

		return ProxyConfig::fromSettings($settings, $this->getProxyPassword($id));
	}

	/**
	 * Read the integration proxy password.
	 *
	 * @return string
	 */
	public function getProxyPassword(string $id): string
	{
		$row = IntegrationTable::query()
			->setSelect(['PROXY_PASSWORD'])
			->setFilter(['=ID' => (int)$id])
			->setLimit(1)
			->fetch();

		$value = is_array($row) ? ($row['PROXY_PASSWORD'] ?? null) : null;

		return is_string($value) ? $value : '';
	}

	/**
	 * Check the integration has a proxy password.
	 *
	 * @return bool
	 */
	public function hasProxyPassword(string $id): bool
	{
		return $this->getProxyPassword($id) !== '';
	}

	/**
	 * Save or clear the integration proxy password.
	 *
	 * @return void
	 */
	private function saveProxyPassword(string $id, string $password): void
	{
		IntegrationTable::update((int)$id, [
			'UPDATED_AT' => new BxDateTime(),
			'PROXY_PASSWORD' => $password,
		]);
	}

	/**
	 * Create an integration.
	 *
	 * @param array<string, mixed> $data
	 * @throws InvalidArgumentException
	 * @return string New integration ID
	 */
	public function createInstance(array $data, int $userId): string
	{
		$proxyPassword = is_string($data['proxy_password'] ?? null)
			? trim($data['proxy_password'])
			: '';
		unset($data['proxy_password'], $data['clear_proxy_password']);
		$data = $this->resolveHeaders('', $data);
		$settings = $this->settings->normalize($data);
		$fields = $this->fieldsFromSettings($settings, $userId);
		$fields['CREATED_AT'] = new BxDateTime();
		$fields['UPDATED_AT'] = new BxDateTime();
		$fields['CREATED_BY'] = $userId;
		$fields['UPDATED_BY'] = $userId;
		$fields['SORT'] = $this->nextSort();

		if ($this->getDefaultId() === '') {
			$fields['IS_DEFAULT'] = 'Y';
		}

		$result = IntegrationTable::add($fields);

		if (!$result->isSuccess()) {
			throw new RuntimeException(
				'Failed to create the integration: ' . implode('; ', $result->getErrorMessages())
			);
		}

		$id = (string)(int)$result->getId();

		if ($proxyPassword !== '') {
			$this->saveProxyPassword($id, $proxyPassword);
		}

		return $id;
	}

	/**
	 * Update an integration.
	 *
	 * @param array<string, mixed> $data
	 * @throws InvalidArgumentException
	 * @return void
	 */
	public function updateInstance(string $id, array $data, int $userId): void
	{
		$row = $this->fetchRow($id);

		if ($row === null) {
			throw new InvalidArgumentException("Integration `{$id}` is not found.");
		}

		$proxyPassword = is_string($data['proxy_password'] ?? null)
			? trim($data['proxy_password'])
			: '';
		$clearProxyPassword = (bool)($data['clear_proxy_password'] ?? false);
		unset($data['proxy_password'], $data['clear_proxy_password']);
		$current = $this->settingsFromRow($row);
		$adapterId = is_string($data['adapter'] ?? null) ? $data['adapter'] : '';

		if ($adapterId !== '' && $adapterId !== ($current['adapter'] ?? '')) {
			throw new InvalidArgumentException('Integration: `adapter` cannot be changed.');
		}

		$data = $this->resolveHeaders($id, $data);
		$settings = $this->settings->normalize(array_merge($current, $data));
		$fields = $this->fieldsFromSettings($settings, $userId);
		$fields['UPDATED_AT'] = new BxDateTime();
		$fields['UPDATED_BY'] = $userId;

		$result = IntegrationTable::update((int)$id, $fields);

		if (!$result->isSuccess()) {
			throw new RuntimeException(
				'Failed to update the integration: ' . implode('; ', $result->getErrorMessages())
			);
		}

		if ($clearProxyPassword) {
			$this->saveProxyPassword($id, '');
		} elseif ($proxyPassword !== '') {
			$this->saveProxyPassword($id, $proxyPassword);
		}
	}

	/**
	 * Delete an integration.
	 *
	 * @throws InvalidArgumentException
	 * @return void
	 */
	public function deleteInstance(string $id, int $userId): void
	{
		$row = $this->fetchRow($id);

		if ($row === null) {
			throw new InvalidArgumentException("Integration `{$id}` is not found.");
		}

		IntegrationTable::delete((int)$id);

		if (($row['IS_DEFAULT'] ?? 'N') === 'Y') {
			$next = $this->getDefaultId();

			if ($next !== '') {
				$this->setDefaultInstance($next, $userId);
			}
		}
	}

	/**
	 * Save the display order of all integrations.
	 *
	 * @param list<mixed> $ids Integration IDs in the desired order
	 * @throws InvalidArgumentException
	 * @return void
	 */
	public function reorderInstances(array $ids, int $userId): void
	{
		$existing = [];

		foreach (IntegrationTable::query()->setSelect(['ID'])->fetchAll() as $row) {
			$existing[(string)(int)$row['ID']] = true;
		}

		$ordered = [];

		foreach ($ids as $id) {
			if (!is_string($id) && !is_int($id)) {
				throw new InvalidArgumentException('Integration order: IDs must be strings.');
			}

			$value = (string)(int)$id;

			if (!isset($existing[$value]) || in_array($value, $ordered, true)) {
				throw new InvalidArgumentException('Integration order contains an unknown or duplicate ID.');
			}

			$ordered[] = $value;
		}

		if (count($ordered) !== count($existing)) {
			throw new InvalidArgumentException('Integration order must contain all integrations.');
		}

		foreach ($ordered as $index => $id) {
			IntegrationTable::update((int)$id, [
				'SORT' => ($index + 1) * 10,
				'UPDATED_AT' => new BxDateTime(),
				'UPDATED_BY' => $userId,
			]);
		}
	}

	/**
	 * Get the next sort value for a new integration.
	 * @return int
	 */
	private function nextSort(): int
	{
		$row = IntegrationTable::query()
			->setSelect(['SORT'])
			->setOrder(['SORT' => 'DESC'])
			->setLimit(1)
			->fetch();

		return is_array($row) ? (int)($row['SORT'] ?? 0) + 10 : 10;
	}

	/**
	 * Set the default integration.
	 *
	 * @throws InvalidArgumentException
	 * @return void
	 */
	public function setDefaultInstance(string $id, int $userId): void
	{
		$row = $this->fetchRow($id);

		if ($row === null) {
			throw new InvalidArgumentException("Integration `{$id}` is not found.");
		}

		foreach (IntegrationTable::query()->setSelect(['ID'])->fetchAll() as $item) {
			$itemId = (int)$item['ID'];

			IntegrationTable::update($itemId, [
				'IS_DEFAULT' => $itemId === (int)$id ? 'Y' : 'N',
			]);
		}

		IntegrationTable::update((int)$id, [
			'UPDATED_AT' => new BxDateTime(),
			'UPDATED_BY' => $userId,
		]);
	}

	/**
	 * @param array<string, mixed> $row
	 * @return array<string, mixed>
	 */
	private function settingsFromRow(array $row): array
	{
		$decoded = Json::tryDecode((string)($row['SETTINGS'] ?? ''));
		$settings = is_array($decoded) ? $decoded : [];
		$settings = $settings + [
			'adapter' => (string)($row['ADAPTER'] ?? ''),
			'base_url' => (string)($row['BASE_URL'] ?? ''),
			'model' => (string)($row['MODEL'] ?? ''),
			'title' => (string)($row['TITLE'] ?? ''),
		];
		$settings['headers'] = self::decodeHeaders((string)($row['HEADERS'] ?? ''));

		return $settings;
	}

	/**
	 * @param array<string, mixed> $settings
	 * @return array<string, mixed>
	 */
	private function fieldsFromSettings(array $settings, int $userId): array
	{
		$adapterId = (string)($settings['adapter'] ?? '');
		$class = $this->adapters->get($adapterId);
		$title = is_string($settings['title'] ?? null) ? trim($settings['title']) : '';

		if ($title === '') {
			$title = $class === null ? $adapterId : $class::getTitle();
		}

		$extra = [];

		foreach (self::SETTINGS_KEYS as $key) {
			if (array_key_exists($key, $settings)) {
				$extra[$key] = $settings[$key];
			}
		}

		$headers = is_array($settings['headers'] ?? null) ? $settings['headers'] : [];

		return [
			'ADAPTER' => $adapterId,
			'BASE_URL' => (string)($settings['base_url'] ?? ''),
			'HEADERS' => Json::encode($headers),
			'MODEL' => (string)($settings['model'] ?? ''),
			'SETTINGS' => Json::encode($extra),
			'TITLE' => $title,
			'UPDATED_BY' => $userId,
		];
	}

	/**
	 * @param array<string, string> $current
	 * @param array<mixed> $input
	 * @return array<mixed>
	 */
	private static function mergeHeaderValues(array $current, array $input): array
	{
		$result = [];

		foreach ($input as $key => $value) {
			if (is_int($key)) {
				if (!is_array($value)) {
					$result[] = $value;
					continue;
				}

				$name = $value['name'] ?? '';
				$headerValue = $value['value'] ?? '';
			} else {
				$name = $key;
				$headerValue = $value;
			}

			if (!is_string($name)) {
				$result[$key] = $value;
				continue;
			}

			if ($headerValue === '') {
				$headerValue = self::findHeaderValue($current, $name) ?? '';
			}

			if (is_int($key)) {
				$result[] = ['name' => $name, 'value' => $headerValue];
			} else {
				$result[$name] = $headerValue;
			}
		}

		return $result;
	}

	/**
	 * @param array<string, string> $headers
	 * @return string|null
	 */
	private static function findHeaderValue(array $headers, string $name): ?string
	{
		foreach ($headers as $headerName => $value) {
			if (strcasecmp($headerName, $name) === 0) {
				return $value;
			}
		}

		return null;
	}

	/**
	 * @return array<string, string>
	 */
	private static function decodeHeaders(string $json): array
	{
		$decoded = Json::tryDecode($json);

		if (!is_array($decoded)) {
			return [];
		}

		$result = [];

		foreach ($decoded as $name => $value) {
			if (is_string($name) && is_string($value) && $name !== '') {
				$result[$name] = $value;
			}
		}

		return $result;
	}

	/**
	 * @return array<string, string>
	 */
	private function headerValues(string $id): array
	{
		$row = IntegrationTable::query()
			->setSelect(['HEADERS'])
			->setFilter(['=ID' => (int)$id])
			->setLimit(1)
			->fetch();

		return is_array($row) ? self::decodeHeaders((string)($row['HEADERS'] ?? '')) : [];
	}

	/**
	 * @return array<string, mixed>|null
	 */
	private function fetchRow(string $id): ?array
	{
		$row = IntegrationTable::query()
			->setSelect([
				'ID',
				'TITLE',
				'ADAPTER',
				'BASE_URL',
				'MODEL',
				'SETTINGS',
				'HEADERS',
				'IS_DEFAULT',
				'IS_ACTIVE',
				'SORT',
			])
			->setFilter(['=ID' => (int)$id])
			->setLimit(1)
			->fetch();

		return is_array($row) ? $row : null;
	}
}
