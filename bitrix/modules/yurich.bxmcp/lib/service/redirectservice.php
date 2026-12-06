<?php
namespace Mcp\Gateway\Service;

use Bitrix\Main\Application;
use Bitrix\Main\EventManager;
use Bitrix\Main\ORM\Data\DataManager;
use Bitrix\Main\ORM\Fields;
use Bitrix\Main\SystemException;

/**
 * Redirects kept by the module: an old address answers 301 (or 302) to a new one.
 *
 * The table and the page-start handler appear with the first redirect, so a site without
 * redirects carries nothing extra. The handler reads one cached map per request and compares
 * the path only; service paths (/bitrix/, the module's own endpoint) are never redirected, and
 * loops and chains are refused when a redirect is added.
 */
class RedirectService
{
    private const MODULE_ID = 'yurich.bxmcp';
    private const MAX_RULES = 2000;
    private const MAX_BATCH = 200;
    private const CACHE_ID = 'yurich_bxmcp_redirects';
    private const CACHE_TTL = 86400;
    /** Module switch «Редиректы и robots.txt» (Access tab), off by default: writes of redirects and robots.txt. */
    public const OPTION_ALLOW = 'allow_site_seo';

    public static function allowed(): bool
    {
        return \Bitrix\Main\Config\Option::get(self::MODULE_ID, self::OPTION_ALLOW, 'N') === 'Y';
    }

    /**
     * Redirects and robots.txt act on every visitor and on search engines (a 301 stays in browsers'
     * caches after an undo), so changing them is the owner's choice: a switch of its own.
     */
    public static function assertAllowed(): void
    {
        if (!self::allowed()) {
            throw new SystemException(
                'Changing redirects and robots.txt is disabled. The site administrator can enable it in the settings of the yurich.bxmcp module (tab "More options", "Redirects and robots.txt"). Reading them stays available.'
            );
        }
    }

    private static function table(): void
    {
        $conn = Application::getConnection();
        if (!$conn->isTableExists(RedirectTable::getTableName())) {
            RedirectTable::getEntity()->createDbTable();
        }
    }

    private static function ensureHandler(): void
    {
        $em = EventManager::getInstance();
        foreach ($em->findEventHandlers('main', 'OnPageStart') as $h) {
            if (($h['TO_MODULE_ID'] ?? '') === self::MODULE_ID && ($h['TO_METHOD'] ?? '') === 'onPageStart') {
                return;
            }
        }
        $em->registerEventHandler('main', 'OnPageStart', self::MODULE_ID, self::class, 'onPageStart');
    }

    /** Remove the table and the handler (uninstall without keeping the settings). */
    public static function uninstall(): void
    {
        EventManager::getInstance()->unRegisterEventHandler('main', 'OnPageStart', self::MODULE_ID, self::class, 'onPageStart');
        $conn = Application::getConnection();
        if ($conn->isTableExists(RedirectTable::getTableName())) {
            $conn->dropTable(RedirectTable::getTableName());
        }
        Application::getInstance()->getManagedCache()->clean(self::CACHE_ID);
    }

    // ----- serving --------------------------------------------------------------------------

    /** @return array<string, array{0: string, 1: int}> from path => [to, code] */
    private static function map(): array
    {
        $cache = Application::getInstance()->getManagedCache();
        if ($cache->read(self::CACHE_TTL, self::CACHE_ID)) {
            return (array)$cache->get(self::CACHE_ID);
        }
        $map = [];
        if (Application::getConnection()->isTableExists(RedirectTable::getTableName())) {
            $res = RedirectTable::getList(['select' => ['FROM_PATH', 'TO_URL', 'CODE'], 'filter' => ['=ACTIVE' => 'Y']]);
            while ($row = $res->fetch()) {
                $map[(string)$row['FROM_PATH']] = [(string)$row['TO_URL'], (int)$row['CODE']];
            }
        }
        $cache->set(self::CACHE_ID, $map);

        return $map;
    }

    private static function dropCache(): void
    {
        Application::getInstance()->getManagedCache()->clean(self::CACHE_ID);
    }

    /** main:OnPageStart. Never throws: a broken redirect must not break the site. */
    public static function onPageStart(): void
    {
        try {
            if (defined('ADMIN_SECTION') || PHP_SAPI === 'cli') {
                return;
            }
            $uri = (string)($_SERVER['REQUEST_URI'] ?? '');
            $path = rawurldecode((string)parse_url($uri, PHP_URL_PATH));
            if ($path === '' || self::isService($path)) {
                return;
            }
            $map = self::map();
            if (!$map) {
                return;
            }
            $rule = $map[$path] ?? $map[rtrim($path, '/')] ?? $map[rtrim($path, '/') . '/'] ?? null;
            if ($rule === null) {
                return;
            }
            [$to, $code] = $rule;
            $query = (string)parse_url($uri, PHP_URL_QUERY);
            if ($query !== '' && !str_contains($to, '?')) {
                $to .= '?' . $query;
            }
            LocalRedirect($to, true, $code === 302 ? '302 Found' : '301 Moved Permanently');
        } catch (\Throwable $e) {
            // the page is served as if there were no redirect
        }
    }

    private static function isService(string $path): bool
    {
        $p = strtolower($path);

        return str_starts_with($p, '/bitrix/') || str_starts_with($p, '/api/mcp/') || str_starts_with($p, '/upload/') || $p === '/robots.txt';
    }

    // ----- managing -------------------------------------------------------------------------

    private static function cleanFrom($value, int $i): string
    {
        if (!is_string($value) || $value === '' || $value[0] !== '/' || strlen($value) > 500) {
            throw new SystemException("redirects[{$i}].from must be a path on this site starting with '/' (up to 500 characters).");
        }
        if (preg_match('/[\s\x00-\x1f?#]/', $value)) {
            throw new SystemException("redirects[{$i}].from must be a path only: no spaces, query or '#'.");
        }
        if (self::isService($value)) {
            throw new SystemException("redirects[{$i}].from '{$value}' is a service path and is never redirected.");
        }

        return $value;
    }

    private static function cleanTo($value, int $i): string
    {
        if (!is_string($value) || $value === '' || strlen($value) > 1000 || preg_match('/[\s\x00-\x1f]/', $value)) {
            throw new SystemException("redirects[{$i}].to must be a path starting with '/' or an http(s) address, without spaces.");
        }
        if ($value[0] === '/') {
            if (str_starts_with($value, '//')) {
                throw new SystemException("redirects[{$i}].to must not start with '//'.");
            }
            return $value;
        }
        $scheme = strtolower((string)parse_url($value, PHP_URL_SCHEME));
        if (!in_array($scheme, ['http', 'https'], true) || !parse_url($value, PHP_URL_HOST)) {
            throw new SystemException("redirects[{$i}].to must be a path starting with '/' or an http(s) address.");
        }
        if (parse_url($value, PHP_URL_USER) !== null || self::localPath($value) === null) {
            // a redirect of the shop's pages to another site is how a phishing copy gets its visitors
            $host = (string)parse_url($value, PHP_URL_HOST);
            throw new SystemException(
                "redirects[{$i}].to: адрес {$host} не относится к этому сайту. Редирект ведёт только на страницы своего сайта: "
                . 'путь вида /catalog/new/ или адрес с доменом сайта (' . (implode(', ', self::ownHosts()) ?: 'домены сайтов в настройках Битрикса') . '). '
                . 'Редирект на чужой сайт настраивается администратором на сервере.'
            );
        }

        return $value;
    }

    /**
     * The installation's own host names, lower case without www and port: the server names and
     * domains of the sites and the main module's server_name. The request's Host header is not
     * used: whoever calls the module chooses it.
     *
     * @return string[]
     */
    private static function ownHosts(): array
    {
        $own = [(string)\Bitrix\Main\Config\Option::get('main', 'server_name', '')];
        $res = \CSite::GetList('sort', 'asc', ['ACTIVE' => 'Y']);
        while ($row = $res->Fetch()) {
            $own[] = (string)$row['SERVER_NAME'];
            foreach (preg_split('/[\r\n,; ]+/', (string)$row['DOMAINS'], -1, PREG_SPLIT_NO_EMPTY) ?: [] as $d) {
                $own[] = $d;
            }
        }
        $out = [];
        foreach ($own as $h) {
            $h = mb_strtolower(trim($h));
            $h = (string)preg_replace(['~^[a-z]+://~', '~[/:].*$~', '~^www\.~'], '', $h);
            if ($h !== '') {
                $out[$h] = true;
            }
        }

        return array_keys($out);
    }

    private static function pathKey(string $path): string
    {
        $key = rtrim($path, '/');

        return $key === '' ? '/' : $key;
    }

    /** The path a target leads to on this site, or null for another site. */
    private static function localPath(string $to): ?string
    {
        if ($to[0] === '/') {
            return (string)parse_url($to, PHP_URL_PATH);
        }
        $host = (string)preg_replace('~^www\.~', '', mb_strtolower(rtrim((string)parse_url($to, PHP_URL_HOST), '.')));
        if ($host !== '' && in_array($host, self::ownHosts(), true)) {
            return (string)(parse_url($to, PHP_URL_PATH) ?: '/');
        }

        return null;
    }

    /** @return array<string, array{id: int, to: string, code: int, active: bool}> */
    private static function rules(): array
    {
        if (!Application::getConnection()->isTableExists(RedirectTable::getTableName())) {
            return [];
        }
        $out = [];
        $res = RedirectTable::getList(['select' => ['ID', 'FROM_PATH', 'TO_URL', 'CODE', 'ACTIVE'], 'order' => ['ID' => 'ASC']]);
        while ($row = $res->fetch()) {
            $out[(string)$row['FROM_PATH']] = ['id' => (int)$row['ID'], 'to' => (string)$row['TO_URL'], 'code' => (int)$row['CODE'], 'active' => $row['ACTIVE'] === 'Y'];
        }

        return $out;
    }

    public static function listRedirects(array $params): array
    {
        $rules = self::rules();
        $find = isset($params['search']) ? mb_strtolower(trim((string)$params['search'])) : '';
        $out = [];
        foreach ($rules as $from => $r) {
            if ($find !== '' && !str_contains(mb_strtolower($from . ' ' . $r['to']), $find)) {
                continue;
            }
            $out[] = ['from' => $from] + $r;
            if (count($out) >= 200) {
                break;
            }
        }

        return ['total' => count($rules), 'redirects' => $out];
    }

    /**
     * Add or change redirects: [{from, to, code?}]. A loop (A→B, B→A) or a chain (A→B where B
     * itself redirects) is refused: chains slow pages down and lose search weight.
     */
    public static function setRedirects(array $params): array
    {
        self::assertAllowed();
        $dry = !array_key_exists('dry_run', $params) || $params['dry_run'] !== false;
        $list = $params['redirects'] ?? null;
        if (!is_array($list) || !$list) {
            throw new SystemException("'redirects' is required: a list of {from, to, code}.");
        }
        if (count($list) > self::MAX_BATCH) {
            throw new SystemException('At most ' . self::MAX_BATCH . ' redirects at once.');
        }
        $rules = self::rules();
        $wanted = [];
        foreach (array_values($list) as $i => $r) {
            if (!is_array($r)) {
                throw new SystemException("redirects[{$i}] must be {from, to, code}.");
            }
            $from = self::cleanFrom($r['from'] ?? null, $i);
            $to = self::cleanTo($r['to'] ?? null, $i);
            $code = (int)($r['code'] ?? 301);
            if (!in_array($code, [301, 302], true)) {
                throw new SystemException("redirects[{$i}].code must be 301 or 302.");
            }
            $self = self::localPath($to);
            if ($self !== null && self::pathKey($from) === self::pathKey($self)) {
                throw new SystemException("redirects[{$i}] leads to itself.");
            }
            $wanted[$from] = ['to' => $to, 'code' => $code];
        }
        $future = $rules;
        foreach ($wanted as $from => $w) {
            $future[$from] = ['id' => $rules[$from]['id'] ?? 0, 'to' => $w['to'], 'code' => $w['code'], 'active' => true];
        }
        // the page handler matches a path with and without the trailing slash: so does this check
        $byPath = [];
        foreach ($future as $from => $f) {
            if ($f['active']) {
                $byPath[self::pathKey($from)] = $f;
            }
        }
        foreach ($wanted as $from => $w) {
            $target = self::localPath($w['to']);
            if ($target !== null && isset($byPath[self::pathKey($target)])) {
                $next = $byPath[self::pathKey($target)]['to'];
                $back = self::localPath($next);
                throw new SystemException($back !== null && self::pathKey($back) === self::pathKey($from)
                    ? "{$from} → {$w['to']} → {$from} is a loop: nothing is saved."
                    : "{$from} → {$w['to']} → {$next} is a chain: point {$from} straight to {$next}. Nothing is saved.");
            }
        }
        if (count($future) > self::MAX_RULES) {
            throw new SystemException('At most ' . self::MAX_RULES . ' redirects per installation.');
        }

        $changes = [];
        $restore = [];
        $added = [];
        foreach ($wanted as $from => $w) {
            $old = $rules[$from] ?? null;
            if ($old && $old['to'] === $w['to'] && $old['code'] === $w['code'] && $old['active']) {
                continue;
            }
            $changes[] = ['from' => $from, 'was' => $old ? $old['to'] . " ({$old['code']})" : null, 'will' => $w['to'] . " ({$w['code']})"];
            if ($old) {
                $restore[] = ['from' => $from, 'to' => $old['to'], 'code' => $old['code']];
            } else {
                $added[] = $from;
            }
        }
        $result = ['dry_run' => $dry, 'changes' => $changes, 'total_after' => count($future)];
        if ($dry || !$changes) {
            return $result + ($changes ? [] : ['message' => 'Nothing to change.']);
        }
        self::table();
        foreach ($wanted as $from => $w) {
            $old = $rules[$from] ?? null;
            $fields = ['TO_URL' => $w['to'], 'CODE' => $w['code'], 'ACTIVE' => 'Y'];
            $r = $old ? RedirectTable::update($old['id'], $fields) : RedirectTable::add($fields + ['FROM_PATH' => $from]);
            if (!$r->isSuccess()) {
                throw new SystemException('A redirect was not saved: ' . implode('; ', $r->getErrorMessages()));
            }
        }
        self::ensureHandler();
        self::dropCache();

        $steps = [];
        if ($restore) {
            $steps[] = ['action' => 'set_redirects', 'params' => ['redirects' => $restore, 'dry_run' => false]];
        }
        if ($added) {
            $steps[] = ['action' => 'delete_redirects', 'params' => ['from' => $added, 'dry_run' => false]];
        }

        return $result + [
            'message' => count($changes) . ' redirect(s) saved.',
            'undo' => UndoService::make($steps, array_map(static fn($f) => "redirect:{$f}", array_keys($wanted))),
        ];
    }

    /**
     * A page moved from one path to another (a product got a new code or section): the old path
     * answers 301 to the new one. Redirects that led to the old path now lead straight to the new
     * one (no chains), and a redirect that started at the new path is removed, because a live page
     * is there now (a product renamed back). Returns what was done and the undo steps.
     *
     * @param array<int, array{0: string, 1: string}> $moves [old path, new path]
     * @return array{report: array, steps: array, targets: string[]}
     */
    public static function followMove(array $moves): array
    {
        self::assertAllowed(); // the caller (UrlMoveService::follow) checks first and says so
        $rules = self::rules();
        $clean = [];
        $skipped = [];
        foreach ($moves as [$from, $to]) {
            if (self::pathKey($from) === self::pathKey($to)) {
                continue;
            }
            try {
                self::cleanFrom($from, 0);
                self::cleanFrom($to, 0);
            } catch (SystemException $e) {
                $skipped[] = $from;
                continue;
            }
            $clean[$from] = $to;
        }
        $report = ['added' => [], 'repointed' => [], 'removed' => [], 'skipped' => $skipped];
        if (!$clean) {
            return ['report' => $report, 'steps' => [], 'targets' => []];
        }
        $newKeys = [];
        $oldKeys = [];
        foreach ($clean as $from => $to) {
            $newKeys[self::pathKey($to)] = true;
            $oldKeys[self::pathKey($from)] = $to;
        }
        $drop = [];
        $wanted = [];
        foreach ($rules as $f => $r) {
            if (isset($newKeys[self::pathKey($f)])) {
                $drop[$f] = $r;
                continue;
            }
            if (isset($clean[$f])) {
                continue; // overwritten below
            }
            $target = self::localPath($r['to']);
            if ($r['active'] && $target !== null && isset($oldKeys[self::pathKey($target)])) {
                $wanted[$f] = ['to' => $oldKeys[self::pathKey($target)], 'code' => $r['code'], 'old' => $r];
            }
        }
        foreach ($clean as $from => $to) {
            $wanted[$from] = ['to' => $to, 'code' => 301, 'old' => $rules[$from] ?? null];
        }
        $after = count($rules) - count($drop) + count(array_filter($wanted, static fn($w) => $w['old'] === null));
        if ($after > self::MAX_RULES) {
            throw new SystemException('At most ' . self::MAX_RULES . ' redirects per installation.');
        }

        self::table();
        $restore = [];
        foreach ($drop as $f => $r) {
            RedirectTable::delete($r['id']);
            $restore[] = ['from' => $f, 'to' => $r['to'], 'code' => $r['code']];
            $report['removed'][] = ['from' => $f, 'was' => $r['to']];
        }
        $added = [];
        foreach ($wanted as $f => $w) {
            $fields = ['TO_URL' => $w['to'], 'CODE' => $w['code'], 'ACTIVE' => 'Y'];
            $res = $w['old'] ? RedirectTable::update($w['old']['id'], $fields) : RedirectTable::add($fields + ['FROM_PATH' => $f]);
            if (!$res->isSuccess()) {
                throw new SystemException('A redirect was not saved: ' . implode('; ', $res->getErrorMessages()));
            }
            if ($w['old']) {
                $restore[] = ['from' => $f, 'to' => $w['old']['to'], 'code' => $w['old']['code']];
            } else {
                $added[] = $f;
            }
            if (isset($clean[$f])) {
                $report['added'][] = ['from' => $f, 'to' => $w['to'], 'code' => 301];
            } else {
                $report['repointed'][] = ['from' => $f, 'was' => $w['old']['to'], 'to' => $w['to']];
            }
        }
        self::ensureHandler();
        self::dropCache();

        // undo: first take the new redirects away, then put the old ones back (no chain in between)
        $steps = [];
        foreach (array_chunk($added, self::MAX_BATCH) as $part) {
            $steps[] = ['action' => 'delete_redirects', 'params' => ['from' => $part, 'dry_run' => false]];
        }
        foreach (array_chunk($restore, self::MAX_BATCH) as $part) {
            $steps[] = ['action' => 'set_redirects', 'params' => ['redirects' => $part, 'dry_run' => false]];
        }
        $targets = array_map(static fn($f) => "redirect:{$f}", array_merge(array_keys($wanted), array_keys($drop)));

        return ['report' => $report, 'steps' => $steps, 'targets' => $targets];
    }

    /** Remove redirects by their old address. */
    public static function deleteRedirects(array $params): array
    {
        self::assertAllowed();
        $dry = !array_key_exists('dry_run', $params) || $params['dry_run'] !== false;
        $from = $params['from'] ?? null;
        if (!is_array($from) || !$from || count($from) > self::MAX_BATCH) {
            throw new SystemException("'from' is required: a list of old addresses (up to " . self::MAX_BATCH . ').');
        }
        $rules = self::rules();
        $gone = [];
        $missing = [];
        foreach ($from as $f) {
            $f = (string)$f;
            if (isset($rules[$f])) {
                $gone[$f] = $rules[$f];
            } else {
                $missing[] = $f;
            }
        }
        $result = ['dry_run' => $dry, 'delete' => array_keys($gone), 'not_found' => $missing];
        if ($dry || !$gone) {
            return $result;
        }
        foreach ($gone as $r) {
            RedirectTable::delete($r['id']);
        }
        self::dropCache();
        $restore = [];
        foreach ($gone as $f => $r) {
            $restore[] = ['from' => $f, 'to' => $r['to'], 'code' => $r['code']];
        }

        return $result + [
            'message' => count($gone) . ' redirect(s) removed.',
            'undo' => UndoService::make(
                [['action' => 'set_redirects', 'params' => ['redirects' => $restore, 'dry_run' => false]]],
                array_map(static fn($f) => "redirect:{$f}", array_keys($gone))
            ),
        ];
    }
}

class RedirectTable extends DataManager
{
    public static function getTableName(): string
    {
        return 'b_yurich_bxmcp_redirect';
    }

    public static function getMap(): array
    {
        return [
            new Fields\IntegerField('ID', ['primary' => true, 'autocomplete' => true]),
            new Fields\StringField('FROM_PATH', ['required' => true, 'size' => 500]),
            new Fields\StringField('TO_URL', ['required' => true, 'size' => 1000]),
            new Fields\IntegerField('CODE', ['default_value' => 301]),
            new Fields\StringField('ACTIVE', ['default_value' => 'Y', 'size' => 1]),
        ];
    }
}
