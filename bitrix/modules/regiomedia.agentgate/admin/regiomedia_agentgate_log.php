<?php
// © 2026 ООО «Региональные Медиа». regiomedia.agentgate — все права защищены; использование — по лицензионному соглашению Маркетплейса 1С-Битрикс.

use Bitrix\Main\Loader;
use Bitrix\Main\Localization\Loc;
use Regiomedia\AgentGate\Config;
use Regiomedia\AgentGate\Content\Reader;
use Regiomedia\AgentGate\Content\Schema;
use Regiomedia\AgentGate\Content\Writer;
use Regiomedia\AgentGate\Journal;
use Regiomedia\AgentGate\Model\BackupTable;
use Regiomedia\AgentGate\Model\DraftTable;
use Regiomedia\AgentGate\Model\KeyTable;
use Regiomedia\AgentGate\Model\LogTable;
use Regiomedia\AgentGate\Model\SeoTable;
use Regiomedia\AgentGate\Rollback;
use Regiomedia\AgentGate\ToolError;

require_once $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/prolog_admin_before.php';

/** @global CMain $APPLICATION */
Loc::loadMessages(__FILE__);

$right = $APPLICATION->GetGroupRight('regiomedia.agentgate');
if ($right < 'R') {
    $APPLICATION->AuthForm(Loc::getMessage('ACCESS_DENIED'));
}
Loader::includeModule('regiomedia.agentgate');
Loader::includeModule('iblock');

$msg = static fn(string $code, array $replace = []): string => (string) Loc::getMessage('OVERPLAN_AG_LOG_' . $code, $replace);
$pageUrl = 'regiomedia_agentgate_log.php?lang=' . LANGUAGE_ID;
$view = in_array($_REQUEST['view'] ?? '', ['drafts', 'seo', 'redirects'], true) ? (string) $_REQUEST['view'] : 'log';
$keyId = (int) ($_GET['key'] ?? 0);
$onlyWrites = ($_GET['writes'] ?? '') === 'Y';
$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 50;
$iblocks = Schema::iblocks();
$elementUrl = static function (int $iblockId, int $elementId) use ($iblocks): string {
    return 'iblock_element_edit.php?IBLOCK_ID=' . $iblockId . '&type=' . urlencode((string) ($iblocks[$iblockId]['TYPE'] ?? '')) . '&ID=' . $elementId . '&lang=' . LANGUAGE_ID;
};

// ---------- действия человека: откат и публикация ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $back = $pageUrl . '&view=' . $view;
    if ($right < 'W' || !check_bitrix_sessid()) {
        LocalRedirect($back . '&done=denied');
    }
    $done = 'error';
    try {
        if (isset($_POST['rollback'])) {
            $backup = BackupTable::getById((int) $_POST['rollback'])->fetch();
            // откат из журнала не даёт больше, чем правка вручную: проверяем права человека на каждую копию
            $rows = $backup && (string) $backup['BATCH'] !== '' ? Rollback::batchRows((string) $backup['BATCH']) : ($backup ? [$backup] : []);
            foreach ($rows as $row) {
                if (!\Regiomedia\AgentGate\Admin\Grant::canRestore($row)) {
                    LocalRedirect($back . '&done=denied');
                }
            }
            if ($backup && (string) $backup['BATCH'] !== '') {
                // копия из пакета: возвращаем пакет целиком
                $result = Rollback::applyBatch((string) $backup['BATCH'], null);
                Journal::log(null, 'admin_rollback', LogTable::OK, 'Откат пакета ' . $backup['BATCH'] . ' из админки: возвращено ' . $result['done'] . ($result['failed'] ? ', не удалось ' . count($result['failed']) : '') . '. Метка отката: ' . $result['batch'], ['backup' => $result['first'], 'write' => true]);
                $done = $result['done'] > 0 ? 'rolled' : 'gone';
            } elseif ($backup) {
                $result = Rollback::apply($backup, null);
                Journal::log(null, 'admin_rollback', LogTable::OK, 'Откат к копии № ' . (int) $backup['ID'] . ' от ' . $backup['CREATED_AT'] . ' из админки: ' . $result['what'], ['iblock' => $result['iblock'], 'element' => $result['element'], 'backup' => $result['backup'], 'write' => true]);
                $done = 'rolled';
            } else {
                $done = 'gone';
            }
        } elseif (isset($_POST['publish'])) {
            $element = Reader::element((int) $_POST['publish']);
            // публиковать можно только черновик агента, в инфоблоке сайта шлюза и только тому, кто может править этот инфоблок
            $isDraft = $element && DraftTable::getCount(['=ELEMENT_ID' => (int) $element['ID']]) > 0;
            $canEdit = $element && isset($iblocks[(int) $element['IBLOCK_ID']]) && ($USER->IsAdmin() || (string) \CIBlock::GetPermission((int) $element['IBLOCK_ID']) >= 'W');
            if ($element && (!$isDraft || !$canEdit)) {
                LocalRedirect($back . '&done=denied');
            }
            if ($element && !$element['ACTIVE']) {
                $newBackup = Journal::backup(null, $element, BackupTable::ACTIVE);
                Writer::setActive($element, true);
                foreach (DraftTable::getList(['select' => ['ID'], 'filter' => ['=ELEMENT_ID' => $element['ID']]])->fetchAll() as $row) {
                    DraftTable::delete($row['ID']);
                }
                Journal::log(null, 'admin_publish', LogTable::OK, 'Черновик опубликован из админки', ['iblock' => $element['IBLOCK_ID'], 'element' => $element['ID'], 'backup' => $newBackup, 'write' => true]);
                $done = 'published';
            } else {
                $done = 'gone';
            }
        }
    } catch (ToolError $e) {
        $done = strpos($e->getMessage(), 'больше нет') !== false ? 'gone' : 'error';
    }
    LocalRedirect($back . '&done=' . $done);
}

$keys = [];
foreach (KeyTable::getList(['select' => ['ID', 'NAME'], 'order' => ['ID' => 'ASC']])->fetchAll() as $row) {
    $keys[(int) $row['ID']] = (string) $row['NAME'];
}

$APPLICATION->SetTitle($msg('TITLE'));
require $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/prolog_admin_after.php';

(new CAdminContextMenu([
    ['TEXT' => $msg('TO_KEYS'), 'LINK' => 'regiomedia_agentgate_keys.php?lang=' . LANGUAGE_ID, 'ICON' => 'btn_list'],
    ['TEXT' => $msg('SETTINGS'), 'LINK' => 'settings.php?lang=' . LANGUAGE_ID . '&mid=regiomedia.agentgate', 'ICON' => 'btn_settings'],
]))->Show();

if (Config::trialExpired()) {
    CAdminMessage::ShowMessage(['MESSAGE' => \Bitrix\Main\Localization\Loc::getMessage('OVERPLAN_AG_TRIAL_EXPIRED'), 'TYPE' => 'ERROR', 'HTML' => true]);
} elseif (!Config::enabled()) {
    CAdminMessage::ShowMessage(['MESSAGE' => $msg('SWITCHED_OFF'), 'TYPE' => 'ERROR']);
} elseif (Config::trial()) {
    CAdminMessage::ShowMessage(['MESSAGE' => \Bitrix\Main\Localization\Loc::getMessage('OVERPLAN_AG_TRIAL'), 'TYPE' => 'OK', 'HTML' => true]);
}
$done = (string) ($_GET['done'] ?? '');
if (in_array($done, ['rolled', 'published'], true)) {
    CAdminMessage::ShowMessage(['MESSAGE' => $msg('DONE_' . mb_strtoupper($done)), 'TYPE' => 'OK']);
} elseif (in_array($done, ['denied', 'gone', 'error'], true)) {
    CAdminMessage::ShowMessage(['MESSAGE' => $msg('DONE_' . mb_strtoupper($done)), 'TYPE' => 'ERROR']);
}

$draftCount = DraftTable::getCount();
$head = static function (array $titles): void {
    echo '<thead><tr class="adm-list-table-header">';
    foreach ($titles as $title) {
        echo '<td class="adm-list-table-cell"><div class="adm-list-table-cell-inner">' . $title . '</div></td>';
    }
    echo '</tr></thead>';
};
?>
<style>
    .opg-tabs { display: flex; gap: 4px; margin: 0 0 18px; border-bottom: 1px solid #d5dde0; }
    .opg-tabs a { padding: 9px 16px; color: #5c6470; text-decoration: none; border: 1px solid transparent; border-bottom: 0; border-radius: 4px 4px 0 0; }
    .opg-tabs a.opg-on { color: #2d3438; background: #fff; border-color: #d5dde0; margin-bottom: -1px; }
    .opg-filter { display: flex; flex-wrap: wrap; align-items: center; gap: 10px; margin: 0 0 14px; }
    .opg-table td, .opg-table th { padding: 8px 12px; vertical-align: top; }
    .opg-muted { color: #7b8691; }
    .opg-bad { color: #a8443a; }
    .opg-pages { margin: 12px 0; display: flex; gap: 12px; }
</style>

<div class="opg-tabs">
    <a href="<?= htmlspecialcharsbx($pageUrl) ?>"<?= $view === 'log' ? ' class="opg-on"' : '' ?>><?= $msg('TAB_LOG') ?></a>
    <a href="<?= htmlspecialcharsbx($pageUrl . '&view=drafts') ?>"<?= $view === 'drafts' ? ' class="opg-on"' : '' ?>><?= $msg('TAB_DRAFTS', ['#COUNT#' => $draftCount]) ?></a>
    <a href="<?= htmlspecialcharsbx($pageUrl . '&view=seo') ?>"<?= $view === 'seo' ? ' class="opg-on"' : '' ?>><?= $msg('TAB_SEO', ['#COUNT#' => SeoTable::getCount()]) ?></a>
    <a href="<?= htmlspecialcharsbx($pageUrl . '&view=redirects') ?>"<?= $view === 'redirects' ? ' class="opg-on"' : '' ?>><?= $msg('TAB_REDIRECTS', ['#COUNT#' => \Regiomedia\AgentGate\Model\RedirectTable::getCount(['=SITE_ID' => Config::siteId()])]) ?></a>
</div>

<?php if ($view === 'redirects'): ?>
    <?php $redirectRows = \Regiomedia\AgentGate\Model\RedirectTable::getList(['filter' => ['=SITE_ID' => Config::siteId()], 'order' => ['ID' => 'DESC'], 'limit' => 500])->fetchAll(); ?>
    <?php if (!Config::redirectsEnabled()): ?>
        <?php CAdminMessage::ShowMessage(['MESSAGE' => $msg('REDIRECTS_OFF'), 'TYPE' => 'ERROR']); ?>
    <?php endif; ?>
    <?php if (!$redirectRows): ?>
        <p class="opg-muted"><?= $msg('REDIRECTS_EMPTY') ?></p>
    <?php else: ?>
        <table class="adm-list-table opg-table">
            <?php $head([$msg('COL_FROM'), $msg('COL_TO'), $msg('COL_KIND'), $msg('COL_KEY'), $msg('COL_TIME')]); ?>
            <tbody>
            <?php foreach ($redirectRows as $row): ?>
                <tr class="adm-list-table-row">
                    <td class="adm-list-table-cell"><?= htmlspecialcharsbx((string) $row['FROM_PATH']) ?></td>
                    <td class="adm-list-table-cell"><a href="<?= htmlspecialcharsbx((string) $row['TO_PATH']) ?>" target="_blank" rel="noopener"><?= htmlspecialcharsbx((string) $row['TO_PATH']) ?></a></td>
                    <td class="adm-list-table-cell"><?= (int) $row['SECTION_ID'] > 0 ? $msg('KIND_SECTION', ['#ID#' => (int) $row['SECTION_ID']]) : $msg('KIND_EXACT') ?></td>
                    <td class="adm-list-table-cell"><?= (int) $row['KEY_ID'] > 0 ? htmlspecialcharsbx($keys[(int) $row['KEY_ID']] ?? '№ ' . (int) $row['KEY_ID']) : '<span class="opg-muted">' . $msg('BY_HUMAN') . '</span>' ?></td>
                    <td class="adm-list-table-cell" style="white-space: nowrap"><?= htmlspecialcharsbx((string) $row['CREATED_AT']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
    <?= BeginNote() ?><?= $msg('REDIRECTS_NOTE') ?><?= EndNote() ?>
<?php elseif ($view === 'seo'): ?>
    <?php $seoRows = SeoTable::getList(['order' => ['PATH' => 'ASC'], 'limit' => 500])->fetchAll(); ?>
    <?php if (!$seoRows): ?>
        <p class="opg-muted"><?= $msg('SEO_EMPTY') ?></p>
    <?php else: ?>
        <table class="adm-list-table opg-table">
            <?php $head([$msg('COL_URL'), 'Title', 'Description', 'H1', 'Canonical', $msg('COL_KEY'), $msg('COL_TIME')]); ?>
            <tbody>
            <?php foreach ($seoRows as $row): ?>
                <tr class="adm-list-table-row">
                    <td class="adm-list-table-cell"><a href="<?= htmlspecialcharsbx('/' . ltrim((string) $row['PATH'], '/')) ?>" target="_blank" rel="noopener"><?= htmlspecialcharsbx((string) $row['PATH']) ?></a></td>
                    <td class="adm-list-table-cell"><?= htmlspecialcharsbx((string) $row['TITLE']) ?></td>
                    <td class="adm-list-table-cell"><?= htmlspecialcharsbx((string) $row['DESCRIPTION']) ?></td>
                    <td class="adm-list-table-cell"><?= htmlspecialcharsbx((string) $row['H1']) ?></td>
                    <td class="adm-list-table-cell"><?= htmlspecialcharsbx((string) $row['CANONICAL']) ?></td>
                    <td class="adm-list-table-cell"><?= (int) $row['KEY_ID'] > 0 ? htmlspecialcharsbx($keys[(int) $row['KEY_ID']] ?? '№ ' . (int) $row['KEY_ID']) : '<span class="opg-muted">' . $msg('BY_HUMAN') . '</span>' ?></td>
                    <td class="adm-list-table-cell" style="white-space: nowrap"><?= htmlspecialcharsbx((string) $row['UPDATED_AT']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
    <?= BeginNote() ?><?= $msg('SEO_NOTE') ?><?= EndNote() ?>
<?php elseif ($view === 'drafts'): ?>
    <?php
    $drafts = DraftTable::getList(['order' => ['ID' => 'DESC'], 'limit' => 200])->fetchAll();
    $shown = 0;
    ?>
    <table class="adm-list-table opg-table">
        <?php $head([$msg('COL_PAGE'), $msg('COL_TYPE'), $msg('COL_KEY'), $msg('COL_CREATED'), '']); ?>
        <tbody>
        <?php foreach ($drafts as $draft):
            $element = Reader::element((int) $draft['ELEMENT_ID']);
            if (!$element || $element['ACTIVE']) {
                continue; // страницу удалили или уже опубликовали в админке
            }
            $shown++;
            ?>
            <tr class="adm-list-table-row">
                <td class="adm-list-table-cell"><a href="<?= htmlspecialcharsbx($elementUrl($element['IBLOCK_ID'], $element['ID'])) ?>"><?= htmlspecialcharsbx($element['VALUES']['NAME']) ?></a><br><span class="opg-muted"><?= htmlspecialcharsbx($element['URL']) ?></span></td>
                <td class="adm-list-table-cell"><?= htmlspecialcharsbx((string) ($iblocks[$element['IBLOCK_ID']]['NAME'] ?? '')) ?></td>
                <td class="adm-list-table-cell"><?= htmlspecialcharsbx($keys[(int) $draft['KEY_ID']] ?? '') ?></td>
                <td class="adm-list-table-cell"><?= htmlspecialcharsbx((string) $draft['CREATED_AT']) ?></td>
                <td class="adm-list-table-cell">
                    <form method="post" action="<?= htmlspecialcharsbx($pageUrl . '&view=drafts') ?>">
                        <?= bitrix_sessid_post() ?>
                        <button type="submit" name="publish" value="<?= (int) $element['ID'] ?>" class="adm-btn-save"<?= $right < 'W' ? ' disabled' : '' ?>><?= $msg('PUBLISH') ?></button>
                    </form>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php if ($shown === 0): ?>
        <p class="opg-muted"><?= $msg('DRAFTS_EMPTY') ?></p>
    <?php endif; ?>
    <?= BeginNote() ?><?= $msg('DRAFTS_NOTE') ?><?= EndNote() ?>
<?php else: ?>
    <form method="get" action="regiomedia_agentgate_log.php" class="opg-filter">
        <input type="hidden" name="lang" value="<?= LANGUAGE_ID ?>">
        <label><?= $msg('F_KEY') ?>:
            <select name="key">
                <option value="0"><?= $msg('F_ALL') ?></option>
                <?php foreach ($keys as $id => $name): ?>
                    <option value="<?= $id ?>"<?= $id === $keyId ? ' selected' : '' ?>><?= htmlspecialcharsbx($name) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label><input type="checkbox" name="writes" value="Y"<?= $onlyWrites ? ' checked' : '' ?>> <?= $msg('F_WRITES') ?></label>
        <input type="submit" value="<?= $msg('F_SHOW') ?>" class="adm-btn">
    </form>
    <?php
    $filter = [];
    if ($keyId > 0) {
        $filter['=KEY_ID'] = $keyId;
    }
    if ($onlyWrites) {
        $filter['=WRITE'] = 'Y';
    }
    $rows = LogTable::getList(['filter' => $filter, 'order' => ['ID' => 'DESC'], 'limit' => $perPage + 1, 'offset' => ($page - 1) * $perPage])->fetchAll();
    $more = count($rows) > $perPage;
    $rows = array_slice($rows, 0, $perPage);
    $query = '&key=' . $keyId . ($onlyWrites ? '&writes=Y' : '');
    ?>
    <?php if (!$rows): ?>
        <p class="opg-muted"><?= $msg('LOG_EMPTY') ?></p>
    <?php else: ?>
        <table class="adm-list-table opg-table">
            <?php $head([$msg('COL_TIME'), $msg('COL_KEY'), $msg('COL_TOOL'), $msg('COL_RESULT'), $msg('COL_PAGE'), $msg('COL_WHAT'), $msg('COL_FROM'), '']); ?>
            <tbody>
            <?php foreach ($rows as $row): ?>
                <tr class="adm-list-table-row">
                    <td class="adm-list-table-cell" style="white-space: nowrap"><?= htmlspecialcharsbx((string) $row['CREATED_AT']) ?></td>
                    <td class="adm-list-table-cell"><?= (int) $row['KEY_ID'] > 0 ? htmlspecialcharsbx($keys[(int) $row['KEY_ID']] ?? '№ ' . (int) $row['KEY_ID']) : '<span class="opg-muted">' . $msg('BY_HUMAN') . '</span>' ?></td>
                    <td class="adm-list-table-cell"><?= htmlspecialcharsbx((string) $row['TOOL']) ?></td>
                    <td class="adm-list-table-cell<?= $row['STATUS'] !== LogTable::OK ? ' opg-bad' : '' ?>"><?= $msg('STATUS_' . mb_strtoupper((string) $row['STATUS'])) ?></td>
                    <td class="adm-list-table-cell"><?= (int) $row['ELEMENT_ID'] > 0 ? '<a href="' . htmlspecialcharsbx($elementUrl((int) $row['IBLOCK_ID'], (int) $row['ELEMENT_ID'])) . '">№ ' . (int) $row['ELEMENT_ID'] . '</a>' : '' ?></td>
                    <td class="adm-list-table-cell"><?= htmlspecialcharsbx((string) $row['SUMMARY']) ?></td>
                    <td class="adm-list-table-cell opg-muted" style="white-space: nowrap"><?= htmlspecialcharsbx((string) $row['IP']) ?><br><?= (int) $row['MS'] ?> <?= $msg('MS') ?></td>
                    <td class="adm-list-table-cell">
                        <?php if ((int) $row['BACKUP_ID'] > 0 && $row['WRITE'] === 'Y'): ?>
                            <form method="post" action="<?= htmlspecialcharsbx($pageUrl) ?>" onsubmit="return confirm('<?= CUtil::JSEscape($msg('ROLLBACK_CONFIRM')) ?>')">
                                <?= bitrix_sessid_post() ?>
                                <button type="submit" name="rollback" value="<?= (int) $row['BACKUP_ID'] ?>" class="adm-btn"<?= $right < 'W' ? ' disabled' : '' ?>><?= $msg('ROLLBACK') ?></button>
                            </form>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <div class="opg-pages">
            <?php if ($page > 1): ?><a href="<?= htmlspecialcharsbx($pageUrl . $query . '&page=' . ($page - 1)) ?>"><?= $msg('NEWER') ?></a><?php endif; ?>
            <?php if ($more): ?><a href="<?= htmlspecialcharsbx($pageUrl . $query . '&page=' . ($page + 1)) ?>"><?= $msg('OLDER') ?></a><?php endif; ?>
        </div>
    <?php endif; ?>
    <?= BeginNote() ?><?= $msg('LOG_NOTE', ['#LOG#' => Config::logDays(), '#BACKUP#' => Config::backupDays()]) ?><?= EndNote() ?>
<?php endif; ?>
<?php
require $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/epilog_admin.php';
