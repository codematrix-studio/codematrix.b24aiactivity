<?php
// © 2026 ООО «Региональные Медиа». regiomedia.agentgate — все права защищены; использование — по лицензионному соглашению Маркетплейса 1С-Битрикс.

use Bitrix\Main\Loader;
use Bitrix\Main\Localization\Loc;
use Bitrix\Main\Type\DateTime;
use Regiomedia\AgentGate\Access\Key;
use Regiomedia\AgentGate\Config;
use Regiomedia\AgentGate\Content\Schema;
use Regiomedia\AgentGate\Journal;
use Regiomedia\AgentGate\Model\KeyTable;
use Regiomedia\AgentGate\Model\LogTable;
use Regiomedia\AgentGate\OAuth\Provider;

// Окно согласия: программа-агент просит доступ к сайту, администратор решает, дать ли и с какими правами.
// Вход администратора обеспечивает сама админка.
require_once $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/prolog_admin_before.php';

/** @global CMain $APPLICATION */
Loc::loadMessages(__FILE__);

if ($APPLICATION->GetGroupRight('regiomedia.agentgate') < 'W') {
    $APPLICATION->AuthForm(Loc::getMessage('ACCESS_DENIED'));
}
Loader::includeModule('regiomedia.agentgate');
Loader::includeModule('iblock');

$msg = static fn(string $code, array $replace = []): string => (string) Loc::getMessage('OVERPLAN_AG_CONSENT_' . $code, $replace);

// ---------- запрос программы ----------
$fields = ['response_type', 'client_id', 'redirect_uri', 'state', 'code_challenge', 'code_challenge_method', 'scope', 'resource'];
$request = [];
foreach ($fields as $name) {
    $request[$name] = trim((string) ($_REQUEST[$name] ?? ''));
}

// Ошибки, при которых возвращать человека программе нельзя: непонятно, кому.
$fatal = '';
$client = null;
if (!Config::enabled() || !Config::oauthEnabled()) {
    $fatal = $msg('ERR_OFF');
} elseif ($request['client_id'] === '' || ($client = Provider::client($request['client_id'], true)) === null) {
    $fatal = $msg('ERR_CLIENT');
} elseif (!Provider::validRedirect($request['redirect_uri']) || !Provider::redirectAllowed($client, $request['redirect_uri'])) {
    $fatal = $msg('ERR_REDIRECT');
}

// Возврат в программу: с кодом согласия либо с причиной отказа.
$back = static function (array $params) use ($request): void {
    $params += ['iss' => Provider::issuer()];
    if ($request['state'] !== '') {
        $params['state'] = $request['state'];
    }
    $url = $request['redirect_uri'] . (strpos($request['redirect_uri'], '?') === false ? '?' : '&') . http_build_query($params);
    LocalRedirect($url, true);
};

if ($fatal === '') {
    // Остальные ошибки запроса — уже забота программы: сообщаем ей.
    if ($request['response_type'] !== 'code') {
        $back(['error' => 'unsupported_response_type']);
    }
    if ($request['code_challenge'] === '' || $request['code_challenge_method'] !== 'S256' || !preg_match('/^[A-Za-z0-9_-]{43,128}$/', $request['code_challenge'])) {
        $back(['error' => 'invalid_request', 'error_description' => 'PKCE with S256 is required']);
    }
    if (!Provider::resourceMatches($request['resource'])) {
        $back(['error' => 'invalid_target', 'error_description' => 'resource does not match this server']);
    }
}

// Права берутся с одного из уже настроенных ключей: окно согласия не место, чтобы собирать их заново.
$templates = [];
$iblocks = Schema::iblocks();
foreach (KeyTable::getList(['filter' => ['=ACTIVE' => 'Y'], 'order' => ['ID' => 'ASC']])->fetchAll() as $row) {
    $key = new Key((int) $row['ID'], (string) $row['NAME'], (array) json_decode((string) $row['RULES'], true));
    $summary = [];
    foreach ($key->iblockIds() as $iblockId) {
        $summary[] = ($iblocks[$iblockId]['NAME'] ?? '№ ' . $iblockId) . ' — ' . $msg('LEVEL_' . mb_strtoupper($key->level($iblockId)));
    }
    if ($summary) {
        $templates[(int) $row['ID']] = ['name' => (string) $row['NAME'], 'summary' => $summary, 'rules' => $key->rules()];
    }
}

// ---------- решение ----------
$error = '';
if ($fatal === '' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!check_bitrix_sessid()) {
        $error = $msg('ERR_SESSION');
    } elseif (isset($_POST['deny'])) {
        Journal::log(null, 'oauth_consent', LogTable::DENIED, 'Программе «' . $client['NAME'] . '» отказано в подключении');
        $back(['error' => 'access_denied']);
    } elseif (isset($_POST['allow'])) {
        $templateId = (int) ($_POST['template'] ?? 0);
        $overreach = isset($templates[$templateId]) ? \Regiomedia\AgentGate\Admin\Grant::limit($templates[$templateId]['rules'])[1] : [];
        if (!isset($templates[$templateId])) {
            $error = $msg('ERR_TEMPLATE');
        } elseif ($overreach) {
            // выдать программе больше своих прав нельзя и через окно согласия
            $error = $msg('ERR_OVERREACH') . ' ' . implode('; ', $overreach);
        } else {
            $rules = $templates[$templateId]['rules'];
            // облачная программа ходит с чужих адресов, а ключ в адресе ей не нужен
            $rules['ips'] = [];
            $rules['url_key'] = false;
            $days = (int) ($_POST['term'] ?? 90);
            $expires = in_array($days, [30, 90, 365], true) ? DateTime::createFromTimestamp(strtotime('tomorrow') + $days * 86400 - 1) : null;
            $values = [
                'RULES' => json_encode(Key::normalize($rules), JSON_UNESCAPED_UNICODE),
                'ACTIVE' => 'Y',
                'EXPIRES_AT' => $expires,
            ];
            // повторное согласие той же программы обновляет её подключение, а не плодит новые
            $existing = KeyTable::getList(['select' => ['ID'], 'filter' => ['=CLIENT_REF' => $client['ID']], 'limit' => 1])->fetch();
            if ($existing) {
                $keyId = (int) $existing['ID'];
                KeyTable::update($keyId, $values);
                Provider::revoke($keyId);
            } else {
                $keyId = (int) KeyTable::add($values + [
                    'NAME' => mb_substr($client['NAME'], 0, 100),
                    'KEY_HASH' => hash('sha256', random_bytes(32)), // обычного ключа у такого подключения нет
                    'KEY_PREFIX' => 'oauth',
                    'CLIENT_REF' => $client['ID'],
                ])->getId();
            }
            $code = Provider::issueCode($client, $keyId, $request['redirect_uri'], $request['code_challenge'], $request['resource']);
            Journal::log(null, 'oauth_consent', LogTable::OK, 'Программа «' . $client['NAME'] . '» подключена с правами ключа «' . $templates[$templateId]['name'] . '»', ['key_id' => $keyId, 'write' => false]);
            $back(['code' => $code]);
        }
    }
}

$APPLICATION->SetTitle($msg('TITLE'));
require $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/prolog_admin_after.php';
?>
<style>
    .opg-consent { max-width: 760px; padding: 6px 24px 18px; background: #fff; border: 1px solid #d5dde0; border-radius: 4px; }
    .opg-consent h2 { margin: 14px 0 6px; }
    .opg-consent label { display: block; margin: 0 0 10px; }
    .opg-consent label small { display: block; margin: 2px 0 0 22px; color: #7b8691; }
    .opg-who { padding: 10px 14px; margin: 10px 0 16px; background: #f5f7f8; border: 1px solid #e0e6e9; border-radius: 4px; word-break: break-all; }
    .opg-muted { color: #7b8691; }
    .opg-actions { display: flex; gap: 10px; margin: 18px 0 6px; }
</style>
<?php if ($fatal !== ''): ?>
    <?php CAdminMessage::ShowMessage(['MESSAGE' => $msg('ERR_TITLE'), 'DETAILS' => $fatal, 'TYPE' => 'ERROR']); ?>
<?php else: ?>
    <?php if ($error !== ''): ?>
        <?php CAdminMessage::ShowMessage(['MESSAGE' => $error, 'TYPE' => 'ERROR']); ?>
    <?php endif; ?>
    <form method="post" action="<?= htmlspecialcharsbx($APPLICATION->GetCurPage()) ?>" class="opg-consent">
        <?= bitrix_sessid_post() ?>
        <?php foreach ($request as $name => $value): ?>
            <input type="hidden" name="<?= htmlspecialcharsbx($name) ?>" value="<?= htmlspecialcharsbx($value) ?>">
        <?php endforeach; ?>

        <h2><?= $msg('ASK', ['#NAME#' => htmlspecialcharsbx($client['NAME'])]) ?></h2>
        <div class="opg-who">
            <?= $msg('WHO_RETURN', ['#URL#' => htmlspecialcharsbx((string) (parse_url($request['redirect_uri'], PHP_URL_HOST) ?: $request['redirect_uri']))]) ?><br>
            <?= $msg($client['KIND'] === 'cimd' ? 'WHO_DOCUMENT' : 'WHO_SELF', ['#ID#' => htmlspecialcharsbx($client['CLIENT_ID'])]) ?>
        </div>
        <p class="opg-muted"><?= $msg('WARNING') ?></p>

        <h3><?= $msg('H_RIGHTS') ?></h3>
        <?php if (!$templates): ?>
            <?php CAdminMessage::ShowMessage(['MESSAGE' => $msg('NO_TEMPLATES', ['#URL#' => 'regiomedia_agentgate_keys.php?lang=' . LANGUAGE_ID]), 'HTML' => true, 'TYPE' => 'ERROR']); ?>
        <?php else: ?>
            <?php $first = true; foreach ($templates as $id => $template): ?>
                <label>
                    <input type="radio" name="template" value="<?= $id ?>"<?= $first ? ' checked' : '' ?>>
                    <?= $msg('AS_KEY', ['#NAME#' => htmlspecialcharsbx($template['name'])]) ?>
                    <small><?= htmlspecialcharsbx(implode('; ', $template['summary'])) ?></small>
                </label>
            <?php $first = false; endforeach; ?>
            <p class="opg-muted"><?= $msg('RIGHTS_HINT') ?></p>

            <label><?= $msg('TERM') ?>:
                <select name="term">
                    <option value="30"><?= $msg('TERM_30') ?></option>
                    <option value="90" selected><?= $msg('TERM_90') ?></option>
                    <option value="365"><?= $msg('TERM_365') ?></option>
                    <option value="0"><?= $msg('TERM_FOREVER') ?></option>
                </select>
            </label>
        <?php endif; ?>

        <div class="opg-actions">
            <?php if ($templates): ?><input type="submit" name="allow" value="<?= $msg('ALLOW') ?>" class="adm-btn-save"><?php endif; ?>
            <input type="submit" name="deny" value="<?= $msg('DENY') ?>" class="adm-btn">
        </div>
        <p class="opg-muted"><?= $msg('NEVER') ?></p>
    </form>
<?php endif; ?>
<?php
require $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/epilog_admin.php';
