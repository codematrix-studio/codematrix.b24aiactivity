<?php
// © 2026 ООО «Региональные Медиа». regiomedia.agentgate — все права защищены; использование — по лицензионному соглашению Маркетплейса 1С-Битрикс.

use Bitrix\Main\Loader;
use Bitrix\Main\Localization\Loc;
use Regiomedia\AgentGate\Config;
use Regiomedia\AgentGate\Journal;
use Regiomedia\AgentGate\Model\LogTable;
use Regiomedia\AgentGate\Yandex\Connection;
use Regiomedia\AgentGate\Yandex\Hints;
use Regiomedia\AgentGate\Yandex\Metrika;
use Regiomedia\AgentGate\Yandex\Webmaster;
use Regiomedia\AgentGate\Yandex\YandexError;

require_once $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/prolog_admin_before.php';

/** @global CMain $APPLICATION */
Loc::loadMessages(__FILE__);

$right = $APPLICATION->GetGroupRight('regiomedia.agentgate');
if ($right < 'R') {
    $APPLICATION->AuthForm(Loc::getMessage('ACCESS_DENIED'));
}
Loader::includeModule('regiomedia.agentgate');

$msg = static fn(string $code, array $replace = []): string => (string) Loc::getMessage('OVERPLAN_AG_YA_' . $code, $replace);
$pageUrl = 'regiomedia_agentgate_yandex.php?lang=' . LANGUAGE_ID;

// ---------- действия ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($right < 'W' || !check_bitrix_sessid()) {
        LocalRedirect($pageUrl . '&done=denied');
    }
    $done = 'saved';
    $error = '';
    try {
        if (isset($_POST['save_client'])) {
            Connection::setClientId((string) ($_POST['client_id'] ?? ''));
        } elseif (isset($_POST['connect'])) {
            $picked = Connection::connect((string) ($_POST['code'] ?? ''));
            Journal::log(null, 'yandex_connect', LogTable::OK, 'Яндекс подключён из админки. Сайт Вебмастера: ' . ($picked['host'] ?: 'не найден') . ', счётчик Метрики: ' . ($picked['counter'] ?: 'не найден'), []);
            $done = 'connected';
            \Bitrix\Main\Config\Option::delete(Config::MODULE_ID, ['name' => 'ya_last_error']);
        } elseif (isset($_POST['save_targets'])) {
            Connection::setWebmasterHost((string) ($_POST['host'] ?? ''));
            Connection::setCounter((string) ($_POST['counter'] ?? ''));
        } elseif (isset($_POST['disconnect'])) {
            Connection::disconnect();
            Journal::log(null, 'yandex_disconnect', LogTable::OK, 'Яндекс отключён из админки', []);
            $done = 'disconnected';
        }
    } catch (YandexError $e) {
        $error = $e->getMessage();
    } catch (\InvalidArgumentException $e) {
        $error = $msg('BAD_CLIENT_ID');
    }
    if ($error !== '') {
        // текст ошибки — не только в сессии: если сессия сбросится (сменился адрес, истёк вход),
        // человек всё равно увидит причину; и в журнал — чтобы её видела поддержка
        $_SESSION['OVERPLAN_AG_YA_ERROR'] = $error;
        \Bitrix\Main\Config\Option::set(Config::MODULE_ID, 'ya_last_error', time() . '|' . mb_substr($error, 0, 500));
        Journal::log(null, 'yandex_connect', LogTable::ERROR, 'Не удалось подключить Яндекс: ' . $error, []);
        $done = 'error';
    }
    LocalRedirect($pageUrl . '&done=' . $done);
}

$connected = Connection::connected();
$hosts = [];
$counters = [];
$problems = [];
$check = null;
$loadErrors = [];
if ($connected) {
    try {
        $hosts = Webmaster::hosts();
    } catch (YandexError $e) {
        $loadErrors[] = $msg('WM') . ': ' . $e->getMessage();
    }
    try {
        $counters = Metrika::counters();
    } catch (YandexError $e) {
        $loadErrors[] = $msg('METRIKA') . ': ' . $e->getMessage();
    }
    if (isset($_GET['check'])) {
        $check = Hints::build();
    }
}

$APPLICATION->SetTitle($msg('TITLE'));
require $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/prolog_admin_after.php';

$done = (string) ($_GET['done'] ?? '');
[$lastErrorAt, $lastError] = array_pad(explode('|', (string) \Bitrix\Main\Config\Option::get(Config::MODULE_ID, 'ya_last_error', ''), 2), 2, '');
$sessionError = (string) ($_SESSION['OVERPLAN_AG_YA_ERROR'] ?? '');
if ($done === 'error' && ($sessionError !== '' || ($lastError !== '' && time() - (int) $lastErrorAt < 900))) {
    CAdminMessage::ShowMessage(['MESSAGE' => $sessionError !== '' ? $sessionError : $lastError, 'TYPE' => 'ERROR']);
    unset($_SESSION['OVERPLAN_AG_YA_ERROR']);
} elseif ($done === 'error') {
    CAdminMessage::ShowMessage(['MESSAGE' => $msg('ERROR_UNKNOWN'), 'TYPE' => 'ERROR']);
} elseif ($done === 'denied') {
    CAdminMessage::ShowMessage(['MESSAGE' => $msg('DENIED'), 'TYPE' => 'ERROR']);
} elseif (in_array($done, ['saved', 'connected', 'disconnected'], true)) {
    CAdminMessage::ShowMessage(['MESSAGE' => $msg('DONE_' . mb_strtoupper($done)), 'TYPE' => 'OK']);
}
foreach ($loadErrors as $loadError) {
    CAdminMessage::ShowMessage(['MESSAGE' => $loadError, 'TYPE' => 'ERROR']);
}
$clientId = Connection::clientId();
$canWrite = $right >= 'W';
?>
<style>
    .opg-box { max-width: 980px; margin: 0 0 18px; padding: 14px 20px; background: #fff; border: 1px solid #d5dde0; border-radius: 4px; }
    .opg-box h3 { margin: 4px 0 10px; }
    .opg-box pre { margin: 8px 0; padding: 10px 12px; overflow: auto; background: #f5f7f8; border: 1px solid #e0e6e9; border-radius: 4px; white-space: pre-wrap; word-break: break-all; }
    .opg-muted { color: #7b8691; }
    .opg-ok { color: #3b7a35; }
    .opg-off { color: #a8443a; }
    .opg-steps li { margin: 0 0 6px; }
    .opg-table td, .opg-table th { padding: 8px 12px; vertical-align: top; }
</style>

<div class="opg-box">
    <p><?= $msg('INTRO') ?></p>
    <p class="opg-muted"><?= $msg('PRIVACY') ?></p>
</div>

<?php if (!$connected): ?>
    <div class="opg-box">
        <h3><?= $msg('STEP1') ?></h3>
        <?php if (Connection::DEFAULT_CLIENT_ID === ''): ?>
            <ol class="opg-steps">
                <li><?= $msg('APP_1') ?></li>
                <li><?= $msg('APP_2') ?></li>
                <li><?= $msg('APP_3', ['#URI#' => Connection::REDIRECT_URI]) ?></li>
                <li><?= $msg('APP_4', ['#SCOPES#' => implode(', ', Connection::SCOPES)]) ?></li>
                <li><?= $msg('APP_5') ?></li>
            </ol>
        <?php else: ?>
            <p class="opg-muted"><?= $msg('APP_DEFAULT') ?></p>
        <?php endif; ?>
        <form method="post" action="<?= htmlspecialcharsbx($pageUrl) ?>">
            <?= bitrix_sessid_post() ?>
            <label><?= $msg('CLIENT_ID') ?>: <input type="text" name="client_id" size="40" maxlength="32" value="<?= htmlspecialcharsbx($clientId) ?>"></label>
            <input type="submit" name="save_client" value="<?= $msg('SAVE') ?>"<?= $canWrite ? '' : ' disabled' ?>>
        </form>
    </div>

    <?php if ($clientId !== ''): ?>
        <div class="opg-box">
            <h3><?= $msg('STEP2') ?></h3>
            <p><?= $msg('STEP2_HOW') ?></p>
            <p><a class="adm-btn adm-btn-save" href="<?= htmlspecialcharsbx(Connection::authorizeUrl()) ?>" target="_blank" rel="noopener noreferrer"><?= $msg('OPEN_YANDEX') ?></a></p>
            <form method="post" action="<?= htmlspecialcharsbx($pageUrl) ?>">
                <?= bitrix_sessid_post() ?>
                <label><?= $msg('CODE') ?>: <input type="text" name="code" size="24" maxlength="64" autocomplete="off"></label>
                <input type="submit" name="connect" value="<?= $msg('CONNECT') ?>"<?= $canWrite ? '' : ' disabled' ?>>
            </form>
            <p class="opg-muted"><?= $msg('CODE_HINT') ?></p>
        </div>
    <?php endif; ?>
<?php else: ?>
    <?php
    $expires = Connection::expires();
    $daysLeft = $expires > 0 ? (int) floor(($expires - time()) / 86400) : null;
    ?>
    <div class="opg-box">
        <h3><?= $msg('CONNECTED') ?></h3>
        <p>
            <?php if ($daysLeft !== null): ?>
                <?= $msg('TOKEN_TERM', ['#DATE#' => date('d.m.Y', $expires), '#DAYS#' => max(0, $daysLeft)]) ?>
            <?php endif; ?>
            <?php if (Connection::refreshFailedAt() > 0): ?>
                <br><span class="opg-off"><?= $msg('REFRESH_FAILED') ?></span>
            <?php endif; ?>
        </p>
        <form method="post" action="<?= htmlspecialcharsbx($pageUrl) ?>">
            <?= bitrix_sessid_post() ?>
            <table class="opg-table">
                <tr>
                    <td><?= $msg('WM_SITE') ?>:</td>
                    <td>
                        <select name="host">
                            <option value=""><?= $msg('NOT_SELECTED') ?></option>
                            <?php foreach ($hosts as $host): ?>
                                <option value="<?= htmlspecialcharsbx((string) $host['host_id']) ?>"<?= (string) $host['host_id'] === Connection::webmasterHost() ? ' selected' : '' ?>>
                                    <?= htmlspecialcharsbx((string) ($host['unicode_host_url'] ?? $host['host_id'])) ?><?= empty($host['verified']) ? ' — ' . $msg('NOT_VERIFIED') : '' ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </td>
                </tr>
                <tr>
                    <td><?= $msg('COUNTER') ?>:</td>
                    <td>
                        <select name="counter">
                            <option value=""><?= $msg('NOT_SELECTED') ?></option>
                            <?php foreach ($counters as $counter): ?>
                                <option value="<?= (int) $counter['id'] ?>"<?= (string) $counter['id'] === Connection::counter() ? ' selected' : '' ?>>
                                    <?= (int) $counter['id'] ?> — <?= htmlspecialcharsbx((string) ($counter['name'] ?? '')) ?> (<?= htmlspecialcharsbx((string) ($counter['site'] ?? '')) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </td>
                </tr>
            </table>
            <p>
                <input type="submit" name="save_targets" value="<?= $msg('SAVE') ?>" class="adm-btn-save"<?= $canWrite ? '' : ' disabled' ?>>
                &nbsp; <a href="<?= htmlspecialcharsbx($pageUrl . '&check=1') ?>"><?= $msg('CHECK') ?></a>
                &nbsp; <input type="submit" name="disconnect" value="<?= $msg('DISCONNECT') ?>" onclick="return confirm('<?= CUtil::JSEscape($msg('DISCONNECT_CONFIRM')) ?>');"<?= $canWrite ? '' : ' disabled' ?>>
            </p>
        </form>
        <p class="opg-muted"><?= $msg('RIGHTS_HINT', ['#URL#' => 'regiomedia_agentgate_keys.php?lang=' . LANGUAGE_ID]) ?></p>
    </div>

    <?php if ($check !== null): ?>
        <div class="opg-box">
            <h3><?= $msg('CHECK_TITLE') ?></h3>
            <?php foreach ($check['unavailable'] as $source => $text): ?>
                <p class="opg-off"><?= htmlspecialcharsbx($text) ?></p>
            <?php endforeach; ?>
            <?php if (!$check['hints']): ?>
                <p><?= $msg('CHECK_EMPTY') ?></p>
            <?php else: ?>
                <table class="adm-list-table opg-table">
                    <tr class="adm-list-table-header">
                        <td class="adm-list-table-cell"><?= $msg('COL_HINT') ?></td>
                        <td class="adm-list-table-cell"><?= $msg('COL_NEXT') ?></td>
                    </tr>
                    <?php foreach ($check['hints'] as $hint): ?>
                        <tr class="adm-list-table-row">
                            <td class="adm-list-table-cell"><b><?= htmlspecialcharsbx($hint['title']) ?></b><br><span class="opg-muted"><?= htmlspecialcharsbx($hint['detail']) ?></span></td>
                            <td class="adm-list-table-cell"><?= htmlspecialcharsbx($hint['next_step']) ?><?= $hint['agent_can_fix'] ? '' : '<br><span class="opg-muted">' . $msg('OWNER_TASK') . '</span>' ?></td>
                        </tr>
                    <?php endforeach; ?>
                </table>
            <?php endif; ?>
        </div>
    <?php endif; ?>
<?php endif; ?>

<?php
require $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/epilog_admin.php';
