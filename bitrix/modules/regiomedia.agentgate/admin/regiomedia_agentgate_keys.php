<?php
// © 2026 ООО «Региональные Медиа». regiomedia.agentgate — все права защищены; использование — по лицензионному соглашению Маркетплейса 1С-Битрикс.

use Bitrix\Main\Loader;
use Bitrix\Main\Localization\Loc;
use Bitrix\Main\Type\DateTime;
use Regiomedia\AgentGate\Access\Auth;
use Regiomedia\AgentGate\Access\Guard;
use Regiomedia\AgentGate\Access\Key;
use Regiomedia\AgentGate\Admin\RightsForm;
use Regiomedia\AgentGate\Config;
use Regiomedia\AgentGate\Content\Schema;
use Regiomedia\AgentGate\Model\CounterTable;
use Regiomedia\AgentGate\Model\KeyTable;
use Regiomedia\AgentGate\OAuth\Provider;

require_once $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/prolog_admin_before.php';

/** @global CMain $APPLICATION */
Loc::loadMessages(__FILE__);

$right = $APPLICATION->GetGroupRight('regiomedia.agentgate');
if ($right < 'R') {
    $APPLICATION->AuthForm(Loc::getMessage('ACCESS_DENIED'));
}
Loader::includeModule('regiomedia.agentgate');
Loader::includeModule('iblock');

$msg = static fn(string $code, array $replace = []): string => (string) Loc::getMessage('OVERPLAN_AG_KEYS_' . $code, $replace);
$pageUrl = 'regiomedia_agentgate_keys.php?lang=' . LANGUAGE_ID;
$endpoint = (\Bitrix\Main\Context::getCurrent()->getRequest()->isHttps() ? 'https' : 'http') . '://' . Config::host() . Config::ENDPOINT;
$iblocks = Schema::iblocks();
$canWrite = $right >= 'W';
$post = $_SERVER['REQUEST_METHOD'] === 'POST';
$newToken = '';
$error = '';
$id = (int) ($_REQUEST['ID'] ?? 0);

if ($post && (!$canWrite || !check_bitrix_sessid())) {
    $error = $msg('DENIED');
} elseif ($post && isset($_POST['create'])) {
    $name = trim((string) ($_POST['NAME'] ?? ''));
    if ($name === '') {
        $error = $msg('NEED_NAME');
    } else {
        // новый ключ не может ничего: права выдаются отдельным шагом
        $days = (int) ($_POST['term'] ?? 90);
        $issued = Auth::issue($name, [], in_array($days, [30, 90, 365], true) ? DateTime::createFromTimestamp(strtotime('tomorrow') + $days * 86400 - 1) : null);
        $newToken = $issued['token'];
        $id = $issued['id'];
    }
} elseif ($post && isset($_POST['unlock'])) {
    Guard::unlock((int) $_POST['unlock']);
    LocalRedirect($pageUrl . '&saved=Y');
} elseif ($post && isset($_POST['toggle'])) {
    $row = KeyTable::getById((int) $_POST['toggle'])->fetch();
    if ($row) {
        KeyTable::update($row['ID'], ['ACTIVE' => $row['ACTIVE'] === 'Y' ? 'N' : 'Y']);
        if ($row['ACTIVE'] === 'Y') {
            Provider::revoke((int) $row['ID']); // выданные через окно согласия пропуска перестают действовать сразу
        }
    }
    LocalRedirect($pageUrl);
} elseif ($post && isset($_POST['save']) && $id > 0) {
    // права: из профиля или свои; адреса и ключ в адресе — всегда свои у ключа
    $profileId = (int) ($_POST['profile'] ?? 0);
    $dropped = [];
    if ($profileId > 0 && isset(Config::profiles()[$profileId])) {
        // профиль, который даёт больше, чем есть у самого человека, назначить нельзя
        [, $dropped] = \Regiomedia\AgentGate\Admin\Grant::limit((array) Config::profiles()[$profileId]['rules']);
        $rules = ['profile' => $profileId];
    } else {
        [$rules, $dropped] = \Regiomedia\AgentGate\Admin\Grant::limit(Key::normalize(RightsForm::fromPost($_POST)));
    }
    if ($dropped && $profileId > 0) {
        $_SESSION['OVERPLAN_AG_LIMITED'] = $dropped;
        LocalRedirect($pageUrl . '&ID=' . $id . '&limited=profile');
    }
    $rules['url_key'] = ($_POST['url_key'] ?? '') === 'Y';
    $rules['ips'] = preg_split('/[\s,;]+/', (string) ($_POST['ips'] ?? ''), -1, PREG_SPLIT_NO_EMPTY) ?: [];
    $name = trim((string) ($_POST['NAME'] ?? ''));
    // срок: пустое поле — без срока; ключ действует до конца указанного дня
    $expires = null;
    if (preg_match('/^(\d{2})\.(\d{2})\.(\d{4})$/', trim((string) ($_POST['EXPIRES_AT'] ?? '')), $m) && checkdate((int) $m[2], (int) $m[1], (int) $m[3])) {
        $expires = DateTime::createFromTimestamp(mktime(23, 59, 59, (int) $m[2], (int) $m[1], (int) $m[3]));
    }
    KeyTable::update($id, [
        'RULES' => json_encode(Key::normalize($rules), JSON_UNESCAPED_UNICODE),
        'ACTIVE' => ($_POST['ACTIVE'] ?? '') === 'Y' ? 'Y' : 'N',
        'EXPIRES_AT' => $expires,
    ] + ($name !== '' ? ['NAME' => mb_substr($name, 0, 100)] : []));
    if (($_POST['ACTIVE'] ?? '') !== 'Y') {
        Provider::revoke($id);
    }
    if ($dropped) {
        $_SESSION['OVERPLAN_AG_LIMITED'] = $dropped;
    }
    LocalRedirect($pageUrl . (isset($_POST['apply']) || $dropped ? '&ID=' . $id . '&saved=Y' : '&saved=Y') . ($dropped ? '&limited=Y' : ''));
}

$term = static function ($expires) use ($msg): string {
    if (!$expires instanceof DateTime) {
        return '<span class="opg-muted">' . $msg('TERM_NONE') . '</span>';
    }
    $days = (int) ceil(($expires->getTimestamp() - time()) / 86400);
    $date = $expires->format('d.m.Y');
    if ($days <= 0) {
        return '<span class="opg-off">' . $msg('TERM_EXPIRED', ['#DATE#' => $date]) . '</span>';
    }
    return $date . '<br><span class="' . ($days <= 7 ? 'opg-off' : 'opg-muted') . '">' . $msg('TERM_LEFT', ['#DAYS#' => $days]) . '</span>';
};

$editRow = $id > 0 ? KeyTable::getById($id)->fetch() : null;
$APPLICATION->SetTitle($editRow ? $msg('TITLE_EDIT', ['#NAME#' => $editRow['NAME']]) : $msg('TITLE'));
require $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/prolog_admin_after.php';

$menu = [];
if ($editRow) {
    $menu[] = ['TEXT' => $msg('BACK'), 'LINK' => $pageUrl, 'ICON' => 'btn_list'];
}
$menu[] = ['TEXT' => $msg('TO_LOG'), 'LINK' => 'regiomedia_agentgate_log.php?lang=' . LANGUAGE_ID];
$menu[] = ['TEXT' => $msg('SETTINGS'), 'LINK' => 'settings.php?lang=' . LANGUAGE_ID . '&mid=regiomedia.agentgate', 'ICON' => 'btn_settings'];
(new CAdminContextMenu($menu))->Show();

if (Config::trialExpired()) {
    CAdminMessage::ShowMessage(['MESSAGE' => \Bitrix\Main\Localization\Loc::getMessage('OVERPLAN_AG_TRIAL_EXPIRED'), 'TYPE' => 'ERROR', 'HTML' => true]);
} elseif (!Config::enabled()) {
    CAdminMessage::ShowMessage(['MESSAGE' => $msg('SWITCHED_OFF'), 'TYPE' => 'ERROR']);
} elseif (Config::trial()) {
    CAdminMessage::ShowMessage(['MESSAGE' => \Bitrix\Main\Localization\Loc::getMessage('OVERPLAN_AG_TRIAL'), 'TYPE' => 'OK', 'HTML' => true]);
}
if ($error !== '') {
    CAdminMessage::ShowMessage(['MESSAGE' => $error, 'TYPE' => 'ERROR']);
}
if (($_GET['saved'] ?? '') === 'Y') {
    CAdminMessage::ShowMessage(['MESSAGE' => $msg('SAVED'), 'TYPE' => 'OK']);
}
if (isset($_GET['limited']) && !empty($_SESSION['OVERPLAN_AG_LIMITED'])) {
    CAdminMessage::ShowMessage(['MESSAGE' => $msg($_GET['limited'] === 'profile' ? 'LIMITED_PROFILE' : 'LIMITED'), 'DETAILS' => implode("\n", (array) $_SESSION['OVERPLAN_AG_LIMITED']), 'TYPE' => 'ERROR']);
    unset($_SESSION['OVERPLAN_AG_LIMITED']);
}
?>
<style>
    .opg-box { max-width: 980px; margin: 0 0 18px; padding: 14px 20px; background: #fff; border: 1px solid #d5dde0; border-radius: 4px; }
    .opg-box pre { margin: 8px 0; padding: 10px 12px; overflow: auto; background: #f5f7f8; border: 1px solid #e0e6e9; border-radius: 4px; white-space: pre-wrap; word-break: break-all; }
    .opg-token { font-size: 15px; font-weight: bold; }
    .opg-muted { color: #7b8691; }
    .opg-table td, .opg-table th { padding: 9px 12px; vertical-align: top; }
    .opg-fields { margin: 6px 0 0; }
    .opg-fields summary { cursor: pointer; color: #2067b0; }
    .opg-fields label { display: inline-block; min-width: 300px; margin: 3px 12px 3px 0; }
    .opg-off { color: #a8443a; }
</style>

<?php if ($newToken !== ''): ?>
    <div class="opg-box">
        <h3><?= $msg('NEW_TITLE') ?></h3>
        <p><?= $msg('NEW_ONCE') ?></p>
        <pre class="opg-token"><?= htmlspecialcharsbx($newToken) ?></pre>
        <p><?= $msg('NEW_NEXT') ?></p>
    </div>
<?php endif; ?>

<?php if ($editRow): ?>
    <?php
    $key = new Key((int) $editRow['ID'], (string) $editRow['NAME'], (array) json_decode((string) $editRow['RULES'], true));
    $rules = $key->rules();
    $shownToken = $newToken !== '' ? $newToken : $msg('YOUR_KEY');
    ?>
    <form method="post" action="<?= htmlspecialcharsbx($pageUrl . '&ID=' . $id) ?>" name="opg_key">
        <?= bitrix_sessid_post() ?>
        <div class="opg-box">
            <p>
                <label><?= $msg('F_NAME') ?>: <input type="text" name="NAME" size="40" maxlength="100" value="<?= htmlspecialcharsbx($editRow['NAME']) ?>"></label>
                &nbsp; <label><input type="checkbox" name="ACTIVE" value="Y"<?= $editRow['ACTIVE'] === 'Y' ? ' checked' : '' ?>> <?= $msg('F_ACTIVE') ?></label>
            </p>
            <p>
                <label><?= $msg('F_EXPIRES') ?>: <?= CalendarDate('EXPIRES_AT', $editRow['EXPIRES_AT'] instanceof DateTime ? $editRow['EXPIRES_AT']->format('d.m.Y') : '', 'opg_key', '10') ?></label>
                <span class="opg-muted"><?= $msg('F_EXPIRES_HINT') ?></span>
            </p>
            <?php if ((int) $editRow['CLIENT_REF'] === 0): ?><p class="opg-muted"><?= $msg('F_KEY', ['#PREFIX#' => htmlspecialcharsbx((string) $editRow['KEY_PREFIX'])]) ?></p><?php endif; ?>
            <?php $knownIps = array_filter((array) json_decode((string) $editRow['KNOWN_IPS'], true), 'is_string'); ?>
            <?php if ($knownIps): ?><p class="opg-muted"><?= $msg('F_KNOWN_IPS', ['#LIST#' => htmlspecialcharsbx(implode(', ', $knownIps))]) ?></p><?php endif; ?>
        </div>

        <h3><?= $msg('H_PROFILE') ?></h3>
        <div class="opg-box">
            <label><?= $msg('F_PROFILE') ?>:
                <select name="profile" onchange="document.getElementById('opg-own-rights').style.display = this.value === '0' ? '' : 'none'">
                    <option value="0"><?= $msg('PROFILE_OWN') ?></option>
                    <?php foreach (Config::profiles() as $profileId => $profile): ?>
                        <option value="<?= (int) $profileId ?>"<?= $key->profileId() === $profileId ? ' selected' : '' ?>><?= htmlspecialcharsbx($profile['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <a href="regiomedia_agentgate_profiles.php?lang=<?= LANGUAGE_ID ?>"><?= $msg('PROFILES_LINK') ?></a>
            <br><span class="opg-muted"><?= $msg('F_PROFILE_HINT') ?></span>
            <?php if ($key->profileMissing): ?><br><span class="opg-off"><?= $msg('PROFILE_MISSING') ?></span><?php endif; ?>
        </div>
        <div id="opg-own-rights"<?= $key->profileId() > 0 ? ' style="display: none"' : '' ?>>
            <?php RightsForm::render($key, $msg); ?>
        </div>

        <h3><?= $msg('H_KEY_ONLY') ?></h3>
        <div class="opg-box">
            <p><label><?= $msg('F_IPS') ?>:<br><textarea name="ips" rows="2" cols="60"><?= htmlspecialcharsbx(implode("\n", $rules['ips'])) ?></textarea></label></p>
            <p><label><input type="checkbox" name="url_key" value="Y"<?= $rules['url_key'] ? ' checked' : '' ?>> <?= $msg('F_URL_KEY') ?></label><br><span class="opg-muted"><?= $msg('F_URL_KEY_HINT') ?></span></p>
        </div>

        <p>
            <input type="submit" name="save" value="<?= $msg('SAVE') ?>" class="adm-btn-save"<?= $canWrite ? '' : ' disabled' ?>>
            <input type="hidden" name="apply" value="Y">
        </p>
    </form>

    <?php if ((int) $editRow['CLIENT_REF'] > 0): ?>
        <?= BeginNote() ?><?= $msg('CONSENT_CARD') ?><?= EndNote() ?>
    <?php else: ?>
    <h3><?= $msg('H_CONNECT') ?></h3>
    <?php
    $bearer = 'Bearer ' . $shownToken;
    $json = static fn(array $data): string => (string) json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    // программа => [пояснение, текст для копирования]
    $clients = [
        'CLAUDE' => 'claude mcp add --transport http site ' . $endpoint . ' --header "Authorization: ' . $bearer . '"',
        'CODEX' => "[mcp_servers.site]\nurl = \"" . $endpoint . "\"\nhttp_headers = { Authorization = \"" . $bearer . "\" }",
        'KIMI_APP' => $json(['mcpServers' => ['site' => ['url' => $endpoint, 'headers' => ['Authorization' => $bearer]]]]),
        'KIMI' => 'kimi mcp add --transport http --header "Authorization:' . $bearer . '" site ' . $endpoint,
        'GIGACODE' => 'gigacode mcp add --transport http site ' . $endpoint . ' --header "Authorization: ' . $bearer . '"',
        'QWEN' => $json(['mcpServers' => ['site' => ['httpUrl' => $endpoint, 'headers' => ['Authorization' => $bearer]]]]),
        'JSON' => $json(['mcpServers' => ['site' => ['url' => $endpoint, 'headers' => ['Authorization' => $bearer]]]]),
        'STDIO' => 'npx -y mcp-remote ' . $endpoint . ' --header "Authorization: ' . $bearer . '"',
    ];
    ?>
    <div class="opg-box">
        <p><?= $msg('CONNECT_URL') ?></p>
        <pre><?= htmlspecialcharsbx($endpoint) ?></pre>
        <p class="opg-muted"><?= $msg('CONNECT_INTRO') ?></p>
        <?php foreach ($clients as $code => $snippet): ?>
            <details class="opg-fields"<?= $code === 'CLAUDE' ? ' open' : '' ?>>
                <summary><?= $msg('CLIENT_' . $code) ?></summary>
                <p class="opg-muted"><?= $msg('CLIENT_' . $code . '_HINT') ?></p>
                <pre><?= htmlspecialcharsbx($snippet) ?></pre>
            </details>
        <?php endforeach; ?>
        <details class="opg-fields">
            <summary><?= $msg('CLIENT_URLONLY') ?></summary>
            <p class="opg-muted"><?= $msg('CLIENT_URLONLY_HINT') ?></p>
            <?php if ($rules['url_key']): ?>
                <pre><?= htmlspecialcharsbx($endpoint . '?key=' . $shownToken) ?></pre>
                <p class="opg-muted"><?= $msg('CLIENT_URLONLY_BITRIX') ?></p>
            <?php else: ?>
                <p class="opg-off"><?= $msg('CLIENT_URLONLY_OFF') ?></p>
            <?php endif; ?>
        </details>
        <p class="opg-muted"><?= $msg('CONNECT_NOTE') ?></p>
    </div>
    <?php endif; ?>
<?php else: ?>
    <?php
    $writes = [];
    foreach (CounterTable::getList(['filter' => ['=BUCKET' => 'w' . date('Ymd')]])->fetchAll() as $row) {
        $writes[(int) $row['KEY_ID']] = (int) $row['HITS'];
    }
    $rows = KeyTable::getList(['order' => ['ID' => 'ASC']])->fetchAll();
    ?>
    <?php if (!$rows): ?>
        <?php CAdminMessage::ShowMessage(['MESSAGE' => $msg('EMPTY'), 'TYPE' => 'OK']); ?>
    <?php else: ?>
        <table class="adm-list-table opg-table">
            <thead><tr class="adm-list-table-header">
                <?php foreach (['COL_NAME', 'COL_KEY', 'COL_RIGHTS', 'COL_TERM', 'COL_USED', 'COL_WRITES', 'COL_ACTIONS'] as $code): ?>
                    <td class="adm-list-table-cell"><div class="adm-list-table-cell-inner"><?= $msg($code) ?></div></td>
                <?php endforeach; ?>
            </tr></thead>
            <tbody>
            <?php foreach ($rows as $row):
                $key = new Key((int) $row['ID'], (string) $row['NAME'], (array) json_decode((string) $row['RULES'], true));
                $summary = [];
                if ($key->profileId() > 0) {
                    $summary[] = '<b>' . htmlspecialcharsbx($msg('PROFILE_IN_LIST', ['#NAME#' => Config::profiles()[$key->profileId()]['name'] ?? $msg('PROFILE_GONE')])) . '</b>';
                }
                foreach ($key->iblockIds() as $iblockId) {
                    $summary[] = htmlspecialcharsbx(($iblocks[$iblockId]['NAME'] ?? '№ ' . $iblockId)) . ' — ' . $msg('LEVEL_' . mb_strtoupper($key->level($iblockId)));
                }
                ?>
                <tr class="adm-list-table-row">
                    <td class="adm-list-table-cell">
                        <a href="<?= htmlspecialcharsbx($pageUrl . '&ID=' . (int) $row['ID']) ?>"><?= htmlspecialcharsbx($row['NAME']) ?></a>
                        <?php if ($row['ACTIVE'] !== 'Y'): ?><br><span class="opg-off"><?= $msg('OFF') ?></span><?php endif; ?>
                    </td>
                    <td class="adm-list-table-cell"><?= (int) $row['CLIENT_REF'] > 0 ? '<span class="opg-muted">' . $msg('VIA_CONSENT') . '</span>' : htmlspecialcharsbx((string) $row['KEY_PREFIX']) . '…' ?></td>
                    <td class="adm-list-table-cell"><?= $summary ? implode('<br>', $summary) : '<span class="opg-muted">' . $msg('NO_RIGHTS') . '</span>' ?></td>
                    <td class="adm-list-table-cell"><?= $term($row['EXPIRES_AT']) ?></td>
                    <td class="adm-list-table-cell"><?= $row['LAST_USED_AT'] ? htmlspecialcharsbx((string) $row['LAST_USED_AT']) . '<br><span class="opg-muted">' . htmlspecialcharsbx((string) $row['LAST_IP']) . '</span>' : '<span class="opg-muted">' . $msg('NEVER') . '</span>' ?></td>
                    <td class="adm-list-table-cell"><?= (int) ($writes[(int) $row['ID']] ?? 0) ?> / <?= $key->writesPerDay() ?></td>
                    <td class="adm-list-table-cell">
                        <form method="post" action="<?= htmlspecialcharsbx($pageUrl) ?>" style="display: inline">
                            <?= bitrix_sessid_post() ?>
                            <button type="submit" name="toggle" value="<?= (int) $row['ID'] ?>" class="adm-btn"<?= $canWrite ? '' : ' disabled' ?>><?= $msg($row['ACTIVE'] === 'Y' ? 'TURN_OFF' : 'TURN_ON') ?></button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>

    <h3><?= $msg('H_NEW') ?></h3>
    <form method="post" action="<?= htmlspecialcharsbx($pageUrl) ?>" class="opg-box">
        <?= bitrix_sessid_post() ?>
        <label><?= $msg('F_NEW_NAME') ?>: <input type="text" name="NAME" size="40" maxlength="100" placeholder="<?= $msg('F_NEW_PLACEHOLDER') ?>"></label>
        <label><?= $msg('F_TERM') ?>:
            <select name="term">
                <option value="30"><?= $msg('TERM_30') ?></option>
                <option value="90" selected><?= $msg('TERM_90') ?></option>
                <option value="365"><?= $msg('TERM_365') ?></option>
                <option value="0"><?= $msg('TERM_FOREVER') ?></option>
            </select>
        </label>
        <input type="submit" name="create" value="<?= $msg('CREATE') ?>" class="adm-btn-save"<?= $canWrite ? '' : ' disabled' ?>>
        <p class="opg-muted"><?= $msg('NEW_HINT') ?></p>
    </form>
    <h3><?= $msg('H_CONSENT') ?></h3>
    <div class="opg-box">
        <?php if (\Regiomedia\AgentGate\Config::oauthEnabled()): ?>
            <p><?= $msg('CONSENT_HOW') ?></p>
            <pre><?= htmlspecialcharsbx($endpoint) ?></pre>
            <p class="opg-muted"><?= $msg('CONSENT_HOW_NOTE') ?></p>
        <?php else: ?>
            <p class="opg-off"><?= $msg('CONSENT_OFF') ?></p>
        <?php endif; ?>
    </div>

    <?php $locks = Guard::locks(); ?>
    <?php if ($locks): ?>
        <h3><?= $msg('H_LOCKS') ?></h3>
        <table class="adm-list-table opg-table" style="max-width: 760px">
            <thead><tr class="adm-list-table-header">
                <?php foreach (['COL_IP', 'COL_UNTIL', 'COL_FAILS', 'COL_ACTIONS'] as $code): ?>
                    <td class="adm-list-table-cell"><div class="adm-list-table-cell-inner"><?= $msg($code) ?></div></td>
                <?php endforeach; ?>
            </tr></thead>
            <tbody>
            <?php foreach ($locks as $lock): ?>
                <tr class="adm-list-table-row">
                    <td class="adm-list-table-cell"><?= htmlspecialcharsbx((string) $lock['IP']) ?></td>
                    <td class="adm-list-table-cell"><?= htmlspecialcharsbx((string) $lock['UNTIL']) ?></td>
                    <td class="adm-list-table-cell"><?= (int) $lock['FAILS'] ?></td>
                    <td class="adm-list-table-cell">
                        <form method="post" action="<?= htmlspecialcharsbx($pageUrl) ?>">
                            <?= bitrix_sessid_post() ?>
                            <button type="submit" name="unlock" value="<?= (int) $lock['ID'] ?>" class="adm-btn"<?= $canWrite ? '' : ' disabled' ?>><?= $msg('UNLOCK') ?></button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <p class="opg-muted"><?= $msg('LOCKS_HINT') ?></p>
    <?php endif; ?>
    <?= BeginNote() ?><?= $msg('NOTE') ?><?= EndNote() ?>
<?php endif; ?>
<?php
require $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/epilog_admin.php';
