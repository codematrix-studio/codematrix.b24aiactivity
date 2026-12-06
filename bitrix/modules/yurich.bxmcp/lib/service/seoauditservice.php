<?php
namespace Mcp\Gateway\Service;

use Bitrix\Main\Application;
use Bitrix\Main\Config\Option;
use Bitrix\Main\Loader;
use Bitrix\Main\ModuleManager;
use Bitrix\Main\SiteTable;
use Bitrix\Main\SystemException;
use CIBlock;
use CIBlockElement;
use CIBlockSection;

/**
 * What the site knows about itself for two read-only checks the gateway runs from outside:
 *
 * - seo_audit_data: the site's own domains (the crawl never leaves them), whether the site is
 *   closed for maintenance, and products and sections of the open infoblocks whose meta title or
 *   description comes out empty (own value, section or infoblock template — as Bitrix computes it);
 * - privacy_audit_data: personal data agreements of the main module, web forms, and the public
 *   pages and template files that show a form collecting personal data, with whether the
 *   component asks for consent (USER_CONSENT); policy pages found by their address; cookie modules.
 *
 * Only names, paths and yes/no come back: no texts of agreements, no file contents.
 */
class SeoAuditService
{
    private const MODULE_ID = 'yurich.bxmcp';
    private const MAX_IBLOCKS = 5;
    private const MAX_ELEMENTS = 400;
    private const MAX_SECTIONS = 300;
    private const EXAMPLES = 10;
    private const MAX_FILES = 4000;
    private const MAX_FILE_BYTES = 524288;
    private const MAX_DEPTH = 6;

    /** Components that take personal data, and whether Bitrix gives them the consent parameter. */
    private const PD_COMPONENTS = [
        'bitrix:main.feedback' => 'feedback',
        'bitrix:form.result.new' => 'web_form',
        'bitrix:form' => 'web_form',
        'bitrix:iblock.element.add.form' => 'iblock_form',
        'bitrix:sale.order.ajax' => 'order',
        'bitrix:sale.order.full' => 'order',
        'bitrix:main.register' => 'registration',
        'bitrix:system.auth.registration' => 'registration',
        'bitrix:subscribe.form' => 'subscription',
        'bitrix:subscribe.edit' => 'subscription',
        'bitrix:sender.subscribe' => 'subscription',
        'bitrix:catalog.product.subscribe' => 'subscription',
        'bitrix:main.profile' => 'profile',
        'bitrix:sale.basket.basket.oneclick' => 'order',
    ];
    /** Other vendors' components that look like forms: consent is checked by hand there. */
    private const PD_LIKE = '/(feedback|callback|form|order|regist|subscri|request|zayavk|oneclick|one_click|quick_buy|fastorder)/i';
    private const SKIP_DIRS = ['bitrix', 'upload', 'local', 'cgi-bin', 'vendor', 'node_modules', '.git', '.svn', '.idea', 'tmp', 'cache', 'logs', 'backup', 'backups'];
    private const POLICY_WORDS = '/(polit|privacy|policy|konfid|confiden|personal-?data|personalnye|persdan|soglas|agreement|cookie)/i';

    // ----- seo ----------------------------------------------------------------------------------

    public static function seoAuditData(array $params): array
    {
        $out = [
            'sites' => self::sites(),
            'site_closed' => Option::get('main', 'site_stopped', 'N') === 'Y',
            'iblocks' => [],
            'scan_complete' => true,
        ];
        if (!Loader::includeModule('iblock')) {
            $out['note'] = 'Module iblock is not installed: no products or sections to check.';
            return $out;
        }
        $ids = self::openIblocks();
        if (count($ids) > self::MAX_IBLOCKS) {
            $out['scan_complete'] = false;
            $out['iblocks_left_out'] = count($ids) - self::MAX_IBLOCKS;
            $ids = array_slice($ids, 0, self::MAX_IBLOCKS);
        }
        foreach ($ids as $iblockId) {
            $one = self::iblockSeo($iblockId);
            if ($one === null) {
                continue;
            }
            if (!$one['scan_complete']) {
                $out['scan_complete'] = false;
            }
            $out['iblocks'][] = $one;
        }

        return $out;
    }

    /** @return int[] */
    private static function openIblocks(): array
    {
        return array_values(array_filter(
            array_map('intval', explode(',', (string)Option::get(self::MODULE_ID, 'allowed_iblocks', ''))),
            static fn($id) => $id > 0
        ));
    }

    private static function sites(): array
    {
        $sites = [];
        $res = SiteTable::getList(['select' => ['LID', 'SERVER_NAME', 'DIR', 'NAME'], 'filter' => ['=ACTIVE' => 'Y'], 'order' => ['SORT' => 'ASC']]);
        while ($row = $res->fetch()) {
            $domains = [];
            if ((string)$row['SERVER_NAME'] !== '') {
                $domains[] = mb_strtolower((string)$row['SERVER_NAME']);
            }
            if (class_exists('\\Bitrix\\Main\\SiteDomainTable')) {
                $d = \Bitrix\Main\SiteDomainTable::getList(['select' => ['DOMAIN'], 'filter' => ['=LID' => $row['LID']]]);
                while ($x = $d->fetch()) {
                    $domains[] = mb_strtolower((string)$x['DOMAIN']);
                }
            }
            $sites[] = [
                'site_id' => (string)$row['LID'],
                'name' => (string)$row['NAME'],
                'dir' => (string)$row['DIR'],
                'domains' => array_values(array_unique(array_filter($domains))),
            ];
        }

        return $sites;
    }

    private static function iblockSeo(int $iblockId): ?array
    {
        $ib = CIBlock::GetArrayByID($iblockId);
        if (!$ib || ($ib['ACTIVE'] ?? 'N') !== 'Y') {
            return null;
        }
        $hasDetail = trim((string)($ib['DETAIL_PAGE_URL'] ?? '')) !== '';
        $hasSection = trim((string)($ib['SECTION_PAGE_URL'] ?? '')) !== '';
        $one = [
            'iblock_id' => $iblockId,
            'name' => (string)$ib['NAME'],
            'has_pages' => $hasDetail || $hasSection,
            'elements' => ['checked' => 0, 'total_active' => 0, 'no_title' => 0, 'no_description' => 0, 'examples' => []],
            'sections' => ['checked' => 0, 'total_active' => 0, 'no_title' => 0, 'no_description' => 0, 'examples' => []],
            'scan_complete' => true,
        ];
        if (!$one['has_pages']) {
            return $one; // reference infoblocks without pages of their own are not seen by search engines
        }
        if ($hasDetail) {
            $one['elements']['total_active'] = (int)CIBlockElement::GetList([], ['IBLOCK_ID' => $iblockId, 'ACTIVE' => 'Y'], []);
            $res = CIBlockElement::GetList(['ID' => 'ASC'], ['IBLOCK_ID' => $iblockId, 'ACTIVE' => 'Y'], false, ['nTopCount' => self::MAX_ELEMENTS], ['ID', 'IBLOCK_ID', 'NAME', 'CODE', 'XML_ID', 'IBLOCK_SECTION_ID', 'DETAIL_PAGE_URL']);
            while ($row = $res->Fetch()) {
                $one['elements']['checked']++;
                $values = (new \Bitrix\Iblock\InheritedProperty\ElementValues($iblockId, (int)$row['ID']))->getValues();
                self::count($one['elements'], $values, 'ELEMENT_META_TITLE', 'ELEMENT_META_DESCRIPTION', [
                    'id' => (int)$row['ID'],
                    'name' => (string)$row['NAME'],
                    'url' => (string)CIBlock::ReplaceDetailUrl((string)$row['DETAIL_PAGE_URL'], $row, true, 'E'),
                ]);
            }
        }
        if ($hasSection) {
            $one['sections']['total_active'] = (int)CIBlockSection::GetCount(['IBLOCK_ID' => $iblockId, 'ACTIVE' => 'Y']);
            $res = CIBlockSection::GetList(['LEFT_MARGIN' => 'ASC'], ['IBLOCK_ID' => $iblockId, 'ACTIVE' => 'Y'], false, ['ID', 'IBLOCK_ID', 'NAME', 'CODE', 'XML_ID', 'IBLOCK_SECTION_ID', 'SECTION_PAGE_URL'], ['nTopCount' => self::MAX_SECTIONS]);
            while ($row = $res->Fetch()) {
                $one['sections']['checked']++;
                $values = (new \Bitrix\Iblock\InheritedProperty\SectionValues($iblockId, (int)$row['ID']))->getValues();
                self::count($one['sections'], $values, 'SECTION_META_TITLE', 'SECTION_META_DESCRIPTION', [
                    'id' => (int)$row['ID'],
                    'name' => (string)$row['NAME'],
                    'url' => (string)CIBlock::ReplaceSectionUrl((string)$row['SECTION_PAGE_URL'], $row, true, 'S'),
                ]);
            }
        }
        $one['scan_complete'] = $one['elements']['checked'] >= $one['elements']['total_active']
            && $one['sections']['checked'] >= $one['sections']['total_active'];

        return $one;
    }

    private static function count(array &$bucket, array $values, string $titleKey, string $descKey, array $item): void
    {
        $noTitle = trim((string)($values[$titleKey] ?? '')) === '';
        $noDesc = trim((string)($values[$descKey] ?? '')) === '';
        $bucket['no_title'] += $noTitle ? 1 : 0;
        $bucket['no_description'] += $noDesc ? 1 : 0;
        if (($noTitle || $noDesc) && count($bucket['examples']) < self::EXAMPLES) {
            $bucket['examples'][] = $item + ['missing' => array_values(array_filter([$noTitle ? 'title' : null, $noDesc ? 'description' : null]))];
        }
    }

    // ----- 152-FZ -------------------------------------------------------------------------------

    public static function privacyAuditData(array $params): array
    {
        $out = [
            'sites' => self::sites(),
            'agreements' => self::agreements(),
            'web_forms' => self::webForms(),
            'cookie_modules' => self::cookieModules(),
        ];
        $scan = self::scanFiles();

        return $out + $scan;
    }

    private static function agreements(): array
    {
        $class = '\\Bitrix\\Main\\UserConsent\\Internals\\AgreementTable';
        if (!class_exists($class)) {
            return ['available' => false, 'items' => []];
        }
        $items = [];
        try {
            $res = $class::getList(['select' => ['*'], 'order' => ['ID' => 'ASC'], 'limit' => 50]);
            while ($row = $res->fetch()) {
                $items[] = [
                    'id' => (int)$row['ID'],
                    'name' => mb_substr((string)$row['NAME'], 0, 200),
                    'active' => ($row['ACTIVE'] ?? 'N') === 'Y',
                    'has_text' => trim((string)($row['AGREEMENT_TEXT'] ?? '')) !== '' || ($row['TYPE'] ?? '') === 'S',
                    'policy_url' => ($row['USE_URL'] ?? 'N') === 'Y' ? mb_substr((string)($row['URL'] ?? ''), 0, 300) : null,
                ];
            }
        } catch (\Throwable $e) {
            return ['available' => false, 'items' => []];
        }

        return ['available' => true, 'items' => $items];
    }

    private static function webForms(): array
    {
        if (!Loader::includeModule('form')) {
            return ['available' => false, 'items' => []];
        }
        $items = [];
        // names and codes only of the forms the owner opened to the assistant; the rest are counted
        $open = Option::get('yurich.bxmcp', 'allow_forms', 'N') === 'Y'
            ? array_values(array_filter(array_map('intval', explode(',', (string)Option::get('yurich.bxmcp', 'allowed_forms', '')))))
            : [];
        $closed = 0;
        $closedBare = 0;
        $seen = 0;
        $by = 's_sort';
        $order = 'asc';
        $filtered = false;
        $res = \CForm::GetList($by, $order, [], $filtered);
        while ($form = $res->Fetch()) {
            if (++$seen > 200) {
                break;
            }
            $isOpen = in_array((int)$form['ID'], $open, true);
            if ($isOpen && count($items) >= 50) {
                continue;
            }
            $pd = false;
            $consent = false;
            $q = \CFormField::GetList((int)$form['ID'], 'ALL', $by, $order, ['ACTIVE' => 'Y'], $filtered);
            while ($f = $q->Fetch()) {
                $text = mb_strtolower((string)$f['SID'] . ' ' . (string)$f['TITLE']);
                if (preg_match('/(e-?mail|почт|phone|телефон|имя|name|фио|fio|адрес|address)/u', $text)) {
                    $pd = true;
                }
                if (preg_match('/(соглас|персональн|consent|agree|policy|политик)/u', $text)) {
                    $consent = true;
                }
            }
            if (!$isOpen) {
                $closed++;
                $closedBare += ($pd && !$consent) ? 1 : 0;
                continue;
            }
            $items[] = [
                'id' => (int)$form['ID'],
                'sid' => (string)$form['SID'],
                'name' => mb_substr((string)$form['NAME'], 0, 200),
                'asks_personal_data' => $pd,
                'consent_question' => $consent,
            ];
        }

        return ['available' => true, 'items' => $items, 'closed' => $closed, 'closed_without_consent' => $closedBare];
    }

    private static function cookieModules(): array
    {
        $found = [];
        foreach (array_keys(ModuleManager::getInstalledModules()) as $id) {
            if (stripos((string)$id, 'cookie') !== false || stripos((string)$id, 'gdpr') !== false || stripos((string)$id, '152') !== false) {
                $found[] = (string)$id;
            }
        }

        return $found;
    }

    /**
     * Public pages and template files that call form components, and pages whose address looks
     * like a privacy policy. Reads at most MAX_FILES files, each up to MAX_FILE_BYTES.
     */
    private static function scanFiles(): array
    {
        $root = rtrim(Application::getDocumentRoot(), '/');
        $files = [];
        $leftOut = 0;
        self::walk($root, '', 0, $files, $leftOut);
        foreach (self::templateDirs($root) as $dir) {
            self::walk($root, $dir, 0, $files, $leftOut, true);
        }
        $forms = [];
        $policyPages = [];
        foreach ($files as $rel) {
            if (preg_match(self::POLICY_WORDS, $rel) && !str_contains($rel, '/templates/')) {
                $page = preg_replace('~index\.php$~', '', $rel);
                $policyPages[$page] = true;
            }
            $full = $root . $rel;
            if (@filesize($full) > self::MAX_FILE_BYTES) {
                continue;
            }
            $text = (string)@file_get_contents($full);
            if (stripos($text, 'IncludeComponent') === false) {
                continue;
            }
            if (!preg_match_all('~IncludeComponent\s*\(\s*["\']([A-Za-z0-9_.:\-]+)["\']~', $text, $m, PREG_OFFSET_CAPTURE)) {
                continue;
            }
            foreach ($m[1] as $i => [$name, $pos]) {
                $name = strtolower($name);
                $kind = self::PD_COMPONENTS[$name] ?? null;
                $known = $kind !== null;
                if (!$known && !preg_match(self::PD_LIKE, $name)) {
                    continue;
                }
                $end = isset($m[1][$i + 1]) ? $m[1][$i + 1][1] : min(strlen($text), $pos + 8000);
                $call = substr($text, $pos, max(0, $end - $pos));
                $consent = null;
                if (preg_match('~["\']USER_CONSENT["\']\s*=>\s*["\']([YN])["\']~', $call, $c)) {
                    $consent = $c[1] === 'Y';
                }
                $consentId = preg_match('~["\']USER_CONSENT_ID["\']\s*=>\s*["\']?(\d+)~', $call, $c) ? (int)$c[1] : null;
                $forms[] = [
                    'file' => $rel,
                    'page' => str_contains($rel, '/templates/') ? null : preg_replace('~index\.php$~', '', $rel),
                    'component' => $name,
                    'kind' => $kind ?? 'other',
                    'known' => $known,
                    'consent' => $consent,
                    'consent_id' => $consentId,
                ];
                if (count($forms) >= 200) {
                    break 2;
                }
            }
        }

        return [
            'forms_on_pages' => $forms,
            'policy_pages' => array_slice(array_keys($policyPages), 0, 20),
            'files_scanned' => count($files),
            'scan_complete' => $leftOut === 0 && count($forms) < 200,
            'files_left_out' => $leftOut,
        ];
    }

    /** @return string[] template folders relative to the document root, e.g. /local/templates/shop */
    private static function templateDirs(string $root): array
    {
        $dirs = [];
        try {
            $res = \Bitrix\Main\SiteTemplateTable::getList(['select' => ['TEMPLATE'], 'limit' => 50]);
            while ($row = $res->fetch()) {
                $t = (string)$row['TEMPLATE'];
                if (!preg_match('~^[A-Za-z0-9_.\-]+$~', $t)) {
                    continue;
                }
                foreach (['/local/templates/', '/bitrix/templates/'] as $base) {
                    if (is_dir($root . $base . $t)) {
                        $dirs[$base . $t] = true;
                        break;
                    }
                }
            }
        } catch (\Throwable $e) {
            // no template list: the public pages are still scanned
        }

        return array_keys($dirs);
    }

    private static function walk(string $root, string $rel, int $depth, array &$files, int &$leftOut, bool $template = false): void
    {
        if ($depth > self::MAX_DEPTH) {
            return;
        }
        $list = @scandir($root . $rel);
        if ($list === false) {
            return;
        }
        foreach ($list as $name) {
            if ($name === '.' || $name === '..' || $name[0] === '.') {
                continue;
            }
            $path = $rel . '/' . $name;
            if (is_link($root . $path)) {
                continue;
            }
            if (is_dir($root . $path)) {
                if ($depth === 0 && !$template && in_array(strtolower($name), self::SKIP_DIRS, true)) {
                    continue;
                }
                if ($template && in_array(strtolower($name), ['components', 'images', 'img', 'css', 'js', 'fonts', 'lang'], true)) {
                    continue;
                }
                self::walk($root, $path, $depth + 1, $files, $leftOut, $template);
                continue;
            }
            if (strtolower(pathinfo($name, PATHINFO_EXTENSION)) !== 'php') {
                continue;
            }
            if (count($files) >= self::MAX_FILES) {
                $leftOut++;
                continue;
            }
            $files[] = $path;
        }
    }
}
