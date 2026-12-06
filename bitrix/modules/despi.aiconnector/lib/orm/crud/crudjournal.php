<?php




namespace Despi\Aiconnector\Orm\Crud;

use Despi\Aiconnector\Core\Journal\Core\JournalAction;
use Despi\Aiconnector\Core\Journal\JournalManager;
use Despi\Aiconnector\Core\Profiles\ProfileManager;
use Despi\Aiconnector\Core\Services\Module\LangMsg as CoreLangMsg;
use Despi\Aiconnector\Main\Services\Module\LangMsg as MainLangMsg;

final class CrudJournal
{
	





	public static function write(
		TableConfig $config,
		TableHooks $hooks,
		string $operation,
		int $profileId,
		int $entityId,
		array $fields,
	): void {
		$profileId = $profileId > 0 ? $profileId : self::activeProfileId();
		if ($profileId <= 0) {
			return;
		}

		$entry = match ($operation) {
			'add' => $hooks->journalAdd($entityId, $fields, $profileId),
			'update' => $hooks->journalUpdate($entityId, $fields, $profileId),
			'delete' => $hooks->journalDelete($entityId, $profileId),
		};
		if ($entry === null) {
			if (!in_array($operation, $config->journalEvents, true)) {
				return;
			}
			$entry = JournalEntry::for(['fields' => $fields]);
		}
		if ($entry->skip) {
			return;
		}

		JournalManager::getInstance()->log(
			profileId: $entry->profileIdOverride ?? $profileId,
			entityType: self::entityType($config),
			entityId: $entityId,
			action: $entry->action ?? self::defaultAction($operation)->value,
			payload: $entry->payload,
		);
	}

	private static function activeProfileId(): int
	{
		try {
			return ProfileManager::getInstance()->getProfileId();
		} catch (\Throwable) {
			return 0;
		}
	}

	private static function defaultAction(string $operation): JournalAction
	{
		return match ($operation) {
			'add' => JournalAction::CREATE,
			'update' => JournalAction::UPDATE,
			default => JournalAction::DELETE,
		};
	}

	


	private static function entityType(TableConfig $config): string
	{
		if ($config->labelLangId === '') {
			return $config->base;
		}
		$label = match ($config->labelLangLayer) {
			'core' => CoreLangMsg::get($config->labelLangId),
			'main' => MainLangMsg::get($config->labelLangId),
			default => '',
		};
		return $label !== '' ? $label : $config->base;
	}
}
