<?php



namespace Despi\Aiconnector\Orm\Install;

use Despi\Aiconnector\Main\Storage\Orm\EntityStateTable;
use Despi\Aiconnector\Main\Storage\Orm\ImageSnapshotTable;
use Despi\Aiconnector\Main\Storage\Orm\ModuleFileTable;
use Despi\Aiconnector\Main\Storage\Orm\PipelineResultCostTable;
use Despi\Aiconnector\Main\Storage\Orm\PipelineResultTable;
use Despi\Aiconnector\Main\Storage\Orm\PipelineStepConfigTable;
use Despi\Aiconnector\Main\Storage\Orm\PipelineStepRunTable;
use Despi\Aiconnector\Main\Storage\Orm\PipelineWriteTable;
use Despi\Aiconnector\Main\PromptCollection\PromptCollectionTable;
use Despi\Aiconnector\Main\StepPreset\StepPresetTable;

final class MainTables
{
	
	public const TABLES = [
		EntityStateTable::class,
		ImageSnapshotTable::class,
		ModuleFileTable::class,
		PipelineResultCostTable::class,
		PipelineResultTable::class,
		PipelineStepConfigTable::class,
		PipelineStepRunTable::class,
		PipelineWriteTable::class,
		PromptCollectionTable::class,
		StepPresetTable::class,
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
