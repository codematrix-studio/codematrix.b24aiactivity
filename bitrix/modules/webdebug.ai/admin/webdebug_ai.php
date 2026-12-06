<?php

declare(strict_types=1);

namespace WD\AI\Admin;

use CUser as BxUser;
use Bitrix\Main\Page\Asset as BxAsset;

use WD\AI\Admin\PromoLinks;
use WD\AI\Api\Config as BxApiConfig;
use WD\AI\Bitrix\Access;
use WD\AI\Support\File;
use WD\AI\Support\Json;
use WD\AI\Localization\Loc;

$pageData = require_once dirname(__DIR__) . '/include/bootstrap/admin.php';
if (!$pageData) {
	header('Location: /bitrix/admin/', true, 301);
	exit();
}

$service = $_GET['service'] ?? null;

if (is_string($service) && $service !== '') {
	$promoUrl = PromoLinks::get($service);

	if ($promoUrl !== null) {
		header('Location: ' . $promoUrl, true, 302);
		exit();
	}
}

[$application, $moduleId, $prolog, $epilog] = $pageData;

$appAssetPath = "/bitrix/js/{$moduleId}/app";
$appDir = File::documentRoot() . $appAssetPath;
$appJsFile = "{$appDir}/index.js";
$appCssFile = "{$appDir}/index.css";
$hasAppBuild = is_file($appJsFile);

/*
 * Native tooltip classes come from core_hint.css. Bitrix loads this file only
 * when a BX.CHint instance is created, while the UI uses its own tooltip.
 */
$application->SetAdditionalCSS('/bitrix/js/main/core/css/core_hint.css');

$configJson = '';

if ($hasAppBuild) {
	/** @var BxUser $USER */
	global $USER;

	$version = (string)filemtime($appJsFile);
	$apiConfig = BxApiConfig::load();

	$configJson = Json::encode([
		'mode' => 'production',
		'apiBaseUrl' => $apiConfig->baseUrl,
		'sessid' => bitrix_sessid(),
		'moduleId' => $moduleId,
		'userId' => (int)$USER->GetID(),
		'right' => Access::getRight($moduleId),
	], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);

	BxAsset::getInstance()->addJs($appAssetPath . '/index.js?v=' . $version);

	if (is_file($appCssFile)) {
		$application->SetAdditionalCSS($appAssetPath . '/index.css?v=' . $version);
	}
} else {
	BxAsset::getInstance()->addJs('/bitrix/js/' . $moduleId . '/script.js');
	$application->SetAdditionalCSS('/bitrix/themes/.default/' . $moduleId . '.css');
}

require_once $prolog;

$skipIncludeProlog = true;
require_once dirname(__DIR__) . '/install/demo.php';

?>
<div class="wd-ai-admin">
	<?php if ($hasAppBuild) :?>
		<div id="wd-ai-app" data-wd-ai-config="<?=htmlspecialcharsbx($configJson)?>"></div>
	<?php else :?>
		<div class="adm-info-message adm-info-message-red"><?=Loc::getMessage('WD_AI_ADMIN_BUILD_MISSING')?></div>
		<div class="wd-ai-admin__placeholder">
			<div class="wd-ai-admin__placeholder-title"><?=Loc::getMessage('WD_AI_ADMIN_PLACEHOLDER_TITLE')?></div>
			<div class="wd-ai-admin__placeholder-text"><?=Loc::getMessage('WD_AI_ADMIN_PLACEHOLDER_TEXT')?></div>
		</div>
	<?php endif?>
</div>
<?php require_once $epilog;?>
