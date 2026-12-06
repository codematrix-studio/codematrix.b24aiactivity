<?php
// © 2026 ООО «Региональные Медиа». regiomedia.agentgate — все права защищены; использование — по лицензионному соглашению Маркетплейса 1С-Битрикс.

use Bitrix\Main\Loader;
use Bitrix\Main\Localization\Loc;
use Regiomedia\AgentGate\Content\Catalog;
use Regiomedia\AgentGate\Content\ShopConfig;

require_once $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/prolog_admin_before.php';

/** @global CMain $APPLICATION */
Loc::loadMessages(__FILE__);

$right = $APPLICATION->GetGroupRight('regiomedia.agentgate');
if ($right < 'R') {
    $APPLICATION->AuthForm(Loc::getMessage('ACCESS_DENIED'));
}
Loader::includeModule('regiomedia.agentgate');
$hasShop = Loader::includeModule('catalog') && Loader::includeModule('sale') && Loader::includeModule('iblock');

$msg = static fn(string $code, array $replace = []): string => (string) Loc::getMessage('OVERPLAN_AG_SHOP_' . $code, $replace);
$pageUrl = 'regiomedia_agentgate_shop.php?lang=' . LANGUAGE_ID;
$canWrite = $right >= 'W';
$esc = static fn(string $value): string => htmlspecialcharsbx($value);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $hasShop) {
    // какие цены видны агентам — настройка каталога: её меняет тот, кто вправе менять настройки каталога
    if (!$canWrite || !check_bitrix_sessid() || !($USER->IsAdmin() || $USER->CanDoOperation('catalog_settings'))) {
        LocalRedirect($pageUrl . '&denied=Y');
    }
    $types = [];
    foreach (Catalog::priceTypes() as $id => $type) {
        $role = (string) ($_POST['price_role'][$id] ?? ShopConfig::ROLE_HIDE);
        $types[$id] = ['role' => in_array($role, [ShopConfig::ROLE_SHOW, ShopConfig::ROLE_COST, ShopConfig::ROLE_HIDE], true) ? $role : ShopConfig::ROLE_HIDE, 'label' => mb_substr(trim((string) ($_POST['price_label'][$id] ?? '')), 0, 100)];
    }
    $segments = [];
    foreach ((array) ($_POST['segment'] ?? []) as $group => $on) {
        if ($on === 'Y') {
            $segments[(int) $group] = mb_substr(trim((string) ($_POST['segment_label'][$group] ?? '')), 0, 60);
        }
    }
    $clean = static fn(array $list): string => implode(',', array_filter(array_map(static fn($v) => preg_replace('/[^A-Za-z0-9_]/', '', (string) $v), $list)));
    ShopConfig::save([
        'shop_price_types' => (string) json_encode($types, JSON_UNESCAPED_UNICODE),
        'shop_skip_statuses' => $clean((array) ($_POST['skip_status'] ?? [])),
        'shop_sites' => $clean((array) ($_POST['shop_site'] ?? [])),
        'shop_segments' => (string) json_encode($segments, JSON_UNESCAPED_UNICODE),
        'shop_hidden_property' => (string) max(0, (int) ($_POST['hidden_property'] ?? 0)),
        'shop_hidden_value' => mb_substr(trim((string) ($_POST['hidden_value'] ?? '')), 0, 100),
    ]);
    LocalRedirect($pageUrl . '&saved=Y');
}

$APPLICATION->SetTitle($msg('TITLE'));
require $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/prolog_admin_after.php';

if (($_GET['saved'] ?? '') === 'Y') {
    CAdminMessage::ShowMessage(['MESSAGE' => $msg('SAVED'), 'TYPE' => 'OK']);
} elseif (($_GET['denied'] ?? '') === 'Y') {
    CAdminMessage::ShowMessage(['MESSAGE' => $msg('DENIED'), 'TYPE' => 'ERROR']);
}
if (!$hasShop) {
    CAdminMessage::ShowMessage(['MESSAGE' => $msg('NO_SHOP'), 'TYPE' => 'ERROR']);
    require $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/epilog_admin.php';
    return;
}

$roles = ShopConfig::priceRoles();
$skip = array_flip(ShopConfig::skipStatuses());
$shopSites = array_flip(ShopConfig::sites());
$segments = ShopConfig::segments();
$hidden = ShopConfig::hiddenProperty();

// счётчики заказов по сайтам и статусам — чтобы было видно, что выбираешь
$connection = \Bitrix\Main\Application::getConnection();
$ordersBySite = [];
foreach ($connection->query('SELECT LID, COUNT(*) C, MIN(DATE_INSERT) F, MAX(DATE_INSERT) T FROM b_sale_order GROUP BY LID')->fetchAll() as $row) {
    $ordersBySite[(string) $row['LID']] = $row;
}
$ordersByStatus = [];
foreach ($connection->query('SELECT STATUS_ID, COUNT(*) C FROM b_sale_order GROUP BY STATUS_ID')->fetchAll() as $row) {
    $ordersByStatus[(string) $row['STATUS_ID']] = (int) $row['C'];
}
$statuses = \Bitrix\Sale\Internals\StatusLangTable::getList(['select' => ['STATUS_ID', 'NAME', 'STATUS.TYPE'], 'filter' => ['=LID' => 'ru', '=STATUS.TYPE' => 'O'], 'order' => ['STATUS.SORT' => 'ASC']])->fetchAll();
$groups = \Bitrix\Main\GroupTable::getList(['select' => ['ID', 'NAME', 'C_SORT'], 'filter' => ['>ID' => 2], 'order' => ['C_SORT' => 'ASC', 'ID' => 'ASC']])->fetchAll();
?>
<style>
    .opg-box { max-width: 1000px; margin: 0 0 18px; padding: 14px 20px; background: #fff; border: 1px solid #d5dde0; border-radius: 4px; }
    .opg-muted { color: #7b8691; }
    .opg-table td { padding: 7px 10px; vertical-align: top; }
    .opg-list label { display: inline-block; min-width: 300px; margin: 3px 12px 3px 0; }
</style>

<p class="opg-box"><?= $msg('INTRO') ?></p>

<form method="post" action="<?= $esc($pageUrl) ?>">
    <?= bitrix_sessid_post() ?>

    <h3><?= $msg('H_PRICES') ?></h3>
    <div class="opg-box">
        <p class="opg-muted"><?= $msg('PRICES_HINT') ?></p>
        <table class="adm-list-table opg-table">
            <thead><tr class="adm-list-table-header">
                <?php foreach (['COL_TYPE', 'COL_ROLE', 'COL_LABEL'] as $col): ?>
                    <td class="adm-list-table-cell"><div class="adm-list-table-cell-inner"><?= $msg($col) ?></div></td>
                <?php endforeach; ?>
            </tr></thead>
            <tbody>
            <?php foreach (Catalog::priceTypes() as $id => $type): $role = $roles[$id]['role'] ?? ShopConfig::ROLE_HIDE; ?>
                <tr class="adm-list-table-row">
                    <td class="adm-list-table-cell"><b><?= $esc((string) ($type['name'] ?? $type['code'])) ?></b> <span class="opg-muted">[<?= (int) $id ?>, <?= $esc($type['code']) ?><?= $type['base'] ? ', ' . $msg('BASE') : '' ?>]</span></td>
                    <td class="adm-list-table-cell">
                        <select name="price_role[<?= (int) $id ?>]">
                            <?php foreach ([ShopConfig::ROLE_SHOW, ShopConfig::ROLE_COST, ShopConfig::ROLE_HIDE] as $value): ?>
                                <option value="<?= $value ?>"<?= $value === $role ? ' selected' : '' ?>><?= $msg('ROLE_' . mb_strtoupper($value)) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </td>
                    <td class="adm-list-table-cell"><input type="text" name="price_label[<?= (int) $id ?>]" size="40" value="<?= $esc((string) ($roles[$id]['label'] ?? '')) ?>" placeholder="<?= $msg('LABEL_PLACEHOLDER') ?>"></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <h3><?= $msg('H_STATUSES') ?></h3>
    <div class="opg-box opg-list">
        <p class="opg-muted"><?= $msg('STATUSES_HINT') ?></p>
        <?php foreach ($statuses as $status): $sid = (string) $status['STATUS_ID']; ?>
            <label><input type="checkbox" name="skip_status[]" value="<?= $esc($sid) ?>"<?= isset($skip[$sid]) ? ' checked' : '' ?>> <?= $esc((string) $status['NAME']) ?> <span class="opg-muted">[<?= $esc($sid) ?>, <?= $msg('ORDERS', ['#N#' => (int) ($ordersByStatus[$sid] ?? 0)]) ?>]</span></label>
        <?php endforeach; ?>
    </div>

    <h3><?= $msg('H_SITES') ?></h3>
    <div class="opg-box opg-list">
        <p class="opg-muted"><?= $msg('SITES_HINT') ?></p>
        <?php foreach (\Bitrix\Main\SiteTable::getList(['select' => ['LID', 'NAME', 'ACTIVE'], 'order' => ['SORT' => 'ASC']])->fetchAll() as $site): $lid = (string) $site['LID']; $o = $ordersBySite[$lid] ?? null; ?>
            <label><input type="checkbox" name="shop_site[]" value="<?= $esc($lid) ?>"<?= isset($shopSites[$lid]) ? ' checked' : '' ?>> [<?= $esc($lid) ?>] <?= $esc((string) $site['NAME']) ?><?= $site['ACTIVE'] === 'Y' ? '' : ' (' . $msg('INACTIVE') . ')' ?> <span class="opg-muted"><?= $o ? $msg('SITE_ORDERS', ['#N#' => (int) $o['C'], '#FROM#' => substr((string) $o['F'], 0, 10), '#TO#' => substr((string) $o['T'], 0, 10)]) : $msg('NO_ORDERS') ?></span></label>
        <?php endforeach; ?>
    </div>

    <h3><?= $msg('H_SEGMENTS') ?></h3>
    <div class="opg-box">
        <p class="opg-muted"><?= $msg('SEGMENTS_HINT') ?></p>
        <table class="opg-table">
            <?php foreach ($groups as $group): $gid = (int) $group['ID']; ?>
                <tr>
                    <td><label><input type="checkbox" name="segment[<?= $gid ?>]" value="Y"<?= isset($segments[$gid]) ? ' checked' : '' ?>> <?= $esc((string) $group['NAME']) ?> <span class="opg-muted">[<?= $gid ?>]</span></label></td>
                    <td><input type="text" name="segment_label[<?= $gid ?>]" size="30" value="<?= $esc($segments[$gid] ?? '') ?>" placeholder="<?= $esc((string) $group['NAME']) ?>"></td>
                </tr>
            <?php endforeach; ?>
        </table>
    </div>

    <h3><?= $msg('H_HIDDEN') ?></h3>
    <div class="opg-box">
        <p class="opg-muted"><?= $msg('HIDDEN_HINT') ?></p>
        <label><?= $msg('F_HIDDEN_PROPERTY') ?>: <input type="text" name="hidden_property" size="8" value="<?= $hidden ? (int) $hidden['property'] : '' ?>"></label>
        &nbsp; <label><?= $msg('F_HIDDEN_VALUE') ?>: <input type="text" name="hidden_value" size="12" value="<?= $esc($hidden['value'] ?? '') ?>"></label>
    </div>

    <h3><?= $msg('H_STOCK') ?></h3>
    <p class="opg-box opg-muted"><?= $msg('STOCK_NOTE') ?></p>

    <p><input type="submit" name="save" value="<?= $msg('SAVE') ?>" class="adm-btn-save"<?= $canWrite ? '' : ' disabled' ?>></p>
</form>
<?php
require $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/epilog_admin.php';
