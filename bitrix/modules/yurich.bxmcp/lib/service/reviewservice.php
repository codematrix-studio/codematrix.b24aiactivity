<?php
namespace Mcp\Gateway\Service;

use Bitrix\Main\Config\Option;
use Bitrix\Main\Loader;
use Bitrix\Main\SystemException;

/**
 * Product reviews: find new ones, publish or hide them, and answer as the shop.
 *
 * Three places hold reviews on typical shops, and each is used only when it is really there:
 *   - blog: the standard "catalog.comments" component keeps reviews as comments to a blog post
 *     whose id is in the product property BLOG_POST_ID;
 *   - forum: the standard "forum.topic.reviews" component keeps them as messages of a topic whose
 *     id is in the product property FORUM_TOPIC_ID;
 *   - iblock: Aspro, Сотбит and many custom templates keep each review as an element of a separate
 *     infoblock with a property linking it to the product (and often a rating and an answer).
 *
 * Closed by default (option allow_reviews). Only reviews of products in infoblocks open to the
 * assistant are reachable, an infoblock of reviews must itself be open, and authors' e-mails and
 * phones are always masked: the shop answers on the site, not by mail. A review is either
 * published or not: blog, forum and infoblock keep no other state, so "new" means "not published".
 */
class ReviewService
{
    private const MODULE_ID = 'yurich.bxmcp';
    private const MAX_PAGE = 50;
    private const MAX_IDS = 50;
    private const MAX_TEXT = 1500;
    private const MAX_REPLY = 3000;
    private const MAX_PRODUCTS = 20000;
    private const NAME_RE = '/review|otzyv|otziv|отзыв|comment|feedback|testimonial/iu';
    private const RATING_RE = '/^(RATING|RATE|RAITING|STARS?|OCENKA|VOTE|MARK|SCORE|RATING_VALUE)$/i';
    private const REPLY_RE = '/ANSWER|REPLY|OTVET|RESPONSE|SHOP_COMMENT|COMMENT_SHOP|ADMIN_COMMENT/i';
    private const AUTHOR_RE = '/^(AUTHOR|AUTHOR_NAME|FIO|USER_NAME|NAME|USER)$/i';
    private const CONTACT_RE = '/EMAIL|E_MAIL|MAIL|PHONE|TEL/i';
    private const TEXT_RE = '/TEXT|COMMENT|MESSAGE|REVIEW|PLUS|MINUS|DIGNITY|VIRTUE|LIMITATION|ADVANTAGE|PROS|CONS|DOSTOINSTV|NEDOSTAT/i';

    private static function gate(): void
    {
        if (Option::get(self::MODULE_ID, 'allow_reviews', 'N') !== 'Y') {
            throw new SystemException(
                'Product reviews are disabled. The site administrator can enable them in the settings of the yurich.bxmcp module (tab "Access", "Product reviews").'
            );
        }
        if (!Loader::includeModule('iblock')) {
            throw new SystemException('Module iblock is not installed.');
        }
    }

    /** @return int[] */
    private static function openIblocks(): array
    {
        return array_values(array_filter(array_map('intval', explode(',', (string)Option::get(self::MODULE_ID, 'allowed_iblocks', '')))));
    }

    private static function isDryRun(array $params): bool
    {
        return !array_key_exists('dry_run', $params) || $params['dry_run'] !== false;
    }

    // ----- where the reviews live ---------------------------------------------------------

    /**
     * Product infoblocks (open ones) that have the given link property.
     *
     * @return int[]
     */
    private static function iblocksWithProperty(string $code): array
    {
        $out = [];
        foreach (self::openIblocks() as $id) {
            $p = \CIBlockProperty::GetList([], ['IBLOCK_ID' => $id, 'CODE' => $code, 'ACTIVE' => 'Y'])->Fetch();
            if ($p) {
                $out[] = $id;
            }
        }

        return $out;
    }

    /**
     * Infoblocks of reviews: open, linked by an element property to an open product infoblock,
     * and either named like reviews or carrying a rating.
     *
     * @return array<int, array{iblock_id: int, name: string, link: string, product_iblock: int, rating: ?string, reply: ?string, author: ?string, contacts: string[], texts: array<string, string>}>
     */
    private static function reviewIblocks(): array
    {
        $open = self::openIblocks();
        $out = [];
        foreach ($open as $id) {
            $ib = \CIBlock::GetByID($id)->Fetch();
            if (!$ib) {
                continue;
            }
            $links = [];
            $props = ['rating' => null, 'reply' => null, 'author' => null, 'contacts' => [], 'texts' => []];
            $res = \CIBlockProperty::GetList(['SORT' => 'ASC'], ['IBLOCK_ID' => $id, 'ACTIVE' => 'Y']);
            while ($p = $res->Fetch()) {
                $code = (string)$p['CODE'];
                if ($code === '' || HiddenService::isHidden($id, (string)(int)$p['ID'])) {
                    continue; // a property the owner hid is neither read, nor filtered on, nor written
                }
                $type = (string)$p['PROPERTY_TYPE'];
                if ($type === 'E' && in_array((int)$p['LINK_IBLOCK_ID'], $open, true) && (int)$p['LINK_IBLOCK_ID'] !== $id) {
                    $links[$code] = (int)$p['LINK_IBLOCK_ID'];
                } elseif ($props['rating'] === null && preg_match(self::RATING_RE, $code) && in_array($type, ['N', 'L', 'S'], true)) {
                    $props['rating'] = $code;
                } elseif ($props['reply'] === null && $type === 'S' && ($p['MULTIPLE'] ?? 'N') !== 'Y' && preg_match(self::REPLY_RE, $code)) {
                    $props['reply'] = $code;
                } elseif (preg_match(self::CONTACT_RE, $code)) {
                    $props['contacts'][] = $code;
                } elseif ($props['author'] === null && $type === 'S' && preg_match(self::AUTHOR_RE, $code)) {
                    $props['author'] = $code;
                } elseif ($type === 'S' && preg_match(self::TEXT_RE, $code)) {
                    $props['texts'][$code] = (string)$p['NAME'];
                }
            }
            if (!$links) {
                continue;
            }
            $named = preg_match(self::NAME_RE, (string)$ib['CODE'] . ' ' . (string)$ib['NAME'] . ' ' . (string)$ib['IBLOCK_TYPE_ID']);
            if (!$named && $props['rating'] === null) {
                continue;
            }
            $link = (string)array_key_first($links);
            foreach (array_keys($links) as $code) {
                if (preg_match('/PRODUCT|ELEMENT|ITEM|GOOD|TOVAR|LINK|OBJECT/i', $code)) {
                    $link = $code;
                    break;
                }
            }
            $out[$id] = ['iblock_id' => $id, 'name' => (string)$ib['NAME'], 'link' => $link, 'product_iblock' => $links[$link]] + $props;
        }

        return $out;
    }

    /** What is on this site: which sources, and why one is missing. */
    private static function sources(): array
    {
        $out = [];
        if (Loader::includeModule('blog') && ($ib = self::iblocksWithProperty('BLOG_POST_ID'))) {
            $out['blog'] = $ib;
        }
        if (Loader::includeModule('forum') && ($ib = self::iblocksWithProperty('FORUM_TOPIC_ID'))) {
            $out['forum'] = $ib;
        }
        if ($ib = self::reviewIblocks()) {
            $out['iblock'] = $ib;
        }

        return $out;
    }

    /**
     * Post (or topic) id => product, for products of the open infoblocks.
     *
     * @return array{0: array<int, array{id: int, iblock_id: int, name: string}>, 1: bool}
     */
    private static function linkMap(string $code, array $iblocks, ?int $productId = null): array
    {
        $map = [];
        $filter = ['IBLOCK_ID' => $iblocks, '!PROPERTY_' . $code => false];
        if ($productId) {
            $filter['=ID'] = $productId;
        }
        $res = \CIBlockElement::GetList(['ID' => 'DESC'], $filter, false, ['nTopCount' => self::MAX_PRODUCTS + 1], ['ID', 'IBLOCK_ID', 'NAME', 'PROPERTY_' . $code]);
        $n = 0;
        while ($row = $res->Fetch()) {
            if (++$n > self::MAX_PRODUCTS) {
                return [$map, false];
            }
            $link = (int)($row['PROPERTY_' . $code . '_VALUE'] ?? 0);
            if ($link > 0) {
                $map[$link] = ['id' => (int)$row['ID'], 'iblock_id' => (int)$row['IBLOCK_ID'], 'name' => (string)$row['NAME']];
            }
        }

        return [$map, true];
    }

    /** The product whose link property holds this post/topic id, in an open infoblock. */
    private static function productByLink(string $code, array $iblocks, int $link): ?array
    {
        if ($link <= 0 || !$iblocks) {
            return null;
        }
        $row = \CIBlockElement::GetList([], ['IBLOCK_ID' => $iblocks, '=PROPERTY_' . $code => $link], false, ['nTopCount' => 1], ['ID', 'IBLOCK_ID', 'NAME'])->Fetch();

        return $row ? ['id' => (int)$row['ID'], 'iblock_id' => (int)$row['IBLOCK_ID'], 'name' => (string)$row['NAME']] : null;
    }

    // ----- text helpers -------------------------------------------------------------------

    private static function plain(string $text): string
    {
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, defined('SITE_CHARSET') ? SITE_CHARSET : 'UTF-8');
        $text = (string)preg_replace('~\[/?[a-z]+(=[^\]]*)?\]~i', '', $text); // BBCode of blog and forum
        $text = trim((string)preg_replace('/[ \t]+/', ' ', $text));
        if (mb_strlen($text) > self::MAX_TEXT) {
            $text = mb_substr($text, 0, self::MAX_TEXT) . '…';
        }

        return FormService::maskText($text);
    }

    /**
     * The visitor's name as it goes into the shop's forum message: no tags, no BBCode, no brackets, so a
     * name cannot open a link or close the quote.
     */
    private static function quoteName(string $name): string
    {
        $name = (string)preg_replace('~\[/?[a-z*]+(=[^\]]*)?\]~i', '', strip_tags($name));
        $name = trim((string)preg_replace('/\s+/u', ' ', str_replace(['[', ']', '<', '>'], ' ', $name)));

        return mb_substr(FormService::maskText($name), 0, 100);
    }

    /**
     * The review as quoted in the shop's forum message: tags and BBCode removed, entities left encoded (decoding
     * them after strip_tags would turn &lt;b&gt; into a real tag), brackets taken out, contacts masked.
     */
    private static function quoteText(string $text): string
    {
        $text = (string)preg_replace('~\[/?[a-z*]+(=[^\]]*)?\]~i', '', strip_tags($text));
        $text = trim((string)preg_replace('/\s+/u', ' ', str_replace(['[', ']', '<', '>'], ['(', ')', ' ', ' '], $text)));

        return mb_substr(FormService::maskText($text), 0, 300);
    }

    private static function author(string $name, string $contact = ''): string
    {
        $name = trim(FormService::maskText(strip_tags($name)));
        $contact = trim($contact) !== '' ? FormService::maskText(trim($contact)) : '';
        if ($name === '') {
            return $contact !== '' ? $contact : 'гость';
        }

        return $contact !== '' ? "{$name} ({$contact})" : $name;
    }

    private static function date($value): ?string
    {
        if ($value instanceof \Bitrix\Main\Type\Date) {
            return $value->format('Y-m-d H:i');
        }
        $ts = $value ? MakeTimeStamp((string)$value) : false;

        return $ts ? date('Y-m-d H:i', $ts) : null;
    }

    /** The reply text the owner gave: plain text only, as visitors see it on the site. */
    private static function replyText($value): string
    {
        $text = is_scalar($value) && !is_bool($value) ? trim(str_replace("\r\n", "\n", (string)$value)) : '';
        if ($text === '') {
            throw new SystemException("'text' is required: the answer of the shop.");
        }
        if (mb_strlen($text) > self::MAX_REPLY) {
            throw new SystemException('The answer must be at most ' . self::MAX_REPLY . ' characters.');
        }
        if (preg_match('/<[a-z!\/?]/i', $text) || preg_match('~\[/?[a-z]+(=[^\]]*)?\]~i', $text) || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', $text)) {
            throw new SystemException('The answer is plain text: no HTML, BBCode or control characters.');
        }

        return $text;
    }

    private static function signature($value): string
    {
        $name = is_scalar($value) && !is_bool($value) ? trim((string)$value) : '';
        if ($name === '') {
            $name = trim((string)Option::get('main', 'site_name', ''));
        }
        if ($name === '') {
            $name = 'Магазин';
        }
        if (mb_strlen($name) > 100 || preg_match('/[<>\[\]\x00-\x1F]/', $name)) {
            throw new SystemException("'author_name' must be plain text up to 100 characters.");
        }

        return $name;
    }

    // ----- ids ----------------------------------------------------------------------------

    /** "blog:12", "forum:34" or "iblock:5:678" => [source, id, iblock id]. */
    private static function parseId($raw): array
    {
        $raw = is_scalar($raw) ? trim((string)$raw) : '';
        if (preg_match('/^(blog|forum):(\d{1,10})$/', $raw, $m)) {
            return [$m[1], (int)$m[2], 0];
        }
        if (preg_match('/^iblock:(\d{1,10}):(\d{1,10})$/', $raw, $m)) {
            return ['iblock', (int)$m[2], (int)$m[1]];
        }
        throw new SystemException("Unknown review id '{$raw}': use the review_id from bitrix_list_reviews (like blog:12, forum:34 or iblock:5:678).");
    }

    /**
     * One review with what the moderation needs, or null when it is not reachable (unknown id,
     * a product outside the open infoblocks, a source the site does not have).
     */
    private static function load(string $rid, array $sources): ?array
    {
        [$source, $id, $iblockId] = self::parseId($rid);
        if (!isset($sources[$source]) || $id <= 0) {
            return null;
        }
        if ($source === 'blog') {
            $c = \CBlogComment::GetByID($id);
            if (!$c) {
                return null;
            }
            $product = self::productByLink('BLOG_POST_ID', $sources['blog'], (int)$c['POST_ID']);
            if (!$product) {
                return null;
            }

            return self::blogItem($c, $product);
        }
        if ($source === 'forum') {
            $m = \CForumMessage::GetByID($id, ['FILTER' => 'N']);
            if (!$m) {
                return null;
            }
            $product = self::productByLink('FORUM_TOPIC_ID', $sources['forum'], (int)$m['TOPIC_ID']);
            if (!$product) {
                return null;
            }

            return self::forumItem($m, $product);
        }
        if (!isset($sources['iblock'][$iblockId])) {
            return null;
        }
        $items = self::iblockItems($sources['iblock'][$iblockId], ['=ID' => $id], 1, 1)['items'];

        return $items[0] ?? null;
    }

    private static function blogItem(array $c, array $product): array
    {
        return [
            'review_id' => 'blog:' . (int)$c['ID'],
            'source' => 'blog',
            'product' => $product,
            'rating' => null,
            'author' => self::author((string)($c['AUTHOR_NAME'] ?? ''), (string)($c['AUTHOR_EMAIL'] ?? '')),
            'date' => self::date($c['DATE_CREATE'] ?? null),
            'published' => ($c['PUBLISH_STATUS'] ?? '') === 'P',
            'text' => self::plain((string)($c['POST_TEXT'] ?? '')),
            '_raw' => ['post_id' => (int)$c['POST_ID'], 'blog_id' => (int)$c['BLOG_ID'], 'author_id' => (int)($c['AUTHOR_ID'] ?? 0), 'parent_id' => (int)($c['PARENT_ID'] ?? 0)],
        ];
    }

    private static function forumItem(array $m, array $product): array
    {
        return [
            'review_id' => 'forum:' . (int)$m['ID'],
            'source' => 'forum',
            'product' => $product,
            'rating' => null,
            'author' => self::author((string)($m['AUTHOR_NAME'] ?? ''), (string)($m['AUTHOR_EMAIL'] ?? '')),
            'date' => self::date($m['POST_DATE'] ?? null),
            'published' => ($m['APPROVED'] ?? 'Y') === 'Y',
            'text' => self::plain((string)($m['POST_MESSAGE'] ?? '')),
            '_raw' => [
                'forum_id' => (int)$m['FORUM_ID'], 'topic_id' => (int)$m['TOPIC_ID'],
                'author_name' => self::quoteName((string)($m['AUTHOR_NAME'] ?? '')),
                'quote' => self::quoteText((string)($m['POST_MESSAGE'] ?? '')),
            ],
        ];
    }

    /**
     * Elements of a reviews infoblock as reviews.
     *
     * @return array{items: array[], total: int}
     */
    private static function iblockItems(array $src, array $filter, int $limit, int $page): array
    {
        $iblockId = $src['iblock_id'];
        $filter = ['IBLOCK_ID' => $iblockId] + $filter;
        $total = (int)\CIBlockElement::GetList([], $filter, []);
        $rows = [];
        $res = \CIBlockElement::GetList(['DATE_CREATE' => 'DESC', 'ID' => 'DESC'], $filter, false, ['nPageSize' => $limit, 'iNumPage' => $page, 'checkOutOfRange' => true],
            ['ID', 'IBLOCK_ID', 'NAME', 'ACTIVE', 'DATE_CREATE', 'PREVIEW_TEXT', 'DETAIL_TEXT']);
        while ($row = $res->Fetch()) {
            $rows[(int)$row['ID']] = $row;
        }
        if (!$rows) {
            return ['items' => [], 'total' => $total];
        }
        $codes = array_values(array_filter(array_merge([$src['link'], $src['rating'], $src['reply'], $src['author']], $src['contacts'], array_keys($src['texts']))));
        $values = [];
        foreach (array_keys($rows) as $id) {
            $values[$id] = [];
        }
        \CIBlockElement::GetPropertyValuesArray($values, $iblockId, ['ID' => array_keys($rows)], ['CODE' => $codes]);
        $products = [];
        foreach ($values as $v) {
            $pid = (int)(is_array($v[$src['link']]['VALUE'] ?? null) ? reset($v[$src['link']]['VALUE']) : ($v[$src['link']]['VALUE'] ?? 0));
            if ($pid > 0) {
                $products[$pid] = null;
            }
        }
        if ($products) {
            $res = \CIBlockElement::GetList([], ['IBLOCK_ID' => $src['product_iblock'], '=ID' => array_keys($products)], false, false, ['ID', 'IBLOCK_ID', 'NAME']);
            while ($p = $res->Fetch()) {
                $products[(int)$p['ID']] = ['id' => (int)$p['ID'], 'iblock_id' => (int)$p['IBLOCK_ID'], 'name' => (string)$p['NAME']];
            }
        }
        $items = [];
        foreach ($rows as $id => $row) {
            $v = $values[$id] ?? [];
            $one = static function (?string $code) use ($v) {
                if ($code === null || !isset($v[$code])) {
                    return '';
                }
                $p = $v[$code];
                $val = $p['VALUE'] ?? '';
                if (($p['PROPERTY_TYPE'] ?? '') === 'L') {
                    $val = $p['VALUE_ENUM'] ?? $val;
                }
                if (is_array($val)) {
                    $val = isset($val['TEXT']) ? $val['TEXT'] : implode(', ', array_map('strval', array_filter($val, 'is_scalar')));
                }

                return trim((string)$val);
            };
            $pidRaw = $v[$src['link']]['VALUE'] ?? 0;
            $pid = (int)(is_array($pidRaw) ? reset($pidRaw) : $pidRaw);
            $text = trim((string)($row['DETAIL_TEXT'] ?: $row['PREVIEW_TEXT']));
            $parts = $text !== '' ? [$text] : [];
            foreach ($src['texts'] as $code => $title) {
                $t = $one($code);
                if ($t !== '') {
                    $parts[] = $title . ': ' . $t;
                }
            }
            $rating = $one($src['rating']);
            $contact = implode(', ', array_filter(array_map($one, $src['contacts'])));
            $authorName = $src['author'] ? $one($src['author']) : (string)$row['NAME'];
            $reply = $one($src['reply']);
            $items[] = [
                'review_id' => 'iblock:' . $iblockId . ':' . $id,
                'source' => 'iblock',
                'product' => $products[$pid] ?? ($pid > 0 ? ['id' => $pid, 'iblock_id' => $src['product_iblock'], 'name' => null] : null),
                'rating' => is_numeric(str_replace(',', '.', $rating)) ? (float)str_replace(',', '.', $rating) : null,
                'author' => self::author($authorName, $contact),
                'date' => self::date($row['DATE_CREATE'] ?? null),
                'published' => $row['ACTIVE'] === 'Y',
                'text' => self::plain(implode("\n", $parts)),
                'shop_reply' => $reply !== '' ? self::plain($reply) : null,
                '_raw' => ['iblock_id' => $iblockId, 'reply_code' => $src['reply'], 'reply_raw' => $reply],
            ];
        }

        return ['items' => $items, 'total' => $total];
    }

    private static function public(array $item): array
    {
        unset($item['_raw']);

        return $item;
    }

    // ----- reading ------------------------------------------------------------------------

    /**
     * Reviews, the newest first. status: unpublished (default) | published | all; product_id: one
     * product; source: blog | forum | iblock; days: only the last N days.
     */
    public static function listReviews(array $params): array
    {
        self::gate();
        $sources = self::sources();
        $status = (string)($params['status'] ?? 'unpublished');
        if (!in_array($status, ['unpublished', 'published', 'all'], true)) {
            throw new SystemException("'status' must be unpublished, published or all.");
        }
        $limit = max(1, min(self::MAX_PAGE, (int)($params['limit'] ?? 20)));
        $page = max(1, (int)($params['page'] ?? 1));
        $productId = (int)($params['product_id'] ?? 0) ?: null;
        $days = (int)($params['days'] ?? 0);
        $since = $days > 0 ? ConvertTimeStamp(time() - min($days, 3650) * 86400, 'FULL') : null;
        $only = isset($params['source']) && $params['source'] !== '' ? (string)$params['source'] : null;
        if ($only !== null && !in_array($only, ['blog', 'forum', 'iblock'], true)) {
            throw new SystemException("'source' must be blog, forum or iblock.");
        }
        $found = [
            'blog' => isset($sources['blog']),
            'forum' => isset($sources['forum']),
            'iblock' => isset($sources['iblock']) ? array_values(array_map(static fn($s) => ['iblock_id' => $s['iblock_id'], 'name' => $s['name'], 'has_rating' => $s['rating'] !== null, 'has_reply_field' => $s['reply'] !== null], $sources['iblock'])) : [],
        ];
        if (!$sources) {
            return [
                'sources' => $found,
                'reviews' => [],
                'total' => 0,
                'note' => 'No reviews were found on this site: none of the open infoblocks has the BLOG_POST_ID or FORUM_TOPIC_ID property of the standard review components, and no open infoblock looks like reviews (an element property linking to products plus a name with "отзыв/review" or a rating). If reviews live in an infoblock, the administrator opens it in the module settings.',
            ];
        }
        // each source gives its newest page*limit, the merge keeps the order by date
        $want = $page * $limit;
        $all = [];
        $total = 0;
        $complete = true;
        if (isset($sources['blog']) && ($only === null || $only === 'blog')) {
            [$map, $ok] = self::linkMap('BLOG_POST_ID', $sources['blog'], $productId);
            $complete = $complete && $ok;
            if ($map) {
                $filter = ['POST_ID' => array_keys($map), 'PARENT_ID' => false];
                if ($status !== 'all') {
                    $filter[$status === 'published' ? 'PUBLISH_STATUS' : '!PUBLISH_STATUS'] = 'P';
                }
                if ($since) {
                    $filter['>=DATE_CREATE'] = $since;
                }
                $total += (int)\CBlogComment::GetList([], $filter, []);
                $res = \CBlogComment::GetList(['DATE_CREATE' => 'DESC', 'ID' => 'DESC'], $filter, false, ['nTopCount' => $want],
                    ['ID', 'POST_ID', 'BLOG_ID', 'PARENT_ID', 'AUTHOR_ID', 'AUTHOR_NAME', 'AUTHOR_EMAIL', 'POST_TEXT', 'DATE_CREATE', 'PUBLISH_STATUS']);
                while ($c = $res->Fetch()) {
                    $all[] = self::blogItem($c, $map[(int)$c['POST_ID']]);
                }
            }
        }
        if (isset($sources['forum']) && ($only === null || $only === 'forum')) {
            [$map, $ok] = self::linkMap('FORUM_TOPIC_ID', $sources['forum'], $productId);
            $complete = $complete && $ok;
            if ($map) {
                $filter = ['@TOPIC_ID' => array_keys($map)];
                if ($status !== 'all') {
                    $filter['APPROVED'] = $status === 'published' ? 'Y' : 'N';
                }
                if ($since) {
                    $filter['>=POST_DATE'] = $since;
                }
                $total += (int)\CForumMessage::GetList([], $filter, true);
                $res = \CForumMessage::GetList(['POST_DATE' => 'DESC', 'ID' => 'DESC'], $filter, false, $want);
                while ($m = $res->Fetch()) {
                    $all[] = self::forumItem($m, $map[(int)$m['TOPIC_ID']]);
                }
            }
        }
        if (isset($sources['iblock']) && ($only === null || $only === 'iblock')) {
            foreach ($sources['iblock'] as $src) {
                $filter = [];
                if ($status !== 'all') {
                    $filter['ACTIVE'] = $status === 'published' ? 'Y' : 'N';
                }
                if ($since) {
                    $filter['>=DATE_CREATE'] = $since;
                }
                if ($productId) {
                    $filter['=PROPERTY_' . $src['link']] = $productId;
                }
                $chunk = self::iblockItems($src, $filter, min($want, 500), 1);
                $total += $chunk['total'];
                array_push($all, ...$chunk['items']);
            }
        }
        usort($all, static fn($a, $b) => strcmp((string)$b['date'], (string)$a['date']));
        $items = array_map([self::class, 'public'], array_slice($all, ($page - 1) * $limit, $limit));
        self::attachBlogReplies($items);

        return [
            'sources' => $found,
            'status' => $status,
            'reviews' => $items,
            'total' => $total,
            'page' => $page,
            'pages' => (int)ceil($total / $limit),
            'scan_complete' => $complete,
            'note' => $complete ? null : 'More than ' . self::MAX_PRODUCTS . ' products carry reviews: only the reviews of the newest ' . self::MAX_PRODUCTS . ' products are listed. Ask for one product (product_id) to see the rest.',
        ];
    }

    /** Answers already given under blog reviews (child comments), so the owner sees them. */
    private static function attachBlogReplies(array &$items): void
    {
        $ids = [];
        foreach ($items as $i => $item) {
            if ($item['source'] === 'blog') {
                $ids[(int)substr($item['review_id'], 5)] = $i;
            }
        }
        if (!$ids) {
            return;
        }
        $res = \CBlogComment::GetList(['ID' => 'ASC'], ['PARENT_ID' => array_keys($ids)], false, ['nTopCount' => 200], ['ID', 'PARENT_ID', 'AUTHOR_NAME', 'AUTHOR_ID', 'POST_TEXT', 'PUBLISH_STATUS']);
        while ($c = $res->Fetch()) {
            $i = $ids[(int)$c['PARENT_ID']] ?? null;
            if ($i !== null && empty($items[$i]['shop_reply'])) {
                $items[$i]['shop_reply'] = self::plain((string)$c['POST_TEXT']);
            }
        }
    }

    // ----- publish or hide ----------------------------------------------------------------

    /**
     * Publish or hide reviews (review_ids from listReviews, up to 50). A preview unless
     * dry_run=false; undo puts every review back into its own previous state.
     */
    public static function moderateReviews(array $params): array
    {
        self::gate();
        $dry = self::isDryRun($params);
        $action = (string)($params['action'] ?? '');
        if (!in_array($action, ['publish', 'hide'], true)) {
            throw new SystemException("'action' must be publish or hide.");
        }
        $ids = $params['review_ids'] ?? null;
        if (!is_array($ids) || !$ids || count($ids) > self::MAX_IDS) {
            throw new SystemException("'review_ids' must be a list of 1 to " . self::MAX_IDS . ' review ids.');
        }
        $sources = self::sources();
        $publish = $action === 'publish';
        $plan = [];
        $unchanged = [];
        $notFound = [];
        foreach (array_unique(array_map('strval', $ids)) as $rid) {
            self::parseId($rid);
            $item = self::load($rid, $sources);
            if ($item === null) {
                $notFound[] = $rid;
            } elseif ($item['published'] === $publish) {
                $unchanged[] = $rid;
            } else {
                $plan[] = $item;
            }
        }
        $view = static fn(array $i) => [
            'review_id' => $i['review_id'],
            'product' => $i['product']['name'] ?? null,
            'author' => $i['author'],
            'rating' => $i['rating'],
            'text' => mb_strlen($i['text']) > 300 ? mb_substr($i['text'], 0, 300) . '…' : $i['text'],
            'was' => $i['published'] ? 'published' : 'not published',
            'will' => $publish ? 'published' : 'not published',
        ];
        $result = [
            'dry_run' => $dry,
            'action' => $action,
            'changes' => array_map($view, $plan),
            'unchanged' => $unchanged,
            'not_found' => $notFound,
        ];
        if ($notFound) {
            $result['note'] = 'Not found or not reachable (a product outside the open infoblocks): ' . implode(', ', $notFound) . '.';
        }
        if ($dry || !$plan) {
            return $result + ($dry ? [] : ['message' => 'Nothing to change.']);
        }
        $done = [];
        $failed = [];
        foreach ($plan as $item) {
            try {
                self::setPublished($item, $publish);
                $done[] = $item['review_id'];
            } catch (SystemException $e) {
                $failed[] = ['review_id' => $item['review_id'], 'error' => SecurityService::publicError($e)];
            }
        }
        $result['changed'] = count($done);
        if ($failed) {
            $result['failed'] = $failed;
        }
        $result['message'] = count($done) . ($publish ? ' review(s) published.' : ' review(s) hidden from the site.');
        if ($done) {
            $result['undo'] = UndoService::make(
                [['action' => 'moderate_reviews', 'params' => ['review_ids' => $done, 'action' => $publish ? 'hide' : 'publish', 'dry_run' => false]]],
                array_map(static fn($id) => 'review:' . $id, $done)
            );
        }

        return $result;
    }

    private static function setPublished(array $item, bool $publish): void
    {
        [$source, $id] = self::parseId($item['review_id']);
        if ($source === 'blog') {
            if (!\CBlogComment::Update($id, ['PUBLISH_STATUS' => $publish ? 'P' : 'K'])) {
                throw new SystemException('The blog module did not save the review.');
            }
            self::clearBlogCache($item['_raw']['post_id']);
        } elseif ($source === 'forum') {
            if (!\CForumMessage::Update($id, ['APPROVED' => $publish ? 'Y' : 'N'])) {
                throw new SystemException('The forum module did not save the review.');
            }
        } else {
            $el = new \CIBlockElement();
            if (!$el->Update($id, ActorService::stamp(['ACTIVE' => $publish ? 'Y' : 'N']))) {
                throw new SystemException('The review was not saved: ' . strip_tags((string)$el->LAST_ERROR));
            }
        }
        if (!empty($item['product']['iblock_id']) && defined('BX_COMP_MANAGED_CACHE')) {
            \CIBlock::clearIblockTagCache((int)$item['product']['iblock_id']);
        }
    }

    private static function clearBlogCache(int $postId): void
    {
        if (function_exists('BXClearCache')) {
            BXClearCache(true, '/blog/comment/' . $postId . '/');
        }
    }

    // ----- the shop's answer --------------------------------------------------------------

    /**
     * Answer a review as the shop. Blog: a reply comment under the review; forum: a message in
     * the product's topic, quoting the review; reviews infoblock: its answer field. A preview unless
     * dry_run=false; undo removes the answer (or puts the previous answer back).
     */
    public static function replyReview(array $params): array
    {
        self::gate();
        $dry = self::isDryRun($params);
        $rid = (string)($params['review_id'] ?? '');
        self::parseId($rid);
        $text = self::replyText($params['text'] ?? null);
        $signature = self::signature($params['author_name'] ?? null);
        $sources = self::sources();
        $item = self::load($rid, $sources);
        if ($item === null) {
            throw new SystemException("Review {$rid} not found (or its product is outside the infoblocks open to the assistant).");
        }
        $source = $item['source'];
        $was = null;
        if ($source === 'iblock') {
            if (empty($item['_raw']['reply_code'])) {
                throw new SystemException('This infoblock of reviews has no field for the shop\'s answer (a text property like ANSWER or OTVET). The administrator can add one; until then the answer cannot be stored.');
            }
            $was = $item['shop_reply'] ?? null;
        }
        $result = [
            'dry_run' => $dry,
            'review' => self::public($item),
            'answer' => $text,
            'signed_as' => $source === 'iblock' ? null : $signature,
            'where' => [
                'blog' => 'a reply comment under the review, published at once',
                'forum' => $item['published']
                    ? 'a new message in the product\'s review topic, quoting the review, published at once'
                    : 'a new message in the product\'s review topic, published at once, without a quote of the unpublished review',
                'iblock' => 'the answer field of the review element',
            ][$source],
        ];
        if ($was !== null) {
            $result['replaces_answer'] = $was;
        }
        if (!$item['published']) {
            $result['warning'] = $source === 'forum'
                ? 'The review itself is not published (it waits for moderation). On the forum the answer is a separate message in the product\'s topic: visitors see it at once, without a quote of the review, and the review stays hidden until a moderator publishes it.'
                : 'The review itself is not published: visitors will see the answer only after the review is published.';
        }
        if ($dry) {
            return $result;
        }
        if ($source === 'blog') {
            $r = $item['_raw'];
            $fields = [
                'POST_ID' => $r['post_id'],
                'BLOG_ID' => $r['blog_id'],
                'PARENT_ID' => (int)substr($rid, 5),
                'POST_TEXT' => $text,
                'DATE_CREATE' => ConvertTimeStamp(time(), 'FULL'),
                'PUBLISH_STATUS' => 'P',
            ];
            $author = self::replyAuthorId();
            if ($author > 0) {
                $fields['AUTHOR_ID'] = $author;
            } else {
                $fields['AUTHOR_NAME'] = $signature;
            }
            $newId = (int)\CBlogComment::Add($fields);
            if ($newId <= 0) {
                throw new SystemException('The blog module did not save the answer.');
            }
            self::clearBlogCache($r['post_id']);
            $replyId = 'blog:' . $newId;
        } elseif ($source === 'forum') {
            $r = $item['_raw'];
            $forum = \CForumNew::GetByID($r['forum_id']);
            $body = $text;
            // an unpublished review is not quoted: the answer is published at once and would show it to everyone
            if (!$item['published']) {
                $body = $text;
            } elseif (is_array($forum) && ($forum['ALLOW_QUOTE'] ?? 'Y') === 'Y' && $r['quote'] !== '') {
                $who = $r['author_name'] !== '' ? $r['author_name'] . ': ' : '';
                $body = '[QUOTE]' . $who . $r['quote'] . '[/QUOTE]' . "\n" . $text;
            } elseif ($r['author_name'] !== '') {
                $body = $r['author_name'] . ', ' . $text;
            }
            $fields = [
                'FORUM_ID' => $r['forum_id'],
                'TOPIC_ID' => $r['topic_id'],
                'POST_MESSAGE' => $body,
                'AUTHOR_NAME' => $signature,
                'APPROVED' => 'Y',
                'NEW_TOPIC' => 'N',
                'PARAM1' => 'IB',
                'PARAM2' => (int)$item['product']['id'],
                'AUX' => 'Y',
            ];
            $author = self::replyAuthorId();
            if ($author > 0) {
                $fields['AUTHOR_ID'] = $author;
            }
            $newId = (int)\CForumMessage::Add($fields);
            if ($newId <= 0) {
                throw new SystemException('The forum module did not save the answer.');
            }
            $replyId = 'forum:' . $newId;
        } else {
            self::writeIblockReply($item, $text);
            $replyId = null;
        }
        if (!empty($item['product']['iblock_id']) && defined('BX_COMP_MANAGED_CACHE')) {
            \CIBlock::clearIblockTagCache((int)$item['product']['iblock_id']);
        }
        $result['message'] = 'The answer of the shop is saved under the review.';
        if ($replyId !== null) {
            $result['reply_id'] = $replyId;
            $result['undo'] = UndoService::make(
                [['action' => 'delete_review_reply', 'params' => ['reply_id' => $replyId, 'tag' => UndoService::tag('delete_review_reply', ['id' => $replyId])]]],
                ['review:' . $rid]
            );
        } else {
            $result['undo'] = UndoService::make(
                [['action' => 'restore_review_reply', 'params' => [
                    'review_id' => $rid, 'value' => (string)$item['_raw']['reply_raw'],
                    'tag' => UndoService::tag('restore_review_reply', [$rid, sha1((string)$item['_raw']['reply_raw'])]),
                ]]],
                ['review:' . $rid]
            );
        }

        return $result;
    }

    /** A real employee chosen in the settings signs the answer; the service user never does. */
    private static function replyAuthorId(): int
    {
        if (ActorService::mode() !== 'user') {
            return 0;
        }

        return ActorService::actorId();
    }

    private static function writeIblockReply(array $item, string $text): void
    {
        $iblockId = (int)$item['_raw']['iblock_id'];
        $code = (string)$item['_raw']['reply_code'];
        [, $id] = self::parseId($item['review_id']);
        $prop = \CIBlockProperty::GetList([], ['IBLOCK_ID' => $iblockId, 'CODE' => $code])->Fetch();
        $value = ($prop && ($prop['USER_TYPE'] ?? '') === 'HTML') ? ['VALUE' => ['TEXT' => $text, 'TYPE' => 'text']] : $text;
        \CIBlockElement::SetPropertyValuesEx($id, $iblockId, [$code => $value]);
        $el = new \CIBlockElement();
        $el->Update($id, ActorService::stamp([])); // "changed by" and the search index follow the answer
    }

    /** Undo of an answer given in a reviews infoblock: the previous text goes back (empty clears). */
    public static function restoreReviewReply(array $params): array
    {
        self::gate();
        $rid = (string)($params['review_id'] ?? '');
        $value = $params['value'] ?? '';
        if (!is_string($value) || mb_strlen($value) > 65535 || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', $value)) {
            throw new SystemException("'value' must be text.");
        }
        // only the answer that was there before this module wrote its own: no other text goes in this way.
        // It is the site's own earlier text (an employee may have written it with markup), so it is put back as it was.
        UndoService::assertTag('restore_review_reply', [$rid, sha1($value)], $params['tag'] ?? null);
        $item = self::load($rid, self::sources());
        if ($item === null || $item['source'] !== 'iblock' || empty($item['_raw']['reply_code'])) {
            throw new SystemException("Review {$rid} not found.");
        }
        self::writeIblockReply($item, $value);

        return ['review_id' => $rid, 'message' => 'The previous answer is back.'];
    }

    /** Undo of an answer given as a blog comment or a forum message: only one this site issued. */
    public static function deleteReviewReply(array $params): array
    {
        self::gate();
        $rid = (string)($params['reply_id'] ?? '');
        [$source, $id] = self::parseId($rid);
        UndoService::assertTag('delete_review_reply', ['id' => $rid], $params['tag'] ?? null);
        if ($source === 'blog') {
            if (!Loader::includeModule('blog')) {
                throw new SystemException('Module blog is not installed.');
            }
            $c = \CBlogComment::GetByID($id);
            if (!$c) {
                return ['reply_id' => $rid, 'message' => 'The answer was already removed.'];
            }
            \CBlogComment::Delete($id);
            self::clearBlogCache((int)$c['POST_ID']);
        } elseif ($source === 'forum') {
            if (!Loader::includeModule('forum')) {
                throw new SystemException('Module forum is not installed.');
            }
            if (!\CForumMessage::GetByID($id, ['FILTER' => 'N'])) {
                return ['reply_id' => $rid, 'message' => 'The answer was already removed.'];
            }
            \CForumMessage::Delete($id);
        } else {
            throw new SystemException('Only answers given as a blog comment or a forum message are removed this way.');
        }

        return ['reply_id' => $rid, 'message' => 'The answer of the shop is removed.'];
    }
}
