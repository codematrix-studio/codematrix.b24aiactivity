<?php

declare(strict_types=1);

namespace WD\AI\Admin;

use Bitrix\Main\Loader as BxLoader;

use WD\AI\Menu;

$moduleId = basename(dirname(__DIR__));

if (!BxLoader::includeModule($moduleId)) {
	return false;
}

return Menu::buildMenu();
