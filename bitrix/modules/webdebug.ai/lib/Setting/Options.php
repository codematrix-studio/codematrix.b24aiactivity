<?php

declare(strict_types=1);

namespace WD\AI\Setting;

use InvalidArgumentException;
use RuntimeException;

use Bitrix\Main\Type\DateTime as BxDateTime;

use WD\AI\Plugin\PluginRegistry;
use WD\AI\Support\Json;

/**
 * Reads and writes user and global options.
 */
final class Options
{
	public function __construct(
		private readonly ?PluginRegistry $plugins = null,
	) {
	}

	/**
	 * Get option values with defaults applied.
	 *
	 * @return array<string, mixed>
	 */
	public function getAll(int $userId, bool $includeGlobal = false): array
	{
		$values = [];

		foreach (OptionRegistry::getDefinitions($this->plugins) as $name => $definition) {
			if (($definition['secret'] ?? false) === true) {
				continue;
			}

			if (($definition['global'] ?? false) === true && !$includeGlobal) {
				continue;
			}

			$values[$name] = $definition['default'] ?? null;
		}

		if ($userId > 0) {
			$rows = OptionTable::query()
				->setSelect(['NAME', 'VALUE'])
				->setFilter(['=USER_ID' => $userId])
				->fetchAll();

			$this->applyRows($values, $rows);
		}

		if ($includeGlobal) {
			$rows = OptionTable::query()
				->setSelect(['NAME', 'VALUE'])
				->setFilter(['=USER_ID' => null])
				->fetchAll();

			$this->applyRows($values, $rows);
		}

		return $values;
	}

	/**
	 * Save option values.
	 *
	 * @param array<string, mixed> $values
	 * @throws InvalidArgumentException
	 * @throws RuntimeException
	 * @return array<string, mixed>
	 */
	public function setMany(int $userId, array $values, bool $isAdmin = false): array
	{
		$normalized = [];

		foreach ($values as $name => $value) {
			$name = (string)$name;

			if (OptionRegistry::isGlobal($name, $this->plugins) && !$isAdmin) {
				throw new InvalidArgumentException("Option `{$name}` is available to administrators only");
			}

			$normalized[$name] = [
				'global' => OptionRegistry::isGlobal($name, $this->plugins),
				'value' => OptionRegistry::normalize($name, $value, $this->plugins),
			];
		}

		foreach ($normalized as $name => $item) {
			$this->save(
				$item['global'] ? null : $userId,
				$name,
				$item['value']
			);
		}

		return $this->getAll($userId, $isAdmin);
	}

	/**
	 * Get a global option value.
	 *
	 * @throws InvalidArgumentException
	 * @return mixed
	 */
	public function getGlobal(string $name, mixed $default = null): mixed
	{
		$definitions = OptionRegistry::getDefinitions($this->plugins);
		$definition = $definitions[$name] ?? null;

		if ($definition === null) {
			return $default;
		}

		$row = OptionTable::query()
			->setSelect(['VALUE'])
			->setFilter([
				'=NAME' => $name,
				'=USER_ID' => null,
			])
			->setLimit(1)
			->fetch();

		if (!is_array($row)) {
			return $definition['default'] ?? $default;
		}

		return $this->decode($name, (string)($row['VALUE'] ?? ''));
	}

	/**
	 * Save a global option value.
	 *
	 * @throws InvalidArgumentException
	 * @throws RuntimeException
	 * @return void
	 */
	public function setGlobal(string $name, mixed $value): void
	{
		$this->save(null, $name, OptionRegistry::normalize($name, $value, $this->plugins));
	}

	/**
	 * Save several global option values.
	 *
	 * @param array<string, mixed> $values
	 * @throws InvalidArgumentException
	 * @throws RuntimeException
	 * @return void
	 */
	public function setGlobalMany(array $values): void
	{
		foreach ($values as $name => $value) {
			$this->setGlobal((string)$name, $value);
		}
	}

	/**
	 * @param array<string, mixed> $values
	 * @param array<int, array<string, mixed>> $rows
	 * @return void
	 */
	private function applyRows(array &$values, array $rows): void
	{
		foreach ($rows as $row) {
			$name = (string)($row['NAME'] ?? '');

			if (!array_key_exists($name, $values)) {
				continue;
			}

			$values[$name] = $this->decode($name, (string)($row['VALUE'] ?? ''));
		}
	}

	/**
	 * @throws InvalidArgumentException
	 * @throws RuntimeException
	 * @return void
	 */
	private function save(?int $userId, string $name, mixed $value): void
	{
		$stored = $this->encode($value);
		$filter = [
			'=NAME' => $name,
			'=USER_ID' => $userId,
		];
		$existing = OptionTable::query()
			->setSelect(['ID'])
			->setFilter($filter)
			->setLimit(1)
			->fetch();
		$record = [
			'UPDATED_AT' => new BxDateTime(),
			'VALUE' => $stored,
		];

		$result = is_array($existing)
			? OptionTable::update((int)$existing['ID'], $record)
			: OptionTable::add([
				'NAME' => $name,
				'USER_ID' => $userId,
				...$record,
			]);

		if (!$result->isSuccess()) {
			throw new RuntimeException(
				'Failed to save option: ' . implode('; ', $result->getErrorMessages())
			);
		}
	}

	/**
	 * @return mixed
	 */
	private function decode(string $name, string $value): mixed
	{
		$definition = OptionRegistry::getDefinitions($this->plugins)[$name] ?? null;

		if ($definition === null) {
			return null;
		}

		$type = (string)($definition['type'] ?? 'string');

		if ($type === 'bool') {
			return in_array($value, ['1', 'true', 'Y'], true);
		}

		if ($type === 'int') {
			return (int)$value;
		}

		if ($type === 'list') {
			$decoded = Json::tryDecode($value);

			return is_array($decoded)
				? array_values(array_filter($decoded, 'is_string'))
				: ($definition['default'] ?? []);
		}

		if ($type === 'json') {
			$decoded = Json::tryDecode($value);

			return is_array($decoded) ? $decoded : ($definition['default'] ?? []);
		}

		return $value;
	}

	private function encode(mixed $value): string
	{
		if (is_bool($value)) {
			return $value ? '1' : '0';
		}

		if (is_array($value)) {
			return Json::encode($value);
		}

		return (string)$value;
	}
}
