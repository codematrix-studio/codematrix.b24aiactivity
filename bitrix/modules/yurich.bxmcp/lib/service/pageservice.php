<?php
namespace Mcp\Gateway\Service;

use Bitrix\Main\Application;
use Bitrix\Main\IO\Path;
use Bitrix\Main\Loader;
use Bitrix\Main\SystemException;
use CIBlockElement;

class PageService
{
    /** File types an AI agent may read and edit. */
    private const ALLOWED_EXTENSIONS = ['php', 'html', 'htm', 'txt', 'md'];

    /** Read only, and only inside site templates: the styles and scripts of the design, never edited. */
    private const READ_ONLY_EXTENSIONS = ['css', 'js'];

    /** Never touched, even inside the allowed extensions. */
    private const FORBIDDEN_PREFIXES = [
        '/bitrix/',
        '/upload/',
        // the code of the site, its components, libraries and settings: they may hold passwords and keys.
        // Only /local/templates/ (the design, its include areas) stays open, see OPEN_PREFIXES
        '/local/',
    ];

    /** Parts of the closed folders that hold the design of the site and its include areas, not code. */
    private const OPEN_PREFIXES = ['/bitrix/templates/', '/local/templates/'];

    /**
     * Folders closed wherever they are: libraries, scripts called by other programs (exchange with 1C and
     * CRM, webhooks, cron jobs, AJAX handlers, APIs) and developers' tools. Their code often holds keys.
     */
    private const FORBIDDEN_DIRS = [
        'vendor', 'node_modules', 'ajax', 'api', 'cron', 'exchange', 'cli', 'scripts', 'tools', 'service', 'services',
        'integration', 'integrations', 'webhook', 'webhooks',
    ];

    private const FORBIDDEN_NAMES = ['.htaccess', 'dbconn.php', 'urlrewrite.php', 'robots.txt'];

    /** Parts of a file name that mean settings or secrets, not a page. */
    private const FORBIDDEN_NAME_PARTS = ['config', 'settings', 'secret', 'password', 'passwd', '.env', 'composer.'];

    /** The files starting with a dot that belong to the pages: the section title and its menus. */
    private const DOT_FILES_RE = '/^\.(section\.php|[a-z0-9_\-]+\.menu\.php)$/';

    /**
     * Resolve a site-relative path to an absolute one, rejecting traversal,
     * system directories and non-content file types.
     */
    public static function resolveSafePath(string $relativePath, bool $forRead = false): string
    {
        $verb = $forRead ? 'Reading' : 'Editing';
        $docRoot = rtrim(Path::normalize(Application::getDocumentRoot()), '/');
        $raw = trim($relativePath);
        if (str_contains($raw, "\0") || str_contains($raw, '\\')) {
            throw new SystemException('Invalid file path.');
        }
        // normalise BEFORE any check: '/./bitrix/', '//local//php_interface' or '/BITRIX/' must not slip past
        // the closed folders and then be resolved into them by the file system
        $segments = [];
        foreach (explode('/', $raw) as $segment) {
            if ($segment === '' || $segment === '.') {
                continue;
            }
            // '..', and what Windows would quietly turn into another name: a trailing dot or space
            // ('/bitrix./'), 8.3 short names ('SETTIN~1.PHP') and streams ('page.php::$DATA')
            // an allowlist, not a blacklist: Latin letters, digits, '_', '-' and '.', never a trailing dot.
            // Windows would otherwise quietly rewrite a name ('/bitrix./', 'SETTIN~1.PHP', 'page.php::$DATA',
            // the wildcards '<', '>', '"') into one of the closed folders or files
            if ($segment === '..' || !preg_match('/^[A-Za-z0-9_.\-]+$/', $segment) || str_ends_with($segment, '.')) {
                throw new SystemException('Invalid file path.');
            }
            $segments[] = $segment;
        }
        if ($segments === []) {
            throw new SystemException('Invalid file path.');
        }
        $cleanRel = '/' . implode('/', $segments);
        $lowerRel = strtolower($cleanRel);

        $name = basename($cleanRel);
        $lowerName = strtolower($name);
        if ($lowerName === 'robots.txt') {
            BulkGuard::refuse(
                'robots_own_tool',
                "{$verb} robots.txt is not allowed here: it has its own tools, get_robots and update_robots, with their checks.",
                ['path' => $cleanRel]
            );
        }
        $closed = static function (string $what) use ($cleanRel): void {
            BulkGuard::refuse('closed_path', "Файл «{$cleanRel}» закрыт для ассистента ({$what}): это служебная часть сайта "
                . '(код, библиотеки, обмен с другими программами, настройки), где бывают пароли и ключи. '
                . 'Доступны тексты страниц, включаемые области и шаблоны сайта.', ['path' => $cleanRel]);
        };
        $isOpen = false;
        foreach (self::OPEN_PREFIXES as $prefix) {
            // site templates (header and footer texts, include areas) are editable, the core and the code are not
            $isOpen = $isOpen || str_starts_with($lowerRel, $prefix);
        }
        foreach (self::FORBIDDEN_PREFIXES as $prefix) {
            if (!$isOpen && str_starts_with($lowerRel . '/', $prefix)) {
                $closed("папка {$prefix}");
            }
        }
        $dirs = array_slice(explode('/', $lowerRel), 1, -1);
        foreach ($dirs as $dir) {
            // '/.git/', '/local/.cache/' and the like: hidden folders are never pages
            if ($dir[0] === '.' || in_array($dir, self::FORBIDDEN_DIRS, true)) {
                $closed("папка /{$dir}/");
            }
        }
        if (in_array($lowerName, self::FORBIDDEN_NAMES, true)
            || ($lowerName[0] === '.' && !preg_match(self::DOT_FILES_RE, $lowerName))) {
            $closed("служебный файл {$name}");
        }
        foreach (self::FORBIDDEN_NAME_PARTS as $part) {
            if (str_contains($lowerName, $part)) {
                $closed("по имени это настройки или секреты");
            }
        }

        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        // styles and scripts only inside site templates, where they are public files of the design
        $inTemplates = str_starts_with($lowerRel, '/local/templates/') || str_starts_with($lowerRel, '/bitrix/templates/');
        $allowed = $forRead && $inTemplates ? array_merge(self::ALLOWED_EXTENSIONS, self::READ_ONLY_EXTENSIONS) : self::ALLOWED_EXTENSIONS;
        if (!in_array($ext, $allowed, true)) {
            $types = implode(', ', $allowed);
            throw new SystemException("{$verb} files of this type is not allowed: {$name}. Allowed: {$types}.");
        }

        return Path::normalize($docRoot . $cleanRel);
    }

    /**
     * The PHP code of a file, block by block, as PHP itself splits it: the tokenizer knows that a '?>' inside
     * a string, heredoc or comment does not end the code, which a regular expression cannot tell.
     */
    public static function phpBlocks(string $content): array
    {
        $blocks = [];
        $current = '';
        foreach (token_get_all($content) as $token) {
            if (is_array($token) && $token[0] === T_INLINE_HTML) {
                if ($current !== '') {
                    $blocks[] = $current;
                    $current = '';
                }
                continue;
            }
            $current .= is_array($token) ? $token[1] : $token;
        }
        if ($current !== '') {
            $blocks[] = $current;
        }
        return $blocks;
    }

    /**
     * Every piece that some PHP setup could run, read without the tokenizer: whatever short_open_tag
     * or asp_tags this process has, a folder may run with other settings. Any `<?` (but an XML
     * declaration), `<%` and `<script language="php">` up to its end counts.
     *
     * @return string[]
     */
    public static function codeOpeners(string $content): array
    {
        preg_match_all(
            '~<\?(?!xml\s+version\b).*?(?:\?>|$)|<%.*?(?:%>|$)|<script\b[^>]*\blanguage\s*=\s*["\']?\s*php\b.*?(?:</script\s*>|$)~is',
            $content,
            $m
        );

        return $m[0];
    }

    public static function assertNoCodeChange(string $fullPath, string $old, string $new): void
    {
        if (strtolower(pathinfo($fullPath, PATHINFO_EXTENSION)) === 'php') {
            if (self::phpBlocks($old) !== self::phpBlocks($new) || self::codeOpeners($old) !== self::codeOpeners($new)) {
                throw new SystemException('Changing PHP code is not allowed: only text and HTML outside <?php ... ?> may be edited.');
            }
        } elseif (str_contains($new, '<?')) {
            // a static file never gets an opening tag, whatever the server's short_open_tag says
            throw new SystemException('PHP code is not allowed in this file type.');
        }
    }

    /**
     * Backups live in /bitrix/backup/yurich_bxmcp (denied to web access), never next to public pages.
     */
    private static function backupPath(string $fullPath): string
    {
        $docRoot = rtrim(Path::normalize(Application::getDocumentRoot()), '/');
        $dir = $docRoot . '/bitrix/backup/yurich_bxmcp';
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        if (!is_file($dir . '/.htaccess')) {
            file_put_contents($dir . '/.htaccess', "Require all denied\nDeny from all\n");
            file_put_contents($dir . '/index.html', '');
        }
        $rel = ltrim(substr($fullPath, strlen($docRoot)), '/');
        return $dir . '/' . date('Ymd_His') . '__' . str_replace('/', '__', $rel);
    }

    public static function getPageContent(string $path): array
    {
        $fullPath = self::resolveSafePath($path, true);

        if (!is_file($fullPath)) {
            throw new SystemException("Page or file '{$path}' not found on server.");
        }

        $content = (string)file_get_contents($fullPath);

        return [
            'path' => $path,
            'size' => strlen($content),
            'content' => $content,
        ];
    }

    /**
     * An undo step that puts a page back carries a tag made with the site's own key: only such a step may bring
     * back the scripts or counters the change removed. Anything else adds no new active content.
     */
    private static function restoreTag(string $path, string $content): string
    {
        return UndoService::tag('restore_page', [$path, sha1($content)]);
    }

    /**
     * @param bool $editsChecked The caller checked each of its replacements with ActiveContent::addedByReplace():
     *                           the whole file is then compared by count only
     */
    public static function updatePageContent(string $path, string $content, $restoreTag = null, bool $editsChecked = false): array
    {
        $fullPath = self::resolveSafePath($path);
        $old = is_file($fullPath) ? (string)file_get_contents($fullPath) : '';

        self::assertNoCodeChange($fullPath, $old, $content);
        $restoring = UndoService::validTag('restore_page', [$path, sha1($content)], $restoreTag);
        if (!$restoring && $editsChecked) {
            ActiveContent::assertNoneGrown($old, $content, $path);
        } elseif (!$restoring) {
            ActiveContent::assertNoneAdded($old, $content, $path);
        }

        if ($old !== '') {
            $backup = self::backupPath($fullPath);
            if (!copy($fullPath, $backup)) {
                throw new SystemException('Could not create a backup copy, aborting.');
            }
        }

        if (file_put_contents($fullPath, $content, LOCK_EX) === false) {
            throw new SystemException("Failed to write content to file '{$path}'.");
        }

        BXClearCache(true, '/');

        $result = [
            'path' => $path,
            'updated' => true,
            'size' => strlen($content),
            'backup_created' => $old !== '',
            'message' => "Page '{$path}' successfully updated.",
        ];
        if ($old !== '' && strlen($old) <= UndoService::MAX_TEXT_BYTES) {
            $result['undo'] = UndoService::make(
                [['action' => 'update_page_content', 'params' => ['path' => $path, 'content' => $old, 'restore_tag' => self::restoreTag($path, $old)]]],
                ["page:{$path}"]
            );
        }

        return $result;
    }

    public static function replacePageText(string $path, string $oldText, string $newText, bool $replaceAll = false): array
    {
        if ($oldText === '') {
            throw new SystemException('old_text must not be empty.');
        }

        $content = self::getPageContent($path)['content'];
        $count = substr_count($content, $oldText);

        if ($count === 0) {
            throw new SystemException("Target text '{$oldText}' not found on page '{$path}'.");
        }
        if ($count > 1 && !$replaceAll) {
            throw new SystemException("Text found {$count} times on '{$path}'. Provide a longer unique fragment or set replace_all=true.");
        }

        // each replaced occurrence on its own: away from scripts, handlers and script links
        ActiveContent::assertNoneAddedByReplace($content, $oldText, $newText, $path);
        $result = self::updatePageContent($path, str_replace($oldText, $newText, $content), null, true);
        $result['replacements'] = $count;
        return $result;
    }

    /** Files changed by one call of find_and_replace_text at most: a bigger plan is applied in parts. */
    private const MAX_REPLACE_FILES = 200;

    /**
     * Replace text across include areas (and, when asked, the public pages) and infoblock elements, with
     * one undo for everything. Only text outside PHP code changes: a file where the fragment sits inside
     * the code is listed in skipped_files and left as it is.
     * With $dryRun nothing is written; the response lists what would change.
     */
    public static function findAndReplaceText(
        string $oldText,
        string $newText,
        ?int $iblockId = null,
        bool $dryRun = true,
        $properties = null,
        bool $areas = true,
        bool $pages = false
    ): array {
        if (trim($oldText) === '') {
            throw new SystemException('old_text must not be empty.');
        }
        // the new text itself brings a script, a handler or a script link: refused before anything is read
        ActiveContent::assertNoneAdded($oldText, $newText, 'new_text');
        $skippedElements = [];

        $docRoot = rtrim(Path::normalize(Application::getDocumentRoot()), '/');
        $affectedFiles = [];
        $fileDetails = [];
        $skippedFiles = [];
        $leftOut = 0;
        $undoSteps = [];
        $undoTargets = [];
        $undoPartial = [];
        $undoBytes = 0;

        $targets = [];
        $scanComplete = true;
        if ($areas || $pages) {
            $found = IncludeAreaService::discover($pages);
            $scanComplete = $found['complete'];
            if ($areas) {
                foreach ($found['areas'] as $rel => $info) {
                    $targets[$rel] = $info['kind'];
                }
            }
            if ($pages) {
                foreach ($found['pages'] as $rel) {
                    $targets[$rel] = 'page';
                }
            }
        }
        $scanned = ['areas' => 0, 'pages' => 0];
        foreach ($targets as $rel => $kind) {
            $file = $docRoot . $rel;
            if (!is_file($file) || filesize($file) > 524288) {
                continue;
            }
            try {
                self::resolveSafePath($rel);
            } catch (SystemException $e) {
                continue; // a closed folder or file: not read, not listed
            }
            $scanned[$kind === 'page' ? 'pages' : 'areas']++;
            $content = (string)file_get_contents($file);
            if (!str_contains($content, $oldText)) {
                continue;
            }
            $new = str_replace($oldText, $newText, $content);
            try {
                self::assertNoCodeChange($file, $content, $new);
            } catch (SystemException $e) {
                $skippedFiles[] = ['path' => $rel, 'kind' => $kind, 'reason' => 'inside_php_code'];
                continue; // the fragment sits inside PHP code: skip the file
            }
            if (ActiveContent::addedByReplace($content, $oldText, $newText)) {
                // the replacement would add a script, a handler or a script link to this file, or edit next to one
                $skippedFiles[] = ['path' => $rel, 'kind' => $kind, 'reason' => 'active_content'];
                continue;
            }
            if (count($affectedFiles) >= self::MAX_REPLACE_FILES) {
                $leftOut++;
                continue;
            }
            if (!$dryRun) {
                try {
                    $written = self::updatePageContent($rel, $new, null, true);
                } catch (SystemException $e) {
                    // the rest still changes, and this file is named: nothing is half written in it
                    $skippedFiles[] = ['path' => $rel, 'kind' => $kind, 'reason' => 'write_failed'];
                    continue;
                }
                if (isset($written['undo'])) {
                    $undoBytes += strlen($content);
                    if ($undoBytes <= 2 * UndoService::MAX_TEXT_BYTES) {
                        $undoSteps = array_merge($undoSteps, $written['undo']['steps']);
                        $undoTargets = array_merge($undoTargets, $written['undo']['targets']);
                    } else {
                        $undoPartial[] = $rel;
                    }
                } else {
                    $undoPartial[] = $rel;
                }
            }
            $affectedFiles[] = $rel;
            $visible = IncludeAreaService::visibleHtml($content);
            $fileDetails[] = [
                'path' => $rel,
                'kind' => $kind,
                'occurrences' => substr_count($content, $oldText),
                'context' => self::contexts($visible !== '' ? $visible : $content, $oldText),
            ];
        }

        $affectedElements = [];
        if ($iblockId && $iblockId > 0 && Loader::includeModule('iblock')) {
            if (!IblockService::isIblockAllowed($iblockId)) {
                throw new SystemException("Access to infoblock #{$iblockId} is restricted.");
            }

            $res = CIBlockElement::GetList(
                [],
                ['IBLOCK_ID' => $iblockId, '?SEARCHABLE_CONTENT' => $oldText],
                false,
                ['nTopCount' => 200],
                ['ID', 'NAME', 'PREVIEW_TEXT', 'DETAIL_TEXT', 'PREVIEW_TEXT_TYPE', 'DETAIL_TEXT_TYPE']
            );

            $el = new CIBlockElement();
            while ($row = $res->Fetch()) {
                $fields = [];
                foreach (['NAME', 'PREVIEW_TEXT', 'DETAIL_TEXT'] as $f) {
                    if (str_contains((string)$row[$f], $oldText)) {
                        $value = str_replace($oldText, $newText, (string)$row[$f]);
                        // the same cleaning as update_element: HTML texts through the sanitizer, a name
                        // with markup too (a name is text, the sanitizer leaves plain text as it is)
                        $html = $f === 'NAME' ? strpos($value, '<') !== false
                            : strtolower((string)($row[$f . '_TYPE'] ?? 'html')) === 'html';
                        // an attempt is refused as it is written, and what the sanitizer leaves is checked again
                        $raw = $value;
                        if ($html) {
                            $value = ElementService::sanitizeHtml($value);
                        }
                        if (ActiveContent::addedByReplace((string)$row[$f], $oldText, $newText)
                            || ActiveContent::grown((string)$row[$f], $raw) || ActiveContent::grown((string)$row[$f], $value)) {
                            $skippedElements[] = ['id' => (int)$row['ID'], 'field' => $f, 'reason' => 'active_content'];
                            $fields = [];
                            break; // the element is left as it is, all of it
                        }
                        $fields[$f] = $value;
                    }
                }
                if ($fields) {
                    if (!$dryRun) {
                        $el->Update((int)$row['ID'], ActorService::stamp($fields));
                        $oldFields = [];
                        foreach (array_keys($fields) as $f) {
                            $oldFields[$f] = (string)$row[$f];
                        }
                        $undoSteps[] = ['action' => 'update_element', 'params' => [
                            'iblock_id' => $iblockId,
                            'element_id' => (int)$row['ID'],
                            'fields' => $oldFields,
                        ]];
                        $undoTargets[] = 'element:' . (int)$row['ID'];
                    }
                    $affectedElements[] = ['id' => (int)$row['ID'], 'name' => $row['NAME']];
                }
            }

            if (!$dryRun && $affectedElements) {
                ElementService::clearIblockTaggedCache($iblockId);
            }
        }

        $affectedProperties = [];
        if ($properties !== null && $properties !== false) {
            if (!$iblockId || $iblockId < 1) {
                throw new SystemException("'properties' needs 'iblock_id': properties are searched inside one infoblock.");
            }
            $found = self::replaceInProperties($iblockId, $oldText, $newText, $dryRun, $properties, $undoSteps, $undoTargets, $undoPartial, $undoBytes, $skippedElements);
            $affectedProperties = $found;
        }

        $response = [
            'dry_run' => $dryRun,
            'affected_files' => $affectedFiles,
            'files' => $fileDetails,
            'skipped_files' => $skippedFiles,
            'scanned' => $scanned,
            'scan_complete' => $scanComplete && $leftOut === 0,
            'left_out' => $leftOut,
            'affected_elements' => $affectedElements,
            'affected_properties' => $affectedProperties,
            'skipped_elements' => $skippedElements,
            'message' => ($dryRun ? 'Preview only, nothing changed. ' : 'Applied. ')
                . count($affectedFiles) . ' file(s), ' . count($affectedElements) . ' element(s)'
                . ($properties !== null && $properties !== false ? ', ' . count($affectedProperties) . ' property value(s).' : '.'),
        ];
        if (!$dryRun && $undoSteps) {
            $response['undo'] = UndoService::make($undoSteps, $undoTargets, $undoPartial);
        }

        return $response;
    }

    private const PROPERTY_ELEMENT_LIMIT = 200;
    private const PROPERTY_CONTEXT = 40;

    /**
     * Properties that may be searched: strings and HTML ("S" with no user type or with HTML).
     * `true` means every HTML property of the infoblock, a list means those codes.
     *
     * @return array<string, array> code => property row
     */
    private static function searchableProperties(int $iblockId, $which): array
    {
        $res = \CIBlockProperty::GetList(['SORT' => 'ASC'], ['IBLOCK_ID' => $iblockId, 'ACTIVE' => 'Y', 'PROPERTY_TYPE' => 'S']);
        $all = [];
        while ($row = $res->Fetch()) {
            $userType = (string)($row['USER_TYPE'] ?? '');
            if ($row['CODE'] !== '' && ($userType === '' || $userType === 'HTML')
                && !HiddenService::isHidden($iblockId, (int)$row['ID'])) {
                $all[(string)$row['CODE']] = $row;
            }
        }
        if ($which === true) {
            return array_filter($all, static fn($r) => ($r['USER_TYPE'] ?? '') === 'HTML');
        }
        if (!is_array($which) || !$which || array_values($which) !== $which) {
            throw new SystemException("'properties' is true (all HTML properties) or a list of property codes.");
        }
        $picked = [];
        foreach ($which as $code) {
            $code = (string)$code;
            HiddenService::assertVisible($iblockId, [$code]);
            if (!isset($all[$code])) {
                throw new SystemException("Property '{$code}' is not a text or HTML property of infoblock #{$iblockId}.");
            }
            $picked[$code] = $all[$code];
        }
        return $picked;
    }

    /** A short piece of text around each place, so the preview never carries a whole page. */
    public static function contexts(string $text, string $needle): array
    {
        $out = [];
        $offset = 0;
        $len = mb_strlen($needle);
        while (count($out) < 3 && ($pos = mb_strpos($text, $needle, $offset)) !== false) {
            $from = max(0, $pos - self::PROPERTY_CONTEXT);
            $piece = mb_substr($text, $from, $len + 2 * self::PROPERTY_CONTEXT);
            $out[] = ($from > 0 ? '…' : '') . trim(preg_replace('/\s+/u', ' ', $piece)) . '…';
            $offset = $pos + max(1, $len);
        }
        return $out;
    }

    /**
     * Search (and replace) text in properties of the elements of one infoblock.
     * Only the found fragment changes; the rest of a long value is written back as it was.
     */
    private static function replaceInProperties(
        int $iblockId,
        string $oldText,
        string $newText,
        bool $dryRun,
        $which,
        array &$undoSteps,
        array &$undoTargets,
        array &$undoPartial,
        int &$undoBytes,
        array &$skipped
    ): array {
        if (!Loader::includeModule('iblock')) {
            throw new SystemException('The iblock module is not installed.');
        }
        if (!IblockService::isIblockAllowed($iblockId)) {
            throw new SystemException("Access to infoblock #{$iblockId} is restricted.");
        }
        $props = self::searchableProperties($iblockId, $which);
        $affected = [];
        $touched = [];
        $seen = 0;

        foreach ($props as $code => $prop) {
            $res = CIBlockElement::GetList(
                ['ID' => 'ASC'],
                ['IBLOCK_ID' => $iblockId, '%PROPERTY_' . $code => $oldText],
                false,
                ['nTopCount' => self::PROPERTY_ELEMENT_LIMIT],
                ['ID', 'NAME']
            );
            while ($el = $res->Fetch()) {
                $elementId = (int)$el['ID'];
                $values = [];
                $changed = [];
                $rows = \CIBlockElement::GetProperty($iblockId, $elementId, [], ['CODE' => $code]);
                $multiple = false;
                $oldFirst = null;
                $count = 0;
                while ($row = $rows->Fetch()) {
                    $multiple = $multiple || ($row['MULTIPLE'] ?? 'N') === 'Y';
                    $raw = $row['VALUE'];
                    $isHtml = is_array($raw);
                    $text = $isHtml ? (string)($raw['TEXT'] ?? '') : (string)$raw;
                    $count++;
                    if ($text === '' || !str_contains($text, $oldText)) {
                        $values[(string)$row['PROPERTY_VALUE_ID']] = ['VALUE' => $raw, 'DESCRIPTION' => $row['DESCRIPTION'] ?? ''];
                        continue;
                    }
                    $newText2 = str_replace($oldText, $newText, $text);
                    if (ActiveContent::addedByReplace($text, $oldText, $newText)) {
                        $skipped[] = ['id' => $elementId, 'property' => $code, 'reason' => 'active_content'];
                        $changed = [];
                        break; // the value is left as it is
                    }
                    $newVal = $isHtml ? ['TEXT' => $newText2, 'TYPE' => $raw['TYPE'] ?? 'html'] : $newText2;
                    $values[(string)$row['PROPERTY_VALUE_ID']] = ['VALUE' => $newVal, 'DESCRIPTION' => $row['DESCRIPTION'] ?? ''];
                    $changed[] = [
                        'occurrences' => substr_count($text, $oldText),
                        'context' => self::contexts($text, $oldText),
                    ];
                    $oldFirst = $raw;
                    $seen++;
                }
                if (!$changed) {
                    continue; // the LIKE found it, the value itself does not hold the text
                }
                $affected[] = [
                    'element_id' => $elementId,
                    'name' => (string)$el['NAME'],
                    'property' => $code,
                    'occurrences' => array_sum(array_column($changed, 'occurrences')),
                    'context' => $changed[0]['context'],
                ];
                if ($dryRun) {
                    continue;
                }
                CIBlockElement::SetPropertyValuesEx($elementId, $iblockId, [$code => $values]);
                $touched[$elementId] = true;

                $bytes = is_array($oldFirst) ? strlen((string)($oldFirst['TEXT'] ?? '')) : strlen((string)$oldFirst);
                $undoBytes += $bytes;
                if ($multiple || $count !== 1 || $undoBytes > 2 * UndoService::MAX_TEXT_BYTES) {
                    $undoPartial[] = "element {$elementId} property {$code}";
                } else {
                    $undoSteps[] = ['action' => 'update_element', 'params' => [
                        'iblock_id' => $iblockId,
                        'element_id' => $elementId,
                        'fields' => [],
                        'properties' => [$code => $oldFirst],
                    ]];
                    $undoTargets[] = 'element:' . $elementId;
                }
            }
        }
        if (!$dryRun && $touched) {
            ElementService::clearIblockTaggedCache($iblockId);
        }

        return $affected;
    }
}
