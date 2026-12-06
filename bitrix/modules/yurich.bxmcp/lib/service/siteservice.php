<?php
namespace Mcp\Gateway\Service;

use Bitrix\Main\Application;
use Bitrix\Main\Loader;
use Bitrix\Main\SystemException;
use CSite;

/**
 * The structure of the site that a content manager works with: menus, new pages and sections,
 * and the cache.
 *
 * What is never done here:
 *   - PHP code does not come from the request. A new page is built from a fixed frame (the
 *     standard header and footer) around text and HTML; `<?` in the text is refused. A menu item
 *     gets a text and a link; the display condition of an item (PHP) can only be kept as it is.
 *   - System folders (/bitrix, /local, /upload, /api, hidden ones) are closed.
 *   - Nothing is overwritten: a page is created only where there is none; a menu is saved after
 *     a backup copy, and undo puts that copy back.
 *
 * Every change is a preview unless dry_run=false, and returns an undo block.
 */
class SiteService
{
    private const CLOSED_FOLDERS = ['bitrix', 'local', 'upload', 'api', 'vendor'];
    private const MAX_MENU_ITEMS = 50;
    private const MAX_PAGE_BYTES = 200000;
    private const MAX_NEW_FOLDERS = 3;
    private const LINK_RE = '~^(/|https?://|mailto:|tel:|#)[^\s"\'<>\\\\$`]*$~u';

    private static function isDryRun(array $params): bool
    {
        return !array_key_exists('dry_run', $params) || $params['dry_run'] !== false;
    }

    private static function siteId(array $params): string
    {
        $siteId = trim((string)($params['site_lid'] ?? ''));
        if ($siteId !== '') {
            if (!CSite::GetByID($siteId)->Fetch()) {
                throw new SystemException("Site '{$siteId}' not found.");
            }
            return $siteId;
        }
        return (string)CSite::GetDefSite();
    }

    private static function docRoot(string $siteId): string
    {
        return rtrim((string)(CSite::GetSiteDocRoot($siteId) ?: Application::getDocumentRoot()), '/');
    }

    private static function text($value, string $name, int $max, bool $required): string
    {
        $value = is_scalar($value) && !is_bool($value) ? trim((string)$value) : '';
        if ($value === '' && $required) {
            throw new SystemException("'{$name}' is required.");
        }
        if (mb_strlen($value) > $max) {
            throw new SystemException("'{$name}' is longer than {$max} characters.");
        }
        if (preg_match('/[<>]/', $value) || preg_match('/[\x00-\x1F]/', $value)) {
            throw new SystemException("'{$name}': plain text only, no HTML.");
        }
        return $value;
    }

    /**
     * A folder of the site by its path: '/' or '/about/team'. System and hidden folders are closed.
     *
     * @return string the path without a trailing slash ('' for the root)
     */
    private static function folder(string $raw, string $name = 'dir'): string
    {
        $raw = trim($raw);
        if ($raw === '' || $raw[0] !== '/' || str_contains($raw, "\0") || str_contains($raw, '\\') || preg_match('~(^|/)\.\.?(/|$)~', $raw)) {
            throw new SystemException("'{$name}' is a path of the site: it starts with / and has no '..'.");
        }
        $path = trim(preg_replace('~/+~', '/', $raw), '/');
        if ($path === '') {
            return '';
        }
        $segments = explode('/', $path);
        if (in_array(strtolower($segments[0]), self::CLOSED_FOLDERS, true)) {
            throw new SystemException("'/{$segments[0]}' is a system folder: it is not changed through the assistant.");
        }
        foreach ($segments as $segment) {
            // no trailing dot either: Windows reads 'local.' as 'local', a closed folder
            if ($segment[0] === '.' || str_ends_with($segment, '.') || !preg_match('/^[A-Za-z0-9_\-.]+$/', $segment)) {
                throw new SystemException("'{$raw}': folder names are Latin letters, digits, - and _, and do not start or end with a dot.");
            }
        }
        return '/' . $path;
    }

    /** The folder exists and really lies inside the site (no symlink leading out). */
    private static function assertInside(string $docRoot, string $dir): void
    {
        $real = realpath($docRoot . $dir);
        $rootReal = realpath($docRoot);
        if ($real === false || $rootReal === false || !is_dir($real) || !str_starts_with($real . '/', $rootReal . '/')) {
            throw new SystemException("Folder '" . ($dir === '' ? '/' : $dir) . "' does not exist on the site.");
        }
    }

    private static function backupDir(string $docRoot): string
    {
        $dir = $docRoot . '/bitrix/backup/yurich_bxmcp';
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        if (!is_file($dir . '/.htaccess')) {
            file_put_contents($dir . '/.htaccess', "Require all denied\nDeny from all\n");
            file_put_contents($dir . '/index.html', '');
        }
        return $dir;
    }

    // ------------------------------------------------------------------ cache

    /**
     * Clear the cache of the site: everything ('all'), the menus ('menu') or one infoblock ('iblock').
     * The data is untouched; the pages are built again on the next visit.
     */
    public static function clearCache(array $params): array
    {
        $scope = strtolower(trim((string)($params['scope'] ?? 'all')));
        if (!in_array($scope, ['all', 'menu', 'iblock'], true)) {
            throw new SystemException("'scope' is one of: all, menu, iblock.");
        }
        $iblockId = 0;
        if ($scope === 'iblock') {
            $iblockId = (int)($params['iblock_id'] ?? 0);
            if ($iblockId < 1 || !IblockService::isIblockAllowed($iblockId)) {
                throw new SystemException("Infoblock #{$iblockId} is not open for the assistant.");
            }
        }
        $what = [
            'all' => 'the whole cache of the site: pages, components, menus, infoblocks',
            'menu' => 'the cache of the menus',
            'iblock' => "the cache of infoblock #{$iblockId}",
        ][$scope];
        $result = ['scope' => $scope, 'will_clear' => $what];
        if (self::isDryRun($params)) {
            return $result + [
                'dry_run' => true,
                'warnings' => $scope === 'all' ? ['The first visits after it are slower: the site builds its pages again.'] : [],
            ];
        }

        global $CACHE_MANAGER;
        if ($scope === 'menu') {
            $CACHE_MANAGER->CleanDir('menu');
            \CBitrixComponent::clearComponentCache('bitrix:menu');
        } elseif ($scope === 'iblock') {
            ElementService::clearIblockTaggedCache($iblockId);
        } else {
            BXClearCache(true);
            $CACHE_MANAGER->CleanAll();
            Application::getInstance()->getManagedCache()->cleanAll();
            if (isset($GLOBALS['stackCacheManager']) && is_object($GLOBALS['stackCacheManager'])) {
                $GLOBALS['stackCacheManager']->CleanAll();
            }
            if (class_exists('\Bitrix\Main\Composite\Page')) {
                try {
                    \Bitrix\Main\Composite\Page::getInstance()->deleteAll();
                } catch (\Throwable $e) {
                    // the composite cache is off or kept elsewhere: nothing to clear here
                }
            }
        }

        return $result + ['dry_run' => false, 'message' => 'Cleared: ' . $what . '.'];
    }

    // ------------------------------------------------------------------- menu

    /** @return array<string, string> menu type => its name, as set in the settings of the site */
    private static function menuTypes(string $siteId): array
    {
        $types = (array)GetMenuTypes($siteId);
        $out = [];
        foreach ($types as $type => $title) {
            if (preg_match('/^[a-z0-9_]{1,30}$/i', (string)$type)) {
                $out[(string)$type] = (string)$title;
            }
        }
        return $out;
    }

    private static function menuType(array $params, string $siteId): string
    {
        $type = trim((string)($params['type'] ?? ''));
        $types = self::menuTypes($siteId);
        if (!isset($types[$type])) {
            throw new SystemException("Menu type '{$type}' is not set up on this site. Types: " . implode(', ', array_keys($types)) . '.');
        }
        return $type;
    }

    /** @return array{links: array, template: string, exists: bool} */
    private static function readMenu(string $docRoot, string $dir, string $type): array
    {
        if (!Loader::includeModule('fileman')) {
            throw new SystemException('The "Site structure" module (fileman) is not installed: menus are not available.');
        }
        $file = $docRoot . $dir . "/.{$type}.menu.php";
        if (!is_file($file)) {
            return ['links' => [], 'template' => '', 'exists' => false];
        }
        $menu = \CFileMan::GetMenuArray($file);

        return [
            'links' => array_values(array_filter((array)($menu['aMenuLinks'] ?? []), 'is_array')),
            'template' => (string)($menu['sMenuTemplate'] ?? ''),
            'exists' => true,
        ];
    }

    private static function describeItems(array $links): array
    {
        $out = [];
        foreach ($links as $n => $item) {
            $row = ['index' => $n, 'text' => (string)($item[0] ?? ''), 'link' => (string)($item[1] ?? '')];
            if (trim((string)($item[4] ?? '')) !== '') {
                $row['shown_on_condition'] = true; // a PHP condition set in the administrative part: kept as it is
            }
            $out[] = $row;
        }
        return $out;
    }

    /** The menus of a folder: which types exist, and the items of one of them. Reading only. */
    public static function getMenu(array $params): array
    {
        $siteId = self::siteId($params);
        $docRoot = self::docRoot($siteId);
        $dir = self::folder((string)($params['dir'] ?? '/'));
        self::assertInside($docRoot, $dir);
        $types = self::menuTypes($siteId);

        $list = [];
        foreach ($types as $type => $title) {
            $list[] = [
                'type' => $type,
                'name' => $title,
                'own_file_here' => is_file($docRoot . $dir . "/.{$type}.menu.php"),
                'built_by_code_too' => is_file($docRoot . $dir . "/.{$type}.menu_ext.php"),
            ];
        }
        $result = ['dir' => $dir === '' ? '/' : $dir, 'site_lid' => $siteId, 'types' => $list];
        if (isset($params['type']) && trim((string)$params['type']) !== '') {
            $type = self::menuType($params, $siteId);
            $menu = self::readMenu($docRoot, $dir, $type);
            $result['type'] = $type;
            $result['items'] = self::describeItems($menu['links']);
            if (!$menu['exists']) {
                $result['note'] = 'This folder has no own menu of this type: the menu of the folder above is shown on its pages.';
            }
        }

        return $result;
    }

    /**
     * Save the items of a menu in a new order. `items` is the whole menu after the change:
     * {index} keeps an existing item (with `text` or `link` to change it), an item without an
     * index is new. Existing items left out are removed.
     */
    public static function updateMenu(array $params): array
    {
        $siteId = self::siteId($params);
        $docRoot = self::docRoot($siteId);
        $dir = self::folder((string)($params['dir'] ?? '/'));
        self::assertInside($docRoot, $dir);
        $type = self::menuType($params, $siteId);
        $menu = self::readMenu($docRoot, $dir, $type);
        $old = $menu['links'];

        $items = $params['items'] ?? null;
        if (!is_array($items) || !$items || array_values($items) !== $items) {
            throw new SystemException("'items' is the whole menu after the change: a non-empty list of {index} and {text, link}.");
        }
        if (count($items) > self::MAX_MENU_ITEMS) {
            throw new SystemException('No more than ' . self::MAX_MENU_ITEMS . ' items in a menu.');
        }

        $new = [];
        $used = [];
        $added = [];
        $changed = [];
        foreach ($items as $n => $item) {
            if (!is_array($item)) {
                throw new SystemException('Item #' . ($n + 1) . ' must be an object.');
            }
            $hasIndex = array_key_exists('index', $item) && $item['index'] !== null;
            if ($hasIndex) {
                $index = (int)$item['index'];
                if (!is_int($item['index']) || !isset($old[$index])) {
                    throw new SystemException('Item #' . ($n + 1) . ": the menu has no item with index {$item['index']}.");
                }
                if (isset($used[$index])) {
                    throw new SystemException("Index {$index} is given twice.");
                }
                $used[$index] = true;
                $row = $old[$index];
            } else {
                $row = ['', '', [], [], ''];
            }
            if (!$hasIndex || array_key_exists('text', $item)) {
                $text = self::text($item['text'] ?? '', 'text', 100, true);
                if ($hasIndex && $text !== (string)$row[0]) {
                    $changed[] = ['index' => $index, 'text_was' => (string)$row[0], 'text_will' => $text];
                }
                $row[0] = $text;
            }
            if (!$hasIndex || array_key_exists('link', $item)) {
                $link = is_scalar($item['link'] ?? null) ? trim((string)$item['link']) : '';
                if ($link === '' || mb_strlen($link) > 500 || !preg_match(self::LINK_RE, $link)) {
                    throw new SystemException('Item #' . ($n + 1) . ": 'link' starts with / or http(s):// and has no spaces or quotes.");
                }
                if ($hasIndex && $link !== (string)$row[1]) {
                    $changed[] = ['index' => $index, 'link_was' => (string)$row[1], 'link_will' => $link];
                }
                $row[1] = $link;
            }
            if (!$hasIndex) {
                $added[] = ['text' => $row[0], 'link' => $row[1], 'position' => $n + 1];
            }
            $new[] = $row;
        }
        $removed = [];
        foreach ($old as $index => $row) {
            if (!isset($used[$index])) {
                $removed[] = ['index' => $index, 'text' => (string)($row[0] ?? ''), 'link' => (string)($row[1] ?? '')];
            }
        }
        $reordered = array_keys($used) !== array_values(array_filter(array_keys($old), static fn($i) => isset($used[$i])));

        $result = [
            'dir' => $dir === '' ? '/' : $dir,
            'type' => $type,
            'menu_now' => self::describeItems($old),
            'menu_after' => self::describeItems($new),
            'added' => $added,
            'changed' => $changed,
            'removed' => $removed,
            'reordered' => $reordered,
        ];
        if (!$menu['exists']) {
            $result['note'] = 'This folder has no own menu of this type yet: a new one is created, and it replaces the menu of the folder above on the pages of this folder.';
        }
        if (!$added && !$changed && !$removed && !$reordered) {
            return $result + ['dry_run' => self::isDryRun($params), 'message' => 'Nothing to change: the menu already is so.'];
        }
        if (self::isDryRun($params)) {
            return $result + ['dry_run' => true];
        }

        $file = $docRoot . $dir . "/.{$type}.menu.php";
        $backup = '';
        if ($menu['exists']) {
            $backup = date('Ymd_His') . '_' . bin2hex(random_bytes(3)) . '__menu__' . sha1($siteId . '|' . $dir . '|' . $type) . '.php';
            if (!copy($file, self::backupDir($docRoot) . '/' . $backup)) {
                throw new SystemException('Could not make a backup copy of the menu, nothing is changed.');
            }
        }
        \CFileMan::SaveMenu([$siteId, $dir . "/.{$type}.menu.php"], $new, $menu['template']);

        return $result + [
            'dry_run' => false,
            'message' => "Menu '{$type}' of " . ($dir === '' ? '/' : $dir) . ' saved',
            'undo' => UndoService::make(
                [['action' => 'restore_menu', 'params' => ['dir' => $dir === '' ? '/' : $dir, 'type' => $type, 'site_lid' => $siteId, 'backup' => $backup]
                    + ($backup === '' ? ['tag' => UndoService::tag('remove_menu', [$siteId, $dir, $type])] : [])]],
                ["menu:{$dir}:{$type}"]
            ),
        ];
    }

    /**
     * Undo of updateMenu: put the backup copy back, or remove a menu that did not exist before.
     * The copy is found by its name inside the module's backup folder; nothing else is accepted.
     */
    public static function restoreMenu(array $params): array
    {
        $siteId = self::siteId($params);
        $docRoot = self::docRoot($siteId);
        $dir = self::folder((string)($params['dir'] ?? '/'));
        self::assertInside($docRoot, $dir);
        $type = self::menuType($params, $siteId);
        $file = $docRoot . $dir . "/.{$type}.menu.php";
        $backup = (string)($params['backup'] ?? '');

        if ($backup === '') {
            // removing a menu file is only the undo of a menu this module created
            UndoService::assertTag('remove_menu', [$siteId, $dir, $type], $params['tag'] ?? null);
            if (is_file($file) && !@unlink($file)) {
                throw new SystemException('Could not remove the menu file.');
            }
        } else {
            $expected = '__menu__' . sha1($siteId . '|' . $dir . '|' . $type) . '.php';
            if (!preg_match('/^\d{8}_\d{6}_[0-9a-f]{6}__menu__[0-9a-f]{40}\.php$/', $backup) || !str_ends_with($backup, $expected)) {
                throw new SystemException('This is not a backup copy of this menu.');
            }
            $source = self::backupDir($docRoot) . '/' . $backup;
            if (!is_file($source)) {
                throw new SystemException('The backup copy of the menu is gone: it cannot be put back.');
            }
            if (!copy($source, $file)) {
                throw new SystemException('Could not put the menu back.');
            }
        }
        global $CACHE_MANAGER;
        $CACHE_MANAGER->CleanDir('menu');
        \CBitrixComponent::clearComponentCache('bitrix:menu');

        return ['restored' => true, 'message' => "Menu '{$type}' of " . ($dir === '' ? '/' : $dir) . ' is as it was before the change.'];
    }

    // ------------------------------------------------------------------ pages

    private static function php(string $value): string
    {
        return str_replace(['\\', '"', '$'], ['\\\\', '\\"', '\\$'], $value);
    }

    /** The whole file of a new page: the standard frame of the site around the text. */
    private static function pageSource(string $title, string $content, string $description, string $keywords): string
    {
        $head = "<?php\nrequire(\$_SERVER[\"DOCUMENT_ROOT\"] . \"/bitrix/header.php\");\n"
            . '$APPLICATION->SetTitle("' . self::php($title) . "\");\n";
        if ($description !== '') {
            $head .= '$APPLICATION->SetPageProperty("description", "' . self::php($description) . "\");\n";
        }
        if ($keywords !== '') {
            $head .= '$APPLICATION->SetPageProperty("keywords", "' . self::php($keywords) . "\");\n";
        }

        return $head . "?>\n" . $content . "\n<?php require(\$_SERVER[\"DOCUMENT_ROOT\"] . \"/bitrix/footer.php\"); ?>\n";
    }

    /**
     * A new page: `path` '/about/team/' makes a section (a folder with index.php), '/about/team.php'
     * makes one page in an existing folder. `title` and `content` (text and HTML, no code).
     */
    public static function createPage(array $params): array
    {
        $siteId = self::siteId($params);
        $docRoot = self::docRoot($siteId);
        $raw = trim((string)($params['path'] ?? ''));
        $isSection = !preg_match('/\.php$/i', $raw);
        if (!$isSection && !preg_match('~/[A-Za-z0-9_\-]+\.php$~', $raw)) {
            throw new SystemException("'path' is '/folder/' for a section or '/folder/page.php' for one page; names are Latin letters, digits, - and _.");
        }
        if ($isSection && str_contains(basename(rtrim($raw, '/')), '.')) {
            throw new SystemException("'path' is '/folder/' for a section or '/folder/page.php' for one page; names are Latin letters, digits, - and _.");
        }
        $dir = self::folder($isSection ? $raw : (dirname($raw) === '/' ? '/' : dirname($raw)), 'path');
        $name = $isSection ? 'index.php' : basename($raw);
        if ($isSection && $dir === '') {
            throw new SystemException('The home page already exists: give the folder of the new section, for example /about/team/.');
        }
        $title = self::text($params['title'] ?? '', 'title', 255, true);
        $description = self::text($params['description'] ?? '', 'description', 500, false);
        $keywords = self::text($params['keywords'] ?? '', 'keywords', 500, false);
        $content = is_string($params['content'] ?? null) ? trim($params['content']) : '';
        if ($content === '') {
            throw new SystemException("'content' is required: the text of the page (HTML is allowed).");
        }
        if (strlen($content) > self::MAX_PAGE_BYTES) {
            throw new SystemException("'content' is larger than " . self::MAX_PAGE_BYTES . ' bytes.');
        }
        if (str_contains($content, '<?') || str_contains($content, '<%') || preg_match('/<\s*script\b/i', $content)) {
            throw new SystemException("'content' is text and HTML only: no PHP code and no <script>.");
        }
        ActiveContent::assertNoneAdded('', $content, 'content');

        // the folders that have to be made, from the first missing one down
        $segments = $dir === '' ? [] : explode('/', trim($dir, '/'));
        $existing = '';
        $missing = [];
        foreach ($segments as $segment) {
            if (!$missing && is_dir($docRoot . $existing . '/' . $segment)) {
                $existing .= '/' . $segment;
            } else {
                $missing[] = $segment;
            }
        }
        self::assertInside($docRoot, $existing);
        if ($missing && !$isSection) {
            throw new SystemException("Folder '{$dir}' does not exist: create the section first ('{$dir}/').");
        }
        foreach ($missing as $segment) {
            if (!preg_match('/^[A-Za-z0-9_\-]+$/', $segment)) {
                throw new SystemException("A new folder is named with Latin letters, digits, - and _: '{$segment}' is not.");
            }
        }
        if (count($missing) > self::MAX_NEW_FOLDERS) {
            throw new SystemException('No more than ' . self::MAX_NEW_FOLDERS . ' new nested folders at once.');
        }
        $file = $docRoot . $dir . '/' . $name;
        $url = ($dir === '' ? '' : $dir) . '/' . ($isSection ? '' : $name);
        if (file_exists($file)) {
            throw new SystemException("'{$url}' already exists. Its text is changed with bitrix_update_page_content.");
        }

        $plan = [
            'url' => $url,
            'file' => $dir . '/' . $name,
            'title' => $title,
            'kind' => $isSection ? 'section' : 'page',
            'new_folders' => $missing ? array_map(static fn($n) => $existing . '/' . implode('/', array_slice($missing, 0, $n + 1)), array_keys($missing)) : [],
            'content_bytes' => strlen($content),
        ];
        $warnings = ['The page is not in any menu yet: add it with bitrix_update_menu if it should be.'];
        if (self::isDryRun($params)) {
            return ['dry_run' => true, 'will_create' => $plan, 'warnings' => $warnings];
        }

        $made = [];
        $path = $existing;
        foreach ($missing as $segment) {
            $path .= '/' . $segment;
            if (!mkdir($docRoot . $path, 0755) && !is_dir($docRoot . $path)) {
                throw new SystemException("Could not create the folder '{$path}'.");
            }
            $made[] = $path;
        }
        $source = self::pageSource($title, $content, $description, $keywords);
        if (file_put_contents($file, $source, LOCK_EX) === false) {
            throw new SystemException("Could not write the page '{$url}'.");
        }
        $section = '';
        if ($isSection && $made && !is_file($docRoot . $dir . '/.section.php')) {
            $section = "<?php\n\$sSectionName = \"" . self::php($title) . "\";\n\$arDirProperties = [];\n";
            file_put_contents($docRoot . $dir . '/.section.php', $section, LOCK_EX);
        }
        BXClearCache(true, '/');

        return [
            'dry_run' => false,
            'message' => ($isSection ? 'Section' : 'Page') . " '{$url}' created",
            'created' => $plan,
            'warnings' => $warnings,
            'undo' => UndoService::make(
                [['action' => 'remove_created_page', 'params' => [
                    'file' => $dir . '/' . $name,
                    'sha1' => sha1($source),
                    'section_sha1' => $section !== '' ? sha1($section) : '',
                    'folders' => array_reverse($made),
                    'site_lid' => $siteId,
                    'tag' => UndoService::tag('remove_created_page', [$siteId, $dir . '/' . $name, sha1($source), $section !== '' ? sha1($section) : '', array_reverse($made)]),
                ]]],
                ["page:{$dir}/{$name}"]
            ),
        ];
    }

    /**
     * Undo of createPage: the file goes only if it is still exactly what was created (nobody has
     * edited it since), and the folders made for it go only when empty.
     */
    public static function removeCreatedPage(array $params): array
    {
        $siteId = self::siteId($params);
        $docRoot = self::docRoot($siteId);
        $rel = (string)($params['file'] ?? '');
        if (!preg_match('~^(/[A-Za-z0-9_\-.]+)*/[A-Za-z0-9_\-]+\.php$~', $rel)) {
            throw new SystemException('Not a page made by the assistant.');
        }
        UndoService::assertTag('remove_created_page', [
            $siteId, $rel, (string)($params['sha1'] ?? ''), (string)($params['section_sha1'] ?? ''), array_values((array)($params['folders'] ?? [])),
        ], $params['tag'] ?? null);
        $dir = self::folder(dirname($rel) === '/' ? '/' : dirname($rel), 'file');
        self::assertInside($docRoot, $dir);
        $file = $docRoot . $dir . '/' . basename($rel);
        if (!is_file($file)) {
            return ['removed' => false, 'message' => 'The page is already gone.'];
        }
        if (!hash_equals((string)($params['sha1'] ?? ''), sha1((string)file_get_contents($file)))) {
            throw new SystemException('The page was edited after it was created: it is not removed. Remove it in the administrative part if it is not needed.');
        }
        if (!@unlink($file)) {
            throw new SystemException('Could not remove the page.');
        }
        $sectionFile = $docRoot . $dir . '/.section.php';
        $sectionSha = (string)($params['section_sha1'] ?? '');
        if ($sectionSha !== '' && is_file($sectionFile) && hash_equals($sectionSha, sha1((string)file_get_contents($sectionFile)))) {
            @unlink($sectionFile);
        }
        foreach ((array)($params['folders'] ?? []) as $folder) {
            try {
                $folder = self::folder((string)$folder, 'folders');
            } catch (SystemException $e) {
                continue;
            }
            if ($folder !== '' && is_dir($docRoot . $folder)) {
                @rmdir($docRoot . $folder); // only an empty folder goes
            }
        }
        BXClearCache(true, '/');

        return ['removed' => true, 'message' => "The created page '{$rel}' is removed."];
    }
}
