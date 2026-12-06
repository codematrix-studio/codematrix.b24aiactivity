<?php

declare(strict_types=1);

namespace WD\AI\Bitrix;

use Bitrix\Main\EventManager as BxEventManager;

class EventHandler
{
	/**
	 * Find event handlers
	 * @return list<mixed>
	 */
	public static function getHandlers(string $event): array
	{
		return BxEventManager::getInstance()->findEventHandlers(WD_AI, $event);
	}

	/**
	 * Execute event handler
	 * @param list<mixed> $handler
	 * @param array<mixed> $arguments
	 * @return mixed
	 */
	public static function executeHandler(array $handler, array $arguments = []): mixed
	{
		return executeModuleEventEx($handler, $arguments);
	}
}
