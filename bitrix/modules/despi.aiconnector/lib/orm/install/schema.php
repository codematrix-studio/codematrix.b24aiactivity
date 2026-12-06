<?php




namespace Despi\Aiconnector\Orm\Install;

use Bitrix\Main\Application;
use Bitrix\Main\DB\Connection as DbConnection;
use Bitrix\Main\ORM\Data\DataManager;
use Bitrix\Main\ORM\Entity;

final class Schema
{
	




	public static function install(array $tables): void
	{
		$connection = self::connection();
		foreach ($tables as $class) {
			if (!$connection->isTableExists($class::getTableName())) {
				self::createTable($connection, $class);
			}
		}
	}

	




	public static function uninstall(array $tables): void
	{
		$connection = self::connection();
		foreach (array_reverse($tables) as $class) {
			$tableName = $class::getTableName();
			if ($connection->isTableExists($tableName)) {
				$connection->dropTable($tableName);
			}
		}
	}

	




	public static function installedCount(array $tables): int
	{
		$connection = self::connection();
		$count = 0;
		foreach ($tables as $class) {
			if ($connection->isTableExists($class::getTableName())) {
				$count++;
			}
		}
		return $count;
	}

	


	private static function createTable(DbConnection $connection, string $class): void
	{
		Entity::getInstance($class)->createDbTable();

		if (method_exists($class, 'getPostCreateSql')) {
			
			$sqls = $class::getPostCreateSql();
			foreach ($sqls as $sql) {
				$connection->queryExecute($sql);
			}
		}

		if (method_exists($class, 'getIndexes')) {
			
			$indexes = $class::getIndexes();
			foreach ($indexes as $indexName => $columns) {
				$connection->createIndex($class::getTableName(), $indexName, $columns);
			}
		}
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
