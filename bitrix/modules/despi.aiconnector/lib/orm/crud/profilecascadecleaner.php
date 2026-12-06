<?php




namespace Despi\Aiconnector\Orm\Crud;

use Bitrix\Main\Application;
use Bitrix\Main\DB\Connection as DbConnection;

final class ProfileCascadeCleaner
{
	public const PROFILE_FILTER_COLUMN = 'PROFILE_ID';

	






	public static function clean(int $profileId): array
	{
		if ($profileId <= 0) {
			return [];
		}
		$connection = self::connection();
		$helper = $connection->getSqlHelper();
		$column = $helper->quote(self::PROFILE_FILTER_COLUMN);
		$report = [];
		foreach (Registry::getProfileScopedTables() as $base => $info) {
			$tableName = (string)$info['table'];
			if ($tableName === '') {
				continue;
			}
			$sql = 'DELETE FROM ' . $helper->quote($tableName) . ' WHERE ' . $column . ' = ' . (int)$profileId;
			$connection->queryExecute($sql);
			$report[(string)$base] = (int)$connection->getAffectedRowsCount();
		}
		return $report;
	}

	






	public static function summary(array $report): array
	{
		$tables = 0;
		$rows = 0;
		foreach ($report as $count) {
			$count = (int)$count;
			if ($count > 0) {
				$tables++;
				$rows += $count;
			}
		}
		return ['tables' => $tables, 'rows' => $rows];
	}

	private static function connection(): DbConnection
	{
		$connection = Application::getConnection();
		if (!$connection instanceof DbConnection) {
			throw new \RuntimeException('Application::getConnection() did not return Bitrix\\Main\\DB\\Connection');
		}
		return $connection;
	}
}
