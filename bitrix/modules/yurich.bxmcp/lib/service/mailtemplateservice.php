<?php
namespace Mcp\Gateway\Service;

use Bitrix\Main\Config\Option;
use Bitrix\Main\SystemException;

/**
 * Texts of the letters the site sends (mail templates, b_event_message): "order placed", "order
 * paid", "order shipped", registration and so on.
 *
 * Only the SUBJECT and the TEXT of a template change. Sender, recipients, copies, the event type,
 * the sites and the format are never touched. The #MACROS# that Bitrix fills in (order number,
 * sum, link) are kept: a text that loses one is refused unless that macro is named in
 * allow_removed_macros. The assistant writes no code: PHP blocks that are in a template stay as
 * they are, and a new one is refused. Closed by default (option allow_mail_templates).
 *
 * Only the letters to buyers are reachable: the shop's events (SALE_*) and the catalogue subscriptions
 * (CATALOG_PRODUCT_SUBSCRIBE*). Letters about accounts (registration, password reset, e-mail
 * confirmation) and of web forms are not listed and not changed, and neither is any template whose text
 * carries a secret macro (a check word, a confirmation code, a password, a token): moved into a link to
 * another host, such a macro would hand the secret to that host. A change may not add a link or a
 * picture on a host that is neither already in the template nor a domain of this site.
 */
class MailTemplateService
{
    private const MODULE_ID = 'yurich.bxmcp';
    private const MAX_BODY = 200000;
    private const MAX_SUBJECT = 255;
    private const MAX_REPLACE = 20;
    private const MACRO_RE = '/#[A-Z][A-Z0-9_]*#/';
    /** Macros Bitrix fills in for every letter, whatever the event. */
    private const COMMON_MACROS = ['#SITE_NAME#', '#SERVER_NAME#', '#DEFAULT_EMAIL_FROM#', '#SALE_EMAIL#', '#SITE_DIR#', '#ORDER_REAL_ID#', '#ORDER_ACCOUNT_NUMBER_ENCODE#'];
    /** Letters a shop owner asks about first, in this order. */
    private const SHOP_EVENTS = ['SALE_NEW_ORDER', 'SALE_ORDER_PAID', 'SALE_STATUS_CHANGED_N', 'SALE_STATUS_CHANGED_P', 'SALE_ORDER_DELIVERY',
        'SALE_ORDER_TRACKING_NUMBER', 'SALE_ORDER_SHIPMENT_STATUS_CHANGED', 'SALE_STATUS_CHANGED_F', 'SALE_ORDER_CANCEL', 'SALE_ORDER_REMIND_PAYMENT',
        'SALE_NEW_ORDER_RECURRING', 'SALE_SUBSCRIBE_PRODUCT', 'CATALOG_PRODUCT_SUBSCRIBE_NOTIFY'];
    /** The letters to buyers: the only events the assistant lists and changes. */
    private const BUYER_EVENTS = '/^(SALE_|CATALOG_PRODUCT_SUBSCRIBE)/';
    /** Parts of macro names that carry a secret: check words, confirmation codes, passwords, tokens, hashes. */
    private const SECRET_MACRO_RE = '/#[A-Z0-9_]*(CHECKWORD|CONFIRM|PASSWORD|TOKEN|HASH)[A-Z0-9_]*#/';
    /** Secret macros whose names do not say so: a link that signs the user in. */
    private const SECRET_MACROS = ['#URL_LOGIN#'];
    /**
     * Macros that are a link anyone holding it may open (the order page without signing in): they may stay
     * where the template has them, but are not put into a new link or picture address.
     */
    private const PUBLIC_LINK_MACRO_RE = '/#[A-Z0-9_]*PUBLIC_(URL|LINK)[A-Z0-9_]*#/';

    private static function gate(): void
    {
        if (Option::get(self::MODULE_ID, 'allow_mail_templates', 'N') !== 'Y') {
            throw new SystemException(
                'Letter texts are disabled. The site administrator can enable them in the settings of the yurich.bxmcp module (tab "Access", "Texts of letters to buyers").'
            );
        }
    }

    /** @return array<string, array{name: string, description: string}> event type => its Russian name and macro list */
    private static function eventTypes(): array
    {
        $out = [];
        $res = \CEventType::GetList(['LID' => 'ru']);
        while ($t = $res->Fetch()) {
            $out[(string)$t['EVENT_NAME']] = ['name' => (string)$t['NAME'], 'description' => (string)$t['DESCRIPTION']];
        }
        if (!$out) {
            $res = \CEventType::GetList(['LID' => LANGUAGE_ID]);
            while ($t = $res->Fetch()) {
                $out[(string)$t['EVENT_NAME']] = ['name' => (string)$t['NAME'], 'description' => (string)$t['DESCRIPTION']];
            }
        }

        return $out;
    }

    /** @return string[] */
    public static function macros(string $text): array
    {
        preg_match_all(self::MACRO_RE, $text, $m);

        return array_values(array_unique($m[0]));
    }

    /**
     * PHP blocks of a template as PHP itself splits them (a '?>' inside a string or a comment does not end
     * the code, which a regular expression cannot tell).
     *
     * @return string[]
     */
    public static function codeBlocks(string $text): array
    {
        return PageService::phpBlocks($text);
    }

    /** Opening '<?' left in the text outside the code: short tags on another server, never written by the assistant. */
    private static function strayOpenTags(string $text): int
    {
        $count = 0;
        foreach (token_get_all($text) as $token) {
            if (is_array($token) && $token[0] === T_INLINE_HTML) {
                $count += substr_count($token[1], '<?');
            }
        }

        return $count;
    }

    private static function sites(int $id): array
    {
        $out = [];
        $res = \CEventMessage::GetSite($id);
        while ($s = $res->Fetch()) {
            $out[] = (string)$s['LID'];
        }

        return $out;
    }

    private static function load(int $id): array
    {
        $row = $id > 0 ? \CEventMessage::GetByID($id)->Fetch() : null;
        if (!$row) {
            throw new SystemException("Mail template #{$id} not found.");
        }
        if (!self::isBuyerEvent((string)$row['EVENT_NAME'])) {
            throw new SystemException("Шаблон #{$id} относится к письму " . (string)$row['EVENT_NAME'] . '. Ассистенту доступны только письма покупателям: о заказах, оплате, доставке (SALE_*) и подписке на товар (CATALOG_PRODUCT_SUBSCRIBE*). Письма о регистрации, пароле, подтверждении почты и письма веб-форм он не читает и не меняет.');
        }

        return $row;
    }

    private static function isBuyerEvent(string $event): bool
    {
        return (bool)preg_match(self::BUYER_EVENTS, $event);
    }

    /** Secret macros (check word, confirmation code, password, token, sign-in link) in a text. @return string[] */
    public static function secretMacros(string $text): array
    {
        $out = [];
        foreach (self::macros($text) as $macro) {
            if (in_array($macro, self::SECRET_MACROS, true) || preg_match(self::SECRET_MACRO_RE, $macro)) {
                $out[] = $macro;
            }
        }

        return $out;
    }

    private static function assertNoSecrets(array $row): void
    {
        $secrets = self::secretMacros((string)$row['SUBJECT'] . "\n" . (string)$row['MESSAGE']);
        if ($secrets) {
            throw new SystemException('В шаблоне #' . (int)$row['ID'] . ' есть секретные данные (' . implode(', ', $secrets) . '): контрольная строка, код подтверждения, пароль или ссылка для входа. Такие письма ассистент не читает и не меняет; их правит администратор сайта в админке.');
        }
    }

    /** Top-level domains a mail program turns into a link even without http:// ("shop.ru/pay"). */
    private const AUTOLINK_TLDS = 'ru|su|xn--p1ai|рф|рус|москва|by|kz|ua|uz|kg|tj|am|az|ge|md|com|net|org|info|biz|pro|io|me|co|cc|tv|ws|to|ly|ai|app|dev|xyz|top|online|site|store|shop|club|link|click|live|life|space|tech|website|cloud|page|world|today|de|uk|us|eu|fr|it|es|pl|cz|lv|lt|ee|cn|jp|in|tk|ml|ga|cf|gq|sh';

    /**
     * Hosts of the links and pictures in a text, the way a mail program reads them: after decoding HTML
     * entities (with or without the closing ';'), with "\" read as "/", tabs and line breaks inside href/src/action/background/url() values
     * dropped, and "http:host", "https:/host", "https:\\host" read as "https://host" (the URL rules of
     * browsers for these schemes). Covers //host links of any scheme, www.-addresses and bare domains with a
     * common top-level domain ("pay-shop.ru/x"), which mail programs turn into links. Lower case, without
     * user, port and a leading "www.".
     *
     * @return string[]
     */
    public static function linkHosts(string $text, ?array $macros = null): array
    {
        if ($macros === null) {
            return self::hostsOf($text, null);
        }
        if (!preg_match('//u', $text)) {
            $text = (string)CharsetService::convert($text, CharsetService::siteIsUtf8() ? 'Windows-1251' : CharsetService::siteCharset(), 'UTF-8');
        }
        // the value of a macro is not known here (#EMAIL# has an '@', a dir is '/'): the hosts of every
        // variant count, and one that points elsewhere is foreign. #SERVER_NAME# is the site's host,
        // #SITE_DIR# always starts with '/'.
        $own = array_values(array_filter(self::ownHosts(), static fn($h) => $h !== '#server_name#'));
        $host = $own[0] ?? 'localhost';
        $hosts = self::hostsOf($text, $macros);
        $known = array_values(array_unique(array_filter($macros, static fn($m) => is_string($m) && preg_match('~^#[A-Z][A-Z0-9_]*#$~', $m))));
        foreach (['', '/', $host] as $value) {
            $map = [];
            foreach ($known as $macro) {
                $map[$macro] = $macro === '#SERVER_NAME#' ? $host : ($macro === '#SITE_DIR#' ? '/' . ltrim($value, '/') : $value);
            }
            $hosts = array_merge($hosts, self::hostsOf(strtr($text, $map), null));
        }

        return array_values(array_unique($hosts));
    }

    /** linkHosts() of one reading of the text. @return string[] */
    private static function hostsOf(string $text, ?array $macros): array
    {
        if (!preg_match('//u', $text)) {
            $text = (string)CharsetService::convert($text, CharsetService::siteIsUtf8() ? 'Windows-1251' : CharsetService::siteCharset(), 'UTF-8');
        }
        $texts = [];
        $values = [];
        // entities as a mail program reads them, '&#58' and '&colon' without ';' too
        $decoded = ActiveContent::decodeEntities($text);
        // CSS escapes inside style and url() ('\\2e ', '\\.') read as the characters they stand for
        foreach ([$text, $decoded, self::cssUnescape($text), self::cssUnescape($decoded)] as $t) {
            $texts[] = $t;
            // attribute and css url values: a browser drops tabs and line breaks inside a URL
            if (preg_match_all('~(?:\b(?:href|src|srcset|action|background|poster|formaction|xlink:href)\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>]+))|(?:url|(?:-webkit-)?image-set)\(\s*(?:"([^"]*)"|\'([^\']*)\'|([^)\s]*)))~iu', $t, $m, PREG_SET_ORDER)) {
                foreach ($m as $g) {
                    // a CSS string ends only at the same quote: url("https://shop.ru'@evil.example/") is one value
                    $v = ($g[1] ?? '') . ($g[2] ?? '') . ($g[3] ?? '') . ($g[4] ?? '') . ($g[5] ?? '') . ($g[6] ?? '');
                    $values[] = $v;
                }
            }
            // @import of a style sheet and the address of a meta refresh: the same, tabs and line breaks dropped
            if (preg_match_all('~@import\s*(?:url\(\s*)?(?:"([^"]*)"|\'([^\']*)\'|([^\s;)]+))~iu', $t, $m, PREG_SET_ORDER)) {
                foreach ($m as $g) {
                    $values[] = ($g[1] ?? '') . ($g[2] ?? '') . ($g[3] ?? '');
                }
            }
            if (preg_match_all('~\bcontent\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>]+))~iu', $t, $m, PREG_SET_ORDER)) {
                foreach ($m as $g) {
                    $v = ($g[1] ?? '') . ($g[2] ?? '') . ($g[3] ?? '');
                    if (preg_match('~u[\t\r\n]*r[\t\r\n]*l[\t\r\n]*=\s*["\']?(.*)$~isu', $v, $u)) {
                        $values[] = $u[1];
                    }
                }
            }
        }
        foreach ($values as $v) {
            $texts[] = (string)preg_replace('~[\t\r\n]+~', '', $v);
        }
        $hosts = [];
        foreach (array_unique($texts) as $t) {
            $t = str_replace('\\', '/', $t);
            // special schemes: "https:evil", "https:/evil", "https:///evil" all lead to https://evil
            $t = preg_replace('~(?<![a-z0-9+.\-])(https?|ftp|wss?|file):/*~iu', '$1://', $t);
            // the authority ends at the first '/', '?' or '#' like a URL parser reads it; a macro of the
            // letter (#ORDER_ID#) is a part of it, Bitrix puts its value there before sending
            if (preg_match_all('~(?:[a-z][a-z0-9+.\-]*:)?//((?:(?-i:#[A-Z][A-Z0-9_]*#)|[^/\s"\'<>?#])+)~iu', $t, $m)) {
                foreach ($m[1] as $authority) {
                    $hosts[] = self::authorityHost($authority, $macros);
                }
            }
            if (preg_match_all('~(?<![\p{L}\p{N}.\-/@])(www\.[\p{L}\p{N}.\-]+)~iu', $t, $m)) {
                foreach ($m[1] as $authority) {
                    $hosts[] = $authority;
                }
            }
            if (preg_match_all('~(?<![\p{L}\p{N}.\-/@#_])((?:[\p{L}\p{N}](?:[\p{L}\p{N}\-]*[\p{L}\p{N}])?\.)+(?:' . self::AUTOLINK_TLDS . '))(?![\p{L}\p{N}\-_@])~iu', $t, $m)) {
                foreach ($m[1] as $authority) {
                    $hosts[] = $authority;
                }
            }
        }
        // inside one attribute value a URL parser ends the authority only at '/', '?', '#' or '\\':
        // a quote, '<', '>' or a space before an '@' is a part of the user name, the host is after the '@'
        // ("https://shop.ru'@evil.example/" leads to evil.example)
        foreach ($values as $v) {
            $v = str_replace('\\', '/', (string)preg_replace('~[\t\r\n]+~', '', $v));
            $v = (string)preg_replace('~(?<![a-z0-9+.\-])(https?|ftp|wss?|file):/*~iu', '$1://', $v);
            if (preg_match_all('~(?:[a-z][a-z0-9+.\-]*:)?//((?:(?-i:#[A-Z][A-Z0-9_]*#)|[^/?#])+)~iu', $v, $m)) {
                foreach ($m[1] as $authority) {
                    $h = self::authorityHost($authority, $macros);
                    if (strpos($h, '@') !== false) {
                        $hosts[] = trim($h, " \t\"'<>");
                    }
                }
            }
        }
        $out = [];
        foreach ($hosts as $h) {
            $h = mb_strtolower(trim($h));
            if (($at = strrpos($h, '@')) !== false) {
                $h = substr($h, $at + 1);
            }
            $h = preg_replace('~:\d*$~', '', $h);
            $h = preg_replace('~^www\.~', '', rtrim($h, '.'));
            if ($h !== '') {
                $out[$h] = true;
            }
        }

        return array_keys($out);
    }

    /**
     * Authorities of the URLs in a text that a mail program may read with a user name before the host:
     * everything after '//' up to the first '/', '?', '#', white space, ')' or '\\' (a macro of the
     * letter is a part of it), when it has an '@', '%40', a quote, '<' or '>'. Read in the text as it
     * is, with entities decoded, with CSS escapes read, with '\\' as '/' and with tabs and line breaks
     * dropped. Lower case.
     *
     * @return string[]
     */
    public static function unsafeAuthorities(string $text): array
    {
        if (!preg_match('//u', $text)) {
            $text = (string)CharsetService::convert($text, CharsetService::siteIsUtf8() ? 'Windows-1251' : CharsetService::siteCharset(), 'UTF-8');
        }
        $decoded = ActiveContent::decodeEntities($text);
        $out = [];
        foreach ([$text, $decoded, self::cssUnescape($text), self::cssUnescape($decoded)] as $t) {
            // "\\" reads as "/" and "https:host", "https:/host" as "https://host" for the special schemes
            $slashed = (string)preg_replace('~(?<![a-z0-9+.\-])(https?|ftp|wss?|file):/*~iu', '$1://', str_replace('\\', '/', $t));
            foreach ([$t, (string)preg_replace('~[\t\r\n]+~', '', $t), $slashed, (string)preg_replace('~[\t\r\n]+~', '', $slashed)] as $v) {
                if (preg_match_all('~//((?:(?-i:#[A-Z][A-Z0-9_]*#)|[^/?#\s)\\\\])+)~iu', $v, $m)) {
                    foreach ($m[1] as $authority) {
                        if (preg_match('~[@"\'`<>]|%40~i', $authority)) {
                            $out[mb_strtolower($authority)] = true;
                        }
                    }
                }
            }
        }

        return array_keys($out);
    }

    /**
     * The host part of an authority taken with macros: a macro the letter does not know is left as it
     * is by Bitrix, so its '#' ends the authority there ('evil.example#X#@shop.ru' is evil.example).
     */
    private static function authorityHost(string $authority, ?array $macros): string
    {
        if ($macros !== null && preg_match_all('~#[A-Z][A-Z0-9_]*#~', $authority, $mm, PREG_OFFSET_CAPTURE)) {
            foreach ($mm[0] as [$macro, $offset]) {
                if (!in_array($macro, $macros, true)) {
                    return substr($authority, 0, $offset);
                }
            }
        }

        return $authority;
    }

    /** CSS escapes read as characters: '\2e ' and '\.' are both '.'. */
    private static function cssUnescape(string $s): string
    {
        if (strpos($s, '\\') === false) {
            return $s;
        }
        $s = (string)preg_replace_callback('~\\\\([0-9a-fA-F]{1,6})[ \t\r\n\f]?~', static function (array $m): string {
            $code = (int)hexdec($m[1]);
            if ($code <= 0 || $code > 0x10FFFF || ($code >= 0xD800 && $code <= 0xDFFF)) {
                return "\u{FFFD}";
            }
            return function_exists('mb_chr') ? (string)mb_chr($code, 'UTF-8') : html_entity_decode('&#' . $code . ';', ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }, $s);

        return (string)preg_replace('~\\\\([^0-9a-fA-F\r\n\f])~', '$1', $s);
    }

    /**
     * Every place a public-link macro stands in a text: the whole address-like piece around it (one entry
     * per occurrence), so that the same macro put into another link is a new piece.
     *
     * @return string[]
     */
    public static function publicLinkPlaces(string $text): array
    {
        $flat = self::cssUnescape(ActiveContent::decodeEntities($text));
        $out = [];
        if (preg_match_all('~[^\s"\'<>()]*?(#[A-Z0-9_]*PUBLIC_(?:URL|LINK)[A-Z0-9_]*#)[^\s"\'<>()]*~', $flat, $m)) {
            foreach ($m[0] as $piece) {
                $out[] = $piece;
            }
        }
        sort($out);

        return $out;
    }

    /** Domains of this install: the sites' server names and domains, the main module's server name. @return string[] */
    private static function ownHosts(): array
    {
        $own = ['#server_name#'];
        $own[] = (string)Option::get('main', 'server_name', '');
        $res = \CSite::GetList('sort', 'asc', []);
        while ($site = $res->Fetch()) {
            $own[] = (string)$site['SERVER_NAME'];
            foreach (preg_split('~[\s,]+~', (string)($site['DOMAINS'] ?? '')) as $d) {
                $own[] = $d;
            }
        }
        $out = [];
        foreach ($own as $h) {
            $h = preg_replace('~^www\.~', '', preg_replace('~:\d+$~', '', mb_strtolower(trim($h))));
            if ($h !== '') {
                $out[$h] = true;
            }
        }

        return array_keys($out);
    }

    private static function summary(array $row, array $types): array
    {
        $event = (string)$row['EVENT_NAME'];
        $id = (int)$row['ID'];

        return [
            'template_id' => $id,
            'event' => $event,
            'event_name' => $types[$event]['name'] ?? null,
            'active' => $row['ACTIVE'] === 'Y',
            'sites' => self::sites($id),
            'subject' => (string)$row['SUBJECT'],
            'format' => (string)$row['BODY_TYPE'],
            'body_chars' => mb_strlen((string)$row['MESSAGE']),
            // shown, never changed by the assistant
            'from' => (string)$row['EMAIL_FROM'],
            'to' => (string)$row['EMAIL_TO'],
            'bcc' => trim((string)($row['BCC'] ?? '')) ?: null,
        ];
    }

    /**
     * Templates of the site's letters. template_id: one template with its full text and the
     * macros its event offers; otherwise a list filtered by event (a type like SALE_NEW_ORDER),
     * group (orders | users | forms | all, default orders) and search (in the subject).
     */
    public static function listMailTemplates(array $params): array
    {
        self::gate();
        $types = self::eventTypes();
        $id = (int)($params['template_id'] ?? 0);
        if ($id > 0) {
            $row = self::load($id);
            self::assertNoSecrets($row);
            $body = (string)$row['MESSAGE'];
            $event = (string)$row['EVENT_NAME'];
            $available = self::macros($types[$event]['description'] ?? '');

            return self::summary($row, $types) + [
                'body' => mb_strlen($body) > self::MAX_BODY ? mb_substr($body, 0, self::MAX_BODY) : $body,
                'macros_used' => self::macros((string)$row['SUBJECT'] . "\n" . $body),
                'macros_available' => array_values(array_unique(array_merge($available, self::COMMON_MACROS))),
                'event_description' => trim((string)($types[$event]['description'] ?? '')) ?: null,
                'code_blocks' => count(self::codeBlocks($body)),
                'editable' => ['subject', 'body'],
                'note' => 'Only the subject and the text change. Sender, recipients and copies stay as they are.',
            ];
        }
        $group = (string)($params['group'] ?? 'orders');
        if ($group === 'users' || $group === 'forms') {
            throw new SystemException('Ассистенту доступны только письма покупателям: о заказах, оплате, доставке и подписке на товар. Письма о регистрации, пароле, подтверждении почты и письма веб-форм он не читает и не меняет.');
        }
        if ($group !== 'all' && $group !== 'orders') {
            throw new SystemException("'group' must be orders or all.");
        }
        $event = isset($params['event']) && is_scalar($params['event']) ? strtoupper(trim((string)$params['event'])) : '';
        if ($event !== '' && !preg_match('/^[A-Z0-9_]{2,100}$/', $event)) {
            throw new SystemException("'event' is an event type like SALE_NEW_ORDER.");
        }
        if ($event !== '' && !self::isBuyerEvent($event)) {
            throw new SystemException("Письма {$event} ассистенту недоступны: он читает и меняет только письма покупателям — о заказах, оплате, доставке (SALE_*) и подписке на товар (CATALOG_PRODUCT_SUBSCRIBE*).");
        }
        $search = isset($params['search']) && is_scalar($params['search']) ? trim((string)$params['search']) : '';
        $filter = [];
        if ($event !== '') {
            $filter['TYPE_ID'] = $event;
        }
        $by = 'id';
        $order = 'asc';
        $res = \CEventMessage::GetList($by, $order, $filter);
        $items = [];
        while ($row = $res->Fetch()) {
            $name = (string)$row['EVENT_NAME'];
            if ($event !== '' && $name !== $event) {
                continue;
            }
            if (!self::isBuyerEvent($name)) {
                continue;
            }
            if ($search !== '' && mb_stripos((string)$row['SUBJECT'], $search) === false && mb_stripos((string)($types[$name]['name'] ?? ''), $search) === false) {
                continue;
            }
            $item = self::summary($row, $types);
            if (self::secretMacros((string)$row['SUBJECT'] . "\n" . (string)$row['MESSAGE'])) {
                // listed so the owner knows it exists, but neither its text nor a change is available
                $item['editable'] = false;
                $item['why_not'] = 'В письме есть секретные данные (код подтверждения, пароль или ссылка для входа): ассистент его не читает и не меняет.';
            }
            $items[] = $item;
        }
        $rank = array_flip(self::SHOP_EVENTS);
        usort($items, static function ($a, $b) use ($rank) {
            return [$rank[$a['event']] ?? 999, $a['event'], $a['template_id']] <=> [$rank[$b['event']] ?? 999, $b['event'], $b['template_id']];
        });

        return [
            'group' => $event !== '' ? null : $group,
            'templates' => array_slice($items, 0, 200),
            'total' => count($items),
            'left_out' => max(0, count($items) - 200),
            'note' => $items ? 'Only letters to buyers are listed: orders, payments, deliveries (SALE_*) and product subscriptions (CATALOG_PRODUCT_SUBSCRIBE*).' : 'No templates match. Letters to buyers need the online store module; letters about accounts and of web forms are not available to the assistant.',
        ];
    }

    private static function text($value, string $name, int $max): ?string
    {
        if ($value === null) {
            return null;
        }
        if (!is_string($value)) {
            throw new SystemException("'{$name}' must be text.");
        }
        $value = str_replace("\r\n", "\n", $value);
        if (strlen($value) > $max) {
            throw new SystemException("'{$name}' is too long.");
        }
        if (strpos($value, "\0") !== false) {
            throw new SystemException("'{$name}' has a zero byte.");
        }

        return $value;
    }

    /** Lines removed and added, so the preview shows what changes. */
    private static function diff(string $was, string $will): array
    {
        $a = array_values(array_filter(array_map('trim', explode("\n", $was)), 'strlen'));
        $b = array_values(array_filter(array_map('trim', explode("\n", $will)), 'strlen'));
        $removed = array_values(array_diff($a, $b));
        $added = array_values(array_diff($b, $a));

        return ['removed' => array_slice($removed, 0, 100), 'added' => array_slice($added, 0, 100), 'more' => max(0, count($removed) + count($added) - 200)];
    }

    /**
     * Change the subject and/or the text of one template. subject: the new subject; body: the
     * whole new text; replace: [{old, new}] pieces replaced in the text (each must be found);
     * allow_removed_macros: macros the owner agreed to drop. A preview unless dry_run=false.
     */
    public static function updateMailTemplate(array $params): array
    {
        self::gate();
        $dry = !array_key_exists('dry_run', $params) || $params['dry_run'] !== false;
        $id = (int)($params['template_id'] ?? 0);
        $row = self::load($id);
        self::assertNoSecrets($row);
        $types = self::eventTypes();
        $oldSubject = (string)$row['SUBJECT'];
        $oldBody = (string)$row['MESSAGE'];
        $subject = self::text($params['subject'] ?? null, 'subject', self::MAX_SUBJECT * 4);
        $body = self::text($params['body'] ?? null, 'body', self::MAX_BODY);
        $replace = $params['replace'] ?? null;
        if ($body !== null && $replace) {
            throw new SystemException("Give either 'body' (the whole new text) or 'replace' (pieces), not both.");
        }
        if ($replace !== null && $replace !== []) {
            if (!is_array($replace) || count($replace) > self::MAX_REPLACE) {
                throw new SystemException("'replace' must be a list of up to " . self::MAX_REPLACE . ' {old, new} pairs.');
            }
            $body = $oldBody;
            foreach (array_values($replace) as $i => $pair) {
                $old = is_array($pair) ? ($pair['old'] ?? null) : null;
                $new = is_array($pair) ? ($pair['new'] ?? null) : null;
                if (!is_string($old) || $old === '' || !is_string($new)) {
                    throw new SystemException("replace[{$i}] needs 'old' (not empty) and 'new' as text.");
                }
                $old = str_replace("\r\n", "\n", $old);
                $count = substr_count($body, $old);
                if ($count === 0) {
                    throw new SystemException("replace[{$i}]: the text '" . mb_substr($old, 0, 80) . "' is not in the template.");
                }
                $body = str_replace($old, str_replace("\r\n", "\n", $new), $body);
            }
        }
        if ($subject === null && $body === null) {
            throw new SystemException("Nothing to change: give 'subject', 'body' or 'replace'.");
        }
        $newSubject = $subject ?? $oldSubject;
        $newBody = $body ?? $oldBody;
        if (trim($newSubject) === '' || mb_strlen($newSubject) > self::MAX_SUBJECT || preg_match('/[\x00-\x1F]/', $newSubject)) {
            throw new SystemException('The subject must be one line of 1 to ' . self::MAX_SUBJECT . ' characters.');
        }
        if (strpos($newSubject, '<?') !== false) {
            throw new SystemException('The subject is plain text: no code.');
        }
        if (trim($newBody) === '') {
            throw new SystemException('The text of the letter cannot be empty.');
        }
        if (strlen($newBody) > self::MAX_BODY) {
            throw new SystemException('The text of the letter must be at most 200 KB.');
        }
        // code: only what is already there may stay; the assistant adds none
        $oldCode = self::codeBlocks($oldBody);
        $newCode = self::codeBlocks($newBody);
        $addedCode = array_values(array_diff($newCode, $oldCode));
        if ($addedCode || self::strayOpenTags($newBody) > self::strayOpenTags($oldBody)) {
            throw new SystemException('The new text has PHP code that is not in the template now. The assistant changes texts only; code is added by a developer.');
        }
        // secrets and links: no secret macro comes in, no link or picture on a foreign host
        $secrets = self::secretMacros($newSubject . "\n" . $newBody);
        if ($secrets) {
            throw new SystemException('Новый текст добавляет секретные данные (' . implode(', ', $secrets) . '): код подтверждения, пароль, токен или ссылку для входа. В письма покупателям ассистент их не вставляет. Ничего не изменено.');
        }
        // a link anyone may open (the order page without signing in) stays where it is, nowhere new
        $places = array_count_values(self::publicLinkPlaces($oldSubject . "\n" . $oldBody));
        foreach (self::publicLinkPlaces($newSubject . "\n" . $newBody) as $place) {
            if (!empty($places[$place])) {
                $places[$place]--;
                continue;
            }
            preg_match(self::PUBLIC_LINK_MACRO_RE, $place, $pm);
            throw new SystemException('Новый текст ставит ' . ($pm[0] ?? 'публичную ссылку на заказ') . ' в новое место или в другой адрес. Это ссылка, по которой заказ открывается без входа на сайт: ассистент оставляет её только там, где она уже стоит в шаблоне. Ничего не изменено.');
        }
        // a URL with a user name, a quote or a bracket before its host reads differently in different
        // mail programs: a new one is refused, whatever host it seems to have
        $unsafe = array_values(array_diff(self::unsafeAuthorities($newSubject . "\n" . $newBody), self::unsafeAuthorities($oldSubject . "\n" . $oldBody)));
        if ($unsafe) {
            throw new SystemException('Новый текст добавляет адрес, в котором перед сайтом стоит «@», кавычка или угловая скобка: ' . htmlspecialcharsbx(implode(', ', array_slice($unsafe, 0, 3))) . '. Почтовая программа может открыть по такому адресу чужой сайт. Ассистент такие адреса в письма не вставляет. Ничего не изменено.');
        }
        $known = array_merge(self::macros($types[(string)$row['EVENT_NAME']]['description'] ?? ''), self::COMMON_MACROS, self::macros($oldSubject . "\n" . $oldBody));
        // the old text read the same way: what it already has in any variant stays
        $oldHosts = array_merge(self::linkHosts($oldSubject . "\n" . $oldBody), self::linkHosts($oldSubject . "\n" . $oldBody, $known));
        $foreign = array_values(array_diff(self::linkHosts($newSubject . "\n" . $newBody, $known), $oldHosts, self::ownHosts()));
        if ($foreign) {
            throw new SystemException('Новый текст добавляет ссылку или картинку на чужой сайт: ' . implode(', ', array_slice($foreign, 0, 5)) . '. Ассистент оставляет в письме только адреса, которые уже есть в шаблоне, и домены этого сайта. Ничего не изменено. Если ссылка нужна, её вставит администратор сайта в админке.');
        }
        $removedCode = array_values(array_diff($oldCode, $newCode));
        // macros: those that go away need the owner's separate agreement
        $oldMacros = self::macros($oldSubject . "\n" . $oldBody);
        $newMacros = self::macros($newSubject . "\n" . $newBody);
        $removedMacros = array_values(array_diff($oldMacros, $newMacros));
        $allowed = array_map('strval', is_array($params['allow_removed_macros'] ?? null) ? $params['allow_removed_macros'] : []);
        $notAgreed = array_values(array_diff($removedMacros, $allowed));
        $event = (string)$row['EVENT_NAME'];
        $available = array_merge(self::macros($types[$event]['description'] ?? ''), self::COMMON_MACROS, $oldMacros);
        $unknown = array_values(array_diff(array_diff($newMacros, $oldMacros), $available));
        $result = [
            'dry_run' => $dry,
            'template_id' => $id,
            'event' => $event,
            'event_name' => $types[$event]['name'] ?? null,
            'sites' => self::sites($id),
            'subject' => ['was' => $oldSubject, 'will' => $newSubject],
            'body_diff' => self::diff($oldBody, $newBody),
            'macros_removed' => $removedMacros ?: null,
            'macros_added' => array_values(array_diff($newMacros, $oldMacros)) ?: null,
            'unchanged' => ['from' => (string)$row['EMAIL_FROM'], 'to' => (string)$row['EMAIL_TO'], 'bcc' => trim((string)($row['BCC'] ?? '')) ?: null],
        ];
        $warnings = [];
        if ($unknown) {
            $warnings[] = 'Macros not described for this event (buyers would see them as is if Bitrix does not fill them): ' . implode(', ', $unknown) . '.';
        }
        if ($removedCode) {
            $warnings[] = count($removedCode) . ' block(s) of PHP code (for example, the list of goods of the order) are removed from the letter.';
        }
        if ($warnings) {
            $result['warnings'] = $warnings;
        }
        if ($notAgreed) {
            throw new SystemException('The new text drops macros that Bitrix fills in: ' . implode(', ', $notAgreed) . '. Buyers would no longer see that data in the letter. Nothing is changed. If that is intended, repeat with allow_removed_macros listing exactly these macros.');
        }
        if ($removedCode && ($params['allow_removed_code'] ?? false) !== true) {
            throw new SystemException('The new text drops ' . count($removedCode) . ' block(s) of PHP code that build part of the letter (for example, the list of goods). Nothing is changed. If that is intended, repeat with allow_removed_code=true.');
        }
        if ($newSubject === $oldSubject && $newBody === $oldBody) {
            return $result + ['message' => 'Nothing to change: the text is the same.'];
        }
        if ($dry) {
            return $result;
        }
        $em = new \CEventMessage();
        $fields = [];
        if ($newSubject !== $oldSubject) {
            $fields['SUBJECT'] = $newSubject;
        }
        if ($newBody !== $oldBody) {
            $fields['MESSAGE'] = $newBody;
        }
        if (!$em->Update($id, $fields)) {
            throw new SystemException('The template was not saved: ' . trim(strip_tags((string)$em->LAST_ERROR)));
        }

        return $result + [
            'message' => "Template #{$id} is saved. The next letters of this kind go out with the new text.",
            'undo' => UndoService::make(
                [['action' => 'restore_mail_template', 'params' => [
                    'template_id' => $id,
                    'subject' => $oldSubject,
                    'body' => $oldBody,
                    'tag' => UndoService::tag('restore_mail_template', [$id, sha1($oldSubject . "\0" . $oldBody)]),
                ]]],
                ['mail_template:' . $id]
            ),
        ];
    }

    /** Undo: the previous subject and text, exactly as they were (code included), issued by this site only. */
    public static function restoreMailTemplate(array $params): array
    {
        self::gate();
        $id = (int)($params['template_id'] ?? 0);
        $subject = $params['subject'] ?? null;
        $body = $params['body'] ?? null;
        if (!is_string($subject) || !is_string($body)) {
            throw new SystemException("'subject' and 'body' are required.");
        }
        UndoService::assertTag('restore_mail_template', [$id, sha1($subject . "\0" . $body)], $params['tag'] ?? null);
        self::load($id);
        self::assertNoSecrets(['ID' => $id, 'SUBJECT' => $subject, 'MESSAGE' => $body]);
        $em = new \CEventMessage();
        if (!$em->Update($id, ['SUBJECT' => $subject, 'MESSAGE' => $body])) {
            throw new SystemException('The template was not saved: ' . trim(strip_tags((string)$em->LAST_ERROR)));
        }

        return ['template_id' => $id, 'message' => 'The previous subject and text of the letter are back.'];
    }
}
