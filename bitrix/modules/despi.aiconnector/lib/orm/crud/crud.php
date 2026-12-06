<?php




namespace Despi\Aiconnector\Orm\Crud;

use Bitrix\Main\AccessDeniedException;
use Bitrix\Main\Application;
use Bitrix\Main\DB\Connection as DbConnection;
use Bitrix\Main\ORM\Data\Result;
use Despi\Aiconnector\Core\Profiles\ProfileManager;

final class Crud
{
	public const PROFILE_FILTER_COLUMN = 'PROFILE_ID';
	public const DEFAULT_LIMIT = 50;
	public const MAX_LIMIT = 500;

	





	private array $hooks = [];

	





	public function list(
		string $base,
		int $profileId,
		array $filter = [],
		array $select = ['*'],
		array $order = ['ID' => 'DESC'],
		int $limit = self::DEFAULT_LIMIT,
		int $offset = 0,
	): array {
		$config = $this->config($base, 'list');
		$profileId = $this->scope($config, $profileId);
		$limit = max(1, min(self::MAX_LIMIT, $limit));
		$offset = max(0, $offset);

		$filter = QuerySanitizer::filter($config, $filter);
		if ($config->profileScoped) {
			$filter['=' . self::PROFILE_FILTER_COLUMN] = $profileId;
		}

		$result = $config->tableFqn::getList([
			'filter' => $filter,
			'select' => QuerySanitizer::select($config, $select),
			'order' => QuerySanitizer::order($config, $order),
			'limit' => $limit,
			'offset' => $offset,
			'count_total' => true,
		]);
		
		$rows = $result->fetchAll();

		return [
			'items' => RowSerializer::rows($config, $rows),
			'total' => (int)$result->getCount(),
			'limit' => $limit,
			'offset' => $offset,
		];
	}

	




	public function get(string $base, int $profileId, int $id): ?array
	{
		$config = $this->config($base, 'get');
		$profileId = $this->scope($config, $profileId);
		if ($config->profileScoped) {
			$this->requireRow($config, $id, $profileId);
		}
		return $this->fetchRow($config, $id);
	}

	





	public function add(string $base, int $profileId, array $fields): array
	{
		$config = $this->config($base, 'add');
		$profileId = $this->scope($config, $profileId);
		$fields = WriteGuard::prepare($config, $fields, 'add');
		if ($config->profileScoped) {
			$fields[self::PROFILE_FILTER_COLUMN] = $profileId;
		}
		$hooks = $this->hooks($config);

		$newId = $this->transaction(function () use ($config, $hooks, $profileId, &$fields): int {
			$hooks->beforeAdd($fields, $profileId);
			$result = $config->tableFqn::add($fields);
			$this->assertSuccess($result);
			$newId = (int)$result->getId();
			CrudJournal::write($config, $hooks, 'add', $profileId, $newId, $fields);
			return $newId;
		});

		return $this->fetchRow($config, $newId) ?? ['ID' => $newId];
	}

	



	public function update(string $base, int $profileId, int $id, array $fields): array
	{
		$config = $this->config($base, 'update');
		$profileId = $this->scope($config, $profileId);
		$this->requireRow($config, $id, $profileId);
		$fields = WriteGuard::prepare($config, $fields, 'update');
		$hooks = $this->hooks($config);

		$this->transaction(function () use ($config, $hooks, $profileId, $id, &$fields): void {
			$hooks->beforeUpdate($id, $fields, $profileId);
			$this->assertSuccess($config->tableFqn::update($id, $fields));
			CrudJournal::write($config, $hooks, 'update', $profileId, $id, $fields);
		});

		return $this->fetchRow($config, $id)
			?? throw new \RuntimeException($base . ': row ' . $id . ' not found after update');
	}

	public function delete(string $base, int $profileId, int $id): bool
	{
		$config = $this->config($base, 'delete');
		$profileId = $this->scope($config, $profileId);
		$this->requireRow($config, $id, $profileId);
		$hooks = $this->hooks($config);

		$this->transaction(function () use ($config, $hooks, $profileId, $id): void {
			$hooks->beforeDelete($id, $profileId);
			$this->assertSuccess($config->tableFqn::delete($id));
			CrudJournal::write($config, $hooks, 'delete', $profileId, $id, []);
		});

		return true;
	}

	

	private function config(string $base, string $action): TableConfig
	{
		$config = TableConfig::of($base);
		if (!$config->allows($action)) {
			throw new \RuntimeException('Action "' . $action . '" is not allowed for table ' . $config->base);
		}
		return $config;
	}

	



	private function scope(TableConfig $config, int $profileId): int
	{
		if (!$config->profileScoped) {
			return 0;
		}
		if ($profileId <= 0) {
			throw new \RuntimeException('Profile is required for table ' . $config->base);
		}
		$this->assertProfileAccess($profileId);
		ProfileManager::getInstance()->setProfileId($profileId);
		return $profileId;
	}

	







	private function assertProfileAccess(int $profileId): void
	{
		global $USER;
		if (!($USER instanceof \CUser) || !$USER->IsAdmin()) {
			throw new AccessDeniedException('Access denied for profile ' . $profileId);
		}
	}

	



	private function requireRow(TableConfig $config, int $id, int $profileId): void
	{
		$filter = ['=ID' => $id];
		if ($config->profileScoped) {
			$filter['=' . self::PROFILE_FILTER_COLUMN] = $profileId;
		}
		$row = $config->tableFqn::getList(['filter' => $filter, 'select' => ['ID'], 'limit' => 1])->fetch();
		if ($row !== false) {
			return;
		}
		throw new \RuntimeException($config->profileScoped
			? $config->base . ': row ' . $id . ' does not belong to active profile'
			: $config->base . ': row ' . $id . ' not found');
	}

	


	private function fetchRow(TableConfig $config, int $id): ?array
	{
		$row = $config->tableFqn::getByPrimary($id)->fetch();
		return is_array($row) ? RowSerializer::row($config, $row) : null;
	}

	private function hooks(TableConfig $config): TableHooks
	{
		return $this->hooks[$config->base] ??= $config->hooksFqn === null
			? new class extends TableHooks {}
			: new ($config->hooksFqn)();
	}

	



	private function assertSuccess(Result $result): void
	{
		if (!$result->isSuccess()) {
			throw new HookException(implode('; ', $result->getErrorMessages()));
		}
	}

	








	private function transaction(callable $operation): mixed
	{
		$connection = Application::getConnection();
		if (!$connection instanceof DbConnection) {
			throw new \RuntimeException('Application::getConnection() did not return Bitrix\\Main\\DB\\Connection');
		}
		$connection->startTransaction();
		try {
			$result = $operation();
			$connection->commitTransaction();
			return $result;
		} catch (\Throwable $e) {
			try {
				$connection->rollbackTransaction();
			} catch (\Throwable) {
				
			}
			throw $e;
		}
	}
}
