<?php
/** @global CMain $APPLICATION */
/** @global array $errors */

if (!check_bitrix_sessid()) {
    return;
}

use Bitrix\Main\Localization\Loc;

global $USER;
if (!$USER->IsAuthorized()) {
    return;
}

if (empty($errors)) {
    CAdminMessage::ShowNote(Loc::getMessage("MOD_UNINST_OK"));
} else {
    $safeErrors = array_map(
        static fn($error): string => htmlspecialcharsbx((string)$error),
        (array)($errors ?? [])
    );
    CAdminMessage::ShowMessage([
        "TYPE" => "ERROR",
        "MESSAGE" => Loc::getMessage("MOD_UNINST_ERR"),
        "DETAILS" => implode("<br />", $safeErrors),
        "HTML" => true
    ]);
}
?>
<form action="<?= $APPLICATION->GetCurPage() ?>">
    <input type="hidden" name="lang" value="<?= LANG ?>">
    <input type="submit" name="" value="<?= Loc::getMessage("MOD_BACK") ?>">
</form>
