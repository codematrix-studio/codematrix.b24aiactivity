<?php
// © 2026 ООО «Региональные Медиа». regiomedia.agentgate — все права защищены; использование — по лицензионному соглашению Маркетплейса 1С-Битрикс.

use Bitrix\Main\Config\Option;
use Bitrix\Main\Loader;
use Bitrix\Main\Localization\Loc;

/** @global CMain $APPLICATION */
$module_id = 'regiomedia.agentgate';
Loc::loadMessages(__FILE__);
Loc::loadMessages($_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/options.php');

$right = $APPLICATION->GetGroupRight($module_id);
if ($right < 'R') {
    return;
}
Loader::includeModule($module_id);

$msg = static fn(string $code, array $replace = []): string => (string) Loc::getMessage('OVERPLAN_AG_OPT_' . $code, $replace);

// [код, тип, значение по умолчанию, наименьшее, наибольшее]
$groups = [
    'main' => [
        ['site_id', 'site', ''],
        ['public_host', 'text', ''],
        ['enabled', 'checkbox', 'Y'],
        ['oauth_enabled', 'checkbox', 'Y'],
        ['site_rules', 'textarea', ''],
        ['urlseo_enabled', 'checkbox', 'Y'],
        ['redirects_enabled', 'checkbox', 'Y'],
        ['include_dirs', 'textarea', 'include'],
        ['page_dirs', 'textarea', ''],
        ['log_days', 'number', '90', 1, 3650],
        ['backup_days', 'number', '180', 1, 3650],
    ],
    'notify' => [
        ['alerts_enabled', 'checkbox', 'Y'],
        ['alert_new_ip', 'checkbox', 'Y'],
        ['daily_summary', 'checkbox', 'Y'],
        ['notify_email', 'text', ''],
        ['telegram_token', 'secret', ''],
        ['telegram_chat', 'text', ''],
        ['fail_limit', 'number', '10', 3, 1000],
        ['fail_lock_minutes', 'number', '15', 1, 1440],
    ],
];
$options = array_merge(...array_values($groups));

$tabs = [
    ['DIV' => 'main', 'TAB' => $msg('TAB_MAIN'), 'TITLE' => $msg('TAB_MAIN_TITLE')],
    ['DIV' => 'notify', 'TAB' => $msg('TAB_NOTIFY'), 'TITLE' => $msg('TAB_NOTIFY_TITLE')],
    ['DIV' => 'rights', 'TAB' => Loc::getMessage('MAIN_TAB_RIGHTS'), 'TITLE' => Loc::getMessage('MAIN_TAB_TITLE_RIGHTS')],
];
$tabControl = new CAdminTabControl('regiomedia_agentgate_options', $tabs);

$REQUEST_METHOD = $_SERVER['REQUEST_METHOD'];
$Update = (string) ($_POST['Update'] ?? '');
$Apply = (string) ($_POST['Apply'] ?? '');
$RestoreDefaults = (string) ($_POST['RestoreDefaults'] ?? '');

if ($REQUEST_METHOD === 'POST' && ($Update . $Apply . $RestoreDefaults) !== '' && $right >= 'W' && check_bitrix_sessid()) {
    $siteBefore = \Regiomedia\AgentGate\Config::siteId();
    foreach ($options as $option) {
        [$code, $type, $default] = $option;
        if ($RestoreDefaults !== '') {
            Option::delete($module_id, ['name' => $code]);
            continue;
        }
        $value = $_POST[$code] ?? null;
        if ($type === 'checkbox') {
            $value = $value === 'Y' ? 'Y' : 'N';
        } elseif ($type === 'number') {
            $value = (string) max($option[3], min($option[4], (int) $value));
        } elseif ($type === 'secret') {
            // пустое поле — оставить сохранённое; убрать можно отдельной галочкой
            if (($_POST[$code . '_clear'] ?? '') === 'Y') {
                $value = '';
            } elseif (trim((string) $value) === '') {
                continue;
            } else {
                $value = trim((string) $value);
            }
        } elseif ($type === 'site') {
            $value = isset(\Regiomedia\AgentGate\Config::sites()[(string) $value]) ? (string) $value : '';
        } elseif ($code === 'public_host') {
            $value = \Regiomedia\AgentGate\Config::cleanHost((string) $value);
            // пустое поле допустимо (адрес берётся из настроек сайта); idn_to_ascii в PHP 8 на пустой строке падает
            $ascii = ($value !== '' && function_exists('idn_to_ascii')) ? (idn_to_ascii($value) ?: $value) : $value;
            // кириллический домен без расширения intl проверяем по буквам как есть
            if ($value !== '' && !preg_match('/^[\p{L}0-9.-]+(:\d+)?$/u', $ascii)) {
                $value = '';
            }
        } elseif ($type === 'text') {
            $value = mb_substr(trim((string) $value), 0, 255);
        } else {
            $value = mb_substr(trim((string) $value), 0, 8000);
        }
        Option::set($module_id, $code, $value);
    }

    // правило служебных адресов и шаблоны писем переезжают на выбранный сайт
    if (\Regiomedia\AgentGate\Config::siteId() !== $siteBefore || $RestoreDefaults !== '') {
        \Regiomedia\AgentGate\SiteBinding::apply();
    }

    ob_start();
    $Update = $Update . $Apply;
    require_once $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/admin/group_rights.php';
    ob_end_clean();

    LocalRedirect($APPLICATION->GetCurPage() . '?mid=' . urlencode($module_id) . '&lang=' . urlencode(LANGUAGE_ID) . '&' . $tabControl->ActiveTabParam());
}

$tabControl->Begin();
?>
<form method="post" action="<?= htmlspecialcharsbx($APPLICATION->GetCurPage()) ?>?mid=<?= urlencode($module_id) ?>&amp;lang=<?= urlencode(LANGUAGE_ID) ?>">
    <?= bitrix_sessid_post() ?>
    <?php
    foreach ($groups as $group):
    $tabControl->BeginNextTab();
    foreach ($group as $option):
        [$code, $type, $default] = $option;
        $value = (string) Option::get($module_id, $code, $default);
        $name = htmlspecialcharsbx($code);
        $hint = $msg(mb_strtoupper($code) . '_HINT');
        ?>
        <tr>
            <td width="40%" style="vertical-align: top; padding-top: 10px"><label for="<?= $name ?>"><?= $msg(mb_strtoupper($code)) ?>:</label></td>
            <td width="60%">
                <?php if ($type === 'site'): ?>
                    <select id="<?= $name ?>" name="<?= $name ?>">
                        <?php foreach (\Regiomedia\AgentGate\Config::sites() as $lid => $site): ?>
                            <option value="<?= htmlspecialcharsbx($lid) ?>"<?= $lid === \Regiomedia\AgentGate\Config::siteId() ? ' selected' : '' ?>>
                                [<?= htmlspecialcharsbx($lid) ?>] <?= htmlspecialcharsbx($site['NAME']) ?><?= $site['SERVER_NAME'] !== '' ? ' — ' . htmlspecialcharsbx($site['SERVER_NAME']) : '' ?><?= $site['DEF'] ? ' ' . $msg('SITE_DEFAULT') : '' ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                <?php elseif ($code === 'public_host'): ?>
                    <input type="text" id="<?= $name ?>" name="<?= $name ?>" size="50" value="<?= htmlspecialcharsbx($value) ?>" placeholder="<?= htmlspecialcharsbx((string) (\Regiomedia\AgentGate\Config::sites()[\Regiomedia\AgentGate\Config::siteId()]['SERVER_NAME'] ?? '')) ?>">
                    <div style="margin-top: 6px"><?= $msg('PUBLIC_HOST_NOW', ['#URL#' => htmlspecialcharsbx(\Regiomedia\AgentGate\Config::siteUrl() . \Regiomedia\AgentGate\Config::ENDPOINT)]) ?></div>
                <?php elseif ($type === 'checkbox'): ?>
                    <input type="checkbox" id="<?= $name ?>" name="<?= $name ?>" value="Y"<?= $value === 'Y' ? ' checked' : '' ?>>
                <?php elseif ($type === 'number'): ?>
                    <input type="text" id="<?= $name ?>" name="<?= $name ?>" size="6" value="<?= (int) $value ?>">
                <?php elseif ($type === 'text'): ?>
                    <input type="text" id="<?= $name ?>" name="<?= $name ?>" size="50" value="<?= htmlspecialcharsbx($value) ?>" placeholder="<?= htmlspecialcharsbx($msg(mb_strtoupper($code) . '_DEFAULT')) ?>">
                <?php elseif ($type === 'secret'): ?>
                    <input type="password" id="<?= $name ?>" name="<?= $name ?>" size="50" value="" autocomplete="new-password" placeholder="<?= $value !== '' ? $msg('SECRET_SET') : '' ?>">
                    <?php if ($value !== ''): ?><label><input type="checkbox" name="<?= $name ?>_clear" value="Y"> <?= $msg('SECRET_CLEAR') ?></label><?php endif; ?>
                <?php else: ?>
                    <textarea id="<?= $name ?>" name="<?= $name ?>" rows="10" cols="80"><?= htmlspecialcharsbx($value) ?></textarea>
                <?php endif; ?>
                <?php if ($hint !== ''): ?>
                    <div class="adm-info-message-wrap"><div class="adm-info-message" style="margin: 6px 0 0; padding: 8px 12px"><?= $hint ?></div></div>
                <?php endif; ?>
            </td>
        </tr>
    <?php endforeach;
    endforeach;

    $tabControl->BeginNextTab();
    require_once $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/admin/group_rights.php';
    $tabControl->Buttons();
    ?>
    <input type="submit" name="Update" value="<?= Loc::getMessage('MAIN_SAVE') ?>" class="adm-btn-save"<?= $right < 'W' ? ' disabled' : '' ?>>
    <input type="submit" name="Apply" value="<?= Loc::getMessage('MAIN_OPT_APPLY') ?>"<?= $right < 'W' ? ' disabled' : '' ?>>
    <input type="submit" name="RestoreDefaults" value="<?= Loc::getMessage('MAIN_RESTORE_DEFAULTS') ?>" onclick="return confirm('<?= CUtil::JSEscape(Loc::getMessage('MAIN_HINT_RESTORE_DEFAULTS_WARNING')) ?>')"<?= $right < 'W' ? ' disabled' : '' ?>>
    <?php $tabControl->End(); ?>
</form>
