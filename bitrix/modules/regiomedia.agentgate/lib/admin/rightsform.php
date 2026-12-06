<?php
// © 2026 ООО «Региональные Медиа». regiomedia.agentgate — все права защищены; использование — по лицензионному соглашению Маркетплейса 1С-Битрикс.

namespace Regiomedia\AgentGate\Admin;

use Regiomedia\AgentGate\Access\Key;
use Regiomedia\AgentGate\Content\Schema;

/**
 * Форма прав: одна и та же в карточке ключа и в карточке профиля прав.
 * Адреса и вход по ключу в адресе сюда не входят: они всегда свои у ключа.
 */
final class RightsForm
{
    /**
     * @param callable $msg fn(string $code, array $replace = []): string — тексты страницы ключей
     */
    public static function render(Key $key, callable $msg): void
    {
        $rules = $key->rules();
        $iblocks = Schema::iblocks();
        $levels = [Key::NONE, Key::READ, Key::DRAFT, Key::EDIT, Key::PUBLISH];
        $code = $rules['code'];
        $esc = static fn(string $value): string => htmlspecialcharsbx($value);
        ?>
        <h3><?= $msg('H_CONTENT') ?></h3>
        <p class="opg-muted"><?= $msg('LEVELS_HINT') ?></p>
        <table class="adm-list-table opg-table">
            <thead><tr class="adm-list-table-header">
                <td class="adm-list-table-cell"><div class="adm-list-table-cell-inner"><?= $msg('COL_TYPE') ?></div></td>
                <td class="adm-list-table-cell"><div class="adm-list-table-cell-inner"><?= $msg('COL_LEVEL') ?></div></td>
                <td class="adm-list-table-cell"><div class="adm-list-table-cell-inner"><?= $msg('COL_FIELDS') ?></div></td>
            </tr></thead>
            <tbody>
            <?php foreach ($iblocks as $iblockId => $iblock):
                $level = $key->level($iblockId);
                // пока типу контента права не выданы, предлагаем безопасный набор полей
                $checked = array_flip($level === Key::NONE ? Schema::defaultWritable($iblockId, $iblock['CATALOG']) : $key->writableFields($iblockId));
                ?>
                <tr class="adm-list-table-row">
                    <td class="adm-list-table-cell">
                        <?= $esc($iblock['NAME']) ?> <span class="opg-muted">[<?= $iblockId ?>, <?= $esc($iblock['TYPE']) ?>]</span>
                        <?php if ($iblock['CATALOG']): ?><br><span class="opg-muted"><?= $msg('CATALOG_HINT') ?></span><?php endif; ?>
                    </td>
                    <td class="adm-list-table-cell">
                        <select name="level[<?= $iblockId ?>]">
                            <?php foreach ($levels as $value): ?>
                                <option value="<?= $value ?>"<?= $value === $level ? ' selected' : '' ?>><?= $msg('LEVEL_' . mb_strtoupper($value)) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <br><span class="opg-muted"><?= $msg('SECTIONS') ?>:</span>
                        <select name="sections[<?= $iblockId ?>]">
                            <?php foreach ([Key::NONE, Key::READ, Key::EDIT, Key::STRUCTURE] as $value): ?>
                                <option value="<?= $value ?>"<?= $value === $key->sections($iblockId) ? ' selected' : '' ?>><?= $msg('SECTIONS_' . mb_strtoupper($value)) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </td>
                    <td class="adm-list-table-cell">
                        <details class="opg-fields"<?= $level !== Key::NONE && $level !== Key::READ ? ' open' : '' ?>>
                            <summary><?= $msg('FIELDS_SUMMARY', ['#COUNT#' => count($checked)]) ?></summary>
                            <?php foreach (Schema::fields($iblockId) as $fieldCode => $field): if ($field['readonly']) { continue; } ?>
                                <label><input type="checkbox" name="write[<?= $iblockId ?>][]" value="<?= $esc($fieldCode) ?>"<?= isset($checked[$fieldCode]) ? ' checked' : '' ?>> <?= $esc($field['title']) ?> <span class="opg-muted"><?= $esc($fieldCode) ?></span></label>
                            <?php endforeach; ?>
                        </details>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <p class="opg-muted"><?= $msg('SECTIONS_HINT') ?></p>

        <h3><?= $msg('H_MORE') ?></h3>
        <div class="opg-box">
            <p><label><input type="checkbox" name="seo_urls" value="Y"<?= $rules['seo_urls'] ? ' checked' : '' ?>> <?= $msg('F_SEO_URLS') ?></label><br><span class="opg-muted"><?= $msg('F_SEO_URLS_HINT') ?></span></p>
            <p><label><?= $msg('F_SEO_PREFIXES') ?>:<br><textarea name="seo_prefixes" rows="2" cols="60" placeholder="/catalog/"><?= $esc(implode("\n", $rules['seo_prefixes'])) ?></textarea></label></p>
            <p><label><input type="checkbox" name="media" value="Y"<?= $rules['media'] ? ' checked' : '' ?>> <?= $msg('F_MEDIA') ?></label><br><span class="opg-muted"><?= $msg('F_MEDIA_HINT') ?></span></p>
            <p><label><input type="checkbox" name="redirects" value="Y"<?= $rules['redirects'] ? ' checked' : '' ?>> <?= $msg('F_REDIRECTS') ?></label><br><span class="opg-muted"><?= $msg(\Regiomedia\AgentGate\Config::redirectsEnabled() ? 'F_REDIRECTS_HINT' : 'F_REDIRECTS_OFF') ?></span></p>
            <p><label><?= $msg('F_BATCH') ?>: <input type="text" name="batch_max" size="5" value="<?= (int) $rules['batch_max'] ?>"></label><br><span class="opg-muted"><?= $msg('F_BATCH_HINT') ?></span></p>
            <p><label><input type="checkbox" name="yandex" value="Y"<?= $rules['yandex'] ? ' checked' : '' ?>> <?= $msg('F_YANDEX') ?></label><br><span class="opg-muted"><?= $msg(\Regiomedia\AgentGate\Yandex\Connection::connected() ? 'F_YANDEX_HINT' : 'F_YANDEX_OFF', ['#URL#' => 'regiomedia_agentgate_yandex.php?lang=' . LANGUAGE_ID]) ?></span></p>
            <p><label><input type="checkbox" name="recrawl" value="Y"<?= $rules['recrawl'] ? ' checked' : '' ?>> <?= $msg('F_RECRAWL') ?></label><br><span class="opg-muted"><?= $msg('F_RECRAWL_HINT') ?></span></p>
            <p><label><?= $msg('F_INCLUDES') ?>:
                <select name="includes">
                    <?php foreach (['none', 'read', 'edit'] as $level): ?>
                        <option value="<?= $level ?>"<?= $rules['includes'] === $level ? ' selected' : '' ?>><?= $msg('INCLUDES_' . mb_strtoupper($level)) ?></option>
                    <?php endforeach; ?>
                </select></label><br><span class="opg-muted"><?= $msg('F_INCLUDES_HINT', ['#DIRS#' => $esc(implode(', ', array_map(static fn($d) => '/' . $d . '/', \Regiomedia\AgentGate\Content\Includes::dirs())))]) ?></span></p>
            <p><label><?= $msg('F_PAGES') ?>:
                <select name="pages">
                    <?php foreach (['none', 'read', 'edit'] as $level): ?>
                        <option value="<?= $level ?>"<?= $rules['pages'] === $level ? ' selected' : '' ?>><?= $msg('INCLUDES_' . mb_strtoupper($level)) ?></option>
                    <?php endforeach; ?>
                </select></label><br><span class="opg-muted"><?php $pageDirs = \Regiomedia\AgentGate\Content\Includes::dirs(\Regiomedia\AgentGate\Content\Includes::PAGE); ?><?= $pageDirs ? $msg('F_PAGES_HINT', ['#DIRS#' => $esc(implode(', ', array_map(static fn($d) => '/' . $d . '/', $pageDirs)))]) : $msg('F_PAGES_OFF') ?></span></p>
            <p><label><?= $msg('F_MAIL') ?>:
                <select name="mail">
                    <?php foreach (['none', 'read', 'edit'] as $level): ?>
                        <option value="<?= $level ?>"<?= $rules['mail'] === $level ? ' selected' : '' ?>><?= $msg('INCLUDES_' . mb_strtoupper($level)) ?></option>
                    <?php endforeach; ?>
                </select></label><br><span class="opg-muted"><?= $msg('F_MAIL_HINT') ?></span></p>
            <p><label><?= $msg('F_FORMS') ?>:
                <select name="forms">
                    <?php foreach (['none', 'read', 'edit'] as $level): ?>
                        <option value="<?= $level ?>"<?= $rules['forms'] === $level ? ' selected' : '' ?>><?= $msg('INCLUDES_' . mb_strtoupper($level)) ?></option>
                    <?php endforeach; ?>
                </select></label><br><span class="opg-muted"><?= $msg('F_FORMS_HINT') ?></span></p>
            <p><label><input type="checkbox" name="sitemap" value="Y"<?= $rules['sitemap'] ? ' checked' : '' ?>> <?= $msg('F_SITEMAP') ?></label><br><span class="opg-muted"><?= $msg('F_SITEMAP_HINT') ?></span></p>
            <p><label><input type="checkbox" name="cache" value="Y"<?= $rules['cache'] ? ' checked' : '' ?>> <?= $msg('F_CACHE') ?></label><br><span class="opg-muted"><?= $msg('F_CACHE_HINT') ?></span></p>
            <p><label><input type="checkbox" name="diagnostics" value="Y"<?= $rules['diagnostics'] ? ' checked' : '' ?>> <?= $msg('F_DIAGNOSTICS') ?></label><br><span class="opg-muted"><?= $msg('F_DIAGNOSTICS_HINT') ?></span></p>
        </div>

        <h3><?= $msg('H_SHOP') ?></h3>
        <div class="opg-box">
            <p class="opg-muted"><?= $msg('SHOP_HINT') ?></p>
            <p><label><input type="checkbox" name="catalog" value="Y"<?= $rules['catalog'] ? ' checked' : '' ?>> <?= $msg('F_CATALOG') ?></label><br><span class="opg-muted"><?= $msg('F_CATALOG_HINT') ?></span></p>
            <p><label><input type="checkbox" name="sales" value="Y"<?= $rules['sales'] ? ' checked' : '' ?>> <?= $msg('F_SALES') ?></label><br><span class="opg-muted"><?= $msg('F_SALES_HINT') ?></span></p>
            <p><label><input type="checkbox" name="promo" value="Y"<?= $rules['promo'] ? ' checked' : '' ?>> <?= $msg('F_PROMO') ?></label><br><span class="opg-muted"><?= $msg('F_PROMO_HINT') ?></span></p>
            <p><label><input type="checkbox" name="margin" value="Y"<?= $rules['margin'] ? ' checked' : '' ?>> <?= $msg('F_MARGIN') ?></label><br><span class="opg-muted"><?= $msg('F_MARGIN_HINT') ?></span></p>
            <p><label><input type="checkbox" name="promo_write[on]" value="Y"<?= $rules['promo_write']['on'] ? ' checked' : '' ?>> <?= $msg('F_PROMO_WRITE') ?></label>
                &nbsp; <label><?= $msg('F_PROMO_MAX') ?>: <input type="text" name="promo_write[max_percent]" size="4" value="<?= (int) $rules['promo_write']['max_percent'] ?>"> %</label>
                <br><span class="opg-muted"><?= $msg('F_PROMO_WRITE_HINT') ?></span></p>
            <?php if (\Bitrix\Main\Loader::includeModule('catalog')): ?>
                <p><b><?= $msg('F_PRICES') ?></b><br>
                    <?php foreach (\Regiomedia\AgentGate\Content\Catalog::priceTypes() as $typeId => $type): ?>
                        <label style="margin-right: 14px"><input type="checkbox" name="prices[types][]" value="<?= (int) $typeId ?>"<?= in_array((int) $typeId, $rules['prices']['types'], true) ? ' checked' : '' ?>> <?= $esc((string) ($type['name'] ?? $type['code'])) ?> <span class="opg-muted">[<?= (int) $typeId ?>]</span></label>
                    <?php endforeach; ?>
                    <br><label><?= $msg('F_PRICES_MAX') ?>: <input type="text" name="prices[max_change]" size="4" value="<?= (int) $rules['prices']['max_change'] ?>"> %</label>
                    <br><span class="opg-muted"><?= $msg('F_PRICES_HINT') ?></span></p>
            <?php endif; ?>
        </div>

        <h3><?= $msg('H_CODE') ?></h3>
        <div class="opg-box">
            <p class="opg-muted"><?= $msg('CODE_HINT') ?></p>
            <?php if ($code['legacy_all']): ?><p class="opg-off"><?= $msg('CODE_LEGACY') ?></p><?php endif; ?>
            <p><label><input type="checkbox" name="code[embeds]" value="Y"<?= $code['embeds'] ? ' checked' : '' ?>> <?= $msg('F_EMBEDS') ?></label></p>
            <p><label><?= $msg('F_EMBED_HOSTS') ?>:<br><textarea name="code[embed_hosts]" rows="3" cols="60"><?= $esc(implode("\n", $code['embed_hosts'])) ?></textarea></label></p>
            <p><label><input type="checkbox" name="code[scripts]" value="Y"<?= $code['scripts'] ? ' checked' : '' ?>> <?= $msg('F_SCRIPTS') ?></label></p>
            <p><label><?= $msg('F_SCRIPT_HOSTS') ?>:<br><textarea name="code[script_hosts]" rows="2" cols="60" placeholder="api-maps.yandex.ru"><?= $esc(implode("\n", $code['script_hosts'])) ?></textarea></label></p>
            <p><label><input type="checkbox" name="code[inline_js]" value="Y"<?= $code['inline_js'] ? ' checked' : '' ?>> <?= $msg('F_INLINE_JS') ?></label><br><span class="opg-muted"><?= $msg('F_INLINE_JS_HINT') ?></span></p>
            <p><label><input type="checkbox" name="code[forms]" value="Y"<?= $code['forms'] ? ' checked' : '' ?>> <?= $msg('F_FORMS') ?></label></p>
        </div>

        <h3><?= $msg('H_LIMITS') ?></h3>
        <div class="opg-box">
            <p><label><?= $msg('F_WRITES') ?>: <input type="text" name="limits[writes_per_day]" size="6" value="<?= (int) $rules['limits']['writes_per_day'] ?>"></label></p>
            <p><label><?= $msg('F_REQUESTS') ?>: <input type="text" name="limits[requests_per_minute]" size="6" value="<?= (int) $rules['limits']['requests_per_minute'] ?>"></label></p>
        </div>
        <?php
    }

    /** Права из отправленной формы, ещё не приведённые к полному виду. */
    public static function fromPost(array $post): array
    {
        $iblocks = Schema::iblocks();
        $lines = static fn(string $text): array => preg_split('/[\s,;]+/', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $code = (array) ($post['code'] ?? []);
        $rules = [
            'iblocks' => [],
            'limits' => (array) ($post['limits'] ?? []),
            'seo_urls' => ($post['seo_urls'] ?? '') === 'Y',
            'seo_prefixes' => $lines((string) ($post['seo_prefixes'] ?? '')),
            'media' => ($post['media'] ?? '') === 'Y',
            'redirects' => ($post['redirects'] ?? '') === 'Y',
            'batch_max' => (int) ($post['batch_max'] ?? 0),
            'yandex' => ($post['yandex'] ?? '') === 'Y',
            'recrawl' => ($post['recrawl'] ?? '') === 'Y',
            'catalog' => ($post['catalog'] ?? '') === 'Y',
            'sales' => ($post['sales'] ?? '') === 'Y',
            'promo' => ($post['promo'] ?? '') === 'Y',
            'promo_write' => ['on' => (($post['promo_write']['on'] ?? '') === 'Y'), 'max_percent' => (int) ($post['promo_write']['max_percent'] ?? 30)],
            'includes' => in_array($post['includes'] ?? '', ['read', 'edit'], true) ? (string) $post['includes'] : 'none',
            'pages' => in_array($post['pages'] ?? '', ['read', 'edit'], true) ? (string) $post['pages'] : 'none',
            'mail' => in_array($post['mail'] ?? '', ['read', 'edit'], true) ? (string) $post['mail'] : 'none',
            'cache' => ($post['cache'] ?? '') === 'Y',
            'forms' => in_array($post['forms'] ?? '', ['read', 'edit'], true) ? (string) $post['forms'] : 'none',
            'sitemap' => ($post['sitemap'] ?? '') === 'Y',
            'diagnostics' => ($post['diagnostics'] ?? '') === 'Y',
            'prices' => ['types' => array_map('intval', (array) ($post['prices']['types'] ?? [])), 'max_change' => (int) ($post['prices']['max_change'] ?? 20)],
            'margin' => ($post['margin'] ?? '') === 'Y',
            'code' => [
                'embeds' => ($code['embeds'] ?? '') === 'Y',
                'embed_hosts' => $lines((string) ($code['embed_hosts'] ?? '')),
                'scripts' => ($code['scripts'] ?? '') === 'Y',
                'script_hosts' => $lines((string) ($code['script_hosts'] ?? '')),
                'inline_js' => ($code['inline_js'] ?? '') === 'Y',
                'forms' => ($code['forms'] ?? '') === 'Y',
            ],
        ];
        foreach ((array) ($post['level'] ?? []) as $iblockId => $level) {
            if (isset($iblocks[(int) $iblockId])) {
                $rules['iblocks'][(int) $iblockId] = [
                    'level' => (string) $level,
                    'write' => array_map('strval', (array) ($post['write'][$iblockId] ?? [])),
                    'sections' => (string) ($post['sections'][$iblockId] ?? ''),
                ];
            }
        }
        return $rules;
    }

    /**
     * Готовые наборы прав для нового профиля по типам контента этого сайта.
     *
     * @param string $template read | content | seo
     */
    public static function template(string $template): array
    {
        $rules = ['iblocks' => [], 'limits' => ['writes_per_day' => 200, 'requests_per_minute' => 60]];
        foreach (Schema::iblocks() as $iblockId => $iblock) {
            switch ($template) {
                case 'read':
                    $rules['iblocks'][$iblockId] = ['level' => Key::READ, 'write' => [], 'sections' => Key::READ];
                    break;
                case 'content':
                    $rules['iblocks'][$iblockId] = ['level' => Key::EDIT, 'write' => Schema::defaultWritable($iblockId, $iblock['CATALOG']), 'sections' => Key::EDIT];
                    break;
                case 'seo':
                    $rules['iblocks'][$iblockId] = ['level' => Key::EDIT, 'write' => array_keys(Schema::SEO), 'sections' => Key::EDIT];
                    break;
            }
        }
        if ($template === 'read') {
            $rules += ['yandex' => true, 'catalog' => true, 'sales' => true, 'promo' => true];
        } elseif ($template === 'content') {
            $rules += ['media' => true, 'batch_max' => 20];
        } elseif ($template === 'seo') {
            $rules += ['seo_urls' => true, 'yandex' => true, 'recrawl' => true, 'batch_max' => 100];
        }
        return Key::normalize($rules);
    }
}
