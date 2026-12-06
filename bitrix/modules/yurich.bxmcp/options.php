<?php
if (!defined('B_PROLOG_INCLUDED') || B_PROLOG_INCLUDED !== true) die();

use Bitrix\Iblock\IblockTable;
use Bitrix\Main\Config\Option;
use Bitrix\Main\HttpApplication;
use Bitrix\Main\Loader;
use Bitrix\Main\Localization\Loc;

$moduleId = 'yurich.bxmcp';
Loc::loadMessages(__FILE__);

if (!$USER->IsAdmin()) {
    $APPLICATION->AuthForm(Loc::getMessage('ACCESS_DENIED'));
}

$request = HttpApplication::getInstance()->getContext()->getRequest();

// An administrator opening the settings puts the entry points in line after a hand-made update
try {
    if (Loader::includeModule($moduleId) && \Mcp\Gateway\Service\EndpointSync::isStale()) {
        \Mcp\Gateway\Service\EndpointSync::sync();
    }
} catch (\Throwable $e) {
}

/**
 * The sections the assistant may work with. Saving them is the owner's explicit choice, so from then on
 * the first-run preselection is not shown again.
 */
function mcpSaveAllowedIblocks(string $moduleId, $request): void
{
    $ids = (isset($request['allowed_iblocks']) && is_array($request['allowed_iblocks']))
        ? array_filter(array_map('intval', $request['allowed_iblocks'])) : [];
    Option::set($moduleId, 'allowed_iblocks', implode(',', $ids));
    Option::set($moduleId, 'access_configured', 'Y');
}
$hasIblock = Loader::includeModule('iblock');

// Handle form submission
if ($request->isPost() && $request['Update'] && check_bitrix_sessid()) {
    // The key is never shown or typed: it is made here and handed to the gateway by the Connect
    // button. A new one cuts the current connection until the site is connected again
    if ($request['regenerate_secret'] === 'Y') {
        Option::set($moduleId, 'secret_key', bin2hex(random_bytes(32)));
        Option::set($moduleId, 'connected_at', '0');
    }

    $replayWindow = max(10, min(300, (int)$request['replay_window']));
    Option::set($moduleId, 'replay_window', (string)$replayWindow);

    $ipWhitelist = trim((string)$request['ip_whitelist']);
    Option::set($moduleId, 'ip_whitelist', $ipWhitelist);

    $newServiceUrl = trim((string)$request['service_url']);
    $parts = parse_url($newServiceUrl);
    // The one-time pairing code travels to this address, so it must be encrypted (plain http only for a local test gateway)
    $isLocalHost = in_array(strtolower((string)($parts['host'] ?? '')), ['localhost', '127.0.0.1', '[::1]'], true);
    if ($newServiceUrl !== '' && is_array($parts) && (($parts['scheme'] ?? '') === 'https' || (($parts['scheme'] ?? '') === 'http' && $isLocalHost)) && !empty($parts['host'])) {
        Option::set($moduleId, 'service_url', rtrim($newServiceUrl, '/'));
    }

    $logEnabled = ($request['log_enabled'] === 'Y') ? 'Y' : 'N';
    Option::set($moduleId, 'log_enabled', $logEnabled);

    // Access to store orders is off by default
    Option::set($moduleId, 'allow_orders', ($request['allow_orders'] === 'Y') ? 'Y' : 'N');
    // Paid mark, tracking number, shipping and cancelling: a separate switch, off by default
    Option::set($moduleId, 'allow_order_manage', ($request['allow_order_manage'] === 'Y') ? 'Y' : 'N');
    // Discounts and coupons of the store: off by default
    Option::set($moduleId, 'allow_discounts', ($request['allow_discounts'] === 'Y') ? 'Y' : 'N');

    // Protection of prices: ceiling of a change, lowest margin, which price is the purchase one
    if ($request['price_guard_shown'] === 'Y') {
        $maxChange = (float)str_replace(',', '.', (string)$request['price_guard_max_change']);
        Option::set($moduleId, 'price_guard_max_change', (string)(($maxChange > 0 && $maxChange <= 10000) ? $maxChange : 50));
        $minMargin = (float)str_replace(',', '.', (string)$request['price_guard_min_margin']);
        Option::set($moduleId, 'price_guard_min_margin', (string)(($minMargin > 0 && $minMargin < 100) ? $minMargin : 0));
        Option::set($moduleId, 'price_guard_purchase_type', (string)max(0, (int)$request['price_guard_purchase_type']));
    }
    // Reference books (highload blocks): only the ticked ones, none by default
    $allowedHlblocks = (isset($request['allowed_hlblocks']) && is_array($request['allowed_hlblocks']))
        ? array_filter(array_map('intval', $request['allowed_hlblocks'])) : [];
    Option::set($moduleId, 'allowed_hlblocks', implode(',', $allowedHlblocks));

    // Form submissions: off by default, only the forms ticked here, contacts masked unless chosen otherwise
    Option::set($moduleId, 'allow_forms', ($request['allow_forms'] === 'Y') ? 'Y' : 'N');
    $allowedForms = (isset($request['allowed_forms']) && is_array($request['allowed_forms']))
        ? array_filter(array_map('intval', $request['allowed_forms'])) : [];
    Option::set($moduleId, 'allowed_forms', implode(',', $allowedForms));
    Option::set($moduleId, 'forms_contacts', ($request['forms_contacts'] === 'full') ? 'full' : 'mask');

    // Marketing (1.14.0): reviews, banners, mailing drafts, texts of letters. Each off by default
    foreach (['allow_reviews', 'allow_banners', 'allow_mailings', 'allow_mail_templates'] as $mcpOpt) {
        Option::set($moduleId, $mcpOpt, ($request[$mcpOpt] === 'Y') ? 'Y' : 'N');
    }

    // BETA: structure of infoblocks (properties, new infoblocks). No undo, off by default
    Option::set($moduleId, 'allow_schema', ($request['allow_schema'] === 'Y') ? 'Y' : 'N');

    // Users, groups and access to infoblocks. Administrators are never touched; off by default
    Option::set($moduleId, 'allow_users', ($request['allow_users'] === 'Y') ? 'Y' : 'N');

    // Site health (1.14.0): agents, the mail queue, counts of the event log. Read only, off by default
    Option::set($moduleId, 'allow_site_health', ($request['allow_site_health'] === 'Y') ? 'Y' : 'N');

    // Redirects and robots.txt (1.14.0): changing them touches every visitor and search engines; off by default
    Option::set($moduleId, 'allow_site_seo', ($request['allow_site_seo'] === 'Y') ? 'Y' : 'N');

    // Properties and the purchase price hidden from the assistant: nothing by default
    if ($request['hidden_shown'] === 'Y' && Loader::includeModule($moduleId)) {
        $hiddenMap = [];
        if (isset($request['hidden_props']) && is_array($request['hidden_props'])) {
            foreach ($request['hidden_props'] as $ibId => $propIds) {
                if (is_array($propIds)) {
                    $hiddenMap[(int)$ibId] = array_map('intval', $propIds);
                }
            }
        }
        \Mcp\Gateway\Service\HiddenService::saveMap($hiddenMap);
        Option::set($moduleId, 'hide_purchase_price', ($request['hide_purchase_price'] === 'Y') ? 'Y' : 'N');
    }

    // Whose name the changes carry
    $actorMode = (string)$request['actor_mode'];
    Option::set($moduleId, 'actor_mode', in_array($actorMode, ['assistant', 'user', 'none'], true) ? $actorMode : 'assistant');
    Option::set($moduleId, 'actor_user_id', (string)max(0, (int)$request['actor_user_id']));

    // Allowed iblocks
    mcpSaveAllowedIblocks($moduleId, $request);

    CAdminMessage::ShowNote(Loc::getMessage('MCP_OPT_SAVED'));
}

$serviceUrl = rtrim(Option::get($moduleId, 'service_url', 'https://mcp.bxmcp.ru'), '/');

// "Connect" button: make a one-time code and send the administrator's browser to the cabinet
$connectUrl = null;
if ($request->isPost() && $request['connect'] === 'Y' && check_bitrix_sessid() && Loader::includeModule($moduleId)) {
    // what is ticked in step 1 is saved together with the click, so one button does it all
    if ($request['iblocks_shown'] === 'Y') {
        mcpSaveAllowedIblocks($moduleId, $request);
    }
    $token = \Mcp\Gateway\Service\PairingService::begin();
    $scheme = $request->isHttps() ? 'https' : 'http';
    // the one-time code goes in the fragment: a browser never sends it to a server, so it stays out of
    // access logs, proxies and the Referer header; the cabinet page reads it and posts it with the form
    $connectUrl = $serviceUrl . '/cabinet/connect?' . http_build_query([
        'mid' => $moduleId,
        // HTTP_HOST keeps a non-standard port, which getHttpHost() drops
        'site' => $scheme . '://' . preg_replace('/[^A-Za-z0-9.\-:\[\]]/', '', (string)$_SERVER['HTTP_HOST']),
    ]) . '#token=' . rawurlencode($token);
}
$connectedAt = (int)Option::get($moduleId, 'connected_at', '0');

$currentSecret = Option::get($moduleId, 'secret_key', '');
$currentReplayWindow = Option::get($moduleId, 'replay_window', '60');
$currentIpWhitelist = Option::get($moduleId, 'ip_whitelist', '');
$currentLogEnabled = Option::get($moduleId, 'log_enabled', 'Y');
$currentAllowOrders = Option::get($moduleId, 'allow_orders', 'N');
$currentAllowOrderManage = Option::get($moduleId, 'allow_order_manage', 'N');
$currentAllowDiscounts = Option::get($moduleId, 'allow_discounts', 'N');
$currentAllowForms = Option::get($moduleId, 'allow_forms', 'N');
$currentAllowSchema = Option::get($moduleId, 'allow_schema', 'N');
$currentAllowUsers = Option::get($moduleId, 'allow_users', 'N');
$currentAllowSiteHealth = Option::get($moduleId, 'allow_site_health', 'N');
$currentAllowSiteSeo = Option::get($moduleId, 'allow_site_seo', 'N');
$currentMarketing = [];
foreach (['allow_reviews' => 'REVIEWS', 'allow_banners' => 'BANNERS', 'allow_mailings' => 'MAILINGS', 'allow_mail_templates' => 'MAIL_TEMPLATES'] as $mcpOpt => $mcpKey) {
    $currentMarketing[$mcpOpt] = ['key' => $mcpKey, 'on' => Option::get($moduleId, $mcpOpt, 'N') === 'Y'];
}
$currentAllowedForms = array_filter(array_map('intval', explode(',', Option::get($moduleId, 'allowed_forms', ''))));
$currentFormsContacts = Option::get($moduleId, 'forms_contacts', 'mask') === 'full' ? 'full' : 'mask';
$currentAllowedIblocks = array_filter(array_map('intval', explode(',', Option::get($moduleId, 'allowed_iblocks', ''))));
// First run: nothing was ever chosen, so the list opens with every section ticked (the owner unticks the
// extras); nothing is stored until Connect or Save is pressed
$firstRun = Option::get($moduleId, 'access_configured', 'N') !== 'Y';

// Available iblocks
$availableIblocks = [];
if ($hasIblock) {
    $cursor = IblockTable::getList([
        'select' => ['ID', 'NAME', 'IBLOCK_TYPE_ID'],
        'filter' => ['ACTIVE' => 'Y'],
        'order' => ['SORT' => 'ASC', 'NAME' => 'ASC']
    ]);
    while ($row = $cursor->fetch()) {
        $availableIblocks[] = $row;
    }
    if ($firstRun) {
        $currentAllowedIblocks = array_map('intval', array_column($availableIblocks, 'ID'));
    }
}

// Price types for the purchase price of the price protection
$priceTypes = [];
if (Loader::includeModule('catalog')) {
    $typesRes = CCatalogGroup::GetListEx(['SORT' => 'ASC', 'ID' => 'ASC'], [], false, false, ['ID', 'NAME', 'NAME_LANG', 'BASE']);
    while ($row = $typesRes->Fetch()) {
        $priceTypes[] = $row;
    }
}
$currentPriceMaxChange = (float)Option::get($moduleId, 'price_guard_max_change', '50');
$currentPriceMinMargin = (float)Option::get($moduleId, 'price_guard_min_margin', '0');
$currentPurchaseType = (int)Option::get($moduleId, 'price_guard_purchase_type', '0');
// Properties of each infoblock, for the choice of what the assistant never sees
$hiddenMapNow = Loader::includeModule($moduleId) ? \Mcp\Gateway\Service\HiddenService::map() : [];
$currentHidePurchase = Option::get($moduleId, 'hide_purchase_price', 'N');
$hasCatalog = Loader::includeModule('catalog');
$iblockProperties = [];
if ($hasIblock) {
    foreach ($availableIblocks as $ib) {
        $propRes = CIBlockProperty::GetList(['SORT' => 'ASC', 'NAME' => 'ASC'], ['IBLOCK_ID' => (int)$ib['ID']]);
        while ($prop = $propRes->Fetch()) {
            $iblockProperties[(int)$ib['ID']][] = $prop;
        }
    }
}

// Reference books (module "highloadblock")
$currentAllowedHlblocks = array_filter(array_map('intval', explode(',', Option::get($moduleId, 'allowed_hlblocks', ''))));
$availableHlblocks = [];
if (Loader::includeModule('highloadblock')) {
    $availableHlblocks = \Bitrix\Highloadblock\HighloadBlockTable::getList(['select' => ['ID', 'NAME'], 'order' => ['NAME' => 'ASC']])->fetchAll();
}

// Web forms (module "form")
$availableForms = [];
if (Loader::includeModule('form')) {
    $by = 's_sort';
    $order = 'asc';
    $formsRes = CForm::GetList($by, $order, [], $formsFiltered);
    while ($row = $formsRes->Fetch()) {
        $availableForms[] = $row;
    }
}

$host = htmlspecialcharsbx($_SERVER['HTTP_HOST']);

$aTabs = [
    [
        'DIV' => 'edit1',
        'TAB' => Loc::getMessage('MCP_OPT_TAB_CONNECT'),
        'ICON' => 'main_user_edit',
        'TITLE' => Loc::getMessage('MCP_OPT_TAB_CONNECT_TITLE'),
    ],
    [
        'DIV' => 'edit2',
        'TAB' => Loc::getMessage('MCP_OPT_TAB_RIGHTS'),
        'ICON' => 'main_user_edit',
        'TITLE' => Loc::getMessage('MCP_OPT_TAB_RIGHTS_TITLE'),
    ],
    [
        'DIV' => 'edit3',
        'TAB' => Loc::getMessage('MCP_OPT_TAB_ADMIN'),
        'ICON' => 'main_user_edit',
        'TITLE' => Loc::getMessage('MCP_OPT_TAB_ADMIN_TITLE'),
    ],
];
$tabControl = new CAdminTabControl('tabControl', $aTabs);
?>
<?php if ($connectUrl): ?>
    <div class="adm-info-message"><?= Loc::getMessage('MCP_OPT_CONNECT_REDIRECTING') ?>
        <a href="<?= htmlspecialcharsbx($connectUrl) ?>"><?= Loc::getMessage('MCP_OPT_CONNECT_OPEN') ?></a></div>
    <script>window.location.href = <?= CUtil::PhpToJSObject($connectUrl) ?>;</script>
<?php elseif ($request['mcp_connected'] === '1' && $connectedAt > 0): ?>
    <?php CAdminMessage::ShowNote(Loc::getMessage('MCP_OPT_CONNECTED_NOTE')); ?>
<?php endif; ?>

<form method="post" action="<?= htmlspecialcharsbx($APPLICATION->GetCurPage()) ?>?mid=<?= htmlspecialcharsbx($moduleId) ?>&lang=<?= LANGUAGE_ID ?>">
    <?= bitrix_sessid_post() ?>
    <?php $tabControl->Begin(); ?>

    <?php $tabControl->BeginNextTab(); ?>
    <tr>
        <td colspan="2">
            <div style="max-width: 760px; line-height: 1.55;">
                <?php if ($connectedAt > 0): ?>
                    <div class="adm-info-message" style="border-left: 4px solid #4c9a2a;">
                        <b style="color: #166534;"><?= sprintf(Loc::getMessage('MCP_OPT_CONNECT_STATUS_OK'), htmlspecialcharsbx(date('d.m.Y H:i', $connectedAt))) ?></b>
                    </div>
                <?php else: ?>
                    <div class="adm-info-message" style="border-left: 4px solid #e0a800;">
                        <b><?= Loc::getMessage('MCP_OPT_CONNECT_STATUS_NO') ?></b>
                        <?= Loc::getMessage('MCP_OPT_WIZ_LEAD') ?>
                    </div>
                <?php endif; ?>

                <h3 style="margin: 18px 0 6px;"><?= Loc::getMessage('MCP_OPT_WIZ_STEP1') ?></h3>
                <p style="color: #555; margin-top: 0;"><?= Loc::getMessage('MCP_OPT_WIZ_STEP1_HINT') ?></p>
                <?php if (empty($availableIblocks)): ?>
                    <p><?= Loc::getMessage('MCP_OPT_NO_IBLOCKS') ?></p>
                <?php else: ?>
                    <input type="hidden" name="iblocks_shown" value="Y">
                    <?php if ($firstRun): ?>
                        <p style="color: #555;"><i><?= Loc::getMessage('MCP_OPT_WIZ_FIRST_RUN') ?></i></p>
                    <?php endif; ?>
                    <div style="max-height: 250px; overflow-y: auto; border: 1px solid #ccc; padding: 10px; background: #fff;">
                        <label style="font-weight: bold; display: block; margin-bottom: 8px;">
                            <input type="checkbox" id="check_all_iblocks" onclick="toggleAllIblocks(this)"> <?= Loc::getMessage('MCP_OPT_ALL') ?>
                        </label>
                        <hr style="border: none; border-top: 1px solid #eee; margin: 8px 0;">
                        <?php foreach ($availableIblocks as $ib): ?>
                            <?php $checked = in_array((int)$ib['ID'], $currentAllowedIblocks, true); ?>
                            <label style="display: block; margin-bottom: 5px;">
                                <input type="checkbox" name="allowed_iblocks[]" value="<?= (int)$ib['ID'] ?>" class="iblock-checkbox" <?= $checked ? 'checked' : '' ?>>
                                <?= htmlspecialcharsbx($ib['NAME']) ?> <span style="color: #888;">(<?= htmlspecialcharsbx($ib['IBLOCK_TYPE_ID']) ?>, ID <?= (int)$ib['ID'] ?>)</span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <h3 style="margin: 22px 0 6px;"><?= Loc::getMessage('MCP_OPT_WIZ_STEP2') ?></h3>
                <p style="color: #555; margin-top: 0;"><?= Loc::getMessage('MCP_OPT_WIZ_STEP2_TEXT') ?></p>
                <p><button type="submit" name="connect" value="Y" class="adm-btn adm-btn-green" onclick="return mcpConfirmConnect();" style="font-size: 15px; padding: 8px 22px;"><?= Loc::getMessage($connectedAt > 0 ? 'MCP_OPT_WIZ_BTN_AGAIN' : 'MCP_OPT_CONNECT_BTN') ?></button></p>
                <p style="color: #777; font-size: 12px;"><?= Loc::getMessage('MCP_OPT_CONNECT_INTRO') ?></p>

                <h3 style="margin: 22px 0 6px;"><?= Loc::getMessage('MCP_OPT_WIZ_STEP3') ?></h3>
                <p style="color: #555; margin-top: 0;"><?= Loc::getMessage('MCP_OPT_WIZ_STEP3_TEXT') ?></p>
                <p><a class="adm-btn" href="<?= htmlspecialcharsbx($serviceUrl) ?>/cabinet/" target="_blank" rel="noopener"><?= Loc::getMessage('MCP_OPT_WIZ_CABINET_BTN') ?></a></p>
                <p style="color: #777; font-size: 12px;"><?= Loc::getMessage('MCP_OPT_WIZ_HELP') ?></p>
            </div>
        </td>
    </tr>

    <?php $tabControl->BeginNextTab(); ?>
    <tr>
        <td colspan="2"><div class="adm-info-message"><?= Loc::getMessage('MCP_OPT_RIGHTS_INTRO') ?></div></td>
    </tr>
    <tr>
        <td class="adm-detail-valign-top"><strong><?= Loc::getMessage('MCP_OPT_ORDERS') ?></strong></td>
        <td>
            <label>
                <input type="checkbox" name="allow_orders" value="Y" <?= ($currentAllowOrders === 'Y') ? 'checked' : '' ?>>
                <?= Loc::getMessage('MCP_OPT_ORDERS_LABEL') ?>
            </label>
            <div style="color: #666; margin-top: 4px;"><?= Loc::getMessage('MCP_OPT_ORDERS_HINT') ?></div>
            <label style="display: block; margin-top: 8px;">
                <input type="checkbox" name="allow_order_manage" value="Y" <?= ($currentAllowOrderManage === 'Y') ? 'checked' : '' ?>>
                <?= Loc::getMessage('MCP_OPT_ORDER_MANAGE_LABEL') ?>
            </label>
            <div style="color: #b91c1c; margin-top: 4px;"><?= Loc::getMessage('MCP_OPT_ORDER_MANAGE_HINT') ?></div>
        </td>
    </tr>

    <tr>
        <td class="adm-detail-valign-top"><strong><?= Loc::getMessage('MCP_OPT_DISCOUNTS') ?></strong></td>
        <td>
            <label>
                <input type="checkbox" name="allow_discounts" value="Y" <?= ($currentAllowDiscounts === 'Y') ? 'checked' : '' ?>>
                <?= Loc::getMessage('MCP_OPT_DISCOUNTS_LABEL') ?>
            </label>
            <div style="color: #666; margin-top: 4px;"><?= Loc::getMessage('MCP_OPT_DISCOUNTS_HINT') ?></div>
        </td>
    </tr>

    <?php if ($priceTypes): ?>
    <tr>
        <td class="adm-detail-valign-top"><strong><?= Loc::getMessage('MCP_OPT_PRICE_GUARD') ?></strong></td>
        <td>
            <input type="hidden" name="price_guard_shown" value="Y">
            <label style="display: block;">
                <?= Loc::getMessage('MCP_OPT_PRICE_GUARD_MAX_CHANGE') ?>
                <input type="number" name="price_guard_max_change" value="<?= htmlspecialcharsbx((string)$currentPriceMaxChange) ?>" min="1" max="10000" step="any" style="width: 80px;"> %
            </label>
            <label style="display: block; margin-top: 6px;">
                <?= Loc::getMessage('MCP_OPT_PRICE_GUARD_MIN_MARGIN') ?>
                <input type="number" name="price_guard_min_margin" value="<?= htmlspecialcharsbx((string)$currentPriceMinMargin) ?>" min="0" max="99" step="any" style="width: 80px;"> %
            </label>
            <label style="display: block; margin-top: 6px;">
                <?= Loc::getMessage('MCP_OPT_PRICE_GUARD_PURCHASE') ?>
                <select name="price_guard_purchase_type">
                    <option value="0"><?= Loc::getMessage('MCP_OPT_PRICE_GUARD_PURCHASE_CATALOG') ?></option>
                    <?php foreach ($priceTypes as $type): ?>
                        <option value="<?= (int)$type['ID'] ?>" <?= ((int)$type['ID'] === $currentPurchaseType) ? 'selected' : '' ?>><?= htmlspecialcharsbx((string)($type['NAME_LANG'] ?: $type['NAME'])) ?> [<?= htmlspecialcharsbx((string)$type['NAME']) ?>]</option>
                    <?php endforeach; ?>
                </select>
            </label>
            <div style="color: #666; margin-top: 4px;"><?= Loc::getMessage('MCP_OPT_PRICE_GUARD_HINT') ?></div>
        </td>
    </tr>
    <?php endif; ?>

    <tr>
        <td class="adm-detail-valign-top"><strong><?= Loc::getMessage('MCP_OPT_HLBLOCKS') ?></strong></td>
        <td>
            <?php if (empty($availableHlblocks)): ?>
                <p style="color: #666;"><?= Loc::getMessage('MCP_OPT_HLBLOCKS_NONE') ?></p>
            <?php else: ?>
                <div style="max-height: 180px; overflow-y: auto; border: 1px solid #ccc; padding: 10px; background: #fff;">
                    <?php foreach ($availableHlblocks as $hl): ?>
                        <label style="display: block; margin-bottom: 5px;">
                            <input type="checkbox" name="allowed_hlblocks[]" value="<?= (int)$hl['ID'] ?>" <?= in_array((int)$hl['ID'], $currentAllowedHlblocks, true) ? 'checked' : '' ?>>
                            [<?= (int)$hl['ID'] ?>] <?= htmlspecialcharsbx($hl['NAME']) ?>
                        </label>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
            <div style="color: #666; margin-top: 4px;"><?= Loc::getMessage('MCP_OPT_HLBLOCKS_HINT') ?></div>
        </td>
    </tr>

    <tr>
        <td class="adm-detail-valign-top"><strong><?= Loc::getMessage('MCP_OPT_FORMS') ?></strong></td>
        <td>
            <label>
                <input type="checkbox" name="allow_forms" value="Y" <?= ($currentAllowForms === 'Y') ? 'checked' : '' ?>>
                <?= Loc::getMessage('MCP_OPT_FORMS_LABEL') ?>
            </label>
            <?php if (empty($availableForms)): ?>
                <p style="color: #666;"><?= Loc::getMessage('MCP_OPT_FORMS_NONE') ?></p>
            <?php else: ?>
                <div style="max-height: 180px; overflow-y: auto; border: 1px solid #ccc; padding: 10px; background: #fff; margin-top: 8px;">
                    <?php foreach ($availableForms as $f): ?>
                        <label style="display: block; margin-bottom: 5px;">
                            <input type="checkbox" name="allowed_forms[]" value="<?= (int)$f['ID'] ?>" <?= in_array((int)$f['ID'], $currentAllowedForms, true) ? 'checked' : '' ?>>
                            [<?= (int)$f['ID'] ?>] <?= htmlspecialcharsbx($f['NAME']) ?>
                        </label>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
            <div style="margin-top: 8px;">
                <label style="display: block;"><input type="radio" name="forms_contacts" value="mask" <?= ($currentFormsContacts === 'mask') ? 'checked' : '' ?>> <?= Loc::getMessage('MCP_OPT_FORMS_MASK') ?></label>
                <label style="display: block;"><input type="radio" name="forms_contacts" value="full" <?= ($currentFormsContacts === 'full') ? 'checked' : '' ?>> <?= Loc::getMessage('MCP_OPT_FORMS_FULL') ?></label>
            </div>
            <div style="color: #666; margin-top: 4px;"><?= Loc::getMessage('MCP_OPT_FORMS_HINT') ?></div>
        </td>
    </tr>

    <?php foreach ($currentMarketing as $mcpOpt => $mcpItem): ?>
    <tr>
        <td class="adm-detail-valign-top"><strong><?= Loc::getMessage('MCP_OPT_' . $mcpItem['key']) ?></strong></td>
        <td>
            <label>
                <input type="checkbox" name="<?= htmlspecialcharsbx($mcpOpt) ?>" value="Y" <?= $mcpItem['on'] ? 'checked' : '' ?>>
                <?= Loc::getMessage('MCP_OPT_' . $mcpItem['key'] . '_LABEL') ?>
            </label>
            <div style="color: #666; margin-top: 4px;"><?= Loc::getMessage('MCP_OPT_' . $mcpItem['key'] . '_HINT') ?></div>
        </td>
    </tr>
    <?php endforeach; ?>

    <?php
    $actorMode = (string)Option::get($moduleId, 'actor_mode', 'assistant');
    $actorUserId = (int)Option::get($moduleId, 'actor_user_id', '0');
    $assistantId = 0;
    if (Loader::includeModule($moduleId)) {
        $assistantId = \Mcp\Gateway\Service\ActorService::ensureAssistantUser();
    }
    ?>
    <tr>
        <td class="adm-detail-valign-top"><strong><?= Loc::getMessage('MCP_OPT_ACTOR') ?></strong></td>
        <td>
            <label style="display: block; margin-bottom: 6px;">
                <input type="radio" name="actor_mode" value="assistant" <?= ($actorMode === 'assistant') ? 'checked' : '' ?>>
                <?= Loc::getMessage('MCP_OPT_ACTOR_ASSISTANT') ?>
                <?php if ($assistantId > 0): ?>
                    <a href="/bitrix/admin/user_edit.php?ID=<?= $assistantId ?>&lang=<?= LANGUAGE_ID ?>" target="_blank"><?= htmlspecialcharsbx(\Mcp\Gateway\Service\ActorService::describe($assistantId)) ?></a>
                <?php endif; ?>
            </label>
            <label style="display: block; margin-bottom: 6px;">
                <input type="radio" name="actor_mode" value="user" <?= ($actorMode === 'user') ? 'checked' : '' ?>>
                <?= Loc::getMessage('MCP_OPT_ACTOR_USER') ?>
                <input type="number" min="1" name="actor_user_id" value="<?= $actorUserId ?: '' ?>" style="width: 90px;" placeholder="ID">
                <?php if ($actorUserId > 0 && Loader::includeModule($moduleId)): ?>
                    <span style="color: #666;"><?= htmlspecialcharsbx(\Mcp\Gateway\Service\ActorService::describe($actorUserId) ?: Loc::getMessage('MCP_OPT_ACTOR_NOT_FOUND')) ?></span>
                <?php endif; ?>
            </label>
            <label style="display: block;">
                <input type="radio" name="actor_mode" value="none" <?= ($actorMode === 'none') ? 'checked' : '' ?>>
                <?= Loc::getMessage('MCP_OPT_ACTOR_NONE') ?>
            </label>
            <div style="color: #666; margin-top: 4px;"><?= Loc::getMessage('MCP_OPT_ACTOR_HINT') ?></div>
        </td>
    </tr>

    <tr>
        <td class="adm-detail-valign-top"><strong><?= Loc::getMessage('MCP_OPT_HIDDEN') ?></strong></td>
        <td>
            <input type="hidden" name="hidden_shown" value="Y">
            <div style="color: #666; margin-bottom: 8px; max-width: 640px;"><?= Loc::getMessage('MCP_OPT_HIDDEN_HINT') ?></div>
            <?php if ($hasCatalog): ?>
                <label style="display: block; margin-bottom: 8px;">
                    <input type="checkbox" name="hide_purchase_price" value="Y" <?= ($currentHidePurchase === 'Y') ? 'checked' : '' ?>>
                    <?= Loc::getMessage('MCP_OPT_HIDDEN_PURCHASE') ?>
                </label>
            <?php endif; ?>
            <?php foreach ($availableIblocks as $ib): ?>
                <?php
                $ibId = (int)$ib['ID'];
                if (empty($iblockProperties[$ibId])) {
                    continue;
                }
                $hiddenHere = $hiddenMapNow[$ibId] ?? [];
                ?>
                <details style="margin-bottom: 6px;" <?= $hiddenHere ? 'open' : '' ?>>
                    <summary style="cursor: pointer;">
                        <?= htmlspecialcharsbx($ib['NAME']) ?> <span style="color: #888;">(ID <?= $ibId ?>)</span>
                        <?php if ($hiddenHere): ?>
                            <b style="color: #b45309;"><?= sprintf(Loc::getMessage('MCP_OPT_HIDDEN_COUNT'), count($hiddenHere)) ?></b>
                        <?php endif; ?>
                    </summary>
                    <div style="max-height: 200px; overflow-y: auto; border: 1px solid #ccc; padding: 8px 10px; background: #fff; margin-top: 4px;">
                        <?php foreach ($iblockProperties[$ibId] as $prop): ?>
                            <label style="display: block; margin-bottom: 4px;">
                                <input type="checkbox" name="hidden_props[<?= $ibId ?>][]" value="<?= (int)$prop['ID'] ?>" <?= in_array((int)$prop['ID'], $hiddenHere, true) ? 'checked' : '' ?>>
                                <?= htmlspecialcharsbx($prop['NAME']) ?>
                                <span style="color: #888;">(<?= htmlspecialcharsbx((string)$prop['CODE'] !== '' ? $prop['CODE'] : 'ID ' . (int)$prop['ID']) ?>)</span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                </details>
            <?php endforeach; ?>
        </td>
    </tr>

    <tr>
        <td class="adm-detail-valign-top"><strong><?= Loc::getMessage('MCP_OPT_SCHEMA') ?></strong></td>
        <td>
            <label>
                <input type="checkbox" name="allow_schema" value="Y" <?= ($currentAllowSchema === 'Y') ? 'checked' : '' ?>>
                <?= Loc::getMessage('MCP_OPT_SCHEMA_LABEL') ?>
            </label>
            <div style="color: #b91c1c; margin-top: 4px;"><?= Loc::getMessage('MCP_OPT_SCHEMA_HINT') ?></div>
        </td>
    </tr>

    <tr>
        <td class="adm-detail-valign-top"><strong><?= Loc::getMessage('MCP_OPT_USERS') ?></strong></td>
        <td>
            <label>
                <input type="checkbox" name="allow_users" value="Y" <?= ($currentAllowUsers === 'Y') ? 'checked' : '' ?>>
                <?= Loc::getMessage('MCP_OPT_USERS_LABEL') ?>
            </label>
            <div style="color: #b91c1c; margin-top: 4px;"><?= Loc::getMessage('MCP_OPT_USERS_HINT') ?></div>
        </td>
    </tr>

    <tr>
        <td class="adm-detail-valign-top"><strong><?= Loc::getMessage('MCP_OPT_SITE_HEALTH') ?></strong></td>
        <td>
            <label>
                <input type="checkbox" name="allow_site_health" value="Y" <?= ($currentAllowSiteHealth === 'Y') ? 'checked' : '' ?>>
                <?= Loc::getMessage('MCP_OPT_SITE_HEALTH_LABEL') ?>
            </label>
            <div style="color: #555; margin-top: 4px;"><?= Loc::getMessage('MCP_OPT_SITE_HEALTH_HINT') ?></div>
        </td>
    </tr>

    <tr>
        <td class="adm-detail-valign-top"><strong><?= Loc::getMessage('MCP_OPT_SITE_SEO') ?></strong></td>
        <td>
            <label>
                <input type="checkbox" name="allow_site_seo" value="Y" <?= ($currentAllowSiteSeo === 'Y') ? 'checked' : '' ?>>
                <?= Loc::getMessage('MCP_OPT_SITE_SEO_LABEL') ?>
            </label>
            <div style="color: #555; margin-top: 4px;"><?= Loc::getMessage('MCP_OPT_SITE_SEO_HINT') ?></div>
        </td>
    </tr>

    <?php $tabControl->BeginNextTab(); ?>
    <tr>
        <td colspan="2"><div class="adm-info-message"><?= Loc::getMessage('MCP_OPT_ADMIN_INTRO') ?></div></td>
    </tr>
    <tr>
        <td width="40%" class="adm-detail-valign-top"><strong><?= Loc::getMessage('MCP_OPT_SECRET') ?></strong></td>
        <td width="60%">
            <code style="font-size: 13px;"><?= $currentSecret !== '' ? htmlspecialcharsbx(substr($currentSecret, 0, 6)) . str_repeat('&bull;', 20) . htmlspecialcharsbx(substr($currentSecret, -4)) : Loc::getMessage('MCP_OPT_SECRET_NONE') ?></code>
            <label style="display: block; margin-top: 8px;">
                <input type="checkbox" name="regenerate_secret" value="Y" onchange="if (this.checked && !confirm('<?= CUtil::JSEscape(Loc::getMessage('MCP_OPT_GENERATE_CONFIRM')) ?>')) this.checked = false;">
                <?= Loc::getMessage('MCP_OPT_GENERATE') ?>
            </label>
            <div class="adm-info-message" style="margin-top: 8px;"><?= Loc::getMessage('MCP_OPT_SECRET_HINT') ?></div>
        </td>
    </tr>
    <tr>
        <td><strong><?= Loc::getMessage('MCP_OPT_REPLAY') ?></strong></td>
        <td>
            <input type="number" name="replay_window" value="<?= htmlspecialcharsbx($currentReplayWindow) ?>" min="10" max="300" style="width: 80px;">
            <span style="color: #666; margin-left: 10px;"><?= Loc::getMessage('MCP_OPT_REPLAY_HINT') ?></span>
        </td>
    </tr>
    <tr>
        <td class="adm-detail-valign-top"><strong><?= Loc::getMessage('MCP_OPT_IP') ?></strong></td>
        <td>
            <textarea name="ip_whitelist" rows="3" cols="50" placeholder="<?= htmlspecialcharsbx(Loc::getMessage('MCP_OPT_IP_PLACEHOLDER')) ?>"><?= htmlspecialcharsbx($currentIpWhitelist) ?></textarea>
            <div style="color: #666; margin-top: 4px;"><?= Loc::getMessage('MCP_OPT_IP_HINT') ?></div>
        </td>
    </tr>
    <tr>
        <td><strong><?= Loc::getMessage('MCP_OPT_SERVICE_URL') ?></strong></td>
        <td>
            <input type="url" name="service_url" value="<?= htmlspecialcharsbx($serviceUrl) ?>" size="50">
            <div style="color: #666; margin-top: 4px;"><?= Loc::getMessage('MCP_OPT_SERVICE_URL_HINT') ?></div>
        </td>
    </tr>
    <tr>
        <td><strong><?= Loc::getMessage('MCP_OPT_LOG') ?></strong></td>
        <td>
            <label>
                <input type="checkbox" name="log_enabled" value="Y" <?= ($currentLogEnabled === 'Y') ? 'checked' : '' ?>>
                <?= Loc::getMessage('MCP_OPT_LOG_LABEL') ?>
            </label>
        </td>
    </tr>

    <tr>
        <td><strong><?= Loc::getMessage('MCP_OPT_ENDPOINT') ?></strong></td>
        <td><code>https://<?= $host ?>/api/mcp/execute.php</code>
            <details style="margin-top: 8px;">
                <summary><?= Loc::getMessage('MCP_OPT_CONNECT_MANUAL') ?></summary>
                <p><?= Loc::getMessage('MCP_OPT_CONNECT_MANUAL_TEXT') ?></p>
            </details>
        </td>
    </tr>

    <?php $tabControl->Buttons(); ?>
    <input type="submit" name="Update" value="<?= htmlspecialcharsbx(Loc::getMessage('MCP_OPT_SAVE')) ?>" class="adm-btn-save">
    <?php $tabControl->End(); ?>
</form>

<script>
function mcpConfirmConnect() {
    var boxes = document.querySelectorAll('.iblock-checkbox');
    if (boxes.length === 0) return true;
    for (var i = 0; i < boxes.length; i++) {
        if (boxes[i].checked) return true;
    }
    return confirm('<?= CUtil::JSEscape(Loc::getMessage('MCP_OPT_WIZ_NONE_CONFIRM')) ?>');
}
function toggleAllIblocks(master) {
    var checkboxes = document.querySelectorAll('.iblock-checkbox');
    for (var i = 0; i < checkboxes.length; i++) {
        checkboxes[i].checked = master.checked;
    }
}
</script>
