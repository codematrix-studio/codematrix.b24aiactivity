<?php



use Bitrix\Main\Localization\Loc;
use Bitrix\Main\EventManager;
use Bitrix\Main\Application;

Loc::loadLanguageFile(__FILE__);

EventManager::getInstance()->addEventHandler('main', 'OnBuildGlobalMenu', function (&$arGlobalMenu, &$arModuleMenu) {

	$application = Application::getInstance();
	$mid = 'despi.aiconnector';
	$lang = urlencode(LANGUAGE_ID);

	if (!isset($arGlobalMenu['global_menu_despi_moysklad'])) {
		$arGlobalMenu['global_menu_despi_moysklad'] = [
			'menu_id' => 'global_menu_despi_moysklad',
			'text' => Loc::getMessage('DESPI_AICONNECTOR_MENU_GLOBAL'),
			'sort' => 450,
			'items_id' => 'global_menu_despi_moysklad_items',
			'items' => [],
		];
	}

	$menuCssFileName = 'menu.css';
	$cssDir = $application->getDocumentRoot() . "/bitrix/css/{$mid}";
	$installCssDir = __DIR__ . '/../install/assets/css';
	$dstCss = "{$cssDir}/{$menuCssFileName}";

	
	
	
	
	$srcFiles = is_dir($installCssDir) ? glob("{$installCssDir}/*") : [];
	if ($srcFiles === false) {
		$srcFiles = [];
	}
	$needCopy = false;
	foreach ($srcFiles as $srcFile) {
		if (!is_file($srcFile)) {
			continue;
		}
		$dstFile = "{$cssDir}/" . basename($srcFile);
		if (
			!file_exists($dstFile)
			|| filesize($srcFile) !== filesize($dstFile)
			|| filemtime($srcFile) > filemtime($dstFile)
		) {
			$needCopy = true;
			break;
		}
	}
	if ($needCopy) {
		if (!is_dir($cssDir)) {
			mkdir($cssDir, BX_DIR_PERMISSIONS, true);
		}
		if (is_dir($cssDir)) {
			CopyDirFiles($installCssDir, $cssDir, true, true);
		}
	}
	if (file_exists($dstCss)) {
		$GLOBALS['APPLICATION']->SetAdditionalCss("/bitrix/css/{$mid}/{$menuCssFileName}");
	}

	
	
	
	$moduleTypeDir = is_dir($application->getDocumentRoot() . '/local/modules/' . $mid) ? 'local' : 'bitrix';
	$origFileName = 'settings.php';
	$adminFilePath = $application->getDocumentRoot() . '/bitrix/admin/' . $mid . '_' . $origFileName;

	$needUpdate = !file_exists($adminFilePath);
	if (!$needUpdate) {
		$fileContent = file_get_contents($adminFilePath);
		$needUpdate = mb_strpos($fileContent, "{$moduleTypeDir}/modules/{$mid}/admin/{$origFileName}") === false;
	}

	if ($needUpdate) {
		$fileContent = "<?php\n";
		$fileContent .= "require_once(\$_SERVER['DOCUMENT_ROOT'] . '/" . $moduleTypeDir . "/modules/" . $mid . "/admin/" . $origFileName . "');\n";
		$fileContent .= "?>";
		file_put_contents($adminFilePath, $fileContent);
	}

	
	$arMenuItems = [
		[
			'text' => Loc::getMessage('DESPI_AICONNECTOR_MENU_ITEM_settings_group'),
			'title' => Loc::getMessage('DESPI_AICONNECTOR_MENU_ITEM_settings_group'),
			'sort' => 10,
			'icon' => 'sys_menu_icon',
			'page_icon' => 'sys_menu_icon',
			'items_id' => $mid . '_settings_group',
			'items' => [
				[
					'text' => Loc::getMessage('DESPI_AICONNECTOR_MENU_ITEM_general'),
					'title' => Loc::getMessage('DESPI_AICONNECTOR_MENU_ITEM_general'),
					'sort' => 10,
					'url' => "/bitrix/admin/{$mid}_settings.php?lang=" . $lang . "#/general",
					'items_id' => $mid . '_general',
				],
				[
					'text' => Loc::getMessage('DESPI_AICONNECTOR_MENU_ITEM_pipeline'),
					'title' => Loc::getMessage('DESPI_AICONNECTOR_MENU_ITEM_pipeline'),
					'sort' => 20,
					'url' => "/bitrix/admin/{$mid}_settings.php?lang=" . $lang . "#/pipeline",
					'items_id' => $mid . '_pipeline',
				],
			],
		],
		[
			'text' => Loc::getMessage('DESPI_AICONNECTOR_MENU_ITEM_generation_group'),
			'title' => Loc::getMessage('DESPI_AICONNECTOR_MENU_ITEM_generation_group'),
			'sort' => 20,
			'icon' => 'util_menu_icon',
			'page_icon' => 'util_menu_icon',
			'items_id' => $mid . '_generation_group',
			'items' => [
				[
					'text' => Loc::getMessage('DESPI_AICONNECTOR_MENU_ITEM_dashboard'),
					'title' => Loc::getMessage('DESPI_AICONNECTOR_MENU_ITEM_dashboard'),
					'sort' => 10,
					'url' => "/bitrix/admin/{$mid}_settings.php?lang=" . $lang . "#/dashboard",
					'items_id' => $mid . '_dashboard',
				],
				[
					'text' => Loc::getMessage('DESPI_AICONNECTOR_MENU_ITEM_elements'),
					'title' => Loc::getMessage('DESPI_AICONNECTOR_MENU_ITEM_elements'),
					'sort' => 20,
					'url' => "/bitrix/admin/{$mid}_settings.php?lang=" . $lang . "#/elements",
					'items_id' => $mid . '_elements',
				],
				[
					'text' => Loc::getMessage('DESPI_AICONNECTOR_MENU_ITEM_prompt_collection'),
					'title' => Loc::getMessage('DESPI_AICONNECTOR_MENU_ITEM_prompt_collection'),
					'sort' => 30,
					'url' => "/bitrix/admin/{$mid}_settings.php?lang=" . $lang . "#/prompt-collection",
					'items_id' => $mid . '_prompt_collection',
				],
				[
					'text' => Loc::getMessage('DESPI_AICONNECTOR_MENU_ITEM_testing'),
					'title' => Loc::getMessage('DESPI_AICONNECTOR_MENU_ITEM_testing'),
					'sort' => 40,
					'url' => "/bitrix/admin/{$mid}_settings.php?lang=" . $lang . "#/testing",
					'items_id' => $mid . '_testing',
				],
			],
		],
		[
			'text' => Loc::getMessage('DESPI_AICONNECTOR_MENU_ITEM_diagnostics'),
			'title' => Loc::getMessage('DESPI_AICONNECTOR_MENU_ITEM_diagnostics'),
			'sort' => 30,
			'url' => "/bitrix/admin/{$mid}_settings.php?lang=" . $lang . "#/logs",
			'icon' => 'util_menu_icon',
			'page_icon' => 'util_menu_icon',
			'items_id' => $mid . '_diagnostics',
		]
	];

	if (!isset($arGlobalMenu['global_menu_despi_moysklad']['items'][$mid])) {
		if ($GLOBALS['APPLICATION']->GetGroupRight($mid) >= 'R') {
			$arMenu = [
				'menu_id' => $mid,
				'text' => Loc::getMessage('DESPI_AICONNECTOR_MENU_MODULE'),
				'title' => Loc::getMessage('DESPI_AICONNECTOR_MENU_MODULE'),
				'sort' => 100,
				'items_id' => $mid . '_items',
				'icon' => 'despi_aiconnector_icon',
				'items' => $arMenuItems,
			];

			$arGlobalMenu['global_menu_despi_moysklad']['items'][$mid] = $arMenu;
		}
	}
});
