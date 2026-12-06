<?php
namespace Mcp\Gateway\Service;

use Bitrix\Iblock\IblockTable;
use Bitrix\Main\Config\Option;
use Bitrix\Main\DB\SqlExpression;
use Bitrix\Main\Loader;
use Bitrix\Main\SystemException;
use Bitrix\Main\UserTable;
use CGroup;
use CIBlock;
use CIBlockRights;
use CSite;
use CUser;

/**
 * Users of the site, their groups and the access of groups to infoblocks.
 *
 * Closed by default (option allow_users). What the assistant may do, and nothing else:
 *   - read users, groups and the rights of groups on the open infoblocks;
 *   - create a user: the password is random and never shown, the user gets the standard letter
 *     with a link to set their own password;
 *   - add a user to groups or take them out, switch a user on or off, send the letter again;
 *   - give a group a level of access to an open infoblock (simple and extended rights modes).
 *
 * Deliberately NOT here: the administrators. A "privileged" group is group 1 or any group with full
 * rights on the main module; the assistant never adds anyone to it, never takes anyone out, never
 * touches a user who is in one, never gives a group the right to change access ("X") and never
 * touches the rights of a privileged group. Passwords, logins and e-mails of existing users are not
 * changed; users are never deleted (switched off instead). The service user of the module is left
 * alone too.
 *
 * Every change is a dry run unless dry_run=false is given explicitly, and returns an undo block.
 */
class UserService
{
    private const MODULE_ID = 'yurich.bxmcp';
    private const MAX_PAGE = 50;
    public const MAX_GROUPS = 20;
    private const MAX_USERS = 20;
    private const GROUP_CODE_RE = '/^[A-Za-z][A-Za-z0-9_]{1,49}$/';
    private const ADMIN_GROUP = 1;
    public const EVERYONE_GROUP = 2;
    private const LOGIN_RE = '/^[A-Za-z0-9_.@\-]{3,50}$/';

    /** Access levels of an infoblock, as Bitrix names them in the infoblock settings. */
    public const LETTERS = [
        'D' => 'нет доступа',
        'R' => 'чтение',
        'E' => 'добавление в публичной части',
        'S' => 'просмотр в административной части',
        'T' => 'добавление в административной части',
        'U' => 'изменение с документооборотом',
        'W' => 'изменение',
        'X' => 'полный доступ (в том числе изменение прав)',
    ];
    /** What the assistant may give; X (changing rights) stays with people. */
    private const GRANTABLE = ['D', 'R', 'E', 'S', 'T', 'U', 'W'];
    /** "Everyone" includes visitors who are not signed in: reading at most. */
    private const EVERYONE_GRANTABLE = ['D', 'R'];

    public static function gate(): void
    {
        if (Option::get(self::MODULE_ID, 'allow_users', 'N') !== 'Y') {
            throw new SystemException(
                'Managing users and access is disabled. The site administrator can enable it in the settings of the yurich.bxmcp module.'
            );
        }
    }

    public static function isDryRun(array $params): bool
    {
        return !array_key_exists('dry_run', $params) || $params['dry_run'] !== false;
    }

    // ------------------------------------------------------------------ groups

    /** @var array<int, array>|null */
    private static ?array $groups = null;

    /** @return array<int, array{ID: string, NAME: string, ...}> every group by id */
    public static function groups(): array
    {
        if (self::$groups === null) {
            self::$groups = [];
            $by = 'c_sort';
            $order = 'asc';
            $res = CGroup::GetList($by, $order, [], 'Y');
            while ($row = $res->Fetch()) {
                self::$groups[(int)$row['ID']] = $row;
            }
        }

        return self::$groups;
    }

    public static function groupExists(int $id): bool
    {
        if (!isset(self::groups()[$id])) {
            self::$groups = null; // created after the list was read
        }
        return isset(self::groups()[$id]);
    }

    /**
     * Groups any visitor is in or gets into by himself: #2 (everyone), the groups Bitrix gives every new
     * user (main option new_user_registration_def_group, also used by sign-up through social networks and
     * by checkout with registration) and a group with the code REGISTERED_USERS (made by the shop wizard).
     * Such a group gets reading at most: anyone can register and get what it has.
     *
     * @return int[]
     */
    public static function publicGroups(): array
    {
        $ids = [self::EVERYONE_GROUP];
        foreach (explode(',', (string)Option::get('main', 'new_user_registration_def_group', '')) as $id) {
            if ((int)trim($id) > 0) {
                $ids[] = (int)trim($id);
            }
        }
        foreach (self::groups() as $id => $row) {
            if (strtoupper(trim((string)($row['STRING_ID'] ?? ''))) === 'REGISTERED_USERS') {
                $ids[] = (int)$id;
            }
        }
        return array_values(array_unique($ids));
    }

    public static function isPublicGroup(int $groupId): bool
    {
        return in_array($groupId, self::publicGroups(), true);
    }

    /** The answer for a public group, in words a site owner understands. */
    public static function publicGroupMessage(int $groupId, string $what): string
    {
        if ($groupId === self::EVERYONE_GROUP) {
            return "В группу #2 «Все пользователи» входит каждый посетитель сайта, даже без входа: {$what}";
        }
        return "В группу #{$groupId} «" . self::groupName($groupId) . '» сайт сам добавляет каждого, кто зарегистрируется, '
            . "поэтому её права равны правам любого посетителя: {$what}";
    }

    /** Rights of a group on the main module: W is full access to the whole site. */
    private static function mainRight(int $groupId): string
    {
        global $APPLICATION;
        $right = (string)$APPLICATION->GetGroupRight('main', [$groupId], 'N', 'N');
        $stored = self::storedRights($groupId)['main'] ?? '';
        return $stored > $right ? $stored : $right;
    }

    /** @var array<int, array<string, string>> */
    private static array $stored = [];

    /**
     * The rights a group holds on modules as stored, whether the group is switched on or not
     * (GetGroupRight sees active groups only: a switched-off group would look harmless until it is
     * switched back on): module => the highest letter of its module rights and access levels.
     *
     * @return array<string, string>
     */
    private static function storedRights(int $groupId): array
    {
        if (!isset(self::$stored[$groupId])) {
            global $APPLICATION;
            $out = [];
            $res = $APPLICATION->GetGroupRightList(['GROUP_ID' => $groupId]);
            if (is_object($res) && method_exists($res, 'fetch')) {
                while ($row = $res->fetch()) {
                    $module = (string)($row['MODULE_ID'] ?? '');
                    $letter = (string)($row['G_ACCESS'] ?? '');
                    if ($module !== '' && $letter > ($out[$module] ?? '')) {
                        $out[$module] = $letter;
                    }
                }
            }
            foreach ((array)\CGroup::GetTasks($groupId, true) as $module => $taskId) {
                $task = \CTask::GetByID((int)$taskId)->Fetch();
                $letter = (string)($task['LETTER'] ?? '');
                if ($letter !== '' && $letter > ($out[(string)$module] ?? '')) {
                    $out[(string)$module] = $letter;
                }
            }
            self::$stored[$groupId] = $out;
        }
        return self::$stored[$groupId];
    }

    /** Operations of the main module that are as good as administrator rights (a custom access level may hold them). */
    private const ADMIN_OPERATIONS = ['edit_php', 'edit_all_users', 'edit_groups', 'edit_other_settings', 'install_updates', 'lpa_template_edit'];

    public static function isPrivileged(int $groupId): bool
    {
        if ($groupId === self::ADMIN_GROUP || self::mainRight($groupId) >= 'W') {
            return true;
        }
        // an access level of the main module given to the group (a custom one too) is checked by what it allows
        $tasks = \CGroup::GetTasks($groupId, true, 'main');
        foreach ((array)$tasks as $taskId) {
            $operations = (array)\CTask::GetOperations((int)$taskId, true);
            if (array_intersect($operations, self::ADMIN_OPERATIONS)) {
                return true;
            }
        }
        return false;
    }

    public static function groupName(int $groupId): string
    {
        return (string)(self::groups()[$groupId]['NAME'] ?? ('#' . $groupId));
    }

    private static function describeGroup(array $row): array
    {
        $id = (int)$row['ID'];
        $main = self::mainRight($id);
        return [
            'group_id' => $id,
            'name' => (string)$row['NAME'],
            'code' => (string)($row['STRING_ID'] ?? ''),
            'active' => ($row['ACTIVE'] ?? 'Y') === 'Y',
            'description' => (string)($row['DESCRIPTION'] ?? ''),
            'users' => (int)($row['USERS'] ?? 0),
            // P and up let the members into the administrative part of the site
            'main_module_right' => $main,
            'admin_panel' => $main >= 'P' || $id === self::ADMIN_GROUP,
            'privileged' => self::isPrivileged($id),
            'system' => in_array($id, [self::ADMIN_GROUP, self::EVERYONE_GROUP], true),
        ];
    }

    public static function listGroups(): array
    {
        self::gate();
        $groups = [];
        foreach (self::groups() as $row) {
            $groups[] = self::describeGroup($row);
        }

        return [
            'groups' => $groups,
            'note' => 'privileged=true: administrators. The assistant cannot add or remove members of these groups, '
                . 'touch their members or change their access. admin_panel=true: members can sign in to the administrative part.',
        ];
    }

    /** @param mixed $ids @return int[] */
    private static function groupIds($ids, string $label): array
    {
        if ($ids === null) {
            return [];
        }
        if (!is_array($ids)) {
            throw new SystemException("'{$label}' must be a list of group ids.");
        }
        $out = [];
        foreach ($ids as $id) {
            $id = (int)$id;
            if ($id <= 0) {
                throw new SystemException("'{$label}' must contain positive group ids.");
            }
            if (!self::groupExists($id)) {
                throw new SystemException("Group #{$id} not found.");
            }
            $out[$id] = $id;
        }
        if (count($out) > self::MAX_GROUPS) {
            throw new SystemException("No more than " . self::MAX_GROUPS . " groups at once.");
        }

        return array_values($out);
    }

    /** @var array<int, string> group id => a module where it has more than reading ('' for none) */
    private static array $moduleWrite = [];

    /**
     * A module where the group has a right above reading (R), or ''. Such a right may be as good as an
     * administrator's (perfmon W edits any table, security and cluster rule the site), so nobody is
     * added to such a group through the assistant.
     */
    public static function moduleAboveRead(int $groupId): string
    {
        if (!array_key_exists($groupId, self::$moduleWrite)) {
            global $APPLICATION;
            $found = '';
            // the modules the group has a right on (b_module_group), and every installed one for the
            // rights given through access levels
            $modules = [];
            $res = $APPLICATION->GetGroupRightList(['GROUP_ID' => $groupId]);
            if (is_object($res) && method_exists($res, 'fetch')) {
                while ($row = $res->fetch()) {
                    $modules[] = (string)($row['MODULE_ID'] ?? '');
                }
            }
            foreach (\Bitrix\Main\ModuleManager::getInstalledModules() as $id => $module) {
                $modules[] = (string)$id;
            }
            foreach (self::storedRights($groupId) as $module => $letter) {
                if ($letter > 'R') {
                    $found = (string)$module;
                    break;
                }
            }
            foreach ($found === '' ? array_unique(array_filter($modules)) : [] as $module) {
                if ((string)$APPLICATION->GetGroupRight($module, [$groupId], 'N', 'N') > 'R') {
                    $found = $module;
                    break;
                }
            }
            self::$moduleWrite[$groupId] = $found;
        }
        return self::$moduleWrite[$groupId];
    }

    /** Refuse anything that would make or unmake an administrator. */
    private static function assertNotPrivileged(array $groupIds, string $what, bool $joining = false): void
    {
        foreach ($groupIds as $id) {
            if ($id === self::EVERYONE_GROUP) {
                throw new SystemException("Group #2 (all users) has every user in it: it is not assigned.");
            }
            if ($joining && !self::isPrivileged($id) && ($module = self::moduleAboveRead($id)) !== '') {
                throw new SystemException(
                    "Group #{$id} «" . self::groupName($id) . "» has more than reading rights on the module {$module}: "
                    . "the assistant does not {$what} it. Do this in the administrative part of the site yourself."
                );
            }
            if (self::isPrivileged($id)) {
                throw new SystemException(
                    "Group #{$id} «" . self::groupName($id) . "» has administrator rights: the assistant does not {$what} it. "
                    . 'Do this in the administrative part of the site yourself.'
                );
            }
        }
    }

    /**
     * A new group for staff. With admin_panel the members can sign in to the administrative part
     * (the right "P" on the main module, as the standard «Контент-редакторы» have); nothing more.
     * What they may do with infoblocks is given by setIblockRights.
     */
    public static function createGroup(array $params): array
    {
        self::gate();
        $name = self::text($params['name'] ?? '', 'name', 100, true);
        $code = self::text($params['code'] ?? '', 'code', 50, false);
        if ($code !== '' && !preg_match(self::GROUP_CODE_RE, $code)) {
            throw new SystemException("Code '{$code}' may only have Latin letters, digits and _ and starts with a letter.");
        }
        $description = self::text($params['description'] ?? '', 'description', 255, false);
        $adminPanel = !array_key_exists('admin_panel', $params) || $params['admin_panel'] !== false;
        foreach (self::groups() as $row) {
            if (mb_strtolower(trim((string)$row['NAME'])) === mb_strtolower($name)) {
                throw new SystemException("Group #{$row['ID']} «{$row['NAME']}» already exists: use it.");
            }
            if ($code !== '' && strcasecmp((string)($row['STRING_ID'] ?? ''), $code) === 0) {
                throw new SystemException("Code '{$code}' is taken by group #{$row['ID']} «{$row['NAME']}».");
            }
        }
        $plan = [
            'name' => $name,
            'code' => $code,
            'description' => $description,
            'admin_panel' => $adminPanel,
            'rights' => $adminPanel
                ? 'sign in to the administrative part (main module: P); no access to infoblocks until it is given'
                : 'no rights; no access to infoblocks until it is given',
        ];
        if (self::isDryRun($params)) {
            return ['dry_run' => true, 'will_create' => $plan];
        }

        $group = new CGroup();
        $id = (int)$group->Add([
            'NAME' => $name,
            'STRING_ID' => $code,
            'DESCRIPTION' => $description !== '' ? $description : 'Создана ИИ-ассистентом через модуль bxmcp.',
            'ACTIVE' => 'Y',
            'C_SORT' => 100,
        ]);
        if ($id <= 0) {
            throw new SystemException('Bitrix refused to create the group: ' . strip_tags((string)$group->LAST_ERROR));
        }
        if ($adminPanel) {
            \CMain::SetGroupRight('main', $id, 'P');
        }
        self::$groups = null;

        return [
            'dry_run' => false,
            'message' => "Group #{$id} «{$name}» created",
            'group' => self::describeGroup(self::groups()[$id]),
            'undo' => UndoService::make(
                [['action' => 'set_group_active', 'params' => ['group_id' => $id, 'active' => false, 'dry_run' => false]]],
                ["group:{$id}:active"]
            ),
        ];
    }

    /** Switch a group off or on (its members lose or get back its rights). Used by undo. */
    public static function setGroupActive(array $params): array
    {
        self::gate();
        $id = (int)($params['group_id'] ?? 0);
        if (!self::groupExists($id)) {
            throw new SystemException("Group #{$id} not found.");
        }
        if ($id <= self::EVERYONE_GROUP || self::isPrivileged($id)) {
            throw new SystemException("Group #{$id} «" . self::groupName($id) . "» is not switched on or off through the assistant.");
        }
        if (!array_key_exists('active', $params) || !is_bool($params['active'])) {
            throw new SystemException("'active' must be true or false.");
        }
        $was = (self::groups()[$id]['ACTIVE'] ?? 'Y') === 'Y';
        $want = $params['active'];
        if ($want && ($module = self::moduleAboveRead($id)) !== '') {
            throw new SystemException(
                "Group #{$id} «" . self::groupName($id) . "» has more than reading rights on the module {$module}: "
                . 'the assistant does not switch it on. Do this in the administrative part of the site yourself.'
            );
        }
        $result = ['group_id' => $id, 'name' => self::groupName($id), 'active_now' => $was, 'active_after' => $want];
        if ($was === $want || self::isDryRun($params)) {
            return $result + ['dry_run' => self::isDryRun($params)];
        }
        $group = new CGroup();
        if (!$group->Update($id, ['ACTIVE' => $want ? 'Y' : 'N'])) {
            throw new SystemException('Bitrix refused the change: ' . strip_tags((string)$group->LAST_ERROR));
        }
        self::$groups = null;

        return $result + [
            'dry_run' => false,
            'message' => "Group #{$id} " . ($want ? 'switched on' : 'switched off'),
            'undo' => UndoService::make(
                [['action' => 'set_group_active', 'params' => ['group_id' => $id, 'active' => $was, 'dry_run' => false]]],
                ["group:{$id}:active"]
            ),
        ];
    }

    // ------------------------------------------------------------------- users

    /** @return int[] groups the user is in now (active memberships) */
    private static function userGroups(int $userId): array
    {
        return array_values(array_map('intval', CUser::GetUserGroup($userId)));
    }

    /**
     * Every group the user is in, switched-off groups and memberships with a period too (GetUserGroup
     * lists only the active ones): a group switched back on later gives its rights again.
     *
     * @return int[]
     */
    private static function everyGroup(int $userId): array
    {
        $ids = self::userGroups($userId);
        $rows = \Bitrix\Main\UserGroupTable::getList(['select' => ['GROUP_ID'], 'filter' => ['=USER_ID' => $userId]]);
        while ($row = $rows->fetch()) {
            $ids[] = (int)$row['GROUP_ID'];
        }
        return array_values(array_unique($ids));
    }

    private static function findUser(array $params): array
    {
        $row = null;
        if (!empty($params['user_id'])) {
            $row = CUser::GetByID((int)$params['user_id'])->Fetch();
        } elseif (!empty($params['login'])) {
            $row = CUser::GetByLogin((string)$params['login'])->Fetch();
        } else {
            throw new SystemException("Give 'user_id' or 'login'.");
        }
        if (!$row) {
            throw new SystemException('User not found.');
        }

        return $row;
    }

    private static function describeUser(array $row, ?array $groupIds = null): array
    {
        $id = (int)$row['ID'];
        $groupIds ??= self::userGroups($id);
        $groups = [];
        $privileged = false;
        foreach ($groupIds as $gid) {
            $isPriv = self::isPrivileged($gid);
            $privileged = $privileged || $isPriv;
            $groups[] = ['group_id' => $gid, 'name' => self::groupName($gid), 'privileged' => $isPriv];
        }
        $name = trim(($row['NAME'] ?? '') . ' ' . ($row['LAST_NAME'] ?? ''));

        return [
            'user_id' => $id,
            'login' => (string)$row['LOGIN'],
            'name' => $name,
            'email' => (string)($row['EMAIL'] ?? ''),
            'active' => ($row['ACTIVE'] ?? 'Y') === 'Y',
            'last_login' => self::date($row['LAST_LOGIN'] ?? null),
            'registered' => self::date($row['DATE_REGISTER'] ?? null),
            'groups' => $groups,
            'administrator' => $privileged,
            'service_user' => $id === (int)Option::get(self::MODULE_ID, 'assistant_user_id', '0'),
        ];
    }

    private static function date($value): ?string
    {
        if ($value instanceof \Bitrix\Main\Type\DateTime) {
            return $value->format('Y-m-d H:i');
        }
        $value = (string)$value;
        if ($value === '') {
            return null;
        }
        $ts = MakeTimeStamp($value);
        return $ts ? date('Y-m-d H:i', $ts) : $value;
    }

    public static function listUsers(array $params): array
    {
        self::gate();
        $limit = max(1, min(self::MAX_PAGE, (int)($params['limit'] ?? 20)));
        $page = max(1, (int)($params['page'] ?? 1));

        $filter = [];
        $search = trim((string)($params['search'] ?? ''));
        if ($search !== '') {
            $filter[] = [
                'LOGIC' => 'OR',
                '%LOGIN' => $search,
                '%EMAIL' => $search,
                '%NAME' => $search,
                '%LAST_NAME' => $search,
            ];
        }
        if (!empty($params['group_id'])) {
            $gid = (int)$params['group_id'];
            if (!self::groupExists($gid)) {
                throw new SystemException("Group #{$gid} not found.");
            }
            $filter['@ID'] = new SqlExpression('SELECT USER_ID FROM b_user_group WHERE GROUP_ID = ?i', $gid);
        }
        if (isset($params['active'])) {
            $filter['=ACTIVE'] = $params['active'] ? 'Y' : 'N';
        }

        $total = (int)UserTable::getCount($filter);
        $rows = UserTable::getList([
            'select' => ['ID', 'LOGIN', 'NAME', 'LAST_NAME', 'EMAIL', 'ACTIVE', 'LAST_LOGIN', 'DATE_REGISTER'],
            'filter' => $filter,
            'order' => ['ID' => 'ASC'],
            'limit' => $limit,
            'offset' => ($page - 1) * $limit,
        ])->fetchAll();

        $users = [];
        foreach ($rows as $row) {
            $users[] = self::describeUser($row);
        }

        return [
            'users' => $users,
            'total' => $total,
            'page' => $page,
            'pages' => max(1, (int)ceil($total / $limit)),
        ];
    }

    public static function getUser(array $params): array
    {
        self::gate();
        $row = self::findUser($params);

        return self::describeUser($row) + ['profile' => UserProfileService::read($row, (int)$row['ID'])];
    }

    /** The profile fields this site has (built-in and custom), with types, required flags and list values. */
    public static function getUserSchema(): array
    {
        self::gate();
        return [
            'fields' => UserProfileService::describeSchema(),
            'note' => "Pass values to bitrix_create_user(s) and bitrix_update_user in 'fields' by code (or by alias). "
                . 'Login, e-mail, password, activity and groups have their own tools.',
        ];
    }

    /** The user may be changed by the assistant: not an administrator, not the module's own user. */
    private static function assertChangeable(array $user): void
    {
        $id = (int)$user['ID'];
        if ($id === (int)Option::get(self::MODULE_ID, 'assistant_user_id', '0')) {
            throw new SystemException('This is the service user of the module: it is not changed through the assistant.');
        }
        foreach (self::everyGroup($id) as $gid) {
            if (self::isPrivileged($gid)) {
                throw new SystemException(
                    "User #{$id} is an administrator (group «" . self::groupName($gid) . "»): the assistant does not change administrators."
                );
            }
        }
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

    private static function text($value, string $label, int $max, bool $required): string
    {
        $value = is_scalar($value) ? trim((string)$value) : '';
        if ($value === '' && $required) {
            throw new SystemException("'{$label}' is required.");
        }
        if (mb_strlen($value) > $max) {
            throw new SystemException("'{$label}' is longer than {$max} characters.");
        }
        return $value;
    }

    /**
     * Check one user to be created and describe it. Nothing is written.
     *
     * @param string[] $taken logins and e-mails already used by earlier items of the same call
     * @return array{fields: array, plan: array, warnings: string[]}
     */
    private static function planUser(array $item, array $groupIds, bool $sendEmail, string $siteId, array &$taken): array
    {
        $email = self::text($item['email'] ?? '', 'email', 255, true);
        if (!check_email($email, true)) {
            throw new SystemException("'{$email}' is not a valid e-mail.");
        }
        $login = self::text($item['login'] ?? '', 'login', 50, false);
        $login = $login !== '' ? $login : $email;
        if (!preg_match(self::LOGIN_RE, $login)) {
            throw new SystemException("Login '{$login}' may only have Latin letters, digits and . _ - @ (3 to 50 characters).");
        }
        $name = self::text($item['name'] ?? '', 'name', 50, false);
        $lastName = self::text($item['last_name'] ?? '', 'last_name', 50, false);
        $profile = UserProfileService::normalize(is_array($item['fields'] ?? null) ? $item['fields'] : []);
        if (!empty($item['fields']) && !is_array($item['fields'])) {
            throw new SystemException("'fields' must be an object.");
        }
        foreach (['NAME', 'LAST_NAME'] as $code) {
            if (!array_key_exists($code, $profile)) {
                continue;
            }
            $own = $code === 'NAME' ? $name : $lastName;
            if ($own !== '' && $own !== $profile[$code]) {
                throw new SystemException("'{$code}' is given twice with different values.");
            }
            if ($code === 'NAME') {
                $name = (string)$profile[$code];
            } else {
                $lastName = (string)$profile[$code];
            }
            unset($profile[$code]);
        }

        foreach (['login:' . mb_strtolower($login), 'email:' . mb_strtolower($email)] as $key) {
            if (isset($taken[$key])) {
                throw new SystemException("'" . substr($key, strpos($key, ':') + 1) . "' is given twice in this list.");
            }
            $taken[$key] = true;
        }
        if (CUser::GetByLogin($login)->Fetch()) {
            throw new SystemException("A user with login '{$login}' already exists. Use bitrix_set_user_groups for them.");
        }
        $sameEmail = UserTable::getList(['select' => ['ID', 'LOGIN'], 'filter' => ['=EMAIL' => $email], 'limit' => 1])->fetch();
        if ($sameEmail && Option::get('main', 'new_user_email_uniq_check', 'N') === 'Y') {
            throw new SystemException("E-mail '{$email}' is already used by user #{$sameEmail['ID']} and the site requires unique e-mails.");
        }

        $warnings = [];
        if ($sameEmail) {
            $warnings[] = "User #{$sameEmail['ID']} ({$sameEmail['LOGIN']}) already has the e-mail {$email}.";
        }

        return [
            'fields' => [
                'LOGIN' => $login, 'EMAIL' => $email, 'NAME' => $name, 'LAST_NAME' => $lastName,
                'GROUP_ID' => $groupIds, 'LID' => $siteId, 'SEND' => $sendEmail, 'PROFILE' => $profile,
            ],
            'plan' => [
                'login' => $login,
                'email' => $email,
                'name' => trim($name . ' ' . $lastName),
                'profile' => self::shown($profile),
                'groups' => array_map(static fn($g) => ['group_id' => $g, 'name' => self::groupName($g)], $groupIds),
                'letter' => $sendEmail ? "to {$email} (site {$siteId})" : 'not sent',
            ],
            'warnings' => $warnings,
        ];
    }

    /** @param array<string, mixed> $profile stored values */
    private static function shown(array $profile): array
    {
        $out = [];
        foreach ($profile as $code => $stored) {
            $out[$code] = UserProfileService::show((string)$code, $stored);
        }
        return $out;
    }

    /** Create a checked user. @return int the new id */
    private static function addUser(array $f): int
    {
        $password = ActorService::randomPassword();
        $user = new CUser();
        $id = (int)$user->Add($f['PROFILE'] + [
            'LOGIN' => $f['LOGIN'],
            'EMAIL' => $f['EMAIL'],
            'NAME' => $f['NAME'],
            'LAST_NAME' => $f['LAST_NAME'],
            'PASSWORD' => $password,
            'CONFIRM_PASSWORD' => $password,
            'ACTIVE' => 'Y',
            'LID' => $f['LID'],
            'GROUP_ID' => $f['GROUP_ID'],
            'ADMIN_NOTES' => 'Создан ИИ-ассистентом через модуль bxmcp.',
        ]);
        if ($id <= 0) {
            throw new SystemException("Bitrix refused to create user {$f['LOGIN']}: " . strip_tags((string)$user->LAST_ERROR));
        }
        CUser::SetUserGroup($id, $f['GROUP_ID']); // Add() may also put new users into the default groups
        if ($f['SEND']) {
            CUser::SendUserInfo($id, $f['LID'], 'Для вас создана учётная запись на сайте.', true, 'USER_INFO');
        }
        return $id;
    }

    private const PASSWORD_NOTE = 'Passwords are random and nobody sees them; each user gets the standard letter with the login and a link to set their own password.';

    public static function createUser(array $params): array
    {
        self::gate();
        $groupIds = self::groupIds($params['group_ids'] ?? [], 'group_ids');
        self::assertNotPrivileged($groupIds, 'add anyone to', true);
        $sendEmail = !array_key_exists('send_email', $params) || $params['send_email'] !== false;
        $taken = [];
        $one = self::planUser($params, $groupIds, $sendEmail, self::siteId($params), $taken);
        $warnings = $one['warnings'];
        if (!$groupIds) {
            $warnings[] = 'No groups: the user will not get into the administrative part.';
        }

        if (self::isDryRun($params)) {
            return ['dry_run' => true, 'will_create' => $one['plan'], 'password' => self::PASSWORD_NOTE, 'warnings' => $warnings];
        }
        $id = self::addUser($one['fields']);
        $email = $one['fields']['EMAIL'];

        return [
            'dry_run' => false,
            'message' => "User #{$id} {$one['fields']['LOGIN']} created" . ($sendEmail ? ", the letter is sent to {$email}" : ''),
            'user' => self::describeUser(CUser::GetByID($id)->Fetch()),
            'warnings' => $warnings,
            // Taking it back switches the user off: the account stays in the history
            'undo' => UndoService::make(
                [['action' => 'set_user_active', 'params' => ['user_id' => $id, 'active' => false, 'dry_run' => false]]],
                ["user:{$id}:active"]
            ),
        ];
    }

    /**
     * Several users in one call, for a list of staff. Each item: email, login, name, last_name and
     * its own group_ids (or the call's group_ids). Everything is checked before anything is created:
     * one bad item refuses the whole list, with every problem named.
     */
    public static function createUsers(array $params): array
    {
        self::gate();
        $items = $params['users'] ?? null;
        if (!is_array($items) || !$items || array_values($items) !== $items) {
            throw new SystemException("'users' must be a non-empty list.");
        }
        if (count($items) > self::MAX_USERS) {
            throw new SystemException('No more than ' . self::MAX_USERS . ' users at once.');
        }
        $common = self::groupIds($params['group_ids'] ?? [], 'group_ids');
        $sendEmail = !array_key_exists('send_email', $params) || $params['send_email'] !== false;
        $siteId = self::siteId($params);

        $plans = [];
        $problems = [];
        $warnings = [];
        $taken = [];
        foreach ($items as $n => $item) {
            $label = '#' . ($n + 1);
            try {
                if (!is_array($item)) {
                    throw new SystemException('must be an object with email, login, name, last_name, group_ids.');
                }
                $label .= ' ' . (string)($item['email'] ?? '');
                $groupIds = array_key_exists('group_ids', $item) ? self::groupIds($item['group_ids'], 'group_ids') : $common;
                self::assertNotPrivileged($groupIds, 'add anyone to', true);
                $one = self::planUser($item, $groupIds, $sendEmail, $siteId, $taken);
                $plans[] = $one;
                foreach ($one['warnings'] as $w) {
                    $warnings[] = "{$label}: {$w}";
                }
                if (!$groupIds) {
                    $warnings[] = "{$label}: no groups, will not get into the administrative part.";
                }
            } catch (SystemException $e) {
                $problems[] = "{$label}: " . SecurityService::publicError($e);
            }
        }
        if ($problems) {
            throw new SystemException('Nothing is created, fix the list first. ' . implode(' ', $problems));
        }

        $plan = array_map(static fn($one) => $one['plan'], $plans);
        if (self::isDryRun($params)) {
            return ['dry_run' => true, 'will_create' => $plan, 'count' => count($plan), 'password' => self::PASSWORD_NOTE, 'warnings' => $warnings];
        }

        $created = [];
        $failed = null;
        foreach ($plans as $one) {
            try {
                $id = self::addUser($one['fields']);
                $created[] = ['user_id' => $id, 'login' => $one['fields']['LOGIN'], 'email' => $one['fields']['EMAIL']];
            } catch (SystemException $e) {
                $failed = SecurityService::publicError($e); // a site rule refused it: stop, keep what is done
                break;
            }
        }
        $result = [
            'dry_run' => false,
            'message' => count($created) . ' of ' . count($plans) . ' users created' . ($sendEmail ? ', letters sent' : ''),
            'created' => $created,
            'warnings' => $warnings,
        ];
        if ($failed !== null) {
            $result['stopped'] = $failed . ' The users after it were not created.';
        }
        if ($created) {
            $result['undo'] = UndoService::make(
                array_map(static fn($u) => ['action' => 'set_user_active', 'params' => ['user_id' => $u['user_id'], 'active' => false, 'dry_run' => false]], $created),
                array_map(static fn($u) => "user:{$u['user_id']}:active", $created)
            );
        }
        return $result;
    }

    public static function setUserGroups(array $params): array
    {
        self::gate();
        $user = self::findUser($params);
        self::assertChangeable($user);
        $id = (int)$user['ID'];
        $current = self::userGroups($id);

        if (array_key_exists('group_ids', $params)) {
            // the exact list (undo uses this): only groups the assistant may touch can differ
            $target = self::groupIds($params['group_ids'], 'group_ids');
            $add = array_values(array_diff($target, $current));
            $remove = array_values(array_diff($current, $target, [self::EVERYONE_GROUP]));
        } else {
            $add = array_values(array_diff(self::groupIds($params['add_group_ids'] ?? [], 'add_group_ids'), $current));
            $remove = array_values(array_intersect(self::groupIds($params['remove_group_ids'] ?? [], 'remove_group_ids'), $current));
        }
        self::assertNotPrivileged($add, 'add anyone to', true);
        self::assertNotPrivileged($remove, 'take anyone out of');
        $new = array_values(array_diff(array_unique(array_merge($current, $add)), $remove));

        $names = static fn(array $ids) => array_map(static fn($g) => ['group_id' => $g, 'name' => self::groupName($g)], array_values($ids));
        $result = [
            'user' => ['user_id' => $id, 'login' => (string)$user['LOGIN']],
            'groups_now' => $names($current),
            'add' => $names($add),
            'remove' => $names($remove),
            'groups_after' => $names($new),
        ];
        if (!$add && !$remove) {
            return $result + ['dry_run' => self::isDryRun($params), 'message' => 'Nothing to change: the user is already in these groups.'];
        }
        if (self::isDryRun($params)) {
            return $result + ['dry_run' => true];
        }

        // only memberships that change are written: dates of the others stay as they are
        foreach ($remove as $gid) {
            CUser::RemoveUserGroup($id, [$gid]);
        }
        if ($add) {
            CUser::AppendUserGroup($id, $add);
        }

        return $result + [
            'dry_run' => false,
            'message' => "Groups of user #{$id} {$user['LOGIN']} changed",
            'undo' => UndoService::make(
                [['action' => 'set_user_groups', 'params' => ['user_id' => $id, 'group_ids' => $current, 'dry_run' => false]]],
                ["user:{$id}:groups"]
            ),
        ];
    }

    /**
     * Change profile fields of one user (phone, position, city, custom UF_* ...). The login, e-mail,
     * password, activity and groups are not here. Shows was -> will be, and can be undone.
     */
    public static function updateUser(array $params): array
    {
        self::gate();
        $user = self::findUser($params);
        self::assertChangeable($user);
        $id = (int)$user['ID'];
        $input = $params['fields'] ?? null;
        if (!is_array($input) || !$input) {
            throw new SystemException("'fields' is required: an object like {\"PERSONAL_MOBILE\": \"+7 900 000-00-00\"}.");
        }
        $new = UserProfileService::normalize($input);
        $codes = array_keys($new);
        $old = UserProfileService::current($user, $id, $codes);

        $changes = [];
        $restore = [];
        foreach ($new as $code => $stored) {
            $after = UserProfileService::show($code, $stored);
            if ($old[$code] === $after || (is_array($after) && $old[$code] == $after)) {
                continue;
            }
            $changes[$code] = ['was' => $old[$code], 'will_be' => $after];
            $restore[$code] = $old[$code];
        }
        $result = ['user' => ['user_id' => $id, 'login' => (string)$user['LOGIN']], 'changes' => $changes];
        if (!$changes) {
            return $result + ['dry_run' => self::isDryRun($params), 'message' => 'Nothing to change: the user already has these values.'];
        }
        if (self::isDryRun($params)) {
            return $result + ['dry_run' => true];
        }

        $cu = new CUser();
        if (!$cu->Update($id, array_intersect_key($new, $changes))) {
            throw new SystemException('Bitrix refused the change: ' . strip_tags((string)$cu->LAST_ERROR));
        }

        return $result + [
            'dry_run' => false,
            'message' => "Profile of user #{$id} {$user['LOGIN']} changed: " . implode(', ', array_keys($changes)),
            'undo' => UndoService::make(
                [['action' => 'update_user', 'params' => ['user_id' => $id, 'fields' => $restore, 'dry_run' => false]]],
                array_map(static fn($c) => "user:{$id}:field:{$c}", array_keys($changes))
            ),
        ];
    }

    public static function setUserActive(array $params): array
    {
        self::gate();
        $user = self::findUser($params);
        self::assertChangeable($user);
        if (!array_key_exists('active', $params) || !is_bool($params['active'])) {
            throw new SystemException("'active' must be true or false.");
        }
        $id = (int)$user['ID'];
        $was = ($user['ACTIVE'] ?? 'Y') === 'Y';
        $want = $params['active'];
        if ($want) {
            foreach (self::everyGroup($id) as $gid) {
                if (self::isPrivileged($gid)) {
                    throw new SystemException("User #{$id} is in group #{$gid} «" . self::groupName($gid) . '» with administrator rights: the assistant does not switch such a user on.');
                }
                if (($module = self::moduleAboveRead($gid)) !== '') {
                    throw new SystemException(
                        "User #{$id} is in group #{$gid} «" . self::groupName($gid) . "» with more than reading rights on the module {$module}: "
                        . 'the assistant does not switch such a user on. Do this in the administrative part of the site yourself.'
                    );
                }
            }
        }
        $result = ['user' => ['user_id' => $id, 'login' => (string)$user['LOGIN']], 'active_now' => $was, 'active_after' => $want];
        if ($was === $want) {
            return $result + ['dry_run' => self::isDryRun($params), 'message' => 'Nothing to change.'];
        }
        if (self::isDryRun($params)) {
            return $result + ['dry_run' => true];
        }
        $cu = new CUser();
        if (!$cu->Update($id, ['ACTIVE' => $want ? 'Y' : 'N'])) {
            throw new SystemException('Bitrix refused the change: ' . strip_tags((string)$cu->LAST_ERROR));
        }

        return $result + [
            'dry_run' => false,
            'message' => "User #{$id} {$user['LOGIN']} " . ($want ? 'switched on' : 'switched off'),
            'undo' => UndoService::make(
                [['action' => 'set_user_active', 'params' => ['user_id' => $id, 'active' => $was, 'dry_run' => false]]],
                ["user:{$id}:active"]
            ),
        ];
    }

    /** The standard "change your password" letter, for a user who did not get or lost the first one. */
    public static function sendPasswordLink(array $params): array
    {
        self::gate();
        $user = self::findUser($params);
        self::assertChangeable($user);
        $id = (int)$user['ID'];
        $email = (string)($user['EMAIL'] ?? '');
        if ($email === '') {
            throw new SystemException("User #{$id} has no e-mail.");
        }
        if (($user['ACTIVE'] ?? 'Y') !== 'Y') {
            throw new SystemException("User #{$id} is switched off: switch them on first.");
        }
        $siteId = self::siteId($params);
        $result = ['user' => ['user_id' => $id, 'login' => (string)$user['LOGIN']], 'email' => $email, 'site_lid' => $siteId];
        if (self::isDryRun($params)) {
            return $result + ['dry_run' => true, 'will_send' => 'a letter with a link to set a new password; the current password keeps working until then'];
        }
        CUser::SendUserInfo($id, $siteId, 'Ссылка для смены пароля.', true, 'USER_PASS_REQUEST');

        return $result + ['dry_run' => false, 'message' => "The letter with a link to set a password is sent to {$email}"];
    }

    // ---------------------------------------------------------- infoblock rights

    public static function checkIblock(int $iblockId): array
    {
        if (!Loader::includeModule('iblock')) {
            throw new SystemException('1C-Bitrix iblock module is not installed or enabled.');
        }
        if (!IblockService::isIblockAllowed($iblockId)) {
            throw new SystemException("Access to infoblock #{$iblockId} is restricted by administrator.");
        }
        $iblock = IblockTable::getList([
            'select' => ['ID', 'NAME', 'RIGHTS_MODE'],
            'filter' => ['=ID' => $iblockId],
        ])->fetch();
        if (!$iblock) {
            throw new SystemException("Infoblock #{$iblockId} not found.");
        }
        return $iblock;
    }

    private static function extended(array $iblock): bool
    {
        return ($iblock['RIGHTS_MODE'] ?? 'S') === 'E';
    }

    /** @return array<int, string> group id => letter, rights of the infoblock itself (not of sections) */
    public static function letters(array $iblock): array
    {
        $id = (int)$iblock['ID'];
        if (!self::extended($iblock)) {
            return array_map('strval', CIBlock::GetGroupPermissions($id));
        }
        $taskToLetter = CIBlockRights::TaskToLetter();
        $out = [];
        foreach ((new CIBlockRights($id))->GetRights() as $right) {
            if (preg_match('/^G(\d+)$/', (string)$right['GROUP_CODE'], $m)) {
                $letter = (string)($taskToLetter[$right['TASK_ID']] ?? '');
                $gid = (int)$m[1];
                if ($letter !== '' && (!isset($out[$gid]) || $letter > $out[$gid])) {
                    $out[$gid] = $letter;
                }
            }
        }
        return $out;
    }

    /** Access codes other than plain groups (departments, single users...) in extended mode. */
    private static function otherCodes(array $iblock): array
    {
        if (!self::extended($iblock)) {
            return [];
        }
        $taskToLetter = CIBlockRights::TaskToLetter();
        $other = [];
        foreach ((new CIBlockRights((int)$iblock['ID']))->GetRights() as $right) {
            if (!preg_match('/^G\d+$/', (string)$right['GROUP_CODE'])) {
                $other[] = ['code' => (string)$right['GROUP_CODE'], 'letter' => (string)($taskToLetter[$right['TASK_ID']] ?? '')];
            }
        }
        return $other;
    }

    private static function describeRights(array $letters): array
    {
        $rows = [];
        foreach ($letters as $gid => $letter) {
            $rows[] = [
                'group_id' => (int)$gid,
                'group' => self::groupName((int)$gid),
                'letter' => $letter,
                'access' => self::LETTERS[$letter] ?? $letter,
            ];
        }
        usort($rows, static fn($a, $b) => $a['group_id'] <=> $b['group_id']);
        return $rows;
    }

    public static function getIblockRights(array $params): array
    {
        self::gate();
        $iblock = self::checkIblock((int)($params['iblock_id'] ?? 0));
        $result = [
            'iblock_id' => (int)$iblock['ID'],
            'iblock' => (string)$iblock['NAME'],
            'mode' => self::extended($iblock) ? 'extended' : 'simple',
            'rights' => self::describeRights(self::letters($iblock)),
            'levels' => self::LETTERS,
            'note' => 'A group that is not listed has no access (D). Rights of sections and elements in the extended mode are not shown.',
        ];
        if ($other = self::otherCodes($iblock)) {
            $result['other_rights'] = $other;
        }
        return $result;
    }

    public static function setIblockRights(array $params): array
    {
        self::gate();
        $iblock = self::checkIblock((int)($params['iblock_id'] ?? 0));
        $iblockId = (int)$iblock['ID'];
        $wanted = $params['rights'] ?? null;
        if (!is_array($wanted) || !$wanted) {
            throw new SystemException("'rights' must be an object {group_id: level}, for example {\"5\": \"W\"}.");
        }
        if (count($wanted) > self::MAX_GROUPS) {
            throw new SystemException('No more than ' . self::MAX_GROUPS . ' groups at once.');
        }

        $current = self::letters($iblock);
        $changes = [];
        $warnings = [];
        foreach ($wanted as $gid => $letter) {
            $gid = (int)$gid;
            $letter = strtoupper(trim((string)$letter));
            if (!self::groupExists($gid)) {
                throw new SystemException("Group #{$gid} not found.");
            }
            if (!in_array($letter, self::GRANTABLE, true)) {
                throw new SystemException(
                    "Level '{$letter}' cannot be given by the assistant. Allowed: " . implode(', ', self::GRANTABLE)
                    . ' (X, changing the rights themselves, is given only by a person).'
                );
            }
            if (self::isPrivileged($gid)) {
                throw new SystemException("Group #{$gid} «" . self::groupName($gid) . "» has administrator rights: its access is not changed through the assistant.");
            }
            if (!in_array($letter, self::EVERYONE_GRANTABLE, true) && self::isPublicGroup($gid)) {
                throw new SystemException(self::publicGroupMessage(
                    $gid,
                    'через ассистента ей дают на инфоблок только чтение (R) или «нет доступа» (D). Право изменения такой группе даёт только человек в настройках инфоблока. Ничего не изменено.'
                ));
            }
            if (($current[$gid] ?? 'D') === 'X') {
                throw new SystemException("Group #{$gid} has full access (X) to this infoblock: it is changed only by a person.");
            }
            $was = $current[$gid] ?? 'D';
            if ($was !== $letter) {
                $changes[$gid] = ['was' => $was, 'will' => $letter];
                if ($gid === self::EVERYONE_GROUP) {
                    $warnings[] = $letter === 'D'
                        ? 'Visitors of the site will stop seeing this infoblock (catalogue, news...) on the public pages.'
                        : 'Every visitor of the site, signed in or not, will be able to read this infoblock.';
                }
            }
        }

        $describe = [];
        foreach ($changes as $gid => $c) {
            $describe[] = [
                'group_id' => $gid,
                'group' => self::groupName($gid),
                'was' => $c['was'] . ' — ' . self::LETTERS[$c['was']],
                'will' => $c['will'] . ' — ' . self::LETTERS[$c['will']],
            ];
        }
        $result = [
            'iblock_id' => $iblockId,
            'iblock' => (string)$iblock['NAME'],
            'mode' => self::extended($iblock) ? 'extended' : 'simple',
            'changes' => $describe,
            'warnings' => $warnings,
        ];
        if (!$changes) {
            return $result + ['dry_run' => self::isDryRun($params), 'message' => 'Nothing to change: the groups already have these levels.'];
        }
        if (self::isDryRun($params)) {
            return $result + ['dry_run' => true];
        }

        if (self::extended($iblock)) {
            self::writeExtended($iblockId, $changes);
        } else {
            $letters = $current;
            foreach ($changes as $gid => $c) {
                if ($c['will'] === 'D') {
                    unset($letters[$gid]);
                } else {
                    $letters[$gid] = $c['will'];
                }
            }
            CIBlock::SetPermission($iblockId, $letters);
        }
        if (class_exists('\CIBlock') && method_exists('\CIBlock', 'clearIblockTagCache')) {
            CIBlock::clearIblockTagCache($iblockId);
        }

        $undo = [];
        foreach ($changes as $gid => $c) {
            $undo[(string)$gid] = $c['was'];
        }

        return $result + [
            'dry_run' => false,
            'message' => "Access to infoblock #{$iblockId} changed for " . count($changes) . ' group(s)',
            'rights_after' => self::describeRights(self::letters(self::checkIblock($iblockId))),
            'undo' => UndoService::make(
                [['action' => 'set_iblock_rights', 'params' => ['iblock_id' => $iblockId, 'rights' => $undo, 'dry_run' => false]]],
                ["iblock:{$iblockId}:rights"]
            ),
        ];
    }

    /** Extended mode: change only the infoblock-level entries of the given groups, keep the rest. */
    private static function writeExtended(int $iblockId, array $changes): void
    {
        $obj = new CIBlockRights($iblockId);
        $rights = $obj->GetRights();
        $n = 0;
        foreach ($changes as $gid => $c) {
            $code = 'G' . $gid;
            foreach ($rights as $rightId => $right) {
                if ((string)$right['GROUP_CODE'] === $code) {
                    unset($rights[$rightId]);
                }
            }
            if ($c['will'] !== 'D') {
                $task = (int)CIBlockRights::LetterToTask($c['will']);
                if ($task <= 0) {
                    throw new SystemException("Bitrix has no access task for level '{$c['will']}'.");
                }
                $rights['n' . $n++] = ['GROUP_CODE' => $code, 'DO_INHERIT' => 'Y', 'TASK_ID' => $task, 'XML_ID' => null];
            }
        }
        if (!$obj->SetRights($rights)) {
            throw new SystemException('Bitrix refused to save the access rights of the infoblock.');
        }
    }
}
