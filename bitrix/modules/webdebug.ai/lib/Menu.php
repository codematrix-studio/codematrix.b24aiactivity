<?php

declare(strict_types=1);

namespace WD\AI;

use WD\AI\Bitrix\Access;
use WD\AI\Localization\Loc;

/**
 * Bitrix admin menu item for the module.
 */
class Menu
{
	private function __construct()
	{
	}

	/**
	 * Build the module admin menu item.
	 * @return array<string,mixed>|false
	 */
	public static function buildMenu(): array|false
	{
		if (!Access::canRead()) {
			return false;
		}

		Loc::loadMessages(__DIR__ . '/../admin/menu.php');

		$moduleCode = str_replace('.', '_', WD_AI);

		return [
			'parent_menu' => 'global_menu_services',
			'section' => $moduleCode,
			'sort' => 500,
			'icon' => 'webdebug_ai_menu_icon',
			'text' => (string)Loc::getMessage('WD_AI_MENU_MAIN'),
			'title' => (string)Loc::getMessage('WD_AI_MENU_MAIN_TITLE'),
			'url' => $moduleCode . '.php?lang=' . LANGUAGE_ID,
			'more_url' => [$moduleCode . '.php'],
		];
	}
}
