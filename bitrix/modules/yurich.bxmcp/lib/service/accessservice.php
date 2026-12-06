<?php
namespace Mcp\Gateway\Service;

use Bitrix\Main\Application;
use Bitrix\Main\Config\Option;
use Bitrix\Main\Loader;
use Bitrix\Main\SystemException;
use CMain;
use CSite;
use CTask;

/**
 * Access of a group beyond infoblocks: folders and pages of the site, the media library, the
 * "site structure" module (fileman), several infoblocks at once, and ready roles that put these
 * together in one confirmed step.
 *
 * Same rules as UserService (and behind the same switch, allow_users):
 *   - administrators (privileged groups) are never touched, group 2 "everyone" is not changed here;
 *   - the level that lets a group change access itself (X, "full" in the media library, W of
 *     fileman) is given only by a person;
 *   - system folders (/bitrix, /local, /upload, the module's own /api/mcp, hidden folders) and the
 *     site root as a whole are not opened for writing: a folder is named explicitly;
 *   - writing to a folder (W) never includes editing PHP code: Bitrix keeps that as a separate
 *     operation (edit_php) which this level does not have;
 *   - every change is a preview unless dry_run=false, and returns an undo block.
 */
class AccessService
{
    private const MODULE_ID = 'yurich.bxmcp';
    private const INHERIT = 'inherit';
    private const FILE_LEVELS = ['D', 'R', 'W'];
    private const FILE_LEVEL_NAMES = ['D' => 'no access', 'R' => 'read', 'W' => 'edit (no PHP code)', 'X' => 'full, with access rights'];
    private const CLOSED_FOLDERS = ['bitrix', 'local', 'upload', 'api', 'vendor'];
    private const MAX_PATHS = 20;
    private const MAX_IBLOCKS = 200;

    /** Levels of the media library by our names => task name of the fileman module. */
    private const MEDIA_TASKS = [
        'none' => 'medialib_denied',
        'view' => 'medialib_view',
        'add' => 'medialib_only_new',
        'edit' => 'medialib_edit_items',
        'manage' => 'medialib_editor',
    ];

    /** Modules whose group right the assistant may set, with the levels allowed. */
    private const MODULE_LEVELS = [
        // F: only the folders the group has rights on; W would open the settings of the module
        'fileman' => ['D', 'F'],
    ];

    /**
     * Ready sets of rights. Each part is optional on the site: what does not apply is skipped
     * and said so in the preview.
     */
    private const ROLES = [
        'content_editor' => [
            'title' => 'Content editor: pages in the given folders, the media library, elements of the given infoblocks',
            'fileman' => 'F', 'folders' => 'W', 'media' => 'edit', 'iblocks' => 'W',
        ],
        'catalog_manager' => [
            'title' => 'Catalogue manager: elements and sections of the given infoblocks, pictures in the media library',
            'fileman' => null, 'folders' => null, 'media' => 'edit', 'iblocks' => 'W',
        ],
        'viewer' => [
            'title' => 'Viewer: sees the given infoblocks in the administrative part and the media library, changes nothing',
            'fileman' => null, 'folders' => null, 'media' => 'view', 'iblocks' => 'S',
        ],
    ];

    // ---------------------------------------------------------------- helpers

    private static function group(array $params, string $key = 'group_id'): int
    {
        $gid = (int)($params[$key] ?? 0);
        if ($gid < 1 || !UserService::groupExists($gid)) {
            throw new SystemException("Group #{$gid} not found.");
        }
        self::assertGroup($gid);

        return $gid;
    }

    private static function assertGroup(int $gid): void
    {
        if (!UserService::groupExists($gid)) {
            throw new SystemException("Group #{$gid} not found.");
        }
        if (UserService::isPrivileged($gid)) {
            throw new SystemException("Group #{$gid} «" . UserService::groupName($gid) . '» has administrator rights: its access is not changed through the assistant.');
        }
        if (UserService::isPublicGroup($gid)) {
            throw new SystemException(UserService::publicGroupMessage(
                $gid,
                'её доступ к страницам, файлам, медиабиблиотеке и модулям меняет только человек в административной части. Ничего не изменено.'
            ));
        }
    }

    /** @return array<int, string> group id => level, checked */
    private static function rights($rights, array $levels, string $what): array
    {
        if (!is_array($rights) || !$rights) {
            throw new SystemException("'rights' must be an object {group_id: level}, for example {\"5\": \"{$levels[1]}\"}.");
        }
        if (count($rights) > UserService::MAX_GROUPS) {
            throw new SystemException('No more than ' . UserService::MAX_GROUPS . ' groups at once.');
        }
        $out = [];
        foreach ($rights as $gid => $level) {
            $gid = (int)$gid;
            self::assertGroup($gid);
            $level = trim((string)$level);
            $norm = strtolower($level) === self::INHERIT ? self::INHERIT : (in_array(strtoupper($level), $levels, true) ? strtoupper($level) : strtolower($level));
            if ($norm !== self::INHERIT && !in_array($norm, $levels, true)) {
                throw new SystemException("Level '{$level}' is not available for {$what}. Allowed: " . implode(', ', $levels) . ', inherit (take the own setting away).');
            }
            $out[$gid] = $norm;
        }

        return $out;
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

    // ------------------------------------------------------------- file rights

    /** A path of the site that the assistant may give rights on. @return array{0: string, 1: string} path, document root */
    private static function path(string $raw, string $siteId, bool $forWrite): array
    {
        $raw = trim($raw);
        if ($raw === '' || $raw[0] !== '/' || str_contains($raw, "\0") || str_contains($raw, '\\') || preg_match('~(^|/)\.\.?(/|$)~', $raw)) {
            throw new SystemException("'{$raw}' is not a path of the site: it starts with / and has no '..'.");
        }
        $path = '/' . trim(preg_replace('~/+~', '/', $raw), '/');
        $docRoot = rtrim((string)(CSite::GetSiteDocRoot($siteId) ?: Application::getDocumentRoot()), '/');
        if ($path === '/') {
            if ($forWrite) {
                throw new SystemException('The whole site is not opened for editing at once: name the folders (for example /about, /news).');
            }
            return ['/', $docRoot];
        }
        $segments = explode('/', trim($path, '/'));
        if (in_array(strtolower($segments[0]), self::CLOSED_FOLDERS, true)) {
            throw new SystemException("'/{$segments[0]}' is a system folder: access to it is changed only by a person.");
        }
        foreach ($segments as $segment) {
            if ($segment[0] === '.') {
                throw new SystemException("'{$path}' has a hidden part ('{$segment}'): access to it is changed only by a person.");
            }
        }
        if (!file_exists($docRoot . $path)) {
            throw new SystemException("'{$path}' does not exist on the site.");
        }
        $real = realpath($docRoot . $path);
        $rootReal = realpath($docRoot);
        if ($real === false || $rootReal === false || !str_starts_with($real . '/', $rootReal . '/')) {
            throw new SystemException("'{$path}' leads outside the site.");
        }

        return [$path, $docRoot];
    }

    /** What is written for this path in the .access.php of its folder. @return array<string, string> key as stored => value */
    private static function explicitFileRights(string $docRoot, string $path): array
    {
        $file = $path === '/' ? '/' : basename($path);
        $dir = $path === '/' ? '' : rtrim(dirname($path), '/');
        $access = $docRoot . $dir . '/.access.php';
        if (!is_file($access)) {
            return [];
        }
        $read = static function (string $accessFile): array {
            $PERM = [];
            include $accessFile;
            return is_array($PERM) ? $PERM : [];
        };
        $perm = $read($access);

        return is_array($perm[$file] ?? null) ? array_map('strval', $perm[$file]) : [];
    }

    /** @return array{0: ?string, 1: ?string} the stored key of the group and its value */
    private static function groupEntry(array $explicit, int $gid): array
    {
        foreach (["G{$gid}", (string)$gid] as $key) {
            if (isset($explicit[$key])) {
                return [$key, $explicit[$key]];
            }
        }
        return [null, null];
    }

    private static function effectiveFileRight(string $siteId, string $path, int $gid): string
    {
        global $APPLICATION;
        return (string)$APPLICATION->GetFileAccessPermission([$siteId, $path], ["G{$gid}"]);
    }

    /**
     * Rights of groups on a folder or a page: D no access, R read, W edit (without PHP code),
     * inherit takes the own setting away so that the folder above decides.
     */
    public static function setFileRights(array $params): array
    {
        UserService::gate();
        global $APPLICATION;
        $siteId = self::siteId($params);
        $wanted = self::rights($params['rights'] ?? null, self::FILE_LEVELS, 'folders and pages');
        $forWrite = in_array('W', $wanted, true);
        [$path, $docRoot] = self::path((string)($params['path'] ?? ''), $siteId, $forWrite);

        $explicit = self::explicitFileRights($docRoot, $path);
        $changes = [];
        $restore = [];
        foreach ($wanted as $gid => $level) {
            [, $own] = self::groupEntry($explicit, $gid);
            if ($own !== null && !in_array($own, ['D', 'R', 'W', 'X', 'U'], true)) {
                throw new SystemException("Group #{$gid} has a special set of operations on '{$path}' ({$own}): it is changed only by a person.");
            }
            if ($own === 'X') {
                throw new SystemException("Group #{$gid} has full access (X) to '{$path}': it is changed only by a person.");
            }
            $was = $own ?? self::INHERIT;
            if ($was === $level) {
                continue;
            }
            $changes[] = [
                'group_id' => $gid,
                'group' => UserService::groupName($gid),
                'was' => $was,
                'will' => $level,
                'works_now_as' => self::effectiveFileRight($siteId, $path, $gid),
            ];
            $restore[(string)$gid] = $was;
        }

        $result = ['path' => $path, 'site_lid' => $siteId, 'changes' => $changes, 'levels' => self::FILE_LEVEL_NAMES];
        if (!$changes) {
            return $result + ['dry_run' => UserService::isDryRun($params), 'message' => 'Nothing to change: the groups already have these rights here.'];
        }
        if (UserService::isDryRun($params)) {
            return $result + ['dry_run' => true];
        }

        // SetFileAccessPermission replaces every entry of the path: keep the entries of the other groups
        $new = $explicit;
        foreach ($changes as $change) {
            $gid = $change['group_id'];
            unset($new["G{$gid}"], $new[(string)$gid]);
            if ($change['will'] !== self::INHERIT) {
                $new["G{$gid}"] = $change['will'];
            }
        }
        if ($new) {
            $ok = $APPLICATION->SetFileAccessPermission([$siteId, $path], $new);
        } else {
            $ok = $APPLICATION->RemoveFileAccessPermission([$siteId, $path]);
        }
        if (!$ok) {
            throw new SystemException("Bitrix did not save the rights on '{$path}'.");
        }

        return $result + [
            'dry_run' => false,
            'message' => "Rights on '{$path}' changed for " . count($changes) . ' group(s)',
            'undo' => UndoService::make(
                [['action' => 'set_file_rights', 'params' => ['path' => $path, 'site_lid' => $siteId, 'rights' => $restore, 'dry_run' => false]]],
                array_map(static fn($c) => "file_rights:{$path}:{$c['group_id']}", $changes)
            ),
        ];
    }

    // ----------------------------------------------------------- media library

    private static function fileman(): void
    {
        if (!Loader::includeModule('fileman')) {
            throw new SystemException('The "Site structure" module (fileman) is not installed: there is no media library on this site.');
        }
    }

    /** @return array<string, int> our level name => task id */
    private static function mediaTasks(): array
    {
        static $tasks = null;
        if ($tasks === null) {
            $tasks = [];
            $names = array_flip(self::MEDIA_TASKS);
            $res = CTask::GetList([], ['MODULE_ID' => 'fileman', 'BINDING' => 'medialib']);
            while ($row = $res->Fetch()) {
                if (isset($names[$row['NAME']])) {
                    $tasks[$names[$row['NAME']]] = (int)$row['ID'];
                } else {
                    $tasks['#' . $row['NAME']] = (int)$row['ID'];
                }
            }
        }
        return $tasks;
    }

    /** @return array<int, array{ID: int, NAME: string, PARENT_ID: int}> */
    private static function collections(): array
    {
        self::fileman();
        // CMedialibCollection lives in the file of CMedialib: only the autoload of CMedialib brings it
        if (!class_exists('\CMedialibCollection') && class_exists('\CMedialib')) {
            \CMedialib::Init();
        }
        $out = [];
        foreach ((array)\CMedialibCollection::GetList(['arFilter' => ['ACTIVE' => 'Y']]) as $row) {
            $out[(int)$row['ID']] = ['ID' => (int)$row['ID'], 'NAME' => (string)$row['NAME'], 'PARENT_ID' => (int)($row['PARENT_ID'] ?? 0)];
        }
        return $out;
    }

    /** @return array<int, int> group id => task id, as stored for this collection only */
    private static function mediaRows(int $collectionId): array
    {
        $rows = \CMedialib::_GetAccessPermissions([$collectionId]);
        $out = [];
        foreach ((array)($rows[$collectionId] ?? []) as $row) {
            $out[(int)$row['GROUP_ID']] = (int)$row['TASK_ID'];
        }
        return $out;
    }

    private static function mediaLevel(?int $taskId): string
    {
        if ($taskId === null) {
            return self::INHERIT;
        }
        $name = array_search($taskId, self::mediaTasks(), true);
        return $name === false ? 'special' : (string)$name;
    }

    /**
     * Rights of groups in the media library, for the whole library (collection_id 0) or one
     * collection: none, view, add (new files only), edit (add, change, delete files),
     * manage (also collections), inherit.
     */
    public static function setMediaRights(array $params): array
    {
        UserService::gate();
        self::fileman();
        $collectionId = (int)($params['collection_id'] ?? 0);
        $collections = self::collections();
        if ($collectionId !== 0 && !isset($collections[$collectionId])) {
            throw new SystemException("Collection #{$collectionId} of the media library not found.");
        }
        $levels = array_keys(self::MEDIA_TASKS);
        $wanted = self::rights($params['rights'] ?? null, $levels, 'the media library');
        $tasks = self::mediaTasks();
        $rows = self::mediaRows($collectionId);

        $changes = [];
        $restore = [];
        foreach ($wanted as $gid => $level) {
            $was = self::mediaLevel($rows[$gid] ?? null);
            if ($was === 'special' || str_starts_with($was, '#')) {
                throw new SystemException("Group #{$gid} has a special level in the media library: it is changed only by a person.");
            }
            if ($level !== self::INHERIT && !isset($tasks[$level])) {
                throw new SystemException("The media library of this site has no level '{$level}'.");
            }
            if ($was !== $level) {
                $changes[] = ['group_id' => $gid, 'group' => UserService::groupName($gid), 'was' => $was, 'will' => $level];
                $restore[(string)$gid] = $was;
            }
        }
        $result = [
            'collection' => $collectionId === 0 ? ['id' => 0, 'name' => 'the whole media library'] : ['id' => $collectionId, 'name' => $collections[$collectionId]['NAME']],
            'changes' => $changes,
        ];
        if (!$changes) {
            return $result + ['dry_run' => UserService::isDryRun($params), 'message' => 'Nothing to change: the groups already have these rights in the media library.'];
        }
        if (UserService::isDryRun($params)) {
            return $result + ['dry_run' => true];
        }

        // SaveAccessPermissions rewrites the rows of the collection: the other groups are passed back unchanged
        foreach ($changes as $change) {
            if ($change['will'] === self::INHERIT) {
                unset($rows[$change['group_id']]);
            } else {
                $rows[$change['group_id']] = $tasks[$change['will']];
            }
        }
        \CMedialib::SaveAccessPermissions($collectionId, $rows);

        return $result + [
            'dry_run' => false,
            'message' => 'Rights in the media library changed for ' . count($changes) . ' group(s)',
            'undo' => UndoService::make(
                [['action' => 'set_media_rights', 'params' => ['collection_id' => $collectionId, 'rights' => $restore, 'dry_run' => false]]],
                array_map(static fn($c) => "media_rights:{$collectionId}:{$c['group_id']}", $changes)
            ),
        ];
    }

    // ----------------------------------------------------------- module rights

    private static function moduleRight(string $module, int $gid): string
    {
        global $APPLICATION;
        return (string)$APPLICATION->GetGroupRight($module, [$gid], 'N', 'N');
    }

    /** The right of a group on a module of the site. Only the modules and levels listed in MODULE_LEVELS. */
    public static function setModuleRights(array $params): array
    {
        UserService::gate();
        $module = strtolower(trim((string)($params['module'] ?? '')));
        if (!isset(self::MODULE_LEVELS[$module])) {
            throw new SystemException("Rights on module '{$module}' are not given through the assistant. Available: " . implode(', ', array_keys(self::MODULE_LEVELS)) . '.');
        }
        if (!Loader::includeModule($module)) {
            throw new SystemException("Module '{$module}' is not installed on this site.");
        }
        $wanted = self::rights($params['rights'] ?? null, self::MODULE_LEVELS[$module], "module '{$module}'");

        $changes = [];
        $restore = [];
        foreach ($wanted as $gid => $level) {
            $own = self::moduleRight($module, $gid);
            if ($own !== '' && !in_array($own, self::MODULE_LEVELS[$module], true)) {
                throw new SystemException("Group #{$gid} has level '{$own}' on module '{$module}': it is changed only by a person.");
            }
            $was = $own === '' ? self::INHERIT : $own;
            if ($was !== $level) {
                $changes[] = ['group_id' => $gid, 'group' => UserService::groupName($gid), 'was' => $was, 'will' => $level];
                $restore[(string)$gid] = $was;
            }
        }
        $result = ['module' => $module, 'changes' => $changes];
        if (!$changes) {
            return $result + ['dry_run' => UserService::isDryRun($params), 'message' => 'Nothing to change.'];
        }
        if (UserService::isDryRun($params)) {
            return $result + ['dry_run' => true];
        }
        foreach ($changes as $change) {
            if ($change['will'] === self::INHERIT) {
                CMain::DelGroupRight($module, [$change['group_id']]);
            } else {
                CMain::SetGroupRight($module, $change['group_id'], $change['will']);
            }
        }

        return $result + [
            'dry_run' => false,
            'message' => "Rights on module '{$module}' changed for " . count($changes) . ' group(s)',
            'undo' => UndoService::make(
                [['action' => 'set_module_rights', 'params' => ['module' => $module, 'rights' => $restore, 'dry_run' => false]]],
                array_map(static fn($c) => "module_rights:{$module}:{$c['group_id']}", $changes)
            ),
        ];
    }

    // ------------------------------------------------- several infoblocks at once

    /** @return int[] the infoblocks the administrator opened for the assistant */
    private static function openIblocks(): array
    {
        $ids = array_filter(array_map('intval', explode(',', (string)Option::get(self::MODULE_ID, 'allowed_iblocks', ''))));
        return array_values(array_unique($ids));
    }

    /** @return int[] */
    private static function iblockIds(array $params): array
    {
        if (!empty($params['all_iblocks'])) {
            $ids = self::openIblocks();
            if (!$ids) {
                throw new SystemException('No infoblock is open for the assistant in the module settings.');
            }
        } else {
            $ids = $params['iblock_ids'] ?? null;
            if (!is_array($ids) || !$ids) {
                throw new SystemException("Give 'iblock_ids' (a list) or 'all_iblocks': true for every infoblock open for the assistant.");
            }
            $ids = array_values(array_unique(array_map('intval', $ids)));
        }
        if (count($ids) > self::MAX_IBLOCKS) {
            throw new SystemException('No more than ' . self::MAX_IBLOCKS . ' infoblocks at once.');
        }

        return $ids;
    }

    /**
     * The same rights of groups on many infoblocks: one preview, one confirmation, one undo.
     * Everything is checked first; one infoblock that cannot be changed refuses the whole call.
     */
    public static function setIblocksRights(array $params): array
    {
        UserService::gate();
        $ids = self::iblockIds($params);
        $rights = $params['rights'] ?? null;

        $previews = [];
        $problems = [];
        foreach ($ids as $id) {
            try {
                $previews[$id] = UserService::setIblockRights(['iblock_id' => $id, 'rights' => $rights, 'dry_run' => true]);
            } catch (SystemException $e) {
                $problems[] = "#{$id}: " . SecurityService::publicError($e);
            }
        }
        if ($problems) {
            throw new SystemException('Nothing is changed, fix the list first. ' . implode(' ', $problems));
        }

        $plan = [];
        $warnings = [];
        $same = 0;
        foreach ($previews as $id => $one) {
            if (empty($one['changes'])) {
                $same++;
                continue;
            }
            $plan[] = ['iblock_id' => $id, 'name' => (string)($one['iblock'] ?? ''), 'mode' => (string)($one['mode'] ?? ''), 'changes' => $one['changes']];
            foreach ((array)($one['warnings'] ?? []) as $w) {
                $warnings[] = "#{$id}: {$w}";
            }
        }
        $result = ['infoblocks' => count($ids), 'to_change' => count($plan), 'already_so' => $same, 'plan' => $plan, 'warnings' => $warnings];
        if (!$plan) {
            return $result + ['dry_run' => UserService::isDryRun($params), 'message' => 'Nothing to change: the groups already have these rights on every infoblock of the list.'];
        }
        if (UserService::isDryRun($params)) {
            return $result + ['dry_run' => true];
        }

        $steps = [];
        $targets = [];
        $done = 0;
        $stopped = null;
        foreach ($plan as $row) {
            try {
                $one = UserService::setIblockRights(['iblock_id' => $row['iblock_id'], 'rights' => $rights, 'dry_run' => false]);
            } catch (SystemException $e) {
                $stopped = "#{$row['iblock_id']}: " . SecurityService::publicError($e) . ' The infoblocks after it were not changed.';
                break;
            }
            $done++;
            if (isset($one['undo'])) {
                $steps = array_merge($steps, $one['undo']['steps']);
                $targets = array_merge($targets, $one['undo']['targets']);
            }
        }
        $result += ['dry_run' => false, 'message' => "Access changed on {$done} of " . count($plan) . ' infoblock(s)'];
        if ($stopped !== null) {
            $result['stopped'] = $stopped;
        }
        if ($steps) {
            $result['undo'] = UndoService::make($steps, $targets);
        }

        return $result;
    }

    // ------------------------------------------------------------------ roles

    public static function listRoles(): array
    {
        $out = [];
        foreach (self::ROLES as $code => $role) {
            $out[] = [
                'role' => $code,
                'title' => $role['title'],
                'gives' => array_filter([
                    'fileman_module' => $role['fileman'],
                    'folders' => $role['folders'],
                    'media_library' => $role['media'],
                    'infoblocks' => $role['iblocks'],
                ]),
            ];
        }
        return $out;
    }

    /**
     * A ready role for a group in one confirmed step: the module right, the folders, the media
     * library and the infoblocks together. Parts are the same calls as above, so the same rules hold.
     */
    public static function applyRole(array $params): array
    {
        UserService::gate();
        $code = strtolower(trim((string)($params['role'] ?? '')));
        if (!isset(self::ROLES[$code])) {
            throw new SystemException("Role '{$code}' not found. Roles: " . implode(', ', array_keys(self::ROLES)) . '.');
        }
        $role = self::ROLES[$code];
        $gid = self::group($params);
        $dry = UserService::isDryRun($params);
        $key = (string)$gid;

        $calls = [];
        $skipped = [];
        $hasFileman = Loader::includeModule('fileman');
        if ($role['fileman'] !== null) {
            if ($hasFileman) {
                $calls[] = ['setModuleRights', ['module' => 'fileman', 'rights' => [$key => $role['fileman']]], 'fileman_module'];
            } else {
                $skipped[] = 'The "Site structure" module is not installed: pages and files are not given.';
            }
        }
        $folders = $params['folders'] ?? [];
        if ($role['folders'] !== null && $hasFileman) {
            if (!is_array($folders) || array_values($folders) !== $folders) {
                throw new SystemException("'folders' must be a list of paths, for example [\"/about\", \"/news\"].");
            }
            if (count($folders) > self::MAX_PATHS) {
                throw new SystemException('No more than ' . self::MAX_PATHS . ' folders at once.');
            }
            if (!$folders) {
                $skipped[] = "No 'folders' given: the group gets no pages to edit.";
            }
            foreach ($folders as $folder) {
                $calls[] = ['setFileRights', ['path' => (string)$folder, 'rights' => [$key => $role['folders']]] + (isset($params['site_lid']) ? ['site_lid' => $params['site_lid']] : []), 'folders'];
            }
        } elseif ($folders) {
            $skipped[] = "Role '{$code}' does not give pages: 'folders' is ignored.";
        }
        if ($role['media'] !== null) {
            if ($hasFileman) {
                $calls[] = ['setMediaRights', ['collection_id' => 0, 'rights' => [$key => $role['media']]], 'media_library'];
            } else {
                $skipped[] = 'No media library on this site.';
            }
        }
        if ($role['iblocks'] !== null) {
            if (!empty($params['all_iblocks']) || !empty($params['iblock_ids'])) {
                $calls[] = ['setIblocksRights', array_intersect_key($params, ['iblock_ids' => 1, 'all_iblocks' => 1]) + ['rights' => [$key => $role['iblocks']]], 'infoblocks'];
            } else {
                $skipped[] = "No 'iblock_ids' or 'all_iblocks' given: the group gets no infoblocks.";
            }
        }
        if (!$calls) {
            throw new SystemException('Nothing to give: ' . implode(' ', $skipped));
        }

        // everything is checked as a preview before the first change
        $parts = [];
        $todo = [];
        foreach ($calls as [$method, $args, $part]) {
            $preview = self::$method($args + ['dry_run' => true]);
            $changes = $preview['changes'] ?? $preview['plan'] ?? [];
            $parts[$part][] = array_intersect_key($preview, ['path' => 1, 'module' => 1, 'collection' => 1, 'changes' => 1, 'plan' => 1, 'to_change' => 1, 'already_so' => 1, 'warnings' => 1]);
            if ($changes) {
                $todo[] = [$method, $args];
            }
        }
        $result = [
            'role' => $code,
            'title' => $role['title'],
            'group' => ['group_id' => $gid, 'name' => UserService::groupName($gid)],
            'parts' => $parts,
            'skipped' => $skipped,
        ];
        if (!$todo) {
            return $result + ['dry_run' => $dry, 'message' => 'Nothing to change: the group already has everything this role gives.'];
        }
        if ($dry) {
            return $result + ['dry_run' => true];
        }

        $steps = [];
        $targets = [];
        foreach ($todo as [$method, $args]) {
            $one = self::$method($args + ['dry_run' => false]);
            if (isset($one['undo'])) {
                $steps = array_merge($steps, $one['undo']['steps']);
                $targets = array_merge($targets, $one['undo']['targets']);
            }
        }

        return $result + [
            'dry_run' => false,
            'message' => "Role '{$code}' given to group #{$gid} «" . UserService::groupName($gid) . '»',
            'undo' => UndoService::make(array_reverse($steps), $targets),
        ];
    }

    // ----------------------------------------------------------------- report

    /** Folders and pages where the group has its own setting, down to a few levels from the root. */
    private static function ownFileRights(string $docRoot, int $gid, string $siteId): array
    {
        $out = [];
        $walk = static function (string $dir, int $depth) use (&$walk, &$out, $docRoot, $gid, $siteId): void {
            $access = $docRoot . $dir . '/.access.php';
            if (is_file($access)) {
                $read = static function (string $accessFile): array {
                    $PERM = [];
                    include $accessFile;
                    return is_array($PERM) ? $PERM : [];
                };
                foreach ($read($access) as $name => $perm) {
                    [, $own] = self::groupEntry(array_map('strval', (array)$perm), $gid);
                    if ($own !== null) {
                        $out[] = ['path' => $name === '/' ? ($dir === '' ? '/' : $dir) : $dir . '/' . $name, 'level' => $own];
                    }
                }
            }
            if ($depth >= 3 || count($out) >= 200) {
                return;
            }
            foreach ((array)@scandir($docRoot . $dir) as $entry) {
                if ($entry === false || $entry[0] === '.' || ($dir === '' && in_array(strtolower($entry), self::CLOSED_FOLDERS, true))) {
                    continue;
                }
                if (is_dir($docRoot . $dir . '/' . $entry) && !is_link($docRoot . $dir . '/' . $entry)) {
                    $walk($dir . '/' . $entry, $depth + 1);
                }
            }
        };
        $walk('', 0);

        return $out;
    }

    /**
     * Everything a group may do, in one answer: modules, folders and pages, the media library,
     * the infoblocks open for the assistant. Reading only.
     */
    public static function getGroupAccess(array $params): array
    {
        UserService::gate();
        $gid = (int)($params['group_id'] ?? 0);
        if ($gid < 1 || !UserService::groupExists($gid)) {
            throw new SystemException("Group #{$gid} not found.");
        }
        $siteId = self::siteId($params);
        $docRoot = rtrim((string)(CSite::GetSiteDocRoot($siteId) ?: Application::getDocumentRoot()), '/');

        $modules = ['main' => self::moduleRight('main', $gid)];
        foreach (array_keys(self::MODULE_LEVELS) as $module) {
            if (Loader::includeModule($module)) {
                $modules[$module] = self::moduleRight($module, $gid);
            }
        }

        $media = null;
        if (Loader::includeModule('fileman')) {
            $media = [];
            $collections = self::collections();
            foreach ([0 => ['NAME' => 'the whole media library']] + $collections as $id => $col) {
                $rows = self::mediaRows((int)$id);
                if (isset($rows[$gid])) {
                    $media[] = ['collection_id' => (int)$id, 'name' => $col['NAME'], 'level' => self::mediaLevel($rows[$gid])];
                }
            }
        }

        $iblocks = [];
        if (Loader::includeModule('iblock')) {
            foreach (self::openIblocks() as $id) {
                try {
                    $iblock = UserService::checkIblock($id);
                } catch (SystemException $e) {
                    continue;
                }
                $letter = UserService::letters($iblock)[$gid] ?? 'D';
                if ($letter !== 'D') {
                    $iblocks[] = ['iblock_id' => $id, 'name' => (string)$iblock['NAME'], 'level' => $letter, 'meaning' => UserService::LETTERS[$letter] ?? ''];
                }
            }
        }

        return [
            'group' => ['group_id' => $gid, 'name' => UserService::groupName($gid), 'privileged' => UserService::isPrivileged($gid)],
            'modules' => $modules,
            'admin_panel' => $modules['main'] >= 'P' || $gid === 1,
            'files' => ['root_works_as' => self::effectiveFileRight($siteId, '/', $gid), 'own_settings' => self::ownFileRights($docRoot, $gid, $siteId)],
            'media_library' => $media,
            'infoblocks' => $iblocks,
            'infoblocks_note' => 'Only the infoblocks open for the assistant are listed, and only those the group has access to.',
            'roles' => self::listRoles(),
        ];
    }
}
