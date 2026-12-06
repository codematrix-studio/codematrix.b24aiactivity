<?php

namespace Bestrank\BusinessAiHelper\Helper;

use Bitrix\Main\AccessDeniedException;
use Bitrix\Main\Engine\CurrentUser;
use Bitrix\Main\Localization\Loc;

class ModuleAccess
{
    private const MODULE_ID = 'bestrank.businessaihelper';

    public static function assertCanManage(): void
    {
        $user = CurrentUser::get();
        if ($user !== null && $user->isAdmin()) {
            return;
        }

        global $APPLICATION;
        if (is_object($APPLICATION) && $APPLICATION->GetGroupRight(self::MODULE_ID) >= 'W') {
            return;
        }

        throw new AccessDeniedException((string)Loc::getMessage('BR_BAH_MODULE_ACCESS_DENIED'));
    }
}
