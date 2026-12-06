<?php



namespace Despi\Aiconnector\Orm\Install;

use Despi\Aiconnector\Core\Journal\Core\JournalTable;
use Despi\Aiconnector\Core\Profiles\Core\ProfileTable;
use Despi\Aiconnector\Core\Settings\Core\SettingsTable;
use Despi\Aiconnector\Core\Tasker\Storage\TaskerTable;

final class CoreTables
{
	
	public const TABLES = [
		JournalTable::class,
		ProfileTable::class,
		SettingsTable::class,
		TaskerTable::class,
	];

	public static function install(): void
	{
		Schema::install(self::TABLES);
	}

	public static function uninstall(): void
	{
		Schema::uninstall(self::TABLES);
	}

	public static function reinstall(): void
	{
		self::uninstall();
		self::install();
	}

	public static function totalCount(): int
	{
		return count(self::TABLES);
	}

	public static function installedCount(): int
	{
		return Schema::installedCount(self::TABLES);
	}

	public static function isInstalled(): bool
	{
		return self::installedCount() === self::totalCount();
	}
}
