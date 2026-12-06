<?php

use Bitrix\Main\Localization\Loc;

Loc::loadMessages(__FILE__);

/**
 * Пункт меню в разделе «Настройки».
 *
 * Вешается на событие OnBuildGlobalMenu, зарегистрированное при установке.
 */
class BpAgentMenu
{
	public static function onBuildGlobalMenu(&$globalMenu, &$moduleMenu): void
	{
		global $APPLICATION;

		if ($APPLICATION->GetGroupRight('synapseaagency.bpagent') < 'R')
		{
			return;
		}

		$moduleMenu[] = [
			'parent_menu' => 'global_menu_settings',
			'section' => 'synapseaagency.bpagent',
			'sort' => 500,
			'text' => Loc::getMessage('BPAGENT_MENU_ROOT'),
			'title' => Loc::getMessage('BPAGENT_MENU_ROOT_TITLE'),
			'icon' => 'bizproc_menu_icon',
			'page_icon' => 'bizproc_page_icon',
			'items_id' => 'menu_synapseaagency_bpagent',
			'items' => [
				[
					'text' => Loc::getMessage('BPAGENT_MENU_TOKENS'),
					'url' => 'synapseaagency_bpagent_tokens.php?lang=' . LANGUAGE_ID,
					'more_url' => ['synapseaagency_bpagent_tokens.php'],
					'title' => Loc::getMessage('BPAGENT_MENU_TOKENS_TITLE'),
				],
				[
					'text' => Loc::getMessage('BPAGENT_MENU_AUDIT'),
					'url' => 'synapseaagency_bpagent_audit.php?lang=' . LANGUAGE_ID,
					'more_url' => ['synapseaagency_bpagent_audit.php'],
					'title' => Loc::getMessage('BPAGENT_MENU_AUDIT_TITLE'),
				],
			],
		];
	}
}
