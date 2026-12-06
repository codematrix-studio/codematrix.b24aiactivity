<?php
// © 2026 ООО «Региональные Медиа». regiomedia.agentgate — все права защищены; использование — по лицензионному соглашению Маркетплейса 1С-Битрикс.

use Bitrix\Main\Config\Option;
use Bitrix\Main\Loader;
use Bitrix\Main\Localization\Loc;
use Regiomedia\AgentGate\Config;
use Regiomedia\AgentGate\Content\Blocks;
use Regiomedia\AgentGate\Content\Schema;
use Regiomedia\AgentGate\Model\BlockTable;
use Regiomedia\AgentGate\Content\Style;

require_once $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/prolog_admin_before.php';

/** @global CMain $APPLICATION */
Loc::loadMessages(__FILE__);

$right = $APPLICATION->GetGroupRight('regiomedia.agentgate');
if ($right < 'R') {
    $APPLICATION->AuthForm(Loc::getMessage('ACCESS_DENIED'));
}
Loader::includeModule('regiomedia.agentgate');
Loader::includeModule('iblock');

$msg = static fn(string $code, array $replace = []): string => (string) Loc::getMessage('OVERPLAN_AG_STYLE_' . $code, $replace);
$pageUrl = 'regiomedia_agentgate_style.php?lang=' . LANGUAGE_ID;
$canWrite = $right >= 'W';
$module = Config::MODULE_ID;
$iblocks = Schema::iblocks();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$canWrite || !check_bitrix_sessid()) {
        LocalRedirect($pageUrl . '&denied=Y');
    }
    if (isset($_POST['blocks_find']) || isset($_POST['blocks_save'])) {
        Option::set($module, 'blocks_pages', mb_substr(trim((string) ($_POST['blocks_pages'] ?? '')), 0, 2000));
        $familyChoice = (string) ($_POST['blocks_family'] ?? 'auto');
        Option::set($module, 'blocks_family', in_array($familyChoice, array_merge(['auto', 'none'], array_keys(Blocks::FAMILIES)), true) ? $familyChoice : 'auto');
        foreach (Blocks::list(false) as $row) {
            $id = (int) $row['ID'];
            if (!isset($_POST['block_seen'][$id])) {
                continue;
            }
            if (($_POST['block_delete'][$id] ?? '') === 'Y') {
                BlockTable::delete($id);
                continue;
            }
            BlockTable::update($id, [
                'ALLOWED' => ($_POST['block_allowed'][$id] ?? '') === 'Y' ? 'Y' : 'N',
                'NOTE' => mb_substr(trim((string) ($_POST['block_note'][$id] ?? '')), 0, 1000),
            ]);
        }
        if (isset($_POST['blocks_find'])) {
            $report = Blocks::discover();
            LocalRedirect($pageUrl . '&found=' . (int) $report['total'] . '&from=' . urlencode(implode(',', array_keys($report['pages']))) . '&bundle=' . (int) $report['bundle'] . '&texts=' . (int) $report['texts'] . '#blocks');
        }
        LocalRedirect($pageUrl . '&saved=Y#blocks');
    } elseif (isset($_POST['refresh'])) {
        Style::flush();
    } elseif (isset($_POST['use_suggested'])) {
        $analyses = array_map(static fn(int $id) => Style::analyze($id), array_keys($iblocks));
        Option::set($module, 'style_profile', (string) json_encode(Style::suggest($analyses)));
        Option::set($module, 'style_preset', 'custom');
    } elseif (isset($_POST['save'])) {
        $preset = (string) ($_POST['style_preset'] ?? 'none');
        Option::set($module, 'style_preset', in_array($preset, ['none', 'aspro', 'bootstrap', 'custom'], true) ? $preset : 'none');
        $profile = [];
        foreach (Style::TAGS as $tag) {
            $profile[$tag] = ['class' => (string) ($_POST['class'][$tag] ?? ''), 'wrap' => (string) ($_POST['wrap'][$tag] ?? '')];
        }
        Option::set($module, 'style_profile', (string) json_encode(Style::cleanProfile($profile)));
        foreach (['style_tone' => 4000, 'site_rules' => 4000, 'style_stop' => 4000] as $name => $max) {
            Option::set($module, $name, mb_substr(trim((string) ($_POST[$name] ?? '')), 0, $max));
        }
        Option::set($module, 'style_stop_block', ($_POST['style_stop_block'] ?? '') === 'Y' ? 'Y' : 'N');
    }
    LocalRedirect($pageUrl . '&saved=Y');
}

$APPLICATION->SetTitle($msg('TITLE'));
require $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/prolog_admin_after.php';

if (isset($_GET['found'])) {
    CAdminMessage::ShowMessage(['MESSAGE' => $msg('BLOCKS_FOUND', ['#N#' => (int) $_GET['found'], '#PAGES#' => htmlspecialcharsbx((string) ($_GET['from'] ?? '')) ?: '—', '#BUNDLE#' => (int) ($_GET['bundle'] ?? 0), '#TEXTS#' => (int) ($_GET['texts'] ?? 0)]), 'TYPE' => 'OK']);
} elseif (($_GET['saved'] ?? '') === 'Y') {
    CAdminMessage::ShowMessage(['MESSAGE' => $msg('SAVED'), 'TYPE' => 'OK']);
} elseif (($_GET['denied'] ?? '') === 'Y') {
    CAdminMessage::ShowMessage(['MESSAGE' => $msg('DENIED'), 'TYPE' => 'ERROR']);
}

$analyses = [];
foreach (array_keys($iblocks) as $iblockId) {
    $analyses[$iblockId] = Style::analyze($iblockId);
}
$suggested = Style::suggest($analyses);
$preset = Config::get('style_preset', 'none');
$custom = json_decode(Config::get('style_profile', '[]'), true) ?: [];
$active = Style::profile();
$esc = static fn(string $value): string => htmlspecialcharsbx($value);
?>
<style>
    .opg-box { max-width: 1000px; margin: 0 0 18px; padding: 14px 20px; background: #fff; border: 1px solid #d5dde0; border-radius: 4px; }
    .opg-muted { color: #7b8691; }
    .opg-table td { padding: 7px 10px; vertical-align: top; }
    .opg-box pre { max-height: 360px; overflow: auto; margin: 8px 0; padding: 10px 12px; background: #f5f7f8; border: 1px solid #e0e6e9; border-radius: 4px; white-space: pre-wrap; }
    .opg-tags span { display: inline-block; margin: 2px 6px 2px 0; padding: 1px 8px; background: #eef2f4; border-radius: 9px; }
</style>

<p class="opg-box"><?= $msg('INTRO') ?></p>

<form method="post" action="<?= $esc($pageUrl) ?>">
    <?= bitrix_sessid_post() ?>

    <h3><?= $msg('H_OWNER') ?></h3>
    <div class="opg-box">
        <p><label><b><?= $msg('F_TONE') ?></b><br><textarea name="style_tone" rows="4" cols="100" placeholder="<?= $msg('F_TONE_PLACEHOLDER') ?>"><?= $esc(Config::get('style_tone')) ?></textarea></label></p>
        <p><label><b><?= $msg('F_RULES') ?></b><br><textarea name="site_rules" rows="4" cols="100"><?= $esc(Config::siteRules()) ?></textarea></label><br><span class="opg-muted"><?= $msg('F_RULES_HINT') ?></span></p>
        <p><label><b><?= $msg('F_STOP') ?></b><br><textarea name="style_stop" rows="6" cols="60"><?= $esc(Config::get('style_stop', Style::DEFAULT_STOP)) ?></textarea></label><br><span class="opg-muted"><?= $msg('F_STOP_HINT') ?></span></p>
        <p><label><input type="checkbox" name="style_stop_block" value="Y"<?= Style::stopBlocks() ? ' checked' : '' ?>> <?= $msg('F_STOP_BLOCK') ?></label></p>
    </div>

    <h3><?= $msg('H_LAYOUT') ?></h3>
    <div class="opg-box">
        <p class="opg-muted"><?= $msg('LAYOUT_HINT') ?></p>
        <p>
            <?php foreach (['none', 'aspro', 'bootstrap', 'custom'] as $value): ?>
                <label style="margin-right: 16px"><input type="radio" name="style_preset" value="<?= $value ?>"<?= $preset === $value ? ' checked' : '' ?>> <?= $msg('PRESET_' . mb_strtoupper($value)) ?></label>
            <?php endforeach; ?>
        </p>
        <table class="adm-list-table opg-table">
            <thead><tr class="adm-list-table-header">
                <?php foreach (['COL_TAG', 'COL_CLASS', 'COL_WRAP', 'COL_ACTIVE', 'COL_SUGGESTED'] as $col): ?>
                    <td class="adm-list-table-cell"><div class="adm-list-table-cell-inner"><?= $msg($col) ?></div></td>
                <?php endforeach; ?>
            </tr></thead>
            <tbody>
            <?php foreach (Style::TAGS as $tag): ?>
                <tr class="adm-list-table-row">
                    <td class="adm-list-table-cell"><code>&lt;<?= $tag ?>&gt;</code></td>
                    <td class="adm-list-table-cell"><input type="text" name="class[<?= $tag ?>]" size="30" value="<?= $esc((string) ($custom[$tag]['class'] ?? '')) ?>"></td>
                    <td class="adm-list-table-cell"><input type="text" name="wrap[<?= $tag ?>]" size="24" value="<?= $esc((string) ($custom[$tag]['wrap'] ?? '')) ?>"></td>
                    <td class="adm-list-table-cell"><?= isset($active[$tag]) ? $esc(trim($active[$tag]['class'] . ($active[$tag]['wrap'] !== '' ? ' в div.' . str_replace(' ', '.', $active[$tag]['wrap']) : ''))) : '<span class="opg-muted">—</span>' ?></td>
                    <td class="adm-list-table-cell opg-muted"><?= isset($suggested[$tag]) ? $esc(trim($suggested[$tag]['class'] . ($suggested[$tag]['wrap'] !== '' ? ' в div.' . str_replace(' ', '.', $suggested[$tag]['wrap']) : ''))) : '—' ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <p class="opg-muted"><?= $msg('CUSTOM_HINT') ?></p>
    </div>

    <p>
        <input type="submit" name="save" value="<?= $msg('SAVE') ?>" class="adm-btn-save"<?= $canWrite ? '' : ' disabled' ?>>
        <input type="submit" name="use_suggested" value="<?= $msg('USE_SUGGESTED') ?>"<?= $canWrite && $suggested ? '' : ' disabled' ?>>
        <input type="submit" name="refresh" value="<?= $msg('REFRESH') ?>"<?= $canWrite ? '' : ' disabled' ?>>
    </p>
</form>

<h3 id="blocks"><?= $msg('H_BLOCKS') ?></h3>
<?php
$family = Blocks::family();
try {
    $blocks = Blocks::list(false);
} catch (\Throwable $e) {
    $blocks = null;
}
?>
<form method="post" action="<?= $esc($pageUrl) ?>#blocks">
    <?= bitrix_sessid_post() ?>
    <div class="opg-box">
        <p class="opg-muted"><?= $msg('BLOCKS_HINT') ?></p>
        <p><?= $msg('BLOCKS_THEME', ['#TEMPLATE#' => $esc(Blocks::template() ?: '—'), '#FAMILY#' => $family !== '' ? $msg('FAMILY_' . mb_strtoupper($family)) : $msg('FAMILY_NONE')]) ?></p>
        <p><label><?= $msg('F_BLOCKS_FAMILY') ?>:
            <select name="blocks_family">
                <?php foreach (array_merge(['auto'], array_keys(Blocks::FAMILIES), ['none']) as $value): ?>
                    <option value="<?= $value ?>"<?= Config::get('blocks_family', 'auto') === $value ? ' selected' : '' ?>><?= $msg('FAMILY_' . mb_strtoupper($value)) ?></option>
                <?php endforeach; ?>
            </select></label></p>
        <p><label><b><?= $msg('F_BLOCKS_PAGES') ?></b><br><textarea name="blocks_pages" rows="2" cols="80" placeholder="/info/oformlenie/"><?= $esc(Config::get('blocks_pages')) ?></textarea></label><br><span class="opg-muted"><?= $msg('F_BLOCKS_PAGES_HINT', ['#LIST#' => $esc(implode(', ', Blocks::KNOWN_PAGES))]) ?></span></p>
        <p><input type="submit" name="blocks_find" value="<?= $msg('BLOCKS_FIND') ?>" class="adm-btn-save"<?= $canWrite ? '' : ' disabled' ?>></p>
    </div>
    <?php if ($blocks === null): ?>
        <?php CAdminMessage::ShowMessage(['MESSAGE' => $msg('BLOCKS_NO_TABLE'), 'TYPE' => 'ERROR']); ?>
    <?php elseif (!$blocks): ?>
        <p class="opg-muted"><?= $msg('BLOCKS_EMPTY') ?></p>
    <?php else: ?>
        <table class="adm-list-table opg-table">
            <thead><tr class="adm-list-table-header">
                <?php foreach (['COL_ALLOWED', 'COL_BLOCK', 'COL_WHEN', 'COL_DELETE'] as $col): ?>
                    <td class="adm-list-table-cell"><div class="adm-list-table-cell-inner"><?= $msg($col) ?></div></td>
                <?php endforeach; ?>
            </tr></thead>
            <tbody>
            <?php foreach ($blocks as $block): $id = (int) $block['ID']; ?>
                <tr class="adm-list-table-row">
                    <td class="adm-list-table-cell"><input type="hidden" name="block_seen[<?= $id ?>]" value="Y"><input type="checkbox" name="block_allowed[<?= $id ?>]" value="Y"<?= $block['ALLOWED'] === 'Y' ? ' checked' : '' ?>></td>
                    <td class="adm-list-table-cell">
                        <b><?= $esc((string) $block['NAME']) ?></b>
                        <br><span class="opg-muted"><?= $msg('SOURCE_' . mb_strtoupper((string) $block['SOURCE'])) ?><?= $block['FROM_URL'] !== '' ? ': ' . $esc((string) $block['FROM_URL']) : '' ?><?= $block['SCRIPTS'] === 'Y' ? ' · ' . $msg('NEEDS_SCRIPTS') : '' ?></span>
                        <details><summary class="opg-muted"><?= $msg('SAMPLE') ?></summary><pre><?= $esc((string) $block['HTML']) ?></pre></details>
                    </td>
                    <td class="adm-list-table-cell"><textarea name="block_note[<?= $id ?>]" rows="2" cols="50"><?= $esc((string) $block['NOTE']) ?></textarea></td>
                    <td class="adm-list-table-cell"><input type="checkbox" name="block_delete[<?= $id ?>]" value="Y"></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <p><input type="submit" name="blocks_save" value="<?= $msg('BLOCKS_SAVE') ?>" class="adm-btn-save"<?= $canWrite ? '' : ' disabled' ?>></p>
    <?php endif; ?>
</form>

<h3><?= $msg('H_TEXTS') ?></h3>
<?php foreach ($analyses as $iblockId => $a): ?>
    <div class="opg-box">
        <b><?= $esc($iblocks[$iblockId]['NAME']) ?></b> <span class="opg-muted">[<?= $iblockId ?>] — <?= $msg('ANALYZED', ['#N#' => $a['pages'], '#DATE#' => $a['computed']]) ?></span>
        <?php if ($a['pages'] > 0): ?>
            <p><?= $msg('LENGTH', ['#MIN#' => $a['chars']['min'], '#MEDIAN#' => $a['chars']['median'], '#MAX#' => $a['chars']['max']]) ?>
                <?= $a['style_pages'] > 0 ? ' ' . $msg('INLINE_STYLE', ['#N#' => $a['style_pages']]) : '' ?></p>
            <div class="opg-tags"><?php foreach (array_slice($a['tag_pages'], 0, 18, true) as $tag => $count): ?><span><?= $esc($tag) ?> — <?= (int) $count ?></span><?php endforeach; ?></div>
            <?php if ($a['classes']): ?>
                <details><summary class="opg-muted"><?= $msg('CLASSES') ?></summary>
                    <?php foreach ($a['classes'] as $tag => $list): ?>
                        <div><code><?= $esc($tag) ?></code>: <?= $esc(implode(' | ', array_keys($list))) ?></div>
                    <?php endforeach; ?>
                </details>
            <?php endif; ?>
            <p class="opg-muted"><?= $msg('EXAMPLES') ?>:
                <?php foreach ($a['examples'] as $example): ?>
                    <a href="<?= $esc($example['url']) ?>" target="_blank"><?= $esc($example['name']) ?></a> (<?= (int) $example['chars'] ?>)&nbsp;
                <?php endforeach; ?>
            </p>
        <?php endif; ?>
    </div>
<?php endforeach; ?>

<h3><?= $msg('H_PREVIEW') ?></h3>
<div class="opg-box">
    <p class="opg-muted"><?= $msg('PREVIEW_HINT') ?></p>
    <pre><?= $esc((string) json_encode(Style::brief(array_keys($iblocks)), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?></pre>
</div>
<?php
require $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/epilog_admin.php';
