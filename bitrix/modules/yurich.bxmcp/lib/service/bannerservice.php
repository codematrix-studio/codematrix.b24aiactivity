<?php
namespace Mcp\Gateway\Service;

use Bitrix\Main\Config\Option;
use Bitrix\Main\Loader;
use Bitrix\Main\SystemException;

/**
 * Banners of the "Реклама, баннеры" module (advertising): contracts, banner types (places on the
 * pages) and banners with their period, shows and clicks; a banner can be switched on or off and
 * its period changed. Nothing else of a banner is touched: pictures, code, links and targeting
 * stay as the owner made them in the administrative part.
 *
 * Closed by default (option allow_banners). Every change is a preview unless dry_run=false, and
 * returns an undo block with the previous activity and period of each banner.
 */
class BannerService
{
    private const MODULE_ID = 'yurich.bxmcp';
    private const MAX_PAGE = 100;
    private const MAX_IDS = 50;

    private static function gate(): void
    {
        if (Option::get(self::MODULE_ID, 'allow_banners', 'N') !== 'Y') {
            throw new SystemException(
                'Banners are disabled. The site administrator can enable them in the settings of the yurich.bxmcp module (tab "Access", "Banners").'
            );
        }
        if (!Loader::includeModule('advertising')) {
            throw new SystemException('Module advertising (banners) is not installed on this site.');
        }
    }

    private static function iso($value): ?string
    {
        $value = trim((string)$value);
        if ($value === '') {
            return null;
        }
        $ts = MakeTimeStamp($value);

        return $ts ? date('Y-m-d H:i', $ts) : null;
    }

    /** 'YYYY-MM-DD' or 'YYYY-MM-DD HH:MM' => a timestamp; '' => 0 (no limit); null => keep. */
    private static function parseDate($value, string $name, bool $endOfDay): ?int
    {
        if ($value === null) {
            return null;
        }
        $value = is_scalar($value) && !is_bool($value) ? trim((string)$value) : '#';
        if ($value === '') {
            return 0;
        }
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}):(\d{2}))?$/', $value, $m) || !checkdate((int)$m[2], (int)$m[3], (int)$m[1])) {
            throw new SystemException("'{$name}' must be a date like 2026-12-31 or 2026-12-31 18:00, or an empty string for no limit.");
        }
        $h = isset($m[4]) ? (int)$m[4] : ($endOfDay ? 23 : 0);
        $i = isset($m[5]) ? (int)$m[5] : ($endOfDay ? 59 : 0);
        if ($h > 23 || $i > 59) {
            throw new SystemException("'{$name}': wrong time.");
        }

        return mktime($h, $i, $endOfDay && !isset($m[4]) ? 59 : 0, (int)$m[2], (int)$m[3], (int)$m[1]);
    }

    /** What a banner shows: its name, and for a slider (template banner) the headings and links of slides. */
    private static function slides(array $b): array
    {
        $out = [];
        $tpl = (string)($b['TEMPLATE'] ?? '');
        if ($tpl !== '') {
            $data = @unserialize($tpl, ['allowed_classes' => false]);
            foreach ((is_array($data['PROPS'] ?? null) ? $data['PROPS'] : []) as $slide) {
                if (!is_array($slide)) {
                    continue;
                }
                $out[] = array_filter([
                    'heading' => trim(strip_tags((string)($slide['HEADING'] ?? $slide['BANNER_NAME'] ?? ''))),
                    'link' => trim((string)($slide['LINK_URL'] ?? $slide['BUTTON_LINK_URL'] ?? '')),
                ], 'strlen');
                if (count($out) >= 10) {
                    break;
                }
            }
        }

        return $out;
    }

    private static function banner(array $b, array $contracts, array $types): array
    {
        $from = self::iso($b['DATE_SHOW_FROM'] ?? '');
        $to = self::iso($b['DATE_SHOW_TO'] ?? '');
        $shows = (int)$b['SHOW_COUNT'];
        $maxShows = (int)($b['MAX_SHOW_COUNT'] ?? 0);
        $clicks = (int)$b['CLICK_COUNT'];
        $maxClicks = (int)($b['MAX_CLICK_COUNT'] ?? 0);
        $now = date('Y-m-d H:i');
        $why = [];
        if ($b['ACTIVE'] !== 'Y') {
            $why[] = 'switched off';
        }
        if (($b['STATUS_SID'] ?? 'PUBLISHED') !== 'PUBLISHED') {
            $why[] = 'status ' . $b['STATUS_SID'] . ' (not published)';
        }
        $contract = $contracts[(int)$b['CONTRACT_ID']] ?? null;
        if ($contract && !$contract['active']) {
            $why[] = 'its contract is switched off';
        }
        $type = $types[(string)$b['TYPE_SID']] ?? null;
        if ($type && !$type['active']) {
            $why[] = 'its type is switched off';
        }
        if ($from !== null && $from > $now) {
            $why[] = 'starts ' . $from;
        }
        if ($to !== null && $to < $now) {
            $why[] = 'ended ' . $to;
        }
        if ($maxShows > 0 && $shows >= $maxShows) {
            $why[] = 'show limit reached';
        }
        if ($maxClicks > 0 && $clicks >= $maxClicks) {
            $why[] = 'click limit reached';
        }
        $url = trim((string)($b['URL'] ?? ''));

        return [
            'banner_id' => (int)$b['ID'],
            'name' => (string)$b['NAME'],
            'type' => (string)$b['TYPE_SID'],
            'type_name' => $type['name'] ?? (string)($b['TYPE_NAME'] ?? ''),
            'contract_id' => (int)$b['CONTRACT_ID'],
            'contract' => $contract['name'] ?? (string)($b['CONTRACT_NAME'] ?? ''),
            'active' => $b['ACTIVE'] === 'Y',
            'showing_now' => !$why,
            'why_not_shown' => $why ?: null,
            'date_from' => $from,
            'date_to' => $to,
            'shows' => $shows,
            'max_shows' => $maxShows ?: null,
            'clicks' => $clicks,
            'max_clicks' => $maxClicks ?: null,
            'ctr' => $shows > 0 ? round($clicks * 100 / $shows, 2) : null,
            'last_show' => self::iso($b['DATE_LAST_SHOW'] ?? ''),
            'weight' => (int)$b['WEIGHT'],
            'site' => (string)($b['FIRST_SITE_ID'] ?? $b['LID'] ?? ''),
            'link' => $url !== '' ? $url : null,
            'slides' => self::slides($b) ?: null,
        ];
    }

    /** @return array<int, array> */
    private static function contracts(): array
    {
        $out = [];
        $by = 's_sort';
        $order = 'desc';
        $res = \CAdvContract::GetList($by, $order, [], $isFiltered, 'N');
        while ($c = $res->Fetch()) {
            $out[(int)$c['ID']] = [
                'contract_id' => (int)$c['ID'],
                'name' => (string)$c['NAME'],
                'active' => $c['ACTIVE'] === 'Y',
                'date_from' => self::iso($c['DATE_SHOW_FROM'] ?? ''),
                'date_to' => self::iso($c['DATE_SHOW_TO'] ?? ''),
                'shows' => (int)$c['SHOW_COUNT'],
                'clicks' => (int)$c['CLICK_COUNT'],
                'banners' => (int)($c['BANNER_COUNT'] ?? 0),
            ];
        }

        return $out;
    }

    /** @return array<string, array> */
    private static function types(): array
    {
        $out = [];
        $by = 's_sort';
        $order = 'asc';
        $res = \CAdvType::GetList($by, $order, [], $isFiltered, 'N');
        while ($t = $res->Fetch()) {
            $out[(string)$t['SID']] = [
                'type' => (string)$t['SID'],
                'name' => (string)$t['NAME'],
                'active' => $t['ACTIVE'] === 'Y',
                'banners' => (int)($t['BANNER_COUNT'] ?? 0),
            ];
        }

        return $out;
    }

    /**
     * Contracts, banner types and banners. Filters: type (SID), contract_id, active (bool),
     * search (part of the name).
     */
    public static function listBanners(array $params): array
    {
        self::gate();
        $contracts = self::contracts();
        $types = self::types();
        $filter = [];
        if (isset($params['type']) && $params['type'] !== '') {
            $type = (string)$params['type'];
            if (!isset($types[$type])) {
                throw new SystemException("Unknown banner type '{$type}'. Types: " . (implode(', ', array_keys($types)) ?: 'none') . '.');
            }
            $filter['TYPE_SID'] = $type;
            $filter['TYPE_SID_EXACT_MATCH'] = 'Y';
        }
        if (!empty($params['contract_id'])) {
            $filter['CONTRACT_ID'] = (int)$params['contract_id'];
            $filter['CONTRACT_ID_EXACT_MATCH'] = 'Y';
        }
        if (isset($params['active']) && is_bool($params['active'])) {
            $filter['ACTIVE'] = $params['active'] ? 'Y' : 'N';
        }
        $search = isset($params['search']) && is_scalar($params['search']) ? trim((string)$params['search']) : '';
        $limit = max(1, min(self::MAX_PAGE, (int)($params['limit'] ?? 50)));
        $by = 's_id';
        $order = 'desc';
        $res = \CAdvBanner::GetList($by, $order, $filter, $isFiltered, 'N');
        $items = [];
        $total = 0;
        while ($b = $res->Fetch()) {
            if ($search !== '' && mb_stripos((string)$b['NAME'], $search) === false) {
                continue;
            }
            $total++;
            if (count($items) < $limit) {
                $items[] = self::banner($b, $contracts, $types);
            }
        }

        return [
            'contracts' => array_values($contracts),
            'types' => array_values($types),
            'banners' => $items,
            'total' => $total,
            'left_out' => max(0, $total - count($items)),
            'note' => $items ? null : ($total === 0 && !$filter && $search === '' ? 'There are no banners on this site yet: they are created in the administrative part (Services → Advertising → Banners).' : null),
        ];
    }

    /**
     * Switch banners on or off and/or change their period. banner_ids: up to 50; active: bool;
     * date_from / date_to: 'YYYY-MM-DD[ HH:MM]', '' = no limit, absent = keep.
     */
    public static function updateBanners(array $params): array
    {
        self::gate();
        $dry = !array_key_exists('dry_run', $params) || $params['dry_run'] !== false;
        $ids = $params['banner_ids'] ?? null;
        if (!is_array($ids) || !$ids || count($ids) > self::MAX_IDS) {
            throw new SystemException("'banner_ids' must be a list of 1 to " . self::MAX_IDS . ' banner ids.');
        }
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn($id) => $id > 0)));
        $active = array_key_exists('active', $params) && $params['active'] !== null ? $params['active'] : null;
        if ($active !== null && !is_bool($active)) {
            throw new SystemException("'active' must be true or false.");
        }
        $from = self::parseDate($params['date_from'] ?? null, 'date_from', false);
        $to = self::parseDate($params['date_to'] ?? null, 'date_to', true);
        if ($active === null && $from === null && $to === null) {
            throw new SystemException("Nothing to change: give 'active' and/or 'date_from' / 'date_to'.");
        }
        $contracts = self::contracts();
        $types = self::types();
        $plan = [];
        $unchanged = [];
        $notFound = [];
        foreach ($ids as $id) {
            $b = \CAdvBanner::GetByID($id, 'N')->Fetch();
            if (!$b) {
                $notFound[] = $id;
                continue;
            }
            $was = self::banner($b, $contracts, $types);
            $will = ['active' => $was['active'], 'date_from' => $was['date_from'], 'date_to' => $was['date_to']];
            if ($active !== null) {
                $will['active'] = $active;
            }
            if ($from !== null) {
                $will['date_from'] = $from > 0 ? date('Y-m-d H:i', $from) : null;
            }
            if ($to !== null) {
                $will['date_to'] = $to > 0 ? date('Y-m-d H:i', $to) : null;
            }
            if ($will['date_from'] !== null && $will['date_to'] !== null && $will['date_to'] < $will['date_from']) {
                throw new SystemException("Banner #{$id}: the end of the period ({$will['date_to']}) is before its start ({$will['date_from']}).");
            }
            $old = ['active' => $was['active'], 'date_from' => $was['date_from'], 'date_to' => $was['date_to']];
            if ($old === $will) {
                $unchanged[] = $id;
                continue;
            }
            $plan[] = ['id' => $id, 'name' => $was['name'], 'type' => $was['type_name'], 'was' => $old, 'will' => $will, 'shows' => $was['shows'], 'clicks' => $was['clicks']];
        }
        $result = [
            'dry_run' => $dry,
            'changes' => $plan,
            'unchanged' => $unchanged,
            'not_found' => $notFound,
        ];
        if ($dry || !$plan) {
            return $result + ($dry ? [] : ['message' => 'Nothing to change.']);
        }
        $steps = [];
        $done = 0;
        $failed = [];
        foreach ($plan as $p) {
            $fields = [];
            if ($p['was']['active'] !== $p['will']['active']) {
                $fields['ACTIVE'] = $p['will']['active'] ? 'Y' : 'N';
            }
            foreach (['date_from' => 'DATE_SHOW_FROM', 'date_to' => 'DATE_SHOW_TO'] as $key => $field) {
                if ($p['was'][$key] !== $p['will'][$key]) {
                    $fields[$field] = $p['will'][$key] !== null ? ConvertTimeStamp(MakeTimeStamp($p['will'][$key], 'YYYY-MM-DD HH:MI'), 'FULL') : '';
                }
            }
            $GLOBALS['strError'] = '';
            if (!\CAdvBanner::Set($fields, $p['id'], 'N')) {
                $failed[] = ['banner_id' => $p['id'], 'error' => trim(strip_tags(str_replace('<br>', ' ', (string)$GLOBALS['strError']))) ?: 'not saved'];
                continue;
            }
            $done++;
            $steps[] = ['action' => 'update_banners', 'params' => [
                'banner_ids' => [$p['id']],
                'active' => $p['was']['active'],
                'date_from' => $p['was']['date_from'] ?? '',
                'date_to' => $p['was']['date_to'] ?? '',
                'dry_run' => false,
            ]];
        }
        if (defined('BX_COMP_MANAGED_CACHE')) {
            $GLOBALS['CACHE_MANAGER']->ClearByTag('advertising');
        }
        $result['changed'] = $done;
        if ($failed) {
            $result['failed'] = $failed;
        }
        $result['message'] = "{$done} banner(s) changed.";
        if ($steps) {
            $result['undo'] = UndoService::make($steps, array_map(static fn($s) => 'banner:' . $s['params']['banner_ids'][0], $steps));
        }

        return $result;
    }
}
