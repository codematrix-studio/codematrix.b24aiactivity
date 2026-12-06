<?php

namespace Mcp\Gateway\Service;

use Bitrix\Main\Config\Option;
use CUser;

/**
 * Whose name the assistant's changes carry in Bitrix ("Кем создан", "Кем изменён", the event log).
 *
 * By default a service user "Ассистент bxmcp" is created for this; the administrator can pick
 * any other user or turn it off in the module settings. The user never needs to sign in: it has
 * a random password nobody knows and is not added to any group.
 */
class ActorService
{
    public const MODULE_ID = 'yurich.bxmcp';
    public const ASSISTANT_LOGIN = 'bxmcp_assistant';
    // Reading needs no author: acting as a user is left for changes only
    public const READ_ACTIONS = ['ping', 'get_iblocks', 'get_iblock_schema', 'get_element', 'list_elements',
        'list_sections', 'get_section', 'get_page_content', 'get_stock', 'list_offers', 'list_orders',
        'sales_report', 'top_products', 'abandoned_carts', 'search_misses', 'find_customers', 'get_customer',
        'customer_segments', 'find_order', 'list_stores', 'get_store_stock', 'get_product_params', 'get_robots', 'list_sitemaps', 'list_redirects', 'stock_forecast', 'bought_together', 'payment_link',
        'check_price', 'check_new_element',
        'reconcile_price_table', 'discount_effect', 'merchandising_plan',
        'list_include_areas',
        'url_change', 'seo_audit_data', 'privacy_audit_data', 'search_miss_plan',
        'get_order', 'list_forms', 'list_form_results', 'get_form_result', 'get_recent_activity',
        'catalog_health', 'find_duplicates', 'export_products', 'export_orders', 'list_groups', 'list_users',
        'get_user', 'get_iblock_rights',
        'property_value_groups', 'get_smart_filter', 'catalog_changes', 'mail_log', 'site_health',
        'list_reviews', 'list_banners', 'list_mailings', 'list_mail_templates'];

    /** Act as the chosen user when the action may change something. */
    public static function actAsFor(string $action): void
    {
        if (!in_array($action, self::READ_ACTIONS, true)) {
            self::actAs();
        }
    }

    /** assistant | user | none */
    public static function mode(): string
    {
        $mode = (string)Option::get(self::MODULE_ID, 'actor_mode', 'assistant');
        return in_array($mode, ['assistant', 'user', 'none'], true) ? $mode : 'assistant';
    }

    /**
     * Find the service user, creating it on first use (also covers modules updated in place).
     *
     * Only a user this module created is ever taken as the service user: its id is kept in the module's
     * own option (assistant_user_mark). A user found by the login alone (a visitor may register
     * "bxmcp_assistant" before the module is installed) is never adopted; the module creates its own
     * user under another free login instead.
     */
    public static function ensureAssistantUser(): int
    {
        $id = (int)Option::get(self::MODULE_ID, 'assistant_user_id', '0');
        if ($id > 0 && self::exists($id)) {
            if ((int)Option::get(self::MODULE_ID, 'assistant_user_mark', '0') <= 0) {
                Option::set(self::MODULE_ID, 'assistant_user_mark', (string)$id); // set by the module before the mark existed
            }
            return $id;
        }
        $mark = (int)Option::get(self::MODULE_ID, 'assistant_user_mark', '0');
        $row = $mark > 0 ? CUser::GetByID($mark)->Fetch() : false;
        if ($row && strncmp((string)$row['LOGIN'], self::ASSISTANT_LOGIN, strlen(self::ASSISTANT_LOGIN)) === 0) {
            // the module's own user, switched off by a full uninstall earlier: back with no groups and
            // a new random password
            $id = (int)$row['ID'];
            $password = self::randomPassword();
            (new CUser())->Update($id, ['ACTIVE' => 'Y', 'PASSWORD' => $password, 'CONFIRM_PASSWORD' => $password]);
            CUser::SetUserGroup($id, []);
        } else {
            $id = self::createAssistantUser();
            if ($id <= 0) {
                return 0; // password policy or a site rule refused it: changes stay without an author
            }
        }
        Option::set(self::MODULE_ID, 'assistant_user_id', (string)$id);
        Option::set(self::MODULE_ID, 'assistant_user_mark', (string)$id);
        return $id;
    }

    /** A new service user under the first free login: bxmcp_assistant, then bxmcp_assistant_<random>. */
    private static function createAssistantUser(): int
    {
        $login = self::ASSISTANT_LOGIN;
        for ($try = 0; $try < 5 && CUser::GetByLogin($login)->Fetch(); $try++) {
            $login = self::ASSISTANT_LOGIN . '_' . bin2hex(random_bytes(3));
        }
        if (CUser::GetByLogin($login)->Fetch()) {
            return 0;
        }
        $password = self::randomPassword();
        $user = new CUser();
        $id = (int)$user->Add([
            'LOGIN' => $login,
            'NAME' => 'Ассистент',
            'LAST_NAME' => 'bxmcp',
            'EMAIL' => 'assistant@bxmcp.invalid',
            'PASSWORD' => $password,
            'CONFIRM_PASSWORD' => $password,
            'ACTIVE' => 'Y',
            'GROUP_ID' => [],
            'ADMIN_NOTES' => 'Служебный пользователь модуля bxmcp: от его имени ИИ-ассистент вносит изменения. Войти под ним нельзя: пароль случайный и нигде не хранится. При удалении модуля без сохранения настроек пользователь отключается.',
        ]);
        if ($id > 0) {
            CUser::SetUserGroup($id, []); // Add() puts new users into the site's default groups
        }
        return max(0, $id);
    }

    /**
     * Switch the service user off when the module is removed without keeping its settings.
     * Not deleted: the history of elements still names it as the author of past changes. Only the user
     * the module created: never another account that happens to have the same login.
     */
    public static function deactivateAssistantUser(): void
    {
        $id = (int)Option::get(self::MODULE_ID, 'assistant_user_mark', '0');
        if ($id <= 0) {
            $id = (int)Option::get(self::MODULE_ID, 'assistant_user_id', '0');
        }
        if ($id > 0 && self::exists($id)) {
            (new CUser())->Update($id, ['ACTIVE' => 'N']);
        }
    }

    /** The user to act as for this request, or 0 for none. */
    public static function actorId(): int
    {
        $mode = self::mode();
        if ($mode === 'none') {
            return 0;
        }
        if ($mode === 'user') {
            $id = (int)Option::get(self::MODULE_ID, 'actor_user_id', '0');
            return ($id > 0 && self::exists($id)) ? $id : 0;
        }
        return self::ensureAssistantUser();
    }

    /** Whether this request signed the author in (and has to sign it out on a route with a real session). */
    private static bool $acting = false;

    /**
     * Make Bitrix treat this request as the chosen user, so CREATED_BY / MODIFIED_BY and the event
     * log name them. Nothing is remembered: no "remember me", no "last login" update, and the signed
     * endpoint runs in a virtual session (BX_SECURITY_SESSION_VIRTUAL) that sends no session cookie.
     * The cookies of a stored login, which Bitrix adds when one login serves several sites, are dropped.
     */
    public static function actAs(): void
    {
        global $USER;
        try {
            $id = self::actorId();
            if ($id <= 0) {
                return;
            }
            if (!is_object($USER)) {
                $USER = new CUser();
            }
            $USER->Authorize($id, false, false);
            self::$acting = true;
            self::dropLoginCookies();
        } catch (\Throwable $e) {
            // the change itself matters more than its author
        }
    }

    /**
     * Sign the author out at the end of a request that runs in the site's ordinary session (the routed
     * controller). The signed endpoint needs nothing: its virtual session ends with the request.
     */
    public static function release(): void
    {
        global $USER;
        if (!self::$acting) {
            return;
        }
        self::$acting = false;
        if (defined('BX_SECURITY_SESSION_VIRTUAL') && BX_SECURITY_SESSION_VIRTUAL === true) {
            return;
        }
        try {
            if (is_object($USER) && $USER->IsAuthorized()) {
                $USER->Logout();
            }
            self::dropLoginCookies();
        } catch (\Throwable $e) {
            // the answer still goes out
        }
    }

    /** Remove the stored-login cookies (UIDH, UIDL) Bitrix queued for this response, if it did. */
    private static function dropLoginCookies(): void
    {
        $response = \Bitrix\Main\Context::getCurrent()->getResponse();
        if (!$response instanceof \Bitrix\Main\HttpResponse) {
            return;
        }
        $prop = new \ReflectionProperty(\Bitrix\Main\HttpResponse::class, 'cookies');
        $prop->setAccessible(true);
        $cookies = (array)$prop->getValue($response);
        $kept = [];
        foreach ($cookies as $key => $cookie) {
            $name = $cookie instanceof \Bitrix\Main\Web\Cookie ? (string)$cookie->getName() : '';
            if (!preg_match('/(^|_)UID[HL]$/', $name)) {
                $kept[$key] = $cookie;
            }
        }
        if (count($kept) !== count($cookies)) {
            $prop->setValue($response, $kept);
        }
    }

    /** Fields Bitrix keeps for itself: who and when, ids, workflow and counters. */
    public const SYSTEM_FIELDS = ['ID', 'IBLOCK_ID', 'CREATED_BY', 'MODIFIED_BY', 'DATE_CREATE', 'TIMESTAMP_X',
        'CREATED_USER_NAME', 'USER_NAME', 'SHOW_COUNTER', 'SHOW_COUNTER_START', 'WF_STATUS_ID',
        'WF_PARENT_ELEMENT_ID', 'WF_NEW', 'WF_LOCKED_BY', 'WF_DATE_LOCK', 'WF_COMMENTS', 'IN_SECTIONS',
        'LEFT_MARGIN', 'RIGHT_MARGIN', 'DEPTH_LEVEL', 'GLOBAL_ACTIVE',
        // properties go only through their own argument, where file values are checked
        'PROPERTY_VALUES'];

    /** Drop the system fields from a request: the author and the dates are never taken from it. */
    public static function stripSystemFields(array $fields): array
    {
        foreach (array_keys($fields) as $key) {
            if (in_array(strtoupper((string)$key), self::SYSTEM_FIELDS, true)) {
                unset($fields[$key]);
            }
        }
        return $fields;
    }

    /**
     * Bitrix fills "Кем создан" on add by itself, but on update only when MODIFIED_BY is passed:
     * every update of an element or a section goes through this. The author is always the user
     * the module acts as, never a value from the request.
     */
    public static function stamp(array $fields): array
    {
        global $USER;
        unset($fields['MODIFIED_BY'], $fields['CREATED_BY']);
        $id = (is_object($USER) && $USER->IsAuthorized()) ? (int)$USER->GetID() : 0;
        if ($id > 0) {
            $fields['MODIFIED_BY'] = $id;
        }
        return $fields;
    }

    public static function describe(int $id): string
    {
        $row = $id > 0 ? CUser::GetByID($id)->Fetch() : null;
        if (!$row) {
            return '';
        }
        $name = trim(($row['NAME'] ?? '') . ' ' . ($row['LAST_NAME'] ?? ''));
        return sprintf('[%d] %s (%s)', $id, $name !== '' ? $name : $row['LOGIN'], $row['LOGIN']);
    }

    private static function exists(int $id): bool
    {
        return (bool)CUser::GetByID($id)->Fetch();
    }

    public static function randomPassword(): string
    {
        // letters of both cases, digits and punctuation: passes the strictest password policy
        $sets = ['abcdefghijkmnopqrstuvwxyz', 'ABCDEFGHJKLMNPQRSTUVWXYZ', '23456789', '!@#%^*-_=+'];
        $chars = [];
        foreach ($sets as $set) {
            for ($i = 0; $i < 8; $i++) {
                $chars[] = $set[random_int(0, strlen($set) - 1)];
            }
        }
        shuffle($chars);
        return implode('', $chars);
    }
}
