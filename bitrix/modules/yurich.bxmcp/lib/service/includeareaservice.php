<?php
namespace Mcp\Gateway\Service;

use Bitrix\Main\Application;
use Bitrix\Main\IO\Path;
use Bitrix\Main\SystemException;

/**
 * Include areas: the small files Bitrix puts into the header, the footer and the side of pages
 * (phone, address, opening hours, «about us»). They are found where Bitrix keeps them: the
 * /include/ folder of each site, the include folder of the site template, the files the template's
 * header and footer show with bitrix:main.include, and section areas (sect_*.php) and page areas
 * (*_inc.php) in the public folders.
 *
 * Only text and HTML change. A file with PHP logic other than the standard prolog check is shown
 * but never edited here; every change is previewed, backed up and can be undone like a page.
 */
class IncludeAreaService
{
    /** Folders of the public part that never hold areas or pages to edit. */
    private const SKIP_DIRS = ['bitrix', 'local', 'upload', 'include', 'api', 'cgi-bin', 'node_modules', 'vendor', 'tmp'];
    private const AREA_EXTENSIONS = ['php', 'html', 'htm', 'txt'];
    private const MAX_DEPTH = 4;
    private const MAX_DIRS = 1500;
    private const MAX_AREAS = 300;
    private const MAX_PAGES = 1500;
    private const MAX_FILE_BYTES = 262144;
    private const PREVIEW_CHARS = 300;

    /** @var array|null the template includes, read once per request */
    private static ?array $templateCache = null;

    private static function docRoot(): string
    {
        return rtrim(Path::normalize(Application::getDocumentRoot()), '/');
    }

    /** Active sites with their folder, in the form '/', '/en/'. */
    private static function siteDirs(): array
    {
        $dirs = [];
        $res = \CSite::GetList('sort', 'asc', ['ACTIVE' => 'Y']);
        while ($site = $res->Fetch()) {
            $docRoot = rtrim((string)($site['DOC_ROOT'] ?? ''), '/');
            if ($docRoot !== '' && Path::normalize($docRoot) !== self::docRoot()) {
                continue; // a site in another document root is not reachable from here
            }
            $dir = '/' . trim((string)$site['DIR'], '/');
            $dirs[(string)$site['LID']] = rtrim($dir, '/') . '/';
        }
        return $dirs ?: ['s1' => '/'];
    }

    /** Folders of the templates the active sites use, as '/local/templates/x' or '/bitrix/templates/x'. */
    private static function templateDirs(): array
    {
        $root = self::docRoot();
        $out = [];
        foreach (array_keys(self::siteDirs()) as $lid) {
            $res = \CSite::GetTemplateList($lid);
            while ($row = $res->Fetch()) {
                $name = (string)$row['TEMPLATE'];
                if (!preg_match('/^[A-Za-z0-9_.\-]+$/', $name) || $name === '.' || $name === '..') {
                    continue;
                }
                foreach (['/local/templates/', '/bitrix/templates/'] as $base) {
                    if (is_dir($root . $base . $name)) {
                        $out[$base . $name] = $lid;
                        break;
                    }
                }
            }
        }
        return $out;
    }

    /**
     * The files a template shows with bitrix:main.include, and the suffixes of section and page areas.
     *
     * @return array{0: array<string, string[]>, 1: string[]} [area path => [template files]], suffixes
     */
    private static function templateIncludes(): array
    {
        if (self::$templateCache !== null) {
            return self::$templateCache;
        }
        $root = self::docRoot();
        $sites = self::siteDirs();
        $found = [];
        $suffixes = ['inc'];
        foreach (self::templateDirs() as $tpl => $lid) {
            $siteDir = $sites[$lid] ?? '/';
            foreach (glob($root . $tpl . '/*.php') ?: [] as $file) {
                if (filesize($file) > self::MAX_FILE_BYTES) {
                    continue;
                }
                $code = (string)file_get_contents($file);
                $offset = 0;
                while (($pos = stripos($code, 'bitrix:main.include', $offset)) !== false) {
                    $offset = $pos + 19;
                    $chunk = substr($code, $pos, 700);
                    $end = strpos($chunk, ');');
                    if ($end !== false) {
                        $chunk = substr($chunk, 0, $end);
                    }
                    if (preg_match('/["\']AREA_FILE_SUFFIX["\']\s*=>\s*["\']([A-Za-z0-9_]+)["\']/', $chunk, $m)) {
                        $suffixes[] = $m[1];
                    }
                    if (!preg_match('/["\']PATH["\']\s*=>\s*(SITE_DIR|SITE_TEMPLATE_PATH)?\s*\.?\s*["\']([^"\'<>]+)["\']/', $chunk, $m)) {
                        continue;
                    }
                    $rel = $m[2];
                    if ($m[1] === 'SITE_DIR') {
                        $rel = $siteDir . ltrim($rel, '/');
                    } elseif ($m[1] === 'SITE_TEMPLATE_PATH') {
                        $rel = $tpl . '/' . ltrim($rel, '/');
                    } elseif ($rel === '' || $rel[0] !== '/') {
                        continue;
                    }
                    $rel = '/' . ltrim(preg_replace('#/+#', '/', $rel), '/');
                    $found[$rel][] = substr($file, strlen($root));
                }
            }
        }
        foreach ($found as $rel => $files) {
            $found[$rel] = array_values(array_unique($files));
        }
        return self::$templateCache = [$found, array_values(array_unique($suffixes))];
    }

    /** Files of a folder and its subfolders up to $depth, with one of the extensions. */
    private static function filesIn(string $absDir, int $depth, array &$out, int $cap): void
    {
        if ($depth < 0 || count($out) >= $cap || !is_dir($absDir)) {
            return;
        }
        foreach (scandir($absDir) ?: [] as $name) {
            if ($name === '' || $name[0] === '.') {
                continue;
            }
            $path = $absDir . '/' . $name;
            if (is_dir($path)) {
                self::filesIn($path, $depth - 1, $out, $cap);
            } elseif (in_array(strtolower(pathinfo($name, PATHINFO_EXTENSION)), self::AREA_EXTENSIONS, true)) {
                $out[] = $path;
                if (count($out) >= $cap) {
                    return;
                }
            }
        }
    }

    /**
     * Walk the public folders once: section and page areas, and (when asked) the pages themselves.
     *
     * @return array{areas: array<string, string>, pages: string[], complete: bool}
     */
    private static function walkPublic(array $suffixes, bool $withPages): array
    {
        $root = self::docRoot();
        $areaRe = '/^(sect_[A-Za-z0-9_]+|[A-Za-z0-9_\-]+_(' . implode('|', array_map('preg_quote', $suffixes)) . '))\.php$/';
        $areas = [];
        $pages = [];
        $dirs = 0;
        $complete = true;
        $queue = [['', 0]];
        while ($queue) {
            [$rel, $depth] = array_shift($queue);
            if (++$dirs > self::MAX_DIRS) {
                $complete = false;
                break;
            }
            foreach (scandir($root . $rel) ?: [] as $name) {
                if ($name === '' || $name[0] === '.' || !preg_match('/^[A-Za-z0-9_.\-]+$/', $name)) {
                    continue;
                }
                $path = $rel . '/' . $name;
                if (is_dir($root . $path)) {
                    if ($depth < self::MAX_DEPTH && !($rel === '' && in_array(strtolower($name), self::SKIP_DIRS, true))) {
                        $queue[] = [$path, $depth + 1];
                    }
                    continue;
                }
                if (preg_match($areaRe, $name)) {
                    $areas[$path] = strpos($name, 'sect_') === 0 ? 'section' : 'page_area';
                } elseif ($withPages && strtolower(pathinfo($name, PATHINFO_EXTENSION)) === 'php'
                    && !($rel === '' && strtolower($name) === 'urlrewrite.php')) {
                    if (count($pages) >= self::MAX_PAGES) {
                        $complete = false;
                        continue;
                    }
                    $pages[] = $path;
                }
            }
        }
        sort($pages);
        return ['areas' => $areas, 'pages' => $pages, 'complete' => $complete];
    }

    /**
     * Every include area of the site: [path => ['kind' => ..., 'used_in' => [...]]], plus whether the walk was complete.
     *
     * @return array{areas: array<string, array{kind: string, used_in: string[]}>, pages: string[], complete: bool}
     */
    public static function discover(bool $withPages = false): array
    {
        $root = self::docRoot();
        [$fromTemplates, $suffixes] = self::templateIncludes();
        $areas = [];
        $add = static function (string $rel, string $kind, array $usedIn = []) use (&$areas, $root): void {
            if (count($areas) >= self::MAX_AREAS || !is_file($root . $rel)) {
                return;
            }
            try {
                PageService::resolveSafePath($rel);
            } catch (SystemException $e) {
                return; // a closed folder or a file type that is never edited
            }
            if (!isset($areas[$rel])) {
                $areas[$rel] = ['kind' => $kind, 'used_in' => []];
            }
            $areas[$rel]['used_in'] = array_values(array_unique(array_merge($areas[$rel]['used_in'], $usedIn)));
        };

        foreach ($fromTemplates as $rel => $usedIn) {
            $add($rel, strpos($rel, '/templates/') !== false ? 'template' : 'include', $usedIn);
        }
        foreach (self::siteDirs() as $dir) {
            $files = [];
            self::filesIn($root . rtrim($dir, '/') . '/include', 2, $files, self::MAX_AREAS);
            foreach ($files as $file) {
                $add(substr($file, strlen($root)), 'include');
            }
        }
        foreach (array_keys(self::templateDirs()) as $tpl) {
            $files = [];
            self::filesIn($root . $tpl . '/include', 2, $files, self::MAX_AREAS);
            foreach ($files as $file) {
                $add(substr($file, strlen($root)), 'template');
            }
        }
        $walk = self::walkPublic($suffixes, $withPages);
        foreach ($walk['areas'] as $rel => $kind) {
            $add($rel, $kind);
        }
        ksort($areas);

        return [
            'areas' => $areas,
            'pages' => array_values(array_filter($walk['pages'], static fn($p) => !isset($areas[$p]))),
            'complete' => $walk['complete'] && count($areas) < self::MAX_AREAS,
        ];
    }

    /** none | prolog | logic: what PHP the file holds. */
    public static function phpKind(string $content): string
    {
        $blocks = PageService::phpBlocks($content);
        if (!$blocks) {
            return 'none';
        }
        foreach ($blocks as $block) {
            if (!self::isProlog($block)) {
                return 'logic';
            }
        }
        return 'prolog';
    }

    /** The standard first line of an include area: «if (!defined('B_PROLOG_INCLUDED') ...) die();». */
    private static function isProlog(string $block): bool
    {
        $code = preg_replace('/\s+/', '', $block);
        $code = preg_replace('/^<\?(php)?/i', '', $code);
        $code = preg_replace('/\?>$/', '', $code);
        return (bool)preg_match(
            '/^if\(!defined\(([\'"])B_PROLOG_INCLUDED\1\)\|\|B_PROLOG_INCLUDED!==?true\)(\{)?(die|exit)(\(\))?;?\}?;?$/i',
            $code
        );
    }

    /** The part of the file outside PHP: what visitors see. */
    public static function visibleHtml(string $content): string
    {
        $html = '';
        foreach (token_get_all($content) as $token) {
            if (is_array($token) && $token[0] === T_INLINE_HTML) {
                $html .= $token[1];
            }
        }
        return $html;
    }

    public static function plainText(string $html): string
    {
        $text = html_entity_decode(strip_tags(str_replace(['<br>', '<br/>', '<br />', '</p>', '</div>', '</li>'], ' ', $html)), ENT_QUOTES | ENT_HTML5, CharsetService::siteCharset());
        return trim(preg_replace('/\s+/u', ' ', $text));
    }

    private static function shorten(string $text, int $chars): string
    {
        return mb_strlen($text) > $chars ? mb_substr($text, 0, $chars) . '…' : $text;
    }

    /** Whether the path is one Bitrix uses as an include area (no full scan needed). */
    private static function isAreaPath(string $rel): bool
    {
        $name = basename($rel);
        if (preg_match('/^sect_[A-Za-z0-9_]+\.php$/', $name) || preg_match('/^[A-Za-z0-9_\-]+_inc\.php$/', $name)) {
            return true;
        }
        if (preg_match('#(^|/)include/#', ltrim($rel, '/'))) {
            return true;
        }
        return isset(self::templateIncludes()[0][$rel]);
    }

    /** '/include/phone.php' with one leading slash and no doubled ones; the safety checks are PageService's. */
    private static function normalise(string $path): string
    {
        $path = trim($path);
        if ($path === '' || strpos($path, "\0") !== false) {
            throw new SystemException('Invalid file path.');
        }
        $full = PageService::resolveSafePath($path);
        return substr($full, strlen(self::docRoot()));
    }

    /**
     * The include areas of the site with a short text of each, or one area in full.
     *
     * Params: path (one area in full), search (only areas whose text holds it).
     */
    public static function listAreas(array $params): array
    {
        $root = self::docRoot();
        if (!empty($params['path'])) {
            $rel = self::normalise((string)$params['path']);
            if (!is_file($root . $rel)) {
                throw new SystemException("Include area '{$rel}' not found.");
            }
            if (!self::isAreaPath($rel)) {
                BulkGuard::refuse('not_an_area', "'{$rel}' is not an include area.", ['path' => $rel]);
            }
            $content = (string)file_get_contents($root . $rel);
            $kind = self::phpKind($content);
            $html = self::visibleHtml($content);
            return [
                'path' => $rel,
                'php' => $kind,
                'editable' => $kind !== 'logic',
                'html' => $html,
                'text' => self::plainText($html),
                'used_in' => self::templateIncludes()[0][$rel] ?? [],
                'size' => strlen($content),
            ];
        }

        $search = isset($params['search']) ? trim((string)$params['search']) : '';
        $found = self::discover();
        $items = [];
        foreach ($found['areas'] as $rel => $info) {
            if (filesize($root . $rel) > self::MAX_FILE_BYTES) {
                continue;
            }
            $content = (string)file_get_contents($root . $rel);
            $html = self::visibleHtml($content);
            $text = self::plainText($html);
            if ($search !== '' && mb_stripos($html, $search) === false && mb_stripos($text, $search) === false) {
                continue;
            }
            $kind = self::phpKind($content);
            $item = [
                'path' => $rel,
                'kind' => $info['kind'],
                'used_in' => $info['used_in'],
                'php' => $kind,
                'editable' => $kind !== 'logic',
                'text' => self::shorten($text, self::PREVIEW_CHARS),
            ];
            if ($search !== '') {
                $item['occurrences'] = mb_substr_count(mb_strtolower($html), mb_strtolower($search));
            }
            $items[] = $item;
        }

        return [
            'count' => count($items),
            'areas' => $items,
            'scan_complete' => $found['complete'],
        ] + ($search !== '' ? ['search' => $search] : []);
    }

    /**
     * Change the text of one include area: a fragment (old_text → new_text, every place in the file) or the
     * whole visible HTML (html). With dry_run (the default) nothing is written and the answer shows the change.
     */
    public static function updateArea(array $params): array
    {
        $root = self::docRoot();
        $rel = self::normalise((string)($params['path'] ?? ''));
        if (!is_file($root . $rel)) {
            throw new SystemException("Include area '{$rel}' not found.");
        }
        if (!self::isAreaPath($rel)) {
            BulkGuard::refuse('not_an_area', "'{$rel}' is not an include area: use update_page_content for pages.", ['path' => $rel]);
        }
        $dryRun = ($params['dry_run'] ?? true) !== false;
        $content = (string)file_get_contents($root . $rel);
        if (self::phpKind($content) === 'logic') {
            BulkGuard::refuse('area_has_code', "'{$rel}' holds PHP code: it is shown but not edited here.", ['path' => $rel]);
        }

        $hasFragment = isset($params['old_text']) && (string)$params['old_text'] !== '';
        $hasHtml = array_key_exists('html', $params) && $params['html'] !== null;
        if ($hasFragment === $hasHtml) {
            BulkGuard::refuse('area_what_to_change', "Give either old_text with new_text, or html.");
        }
        $oldHtml = self::visibleHtml($content);
        if ($hasFragment) {
            $old = (string)$params['old_text'];
            $newText = (string)($params['new_text'] ?? '');
            if (strpos($newText, '<?') !== false) {
                BulkGuard::refuse('php_in_text', 'The new text must not contain PHP code.');
            }
            $occurrences = substr_count($oldHtml, $old);
            if ($occurrences === 0) {
                BulkGuard::refuse('text_not_in_area', "The text is not in '{$rel}'.", ['path' => $rel, 'text' => mb_substr(self::plainText($oldHtml), 0, 200)]);
            }
            if ($old === $newText) {
                BulkGuard::refuse('same_text', 'The new text is the same as the old one.');
            }
            $new = str_replace($old, $newText, $content);
            $contexts = PageService::contexts($oldHtml, $old);
        } else {
            $html = (string)$params['html'];
            if (strpos($html, '<?') !== false) {
                BulkGuard::refuse('php_in_text', 'The new text must not contain PHP code.');
            }
            // the prolog check (and the line break after it) stays where it was
            $prefix = '';
            $tokens = token_get_all($content);
            foreach ($tokens as $token) {
                if (is_array($token) && $token[0] === T_INLINE_HTML) {
                    break;
                }
                $prefix .= is_array($token) ? $token[1] : $token;
            }
            $new = $prefix . $html;
            $occurrences = null;
            $contexts = [];
            if ($new === $content) {
                BulkGuard::refuse('same_text', 'The new text is the same as the old one.');
            }
        }
        PageService::assertNoCodeChange($root . $rel, $content, $new);
        // the preview already says no: an area is shown on every page, a script in it would run everywhere
        if ($hasFragment) {
            ActiveContent::assertNoneAddedByReplace($content, $old, $newText, $rel);
        } else {
            ActiveContent::assertNoneAdded($content, $new, $rel);
        }
        if (self::phpKind($new) === 'logic') {
            BulkGuard::refuse('php_in_text', 'The new text must not contain PHP code.');
        }

        $newHtml = self::visibleHtml($new);
        $result = [
            'path' => $rel,
            'dry_run' => $dryRun,
            'before' => self::shorten(self::plainText($oldHtml), 1500),
            'after' => self::shorten(self::plainText($newHtml), 1500),
            'before_html' => self::shorten($oldHtml, 3000),
            'after_html' => self::shorten($newHtml, 3000),
            'used_in' => self::templateIncludes()[0][$rel] ?? [],
        ];
        if ($occurrences !== null) {
            $result['occurrences'] = $occurrences;
            $result['context'] = $contexts;
        }
        if ($dryRun) {
            $result['message'] = 'Preview only, nothing changed.';
            return $result;
        }
        $written = PageService::updatePageContent($rel, $new, null, true);
        $result['updated'] = true;
        $result['backup_created'] = $written['backup_created'];
        if (isset($written['undo'])) {
            $result['undo'] = $written['undo'];
        }
        $result['message'] = "Include area '{$rel}' updated.";

        return $result;
    }
}
