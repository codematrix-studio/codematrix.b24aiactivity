<?php




namespace Despi\Aiconnector\Orm\Crud;

use Despi\Aiconnector\Orm\Crud\Tables\EntityState;
use Despi\Aiconnector\Orm\Crud\Tables\Journal;
use Despi\Aiconnector\Orm\Crud\Tables\PipelineResult;
use Despi\Aiconnector\Orm\Crud\Tables\PipelineResultCost;
use Despi\Aiconnector\Orm\Crud\Tables\PipelineStepConfig;
use Despi\Aiconnector\Orm\Crud\Tables\PipelineWrite;
use Despi\Aiconnector\Orm\Crud\Tables\Profile;
use Despi\Aiconnector\Orm\Crud\Tables\PromptCollection;
use Despi\Aiconnector\Orm\Crud\Tables\Tasker;
use Despi\Aiconnector\Main\Storage\Orm\EntityStateTable;
use Despi\Aiconnector\Main\Storage\Orm\ImageSnapshotTable;
use Despi\Aiconnector\Core\Journal\Core\JournalTable;
use Despi\Aiconnector\Main\Storage\Orm\ModuleFileTable;
use Despi\Aiconnector\Main\Storage\Orm\PipelineResultTable;
use Despi\Aiconnector\Main\Storage\Orm\PipelineResultCostTable;
use Despi\Aiconnector\Main\Storage\Orm\PipelineStepConfigTable;
use Despi\Aiconnector\Main\Storage\Orm\PipelineStepRunTable;
use Despi\Aiconnector\Main\Storage\Orm\PipelineWriteTable;
use Despi\Aiconnector\Core\Settings\Core\SettingsTable;

final class Registry
{
	public const MANIFEST_VERSION = '5cab795ebd8015dd';

	
	public const TABLES = [
		'EntityState' => EntityState::class,
		'Journal' => Journal::class,
		'PipelineResult' => PipelineResult::class,
		'PipelineResultCost' => PipelineResultCost::class,
		'PipelineStepConfig' => PipelineStepConfig::class,
		'PipelineWrite' => PipelineWrite::class,
		'Profile' => Profile::class,
		'PromptCollection' => PromptCollection::class,
		'Tasker' => Tasker::class,
	];

	







	public const PROFILE_SCOPED_TABLES = [
		'EntityState' => ['table' => 'despi_aiconnector_entity_state', 'tableFqn' => EntityStateTable::class, 'layer' => 'main'],
		'ImageSnapshot' => ['table' => 'despi_aiconnector_image_snapshots', 'tableFqn' => ImageSnapshotTable::class, 'layer' => 'main'],
		'Journal' => ['table' => 'despi_aiconnector_journal', 'tableFqn' => JournalTable::class, 'layer' => 'core'],
		'ModuleFile' => ['table' => 'despi_aiconnector_module_files', 'tableFqn' => ModuleFileTable::class, 'layer' => 'main'],
		'PipelineResult' => ['table' => 'despi_aiconnector_pipeline_results', 'tableFqn' => PipelineResultTable::class, 'layer' => 'main'],
		'PipelineResultCost' => ['table' => 'despi_aiconnector_pipeline_result_costs', 'tableFqn' => PipelineResultCostTable::class, 'layer' => 'main'],
		'PipelineStepConfig' => ['table' => 'despi_aiconnector_pipeline_step_configs', 'tableFqn' => PipelineStepConfigTable::class, 'layer' => 'main'],
		'PipelineStepRun' => ['table' => 'despi_aiconnector_pipeline_step_runs', 'tableFqn' => PipelineStepRunTable::class, 'layer' => 'main'],
		'PipelineWrite' => ['table' => 'despi_aiconnector_pipeline_writes', 'tableFqn' => PipelineWriteTable::class, 'layer' => 'main'],
		'Settings' => ['table' => 'despi_aiconnector_settings', 'tableFqn' => SettingsTable::class, 'layer' => 'core'],
	];

	
	public static function listBases(): array
	{
		return array_keys(self::TABLES);
	}

	public static function exists(string $base): bool
	{
		return isset(self::TABLES[$base]);
	}

	


	public static function getConfigClass(string $base): string
	{
		if (!isset(self::TABLES[$base])) {
			throw new \InvalidArgumentException('Unknown ORM table: ' . $base);
		}
		return self::TABLES[$base];
	}

	




	public static function getProfileScopedTables(): array
	{
		return self::PROFILE_SCOPED_TABLES;
	}
}
