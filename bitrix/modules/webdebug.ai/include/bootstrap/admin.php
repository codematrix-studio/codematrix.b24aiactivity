<?php

declare(strict_types=1);

namespace WD\AI\Bootstrap;

use Bitrix\Main\Loader as BxLoader;
use Bitrix\Main\Localization\Loc as BxLoc;

use WD\AI\Bitrix\Access;

$moduleId = basename(dirname(__DIR__, 2));
$adminFile = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 1)[0]['file'] ?? null;
if (!$adminFile) {
	return false;
}

$root = $_SERVER['DOCUMENT_ROOT'];
$includeDir = "{$root}/bitrix/modules/main/include";
$moduleDir = "{$root}/bitrix/modules/{$moduleId}";

require_once "{$includeDir}/prolog_admin_before.php";
require_once "{$moduleDir}/prolog.php";

$prolog = "{$includeDir}/prolog_admin_after.php";
$epilog = "{$includeDir}/epilog_admin.php";

BxLoc::loadMessages($adminFile);

/** @var \CMain $APPLICATION */
global $APPLICATION;

$title = BxLoc::getMessage('ADMIN_PAGE_TITLE');
if ($title) {
	$APPLICATION->SetTitle($title);
}

if (!Access::canRead($moduleId, $APPLICATION)) {
	Access::authForm($APPLICATION);
	die();
}

if (!BxLoader::includeSharewareModule($moduleId)) {
	return false;
}

return [$APPLICATION, $moduleId, $prolog, $epilog];
